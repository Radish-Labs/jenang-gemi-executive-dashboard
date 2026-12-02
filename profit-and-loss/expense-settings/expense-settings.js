const root = document.querySelector('[data-pnl-expense-page]');

if (root) {
  const endpoint = root.dataset.accountingEndpoint || '../../api/accounting/';
  // The eight P&L treatments, in the board's words; the five operating costs sit under one heading.
  const bucketLabels = {
    product_cost: 'Purchase, reconciliation only',
    packing_cost: 'Packing, reconciliation only',
    ad_cost: 'Platform ads',
    marketing: 'Other marketing',
    payroll: 'Payroll',
    operations: 'Operations and tax',
    fees: 'Bank and payment fees',
    exclude: 'Not in Profit & loss'
  };
  const operatingBuckets = ['ad_cost', 'marketing', 'payroll', 'operations', 'fees'];
  // Options for a treatment select: reconciliation buckets, then "Operating cost" as a group, then excluded.
  const fillTreatments = (select, selected = '', excluded = bucketLabels.exclude) => {
    const option = (value, label) => {
      const node = document.createElement('option');
      node.value = value;
      node.textContent = label;
      node.selected = selected === value;
      return node;
    };
    select.append(option('product_cost', bucketLabels.product_cost), option('packing_cost', bucketLabels.packing_cost));
    const group = document.createElement('optgroup');
    group.label = 'Operating cost';
    operatingBuckets.forEach((value) => group.append(option(value, bucketLabels[value])));
    select.append(group, option('exclude', excluded));
  };
  // What "not in Profit & loss" means for this kind of category.
  const excludedLabel = (category) => {
    const type = String(category?.type || '').toLowerCase();
    if (type === 'equity') return 'Not a cost (equity)';
    if (type === 'transfer') return 'Ignored in P&L';
    return bucketLabels.exclude;
  };
  const flowLabels = { expense: 'Money out', income: 'Money in', transfer: 'Transfer' };
  const currentYear = Number(new Intl.DateTimeFormat('en', { timeZone: 'Asia/Jakarta', year: 'numeric' }).format(new Date()));
  // Posted Accounting totals per category for the reporting year ("This year" column).
  // Like the board ("9 of 46 categories") and the other 4.0 tables: nine rows a page with a pager in the footer.
  // Search and the Included / Treatment filters apply first; unsaved changes live in state.categories, so they
  // survive page changes and the amber bar keeps counting them.
  const PAGE_SIZE = 9;
  const state = { page: 1, categories: [], saved: new Map(), dirty: false, year: currentYear, yearTotals: new Map(), yearStatus: 'loading', yearRequest: 0, notice: null, noticeTimer: 0 };
  const refs = {
    bar: root.querySelector('[data-expense-bar]'),
    status: root.querySelector('[data-expense-status]'),
    save: root.querySelector('[data-expense-save]'),
    undo: root.querySelector('[data-expense-undo]'),
    search: root.querySelector('[data-expense-search]'),
    inclusionFilter: root.querySelector('[data-expense-inclusion-filter]'),
    bucketFilter: root.querySelector('[data-expense-bucket-filter]'),
    visibleCount: root.querySelector('[data-expense-visible-count]'),
    pager: root.querySelector('[data-expense-pager]'),
    pageText: root.querySelector('[data-expense-page-text]'),
    rows: root.querySelector('[data-expense-rows]'),
    year: root.querySelector('[data-expense-year]')
  };
  const digits = (value) => Math.round(Math.abs(Number(value) || 0)).toLocaleString('id-ID');
  const money = (value) => `${Number(value) < 0 ? '−' : ''}Rp ${digits(value)}`;
  // Compact like the board's column (Rp 1.94B, Rp 0.40B, Rp 38.6M); small amounts in full.
  const compactMoney = (value) => {
    const amount = Math.abs(Number(value) || 0);
    if (amount >= 1e8) return `Rp ${(amount / 1e9).toFixed(2)}B`;
    if (amount >= 1e6) return `Rp ${(amount / 1e6).toFixed(1)}M`;
    return money(amount);
  };
  const count = (value) => Number(value || 0).toLocaleString('id-ID');

  const requestJson = async (url, options = {}) => {
    const response = await fetch(url, {
      credentials: 'same-origin',
      cache: 'no-store',
      ...options,
      headers: { Accept: 'application/json', ...(options.headers || {}) },
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || payload.ok === false) throw new Error(payload.error || payload.details || `HTTP ${response.status}`);
    return payload;
  };
  const categoryDisplay = (category) => {
    const rawName = String(category?.name || 'Category').trim();
    const leafName = rawName.includes(' | ') ? rawName.split(' | ').at(-1).trim() : rawName;
    const codeMatch = leafName.match(/(?:\s+[–—-]\s*|\s+)([0-9]{4,}(?:-[A-Za-z0-9]+)?)\s*$/);
    const code = String(category?.account_code || codeMatch?.[1] || '').trim();
    const withoutCode = codeMatch ? leafName.slice(0, codeMatch.index).trim() : leafName;
    const translationMatch = withoutCode.match(/\(([^()]*)\)\s*$/);
    const translation = String(translationMatch?.[1] || '').trim();
    const title = (translationMatch ? withoutCode.slice(0, translationMatch.index) : withoutCode).trim() || withoutCode || 'Category';
    const rawParent = String(category?.parent_name || '').trim();
    const parentLeaf = rawParent.includes(' | ') ? rawParent.split(' | ').at(-1).trim() : rawParent;
    const parentTranslation = parentLeaf.match(/\(([^()]*)\)\s*$/);
    const parent = (parentTranslation ? parentLeaf.slice(0, parentTranslation.index) : parentLeaf).trim() || 'Other';
    return { title, translation, code, parent, rawName, rawParent };
  };
  const normalize = (value) => String(value || '').toLocaleLowerCase().trim();
  const categorySearchText = (category) => {
    const display = categoryDisplay(category);
    return normalize([
      display.title,
      display.translation,
      display.code,
      display.parent,
      display.rawName,
      display.rawParent,
      category.type,
      bucketLabels[category.pnl_bucket]
    ].join(' '));
  };
  const filteredCategories = () => {
    const query = normalize(refs.search?.value);
    const inclusion = refs.inclusionFilter?.value || 'all';
    const bucket = refs.bucketFilter?.value || 'all';
    return state.categories.filter((category) => {
      if (query && !categorySearchText(category).includes(query)) return false;
      if (inclusion === 'included' && !category.include_in_net_profit) return false;
      if (inclusion === 'excluded' && category.include_in_net_profit) return false;
      if (bucket !== 'all' && String(category.pnl_bucket) !== bucket) return false;
      return true;
    });
  };
  const changedCategories = () => state.categories.filter((category) => {
    const before = state.saved.get(String(category.category_id));
    return before && (before.include_in_net_profit !== Boolean(category.include_in_net_profit) || before.pnl_bucket !== category.pnl_bucket);
  });
  // The bar above the list: unsaved changes with Undo and Save, then a short "Saved" or an error.
  const renderBar = () => {
    if (!refs.bar) return;
    const changed = changedCategories().length;
    state.dirty = changed > 0;
    if (refs.save) refs.save.disabled = !state.dirty;
    if (state.notice) {
      refs.bar.hidden = false;
      refs.bar.className = `fin-expense-dirty is-${state.notice.kind}`;
      if (refs.status) refs.status.textContent = state.notice.text;
      return;
    }
    refs.bar.hidden = !state.dirty;
    refs.bar.className = 'fin-expense-dirty';
    if (refs.status) refs.status.textContent = `${count(changed)} ${changed === 1 ? 'category' : 'categories'} changed · Profit & loss recalculates when you save`;
  };
  const showNotice = (kind, text, holdMs = 0) => {
    clearTimeout(state.noticeTimer);
    state.notice = text ? { kind, text } : null;
    renderBar();
    if (holdMs) state.noticeTimer = setTimeout(() => { state.notice = null; renderBar(); }, holdMs);
  };
  const pageCount = (matching) => Math.max(1, Math.ceil(matching / PAGE_SIZE));
  const updateFooter = (matching) => {
    if (refs.pager) {
      const pages = pageCount(matching);
      refs.pager.hidden = matching <= PAGE_SIZE;
      if (refs.pageText) refs.pageText.textContent = `${count(state.page)} / ${count(pages)}`;
      refs.pager.querySelector('[data-expense-page="-1"]')?.toggleAttribute('disabled', state.page <= 1);
      refs.pager.querySelector('[data-expense-page="1"]')?.toggleAttribute('disabled', state.page >= pages);
    }
    if (!refs.visibleCount) return;
    if (!state.categories.length) return;
    const included = state.categories.filter((category) => category.include_in_net_profit).length;
    const shown = Math.max(0, Math.min(PAGE_SIZE, matching - (state.page - 1) * PAGE_SIZE));
    const filtering = matching !== state.categories.length;
    refs.visibleCount.textContent = filtering && !matching
      ? `No matching categories · ${count(state.categories.length)} in all ·`
      : filtering
      ? `${count(shown)} of ${count(matching)} matching ${matching === 1 ? 'category' : 'categories'} · ${count(state.categories.length)} in all ·`
      : `${count(shown)} of ${count(state.categories.length)} categories · ${count(included)} included · ${count(state.categories.length - included)} excluded ·`;
  };
  const makeText = (tag, className, value) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    node.textContent = value;
    return node;
  };
  const categoryPath = (category, display) => [
    flowLabels[String(category.flow || 'expense')] || 'Money out',
    display.parent,
    display.code
  ].filter(Boolean).join(' › ');
  const createCategoryRow = (category, index) => {
    const display = categoryDisplay(category);
    const row = document.createElement('article');
    row.className = `pnl-expense-page-row${category.include_in_net_profit ? ' is-included' : ''}`;
    row.dataset.categoryId = String(category.category_id);
    row.setAttribute('role', 'row');
    if (index < 24) row.style.animationDelay = `${index * 12}ms`;

    const identity = document.createElement('div');
    identity.className = 'pnl-expense-page-identity';
    identity.setAttribute('role', 'cell');
    identity.append(makeText('h3', '', display.title));
    const details = [categoryPath(category, display), display.translation, category.is_active ? '' : 'Inactive'].filter(Boolean);
    identity.append(makeText('p', '', details.join(' · ')));
    identity.title = [display.rawParent, display.rawName, String(category.type || '').replaceAll('_', ' ')].filter(Boolean).join(' · ');

    const toggle = document.createElement('label');
    toggle.className = 'pnl-expense-page-toggle';
    toggle.setAttribute('role', 'cell');
    const checkbox = document.createElement('input');
    checkbox.type = 'checkbox';
    checkbox.setAttribute('role', 'switch');
    checkbox.setAttribute('aria-label', `Include ${display.title} in net profit`);
    checkbox.checked = Boolean(category.include_in_net_profit);
    checkbox.dataset.categoryInclude = String(category.category_id);
    const track = document.createElement('span');
    track.setAttribute('aria-hidden', 'true');
    toggle.append(checkbox, track);

    const select = document.createElement('select');
    select.dataset.categoryBucket = String(category.category_id);
    select.setAttribute('aria-label', `P&L treatment for ${display.title}`);
    fillTreatments(select, String(category.pnl_bucket), excludedLabel(category));

    const year = document.createElement('div');
    year.className = 'pnl-expense-page-year';
    year.setAttribute('role', 'cell');
    year.dataset.yearLabel = state.year === currentYear ? 'This year' : String(state.year);
    if (state.yearStatus === 'ready') {
      const total = state.yearTotals.get(Number(category.category_id)) || { amount: 0, entry_count: 0, pnl_amount: 0 };
      const entries = Number(total.entry_count || 0);
      const amount = makeText('strong', '', entries || total.amount ? compactMoney(total.amount) : '—');
      amount.title = `${money(total.amount)} posted in ${state.year} · ${entries ? `${count(entries)} ${entries === 1 ? 'entry' : 'entries'}` : 'no entries'}`;
      year.append(amount);
      if (category.include_in_net_profit && Number(total.pnl_amount || 0) !== Number(total.amount || 0)) {
        year.append(makeText('small', 'is-note', `P&L counts ${compactMoney(total.pnl_amount)}`));
      }
    } else if (state.yearStatus === 'error') {
      year.append(makeText('small', '', 'Unavailable'));
    } else {
      const placeholder = makeText('span', 'ed-skel', '');
      placeholder.setAttribute('aria-hidden', 'true');
      year.append(placeholder);
    }

    row.append(identity, toggle, select, year);
    return row;
  };
  const renderRows = () => {
    if (!refs.rows) return;
    const categories = filteredCategories();
    state.page = Math.min(Math.max(1, state.page), pageCount(categories.length));
    updateFooter(categories.length);
    if (!categories.length) {
      const empty = makeText('p', 'pnl-expense-page-empty', state.categories.length
        ? 'No categories match those filters.'
        : 'Accounting returned no editable categories.');
      refs.rows.replaceChildren(empty);
      return;
    }
    const fragment = document.createDocumentFragment();
    categories
      .sort((a, b) => categoryDisplay(a).title.localeCompare(categoryDisplay(b).title, undefined, { numeric: true }))
      .slice((state.page - 1) * PAGE_SIZE, state.page * PAGE_SIZE)
      .forEach((category, index) => fragment.append(createCategoryRow(category, index)));
    refs.rows.replaceChildren(fragment);
  };
  const snapshot = () => {
    state.saved = new Map(state.categories.map((category) => [String(category.category_id), {
      include_in_net_profit: Boolean(category.include_in_net_profit),
      pnl_bucket: category.pnl_bucket
    }]));
  };
  const renderYearOptions = () => {
    if (!refs.year) return;
    refs.year.innerHTML = Array.from({ length: Math.max(1, currentYear - 2025 + 1) }, (_, index) => currentYear - index)
      .map((year) => `<option value="${year}">${year === currentYear ? 'This year' : year}</option>`).join('');
    refs.year.value = String(state.year);
  };
  const loadYearTotals = async () => {
    const requestId = ++state.yearRequest;
    const year = state.year;
    state.yearStatus = 'loading';
    renderRows();
    try {
      const payload = await requestJson(`${endpoint}?action=category_year_totals&year=${encodeURIComponent(String(year))}`);
      if (requestId !== state.yearRequest) return;
      const totals = Array.isArray(payload?.data?.totals) ? payload.data.totals : [];
      state.yearTotals = new Map(totals.map((row) => [Number(row.category_id), {
        amount: Number(row.amount || 0),
        entry_count: Number(row.entry_count || 0),
        pnl_amount: Number(row.pnl_amount || 0)
      }]));
      state.yearStatus = 'ready';
    } catch (_error) {
      if (requestId !== state.yearRequest) return;
      state.yearTotals = new Map();
      state.yearStatus = 'error';
    }
    renderRows();
  };
  const load = async () => {
    try {
      const payload = await requestJson(`${endpoint}?action=pnl_category_settings`);
      const settings = Array.isArray(payload?.data?.category_settings) ? payload.data.category_settings : [];
      state.categories = settings.filter((category) => !category.is_group).map((category) => ({ ...category }));
      snapshot();
      showNotice('', '');
      renderRows();
    } catch (error) {
      state.categories = [];
      snapshot();
      renderRows();
      if (refs.visibleCount) refs.visibleCount.textContent = 'Categories could not be loaded ·';
      showNotice('error', error?.message || 'Unable to load Accounting categories. Reload the page to try again.');
    }
  };
  const save = async () => {
    if (!state.dirty || !refs.save) return;
    refs.save.disabled = true;
    if (refs.status) refs.status.textContent = 'Saving category settings…';
    try {
      await requestJson(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'save_pnl_category_settings',
          settings: state.categories.map((category) => ({
            category_id: category.category_id,
            include_in_net_profit: Boolean(category.include_in_net_profit),
            pnl_bucket: category.pnl_bucket
          }))
        })
      });
      snapshot();
      showNotice('saved', 'Saved. Profit & loss uses these settings now.', 4000);
    } catch (error) {
      refs.save.disabled = false;
      showNotice('error', `${error?.message || 'Unable to save category settings.'} Your changes are still here.`, 6000);
    }
  };
  const undo = () => {
    state.categories.forEach((category) => {
      const before = state.saved.get(String(category.category_id));
      if (!before) return;
      category.include_in_net_profit = before.include_in_net_profit;
      category.pnl_bucket = before.pnl_bucket;
    });
    showNotice('', '');
    renderRows();
  };

  if (refs.bucketFilter) fillTreatments(refs.bucketFilter, 'all');
  renderYearOptions();
  refs.year?.addEventListener('change', () => {
    state.year = Number(refs.year.value) || currentYear;
    loadYearTotals();
  });
  const firstPage = () => { state.page = 1; renderRows(); };
  refs.search?.addEventListener('input', firstPage);
  refs.inclusionFilter?.addEventListener('change', firstPage);
  refs.bucketFilter?.addEventListener('change', firstPage);
  refs.pager?.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-expense-page]') : null;
    if (!(button instanceof HTMLButtonElement) || button.disabled) return;
    state.page += Number(button.dataset.expensePage || 0);
    renderRows();
  });
  refs.save?.addEventListener('click', save);
  refs.undo?.addEventListener('click', undo);
  refs.rows?.addEventListener('change', (event) => {
    const control = event.target;
    if (!(control instanceof HTMLInputElement) && !(control instanceof HTMLSelectElement)) return;
    const categoryId = control instanceof HTMLInputElement ? control.dataset.categoryInclude : control.dataset.categoryBucket;
    const category = state.categories.find((item) => String(item.category_id) === String(categoryId || ''));
    if (!category) return;
    const row = control.closest('[data-category-id]');
    if (control instanceof HTMLInputElement) {
      category.include_in_net_profit = control.checked;
      if (control.checked && category.pnl_bucket === 'exclude') category.pnl_bucket = 'operations';
    } else {
      category.pnl_bucket = control.value;
      if (control.value === 'exclude') category.include_in_net_profit = false;
    }
    const rowToggle = row?.querySelector('[data-category-include]');
    const rowSelect = row?.querySelector('[data-category-bucket]');
    if (rowToggle instanceof HTMLInputElement) rowToggle.checked = Boolean(category.include_in_net_profit);
    if (rowSelect instanceof HTMLSelectElement) rowSelect.value = category.pnl_bucket;
    row?.classList.toggle('is-included', Boolean(category.include_in_net_profit));
    if (state.notice?.kind === 'saved') showNotice('', '');
    renderBar();
    updateFooter(filteredCategories().length);
    if ((refs.inclusionFilter?.value || 'all') !== 'all' || (refs.bucketFilter?.value || 'all') !== 'all') renderRows();
  });
  window.addEventListener('beforeunload', (event) => {
    if (!state.dirty) return;
    event.preventDefault();
    event.returnValue = '';
  });
  document.addEventListener('keydown', (event) => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLocaleLowerCase() === 's') {
      event.preventDefault();
      save();
    }
  });

  load();
  loadYearTotals();
}
