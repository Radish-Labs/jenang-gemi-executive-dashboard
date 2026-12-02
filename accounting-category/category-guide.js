// Category guide browser: money in or out → big group → exact category, with search.
// Choosing an exact category opens its full guide (?category_id=), rendered by the server.
const root = document.querySelector('[data-category-guide]');

if (root) {
  const endpoint = root.dataset.categoryEndpoint || '../api/accounting/';
  const currentId = Number(root.dataset.categoryId || 0);
  const refs = {
    search: root.querySelector('[data-category-guide-search]'),
    flows: root.querySelector('[data-category-guide-flows]'),
    groups: root.querySelector('[data-category-guide-groups]'),
    leaves: root.querySelector('[data-category-guide-leaves]'),
    leafTitle: root.querySelector('[data-category-guide-leaf-title]')
  };
  const flowLabels = { income: 'Money in', expense: 'Money out', transfer: 'Transfer' };
  const flowOrder = ['income', 'expense', 'transfer'];
  const state = { categories: [], flow: String(root.dataset.categoryFlow || ''), groupId: Number(root.dataset.categoryParentId || 0), query: '' };
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[character]);
  const chevron = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m10 7 5 5-5 5"/></svg>';
  const flowOf = (category) => String(category.flow || 'expense');
  const groups = () => state.categories.filter((category) => category.parent_id === null || category.parent_id === undefined || Number(category.parent_id) === 0);
  const leaves = () => state.categories.filter((category) => Number(category.parent_id || 0) > 0);
  const leafHref = (category) => `?category_id=${encodeURIComponent(String(category.id))}`;
  // Browsing shows the name alone, as on the board; search results also name the group and code.
  const leafMeta = (category, withParent = false) => [withParent ? category.parent_name : '', withParent ? category.account_code : '', Number(category.is_active ?? 1) === 1 ? '' : 'Inactive'].filter(Boolean).join(' · ');

  const renderLeaves = (list, withParent = false) => (list.length
    ? list.map((category) => `<a class="fin-guide-item${Number(category.id) === detailId ? ' is-current' : ''}" href="${leafHref(category)}"${Number(category.id) === detailId ? ' aria-current="page"' : ''}>
        <span>${escapeHtml(category.name || 'Category')}</span>${leafMeta(category, withParent) ? `<small>${escapeHtml(leafMeta(category, withParent))}</small>` : ''}
      </a>`).join('')
    : `<p class="fin-guide-loading">${state.query ? 'No category matches that search.' : 'No exact categories in this group yet.'}</p>`);

  const render = () => {
    const allGroups = groups();
    const flows = [...new Set(allGroups.map(flowOf))].sort((a, b) => (flowOrder.indexOf(a) + 1 || 9) - (flowOrder.indexOf(b) + 1 || 9));
    if (!flows.includes(state.flow)) state.flow = flows.includes('expense') ? 'expense' : (flows[0] || '');
    const flowGroups = allGroups.filter((group) => flowOf(group) === state.flow);
    if (!flowGroups.some((group) => Number(group.id) === state.groupId)) state.groupId = Number(flowGroups[0]?.id || 0);
    const searching = state.query.trim() !== '';
    root.classList.toggle('is-searching', searching);
    refs.flows.innerHTML = flows.map((flow) => `<button type="button" class="fin-guide-item" data-category-guide-flow="${escapeHtml(flow)}" aria-pressed="${!searching && flow === state.flow ? 'true' : 'false'}"><span>${escapeHtml(flowLabels[flow] || flow.replace(/_/g, ' '))}</span>${chevron}</button>`).join('')
      || '<p class="fin-guide-loading">No categories yet.</p>';
    refs.groups.innerHTML = flowGroups.map((group) => `<button type="button" class="fin-guide-item" data-category-guide-group="${Number(group.id)}" aria-pressed="${!searching && Number(group.id) === state.groupId ? 'true' : 'false'}"><span>${escapeHtml(group.name || 'Group')}</span>${chevron}</button>`).join('')
      || '<p class="fin-guide-loading">No big groups here yet.</p>';
    if (searching) {
      const needle = state.query.trim().toLocaleLowerCase('id-ID');
      const matches = leaves().filter((category) => `${category.name || ''} ${category.parent_name || ''} ${category.account_code || ''}`.toLocaleLowerCase('id-ID').includes(needle)).slice(0, 40);
      if (refs.leafTitle) refs.leafTitle.textContent = `${matches.length} ${matches.length === 1 ? 'match' : 'matches'}`;
      refs.leaves.innerHTML = renderLeaves(matches, true);
    } else {
      if (refs.leafTitle) refs.leafTitle.textContent = '3 · Exact category';
      refs.leaves.innerHTML = renderLeaves(leaves().filter((category) => Number(category.parent_id) === state.groupId));
    }
  };

  // As on the board, choosing money in or out, or a big group, opens its first exact category, and
  // the guide card beside the columns always shows one. A category opened from the address
  // (?category_id=) is rendered by the server; picks made here are drawn from the same API.
  let detailId = currentId;
  let detailRequest = 0;
  const api = async (action, params = {}) => {
    const url = new URL(endpoint, window.location.href);
    url.searchParams.set('action', action);
    Object.entries(params).forEach(([key, value]) => url.searchParams.set(key, String(value)));
    const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || payload.ok === false) throw new Error(payload.error || `HTTP ${response.status}`);
    return payload.data || {};
  };
  const pnlBucketLabels = {
    product_cost: 'Product purchase, reconciliation only (COGS uses products sold)',
    packing_cost: 'Packing purchase, reconciliation only (packing is counted per unit sold)',
    ad_cost: 'Platform ads, under operating costs',
    marketing: 'Other marketing, under operating costs',
    payroll: 'Payroll, under operating costs',
    operations: 'Operations and tax, under operating costs',
    fees: 'Bank and payment fees, under operating costs'
  };
  const yearLine = (total) => {
    if (!total) return '';
    const amount = Math.abs(Math.round(Number(total.amount || 0)));
    const entries = Number(total.entry_count || 0);
    const compact = amount >= 100000000 ? `Rp ${(amount / 1e9).toFixed(2)}B` : amount >= 1000000 ? `Rp ${(amount / 1e6).toFixed(1)}M` : amount >= 1000 ? `Rp ${Math.round(amount / 1000)}K` : `Rp ${amount}`;
    return entries > 0 ? `${compact} · ${entries.toLocaleString('id-ID')} ${entries === 1 ? 'entry' : 'entries'}` : 'Rp 0 · no entries yet';
  };
  const blockReason = (category) => {
    if (!(Number(category.parent_id) > 0)) return 'Big groups cannot be used on entries; choose an exact category.';
    if (Number(category.is_active ?? 1) !== 1) return 'This category is not active, so it is not offered for new entries.';
    if (Number(category.is_billable ?? 1) !== 1) return 'This category is hidden from new entries in Accounting settings.';
    return '';
  };
  const referencesMarkup = (text) => String(text || '').split(/\r?\n/).map((line) => line.trim()).filter(Boolean).map((line) => {
    const [label, url = ''] = line.split('|', 2).map((part) => part.trim());
    let safe = '';
    try { const parsed = new URL(url); if (['http:', 'https:'].includes(parsed.protocol)) safe = parsed.href; } catch (_error) { safe = ''; }
    return safe
      ? `<a href="${escapeHtml(safe)}" target="_blank" rel="noopener noreferrer"><span>${escapeHtml(label || 'Reference')}</span><small>${escapeHtml(new URL(safe).host)}</small><b aria-hidden="true">↗</b></a>`
      : `<p><span>${escapeHtml(label || 'Reference')}</span>${url ? `<small>${escapeHtml(url)}</small>` : ''}</p>`;
  }).join('');
  const renderDetail = async (categoryId) => {
    const request = ++detailRequest;
    const year = new Intl.DateTimeFormat('en-CA', { year: 'numeric', timeZone: 'Asia/Jakarta' }).format(new Date());
    const [detail, settings, totals] = await Promise.all([
      api('category_guidance', { category_id: categoryId }),
      api('pnl_category_settings').catch(() => null),
      api('category_year_totals', { year }).catch(() => null)
    ]);
    const category = detail?.category;
    const guidance = detail?.guidance || {};
    if (!category || Number(category.id) !== Number(categoryId)) throw new Error('Category was not found.');
    if (request !== detailRequest) return;
    const setting = (settings?.category_settings || []).find((row) => Number(row.category_id) === Number(category.id));
    const pnlLine = setting && String(category.flow || 'expense') === 'expense'
      ? (!setting.include_in_net_profit || !pnlBucketLabels[setting.pnl_bucket] ? 'Not counted in profit' : pnlBucketLabels[setting.pnl_bucket]) : '';
    const total = totals ? ((totals.totals || []).find((row) => Number(row.category_id) === Number(category.id)) || { amount: 0, entry_count: 0 }) : null;
    const reason = blockReason(category);
    const code = String(guidance.account_code || '').trim();
    const text = (value) => escapeHtml(String(value ?? '').trim());
    const hero = root.querySelector('.fin-guide-detail');
    if (hero) {
      hero.outerHTML = `<section class="admin-category-guide-hero fin-guide-detail" aria-labelledby="fin-guide-name">
        <div class="fin-guide-title"><span class="fin-guide-code">${code ? text(code) : 'No account code'}</span><h2 id="fin-guide-name">${text(category.name || 'Category guide')}</h2></div>
        ${String(guidance.hover_summary || '').trim() ? `<p>${text(guidance.hover_summary)}</p>` : ''}
        <dl><dt>Use it for</dt><dd>${text(guidance.when_to_use) || '—'}</dd><dt>Not for</dt><dd>${text(guidance.when_not_to_use) || '—'}</dd>${pnlLine ? `<dt>In P&amp;L</dt><dd>${text(pnlLine)}</dd>` : ''}${yearLine(total) ? `<dt>This year</dt><dd class="fin-mono">${text(yearLine(total))}</dd>` : ''}</dl>
        <div class="fin-guide-actions">${reason ? `<button type="button" class="admin-primary-btn" disabled title="${text(reason)}">Use in a new entry</button>` : `<a class="admin-primary-btn" href="../profit-loss/?entry_category=${Number(category.id)}#accounting-entry">Use in a new entry</a>`}<a class="admin-ghost-btn" href="../profit-and-loss/expense-settings/">Change how it counts</a></div>
        ${reason ? `<p class="fin-guide-note">${text(reason)}</p>` : ''}
      </section>`;
    }
    const more = root.querySelector('[data-category-guide-more]');
    if (more) {
      const card = (title, body, wide = false) => `<article class="admin-category-guide-card${wide ? ' is-wide' : ''}"><h3>${title}</h3><p>${text(body)}</p></article>`;
      more.innerHTML = `<div class="admin-category-guide-grid">${card('What it is and what it means', guidance.definition, true)}${card('Real-world classification examples', guidance.examples, true)}${card('Documents to keep', guidance.documentation)}${card('Accounting treatment', guidance.accounting_treatment)}${card('Tax and legal review', guidance.tax_legal_notes)}${card('Controls and reviewer checks', guidance.controls)}<article class="admin-category-guide-card is-wide"><h3>References and governing documents</h3><div class="admin-category-guide-references">${referencesMarkup(guidance.references)}</div></article></div>
        <aside class="admin-category-guide-disclaimer"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 10v6M12 7h.01"/></svg><div><strong>Internal code, practical guidance</strong><p>The code identifies Jenang Gemi’s own chart of accounts. It is not assumed to have the same meaning in another company or government chart. Tax and employment notes are review prompts, not a substitute for advice on the specific transaction.</p></div></aside>
        <footer class="admin-category-guide-footer"><div><strong>See something outdated?</strong><p>${guidance.is_customized ? 'Your accountant edited this guidance.' : 'This is the researched default guidance.'} Edit every section in Accounting → Settings → Categories; changes update both this page and the hover explanation.</p></div><a class="admin-ghost-btn" href="../profit-loss/?settings=categories&amp;category_id=${Number(category.id)}">Open Accounting settings</a></footer>`;
    }
    detailId = Number(category.id);
    document.title = `${String(category.name || 'Category guide')} | Accounting category guide`;
    const url = new URL(window.location.href);
    url.searchParams.set('category_id', String(detailId));
    url.searchParams.delete('id');
    window.history.replaceState(null, '', url);
    refs.leaves?.querySelectorAll('.fin-guide-item').forEach((item) => {
      const on = item.getAttribute('href') === leafHref({ id: detailId });
      item.classList.toggle('is-current', on);
      if (on) item.setAttribute('aria-current', 'page'); else item.removeAttribute('aria-current');
    });
  };
  const firstLeafOf = (groupId) => leaves().find((category) => Number(category.parent_id) === groupId) || null;
  // Show a category's card in place; if the API cannot draw it, open its page instead.
  const showCategory = (categoryId, fallbackToPage) => {
    if (!categoryId || categoryId === detailId) return;
    renderDetail(categoryId).catch(() => { if (fallbackToPage) window.location.assign(leafHref({ id: categoryId })); });
  };
  const openFirstLeaf = (fallbackToPage = true) => {
    const leaf = firstLeafOf(state.groupId);
    if (leaf) showCategory(Number(leaf.id), fallbackToPage);
  };
  refs.flows?.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-category-guide-flow]') : null;
    if (!(button instanceof HTMLElement)) return;
    state.flow = button.dataset.categoryGuideFlow || '';
    state.groupId = 0;
    state.query = '';
    if (refs.search) refs.search.value = '';
    render();
    openFirstLeaf();
  });
  refs.groups?.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-category-guide-group]') : null;
    if (!(button instanceof HTMLElement)) return;
    state.groupId = Number(button.dataset.categoryGuideGroup || 0);
    state.query = '';
    if (refs.search) refs.search.value = '';
    render();
    openFirstLeaf();
  });
  refs.leaves?.addEventListener('click', (event) => {
    const link = event.target instanceof Element ? event.target.closest('a.fin-guide-item') : null;
    if (!(link instanceof HTMLAnchorElement) || event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) return;
    const id = Number(new URL(link.href).searchParams.get('category_id') || 0);
    if (!id) return;
    event.preventDefault();
    if (id !== detailId) showCategory(id, true);
  });
  refs.search?.addEventListener('input', () => { state.query = refs.search.value; render(); });

  (async () => {
    try {
      const url = new URL(endpoint, window.location.href);
      url.searchParams.set('action', 'categories');
      const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok || payload.ok === false) throw new Error(payload.error || `HTTP ${response.status}`);
      state.categories = Array.isArray(payload.data?.categories) ? payload.data.categories : [];
      render();
      // Opened without a category: show the first exact category of the default group (board).
      if (!currentId && !root.querySelector('.admin-category-guide-error')) openFirstLeaf(false);
    } catch (error) {
      const message = `<p class="fin-guide-loading is-error">${escapeHtml(error?.message || 'Categories could not be loaded.')}</p>`;
      refs.flows.innerHTML = message;
      refs.groups.innerHTML = '';
      refs.leaves.innerHTML = '';
    }
  })();
}
