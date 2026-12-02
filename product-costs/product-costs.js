const root = document.querySelector('[data-product-costs]');

if (root) {
  const api = root.dataset.apiEndpoint || '../api/product-costs/';
  const state = { justSaved: false, rows: [], groups: [], expandedGroups: new Set(), period: null, defaultPeriod: null, packingDefault: null, previousDefault: null, nextQuarter: null, search: '', loading: false, loaded: false, page: 0 };
  // Nine product sizes a page, like the board ("9 of 41 product sizes", 1 / 5).
  const pageSize = 9;
  const refs = {
    back: root.querySelector('[data-product-costs-back]'),
    month: root.querySelector('[data-cost-month]'),
    search: root.querySelector('[data-cost-search]'),
    refresh: root.querySelector('[data-cost-refresh]'),
    status: root.querySelector('[data-cost-status]'),
    rows: root.querySelector('[data-cost-rows]'),
    pager: root.querySelector('[data-cost-pager]'),
    pagePrev: root.querySelector('[data-cost-page-prev]'),
    pageNext: root.querySelector('[data-cost-page-next]'),
    pageText: root.querySelector('[data-cost-page-text]'),
    defaultForm: root.querySelector('[data-default-form]'),
    defaultTitle: root.querySelector('[data-default-title]'),
    defaultNote: root.querySelector('[data-default-note]'),
    defaultStatus: root.querySelector('[data-default-status]'),
    defaultError: root.querySelector('[data-default-error]'),
    packingAdvanced: document.querySelector('[data-packing-advanced]'),
    packingCustomField: document.querySelector('[data-packing-custom-field]'),
    packingDefaultValue: document.querySelector('[data-packing-default-value]'),
    packingDefaultNote: document.querySelector('[data-packing-default-note]'),
    packingDefaultMonth: document.querySelector('[data-packing-default-month]'),
    packingDefaultUnit: document.querySelector('[data-packing-default-unit]'),
    packingSkuCount: document.querySelector('[data-packing-sku-count]'),
    packingModal: document.querySelector('[data-packing-modal]'),
    packingForm: document.querySelector('[data-packing-form]'),
    packingTitle: document.querySelector('[data-packing-title]'),
    packingPeriod: document.querySelector('[data-packing-period]'),
    packingSkus: document.querySelector('[data-packing-skus]'),
    packingPriceField: document.querySelector('[data-packing-price-field]'),
    packingMonthRange: document.querySelector('[data-packing-month-range]'),
    packingMonthLabel: document.querySelector('[data-packing-month-label]'),
    packingError: document.querySelector('[data-packing-error]'),
    cogsModal: document.querySelector('[data-cogs-cost-modal]'),
    cogsForm: document.querySelector('[data-cogs-cost-form]'),
    cogsTitle: document.querySelector('[data-cogs-cost-title]'),
    cogsSkus: document.querySelector('[data-cogs-cost-skus]'),
    cogsSelectionCount: document.querySelector('[data-cogs-selection-count]'),
    cogsSelectAll: document.querySelector('[data-cogs-select-all]'),
    cogsError: document.querySelector('[data-cogs-cost-error]'),
    cogsDateRange: document.querySelector('[data-cogs-date-range]'),
    cogsQuarterLabel: document.querySelector('[data-cogs-quarter-label]')
  };
  const escapeHtml = (value) => String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
  const money = (value) => value === null || value === undefined || value === '' ? '—' : `Rp ${Math.round(Number(value) || 0).toLocaleString('id-ID')}`;
  const volume = (row) => {
    const unitName = row.unit_name || row.unitName || '';
    const unitCode = row.unit_code || row.unitCode || unitName;
    const amount = Number(row.volume || 0);
    const isMl = String(unitCode).toLowerCase().includes('ml');
    if (isMl && amount >= 1000 && amount % 100 === 0) return `${(amount / 1000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} L`;
    return `${amount.toLocaleString('id-ID', { maximumFractionDigits: 1 })}${isMl ? ' ml' : ` ${unitName}`}`.trim();
  };
  const groupKey = (row) => `${row.product_id}|${Number(row.volume || 0).toFixed(2)}`;
  const request = async (url, options = {}) => {
    const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', ...(options.body ? { 'Content-Type': 'application/json' } : {}) }, ...options });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || payload.ok === false) throw new Error(payload.error || `HTTP ${response.status}`);
    return payload;
  };
  const buildGroups = () => {
    const groups = new Map();
    state.rows.forEach((row) => {
      const key = groupKey(row);
      const group = groups.get(key) || { key, sourceSku: row.sku, brandName: row.brand_name, productName: row.product_name, volume: row.volume, unitName: row.unit_name, unitCode: row.unit_code, rows: [] };
      group.rows.push(row);
      groups.set(key, group);
    });
    state.groups = [...groups.values()].map((group) => {
      const requiredValues = new Set(group.rows.map((row) => Boolean(row.packing_required)));
      const packingValues = new Set(group.rows.map((row) => row.packing_per_item === null ? 'missing' : Number(row.packing_per_item).toFixed(2)));
      const cogsValues = new Set(group.rows.map((row) => Number(row.cogs || 0).toFixed(2)));
      const required = requiredValues.size === 1 ? Boolean(group.rows[0].packing_required) : true;
      const status = !required && requiredValues.size === 1 ? 'not_required' : (packingValues.size === 1 && !packingValues.has('missing') ? 'complete' : 'missing');
      const custom = group.rows.some((row) => Boolean(row.packing_custom));
      // COGS status (the board's pill): No COGS when a variant has none, Older than 90 days when
      // the latest recorded COGS change is more than 90 days old, otherwise Up to date.
      const today = new Date().toISOString().slice(0, 10);
      const lastChange = group.rows.flatMap((row) => (Array.isArray(row.cogs_history) ? row.cogs_history : []))
        .map((change) => String(change.effective_at && String(change.effective_at).slice(0, 10) <= today ? change.effective_at : change.recorded_at || '').slice(0, 10))
        .filter(Boolean).sort().pop() || '';
      const noCogs = group.rows.filter((row) => !(Number(row.cogs) > 0)).length;
      const ageDays = lastChange ? Math.floor((Date.parse(`${today}T00:00:00Z`) - Date.parse(`${lastChange}T00:00:00Z`)) / 864e5) : 0;
      const cogsStatus = noCogs ? 'none' : ageDays > 90 ? 'old' : 'ok';
      return { ...group, required, custom, status, cogsStatus, noCogs, lastChange, packing: packingValues.size === 1 && !packingValues.has('missing') ? Number(group.rows[0].packing_per_item) : null, cogs: cogsValues.size === 1 ? Number(group.rows[0].cogs) : null };
    });
  };
  const statusLabel = (group) => group.cogsStatus === 'none' ? 'No COGS' : group.cogsStatus === 'old' ? 'Older than 90 days' : 'Up to date';
  const statusTone = (group) => group.cogsStatus === 'none' ? 'is-bad' : group.cogsStatus === 'old' ? 'is-warn' : 'is-good';
  const statusTitle = (group) => group.cogsStatus === 'none'
    ? `${group.noCogs} of ${group.rows.length} variant${group.rows.length === 1 ? ' has' : 's have'} no COGS`
    : group.lastChange ? `COGS last changed ${group.lastChange}` : 'COGS set when the SKU was created';
  const variantsLabel = (group) => {
    const names = [...new Set(group.rows.map((row) => row.flavor_name || row.sku))];
    if (names.length === 1) return group.rows.length === 1 ? names[0] : `${group.rows.length} variants`;
    return `${names.length} flavours`;
  };
  const packingCell = (group) => {
    if (group.status === 'not_required') return '<span class="pp-muted">Not required</span>';
    const value = group.packing === null
      ? (group.rows.some((row) => row.packing_per_item !== null) ? '<span class="pp-tag">Mixed</span>' : '<span class="pp-warn-text">Missing</span>')
      : money(group.packing);
    return `${group.custom ? '<span class="pp-tag product-costs-custom-tag">Custom</span>' : ''}${value}`;
  };
  const skuCogsDetails = (group, detailsId) => `
    <tr class="product-costs-sku-details pp-detail-row" id="${detailsId}" data-cost-details-for="${escapeHtml(group.key)}">
      <td colspan="7">
        <div class="product-costs-sku-details-card pp-detail">
          <div class="product-costs-sku-details-head pp-detail-head">
            <strong>Current COGS per SKU</strong>
            <small>${group.rows.length} variant${group.rows.length === 1 ? '' : 's'} in this product volume</small>
          </div>
          <div class="product-costs-sku-list pp-detail-list" role="table" aria-label="Current COGS per SKU for ${escapeHtml(group.productName)} ${escapeHtml(volume(group))}">
            <div class="product-costs-sku-list-head" role="row">
              <span role="columnheader">Variant</span><span role="columnheader">SKU</span><span role="columnheader">Current COGS</span>
            </div>
            ${group.rows.map((row) => `
              <div class="product-costs-sku-list-row" role="row">
                <strong role="cell">${escapeHtml(row.flavor_name || 'Variant')}</strong>
                <code role="cell">${escapeHtml(row.sku)}</code>
                <b role="cell">${money(row.cogs)}</b>
              </div>`).join('')}
          </div>
        </div>
      </td>
    </tr>`;
  const renderPager = (shown, total) => {
    const pages = Math.max(1, Math.ceil(total / pageSize));
    if (refs.pager) refs.pager.hidden = total <= pageSize;
    if (refs.pageText) refs.pageText.textContent = `${state.page + 1} / ${pages}`;
    if (refs.pagePrev) refs.pagePrev.disabled = state.page <= 0;
    if (refs.pageNext) refs.pageNext.disabled = state.page >= pages - 1;
    if (state.loaded) refs.status.textContent = `${shown.toLocaleString('id-ID')} of ${total.toLocaleString('id-ID')} product size${total === 1 ? '' : 's'}`;
  };
  const render = () => {
    const query = state.search.trim().toLowerCase();
    const filtered = state.groups.filter((group) => !query || [group.brandName, group.productName, volume(group), ...group.rows.flatMap((row) => [row.sku, row.tag, row.flavor_name])].join(' ').toLowerCase().includes(query));
    const pages = Math.max(1, Math.ceil(filtered.length / pageSize));
    state.page = Math.min(Math.max(0, state.page), pages - 1);
    const visible = filtered.slice(state.page * pageSize, (state.page + 1) * pageSize);
    renderPager(visible.length, filtered.length);
    refs.rows.innerHTML = visible.length ? visible.map((group) => {
      const expanded = state.expandedGroups.has(group.key);
      const detailsId = `product-costs-skus-${state.groups.indexOf(group)}`;
      return `
      <tr class="product-costs-group-row pp-group-row is-${group.status}${expanded ? ' is-expanded' : ''}" data-toggle-cost-details="${escapeHtml(group.key)}" tabindex="0" aria-expanded="${expanded}" aria-controls="${detailsId}" aria-label="${expanded ? 'Hide' : 'Show'} COGS per SKU for ${escapeHtml(group.productName)} ${escapeHtml(volume(group))}">
        <td data-col="Status"><span class="ed-pill product-costs-status ${statusTone(group)} is-${group.cogsStatus}" title="${escapeHtml(statusTitle(group))}">${statusLabel(group)}</span></td>
        <td data-col="Product" class="pp-name" title="${escapeHtml(group.brandName)}"><strong>${escapeHtml(group.productName)}</strong></td>
        <td data-col="Volume" class="pp-nowrap">${escapeHtml(volume(group))}</td>
        <td data-col="Variants" class="pp-name pp-muted product-costs-variant-summary" title="${escapeHtml(group.rows.map((row) => row.flavor_name || row.sku).join(' · '))}">${escapeHtml(variantsLabel(group))}</td>
        <td data-col="Current COGS" class="is-num">${group.cogs === null ? (group.noCogs ? '<span class="pp-tag">Mixed</span>' : '<span class="pp-tag">Mixed</span>') : group.cogs > 0 ? money(group.cogs) : '<span class="pp-muted">—</span>'}</td>
        <td data-col="Packing / item" class="is-num"><button type="button" class="pp-cell-btn" data-edit-packing="${escapeHtml(group.key)}" aria-label="Packing for ${escapeHtml(group.productName)} ${escapeHtml(volume(group))}" title="Change packing">${packingCell(group)}</button></td>
        <td data-col="Actions"><div class="pp-row-actions product-costs-row-actions"><button type="button" class="ed-btn is-small" data-edit-cogs="${escapeHtml(group.key)}">Set COGS</button></div></td>
      </tr>${expanded ? skuCogsDetails(group, detailsId) : ''}`;
    }).join('') : `<tr><td colspan="7" class="pp-table-empty">${state.groups.length ? '<strong>No product groups match this search</strong><span>Try a product, flavour, volume or SKU.</span>' : '<strong>No products yet</strong><span>SKUs appear here once they are in the SKU database.</span>'}</td></tr>`;
  };
  const syncDefaultSave = () => {
    const submit = refs.defaultForm.querySelector('[type="submit"]');
    const savedValue = refs.defaultForm.dataset.savedValue || '';
    const current = parseRupiah(refs.defaultForm.elements.packing_per_item.value);
    // As on the board the button reads Save, and Saved right after a save until the value changes.
    const isSaved = state.justSaved && savedValue !== '' && current !== null && current === Number(savedValue);
    submit.textContent = isSaved ? 'Saved' : 'Save';
    submit.classList.toggle('is-saved', isSaved);
  };
  // The monthly packing field shows Rupiah like the board (2.500); saving sends the plain number.
  const rupiahInput = (value) => Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
  const parseRupiah = (value) => {
    const raw = String(value ?? '').trim().replace(/^rp\s*/i, '').replace(/\s+/g, '');
    if (!raw) return null;
    const normalized = raw.replace(/\./g, '').replace(',', '.');
    const amount = Number(normalized);
    return Number.isFinite(amount) && amount >= 0 ? amount : null;
  };
  const customCount = () => state.groups.filter((group) => group.custom && group.status !== 'not_required').length;
  const renderDefault = () => {
    const label = state.period?.label || 'this month';
    const saved = state.packingDefault;
    const previous = state.previousDefault;
    refs.defaultTitle.textContent = 'Packing cost per item';
    const monthName = String(label).split(' ')[0];
    refs.defaultNote.textContent = `Boxes, tape and bubble wrap for ${monthName}, added to every item’s cost`;
    const input = refs.defaultForm.elements.packing_per_item;
    if (document.activeElement !== input) input.value = saved ? rupiahInput(saved.packing_per_item) : (previous ? rupiahInput(previous.packing_per_item) : '');
    refs.defaultForm.dataset.savedValue = saved ? String(Number(saved.packing_per_item)) : '';
    syncDefaultSave();
    refs.defaultStatus.classList.toggle('is-missing', !saved);
    // The Save button reads "Saved" once this month is saved; only an unsaved month needs a note.
    refs.defaultStatus.textContent = saved
      ? ''
      : previous
        ? `Not saved for ${label} yet. Prefilled with ${previous.label} (${money(previous.packing_per_item)}); press Save to use it.`
        : `Not set for ${label} yet.`;
    refs.defaultError.hidden = true;
  };
  const applyPayload = (payload) => {
    state.rows = Array.isArray(payload.rows) ? payload.rows : [];
    state.period = payload.period || null;
    state.packingDefault = payload.packing_default || null;
    state.previousDefault = payload.previous_packing_default || null;
    buildGroups();
    render();
    renderDefault();
  };
  const load = async (useDefault = false) => {
    if (state.loading) return;
    state.loading = true;
    refs.refresh.disabled = true;
    refs.status.textContent = 'Loading live SKU costs…';
    try {
      let key = refs.month.value;
      const suffix = key && !useDefault ? `?year=${encodeURIComponent(key.slice(0, 4))}&month=${encodeURIComponent(Number(key.slice(5, 7)))}` : '';
      const payload = await request(`${api}${suffix}`);
      state.defaultPeriod = payload.default_period || null;
      state.nextQuarter = payload.next_quarter || null;
      state.loaded = true;
      applyPayload(payload);
      refs.month.value = state.period?.key || state.defaultPeriod?.key || '';
      if (refs.cogsQuarterLabel) refs.cogsQuarterLabel.textContent = state.nextQuarter?.effective_at ? `From ${longDate(state.nextQuarter.effective_at)}, the normal schedule` : `Starts ${state.nextQuarter?.label || 'next quarter'}`;
    } catch (error) {
      state.loaded = false;
      refs.status.textContent = 'Product costs could not be loaded';
      if (refs.pager) refs.pager.hidden = true;
      refs.rows.innerHTML = `<tr><td colspan="7" class="pp-table-empty is-error"><strong>Product costs could not be loaded</strong><span>${escapeHtml(error.message || 'Unable to load product costs.')} Press Refresh to try again.</span></td></tr>`;
    } finally {
      state.loading = false;
      refs.refresh.disabled = false;
    }
  };
  const groupByKey = (key) => state.groups.find((group) => group.key === key);
  const toggleCogsDetails = (key) => {
    if (!groupByKey(key)) return;
    if (state.expandedGroups.has(key)) state.expandedGroups.delete(key);
    else state.expandedGroups.add(key);
    render();
    refs.rows.querySelector(`[data-toggle-cost-details="${CSS.escape(key)}"]`)?.focus();
  };
  const skuTokens = (group) => group.rows.map((row) => `<span class="pp-chip" title="${escapeHtml(row.flavor_name || 'Variant')}"><code>${escapeHtml(row.sku)}</code></span>`).join('');
  const monthName = (key) => {
    const [year, month] = String(key || '').split('-').map(Number);
    return year && month ? new Date(Date.UTC(year, month - 1, 1)).toLocaleString('en-US', { month: 'long', timeZone: 'UTC' }) : '';
  };
  const monthLabel = (key) => {
    const [year] = String(key || '').split('-');
    return monthName(key) ? `${monthName(key)} ${year}` : '';
  };
  const longDate = (iso) => {
    const date = new Date(`${String(iso).slice(0, 10)}T00:00:00Z`);
    return Number.isNaN(date.getTime()) ? '' : date.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
  };
  const selectedCogsSkus = () => Array.from(refs.cogsSkus.querySelectorAll('[data-cogs-variant]:checked')).map((input) => input.value);
  const updateCogsSelection = () => {
    const selected = selectedCogsSkus().length;
    const total = refs.cogsSkus.querySelectorAll('[data-cogs-variant]').length;
    refs.cogsSelectionCount.textContent = `${selected} of ${total}`;
    refs.cogsSelectAll.disabled = selected === total;
    refs.cogsForm.querySelector('[type="submit"]').disabled = selected === 0;
    if (selected > 0) refs.cogsError.hidden = true;
  };
  const openPacking = (group) => {
    refs.packingForm.reset();
    refs.packingForm.elements.source_sku.value = group.sourceSku;
    refs.packingForm.elements.packing_required.checked = group.required;
    refs.packingForm.elements.custom_price.checked = group.custom;
    refs.packingForm.elements.packing_per_item.value = group.custom ? (group.packing ?? '') : '';
    const periodMonth = String(state.period?.label || 'this month').split(' ')[0];
    if (refs.packingDefaultMonth) refs.packingDefaultMonth.textContent = `Monthly packing cost for ${periodMonth}`;
    refs.packingDefaultValue.textContent = state.packingDefault ? money(state.packingDefault.packing_per_item) : 'not set';
    if (refs.packingDefaultUnit) refs.packingDefaultUnit.hidden = !state.packingDefault;
    refs.packingDefaultNote.textContent = !group.required
      ? 'Packing is turned off for this product.'
      : group.custom
        ? `This product uses a custom price of ${group.packing === null ? 'mixed amounts' : money(group.packing)} for ${state.period?.label || 'this month'}.`
        : `This product follows the monthly packing cost for ${state.period?.label || 'this month'}.`;
    // 4.0 shows the packing options directly; the details element stays open.
    refs.packingAdvanced.open = true;
    refs.packingForm.elements.start_month.value = state.period?.key || '';
    refs.packingForm.elements.end_month.value = state.period?.key || '';
    refs.packingTitle.textContent = `Packing · ${group.productName} ${volume(group)}`;
    if (refs.packingMonthLabel) refs.packingMonthLabel.textContent = String(state.period?.label || 'Selected month').split(' ')[0];
    refs.packingSkus.innerHTML = skuTokens(group);
    if (refs.packingSkuCount) refs.packingSkuCount.textContent = String(group.rows.length);
    refs.packingError.hidden = true;
    syncPackingRequired();
    syncPackingTiming();
    refs.packingModal.hidden = false;
  };
  const syncPackingRequired = () => {
    const required = refs.packingForm.elements.packing_required.checked;
    const custom = required && refs.packingForm.elements.custom_price.checked;
    // Like the board, the second switch stays in place and dims while packing is off.
    refs.packingCustomField.classList.toggle('is-off', !required);
    refs.packingForm.elements.custom_price.disabled = !required;
    refs.packingPriceField.hidden = !custom;
    refs.packingForm.elements.packing_per_item.required = custom;
  };
  const syncPackingTiming = () => {
    const mode = new FormData(refs.packingForm).get('change_mode') || 'monthly';
    refs.packingMonthRange.hidden = mode !== 'period';
    refs.packingForm.elements.start_month.required = mode === 'period';
    refs.packingForm.elements.end_month.required = mode === 'period';
    if (refs.packingPeriod) {
      const start = refs.packingForm.elements.start_month.value;
      const end = refs.packingForm.elements.end_month.value;
      const sameYear = start.slice(0, 4) === end.slice(0, 4);
      refs.packingPeriod.textContent = mode === 'period'
        ? (start && end ? (start === end ? `Only ${monthLabel(start)}` : `${sameYear ? monthName(start) : monthLabel(start)} to ${monthLabel(end)}, inclusive`) : 'Choose the first and last month')
        : mode === 'retroactive'
          ? `Every month from January 2025 to ${state.period?.label || 'the selected month'}`
          : `Only ${state.period?.label || 'the selected month'}`;
    }
  };
  const openCogs = (group) => {
    refs.cogsForm.reset();
    refs.cogsForm.elements.source_sku.value = group.sourceSku;
    refs.cogsForm.elements.new_price.value = group.cogs === null ? '' : rupiahInput(group.cogs);
    refs.cogsTitle.textContent = `Change COGS · ${group.productName} ${volume(group)}`;
    const current = document.querySelector('[data-cogs-current]');
    if (current) current.textContent = group.cogs === null ? 'Variants have different COGS now' : `Now ${money(group.cogs)}${group.lastChange ? ` since ${longDate(group.lastChange)}` : ''}`;
    refs.cogsSkus.innerHTML = group.rows.map((row) => `
      <div class="product-costs-variant-option pp-variant" title="Now ${escapeHtml(money(row.cogs))}">
        <input type="checkbox" value="${escapeHtml(row.sku)}" data-cogs-variant checked hidden>
        <b>${escapeHtml(`${group.productName} ${row.flavor_name || 'Variant'} ${volume(group)}`)}</b>
        <small>${escapeHtml(row.sku)}</small>
        <button type="button" class="pp-variant-remove" data-remove-cogs-variant data-variant-name="${escapeHtml(row.flavor_name || row.sku)}" aria-label="Leave out ${escapeHtml(row.flavor_name || row.sku)}" title="Leave out of this change">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7l10 10M17 7 7 17"/></svg>
        </button>
      </div>`).join('');
    refs.cogsError.hidden = true;
    updateCogsSelection();
    syncCogsTiming();
    refs.cogsModal.hidden = false;
  };
  const syncCogsTiming = () => {
    const mode = new FormData(refs.cogsForm).get('change_mode') || 'quarterly';
    refs.cogsDateRange.hidden = mode !== 'period';
    // As on the board, a specific period starts filled with this month (1st to last day).
    if (mode === 'period' && !refs.cogsForm.elements.start_date.value && !refs.cogsForm.elements.end_date.value) {
      const now = new Date();
      const pad = (value) => String(value).padStart(2, '0');
      const last = new Date(now.getFullYear(), now.getMonth() + 1, 0).getDate();
      refs.cogsForm.elements.start_date.value = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-01`;
      refs.cogsForm.elements.end_date.value = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(last)}`;
    }
    refs.cogsForm.elements.start_date.required = mode === 'period';
    refs.cogsForm.elements.end_date.required = mode === 'period';
  };
  const close = (modal) => { modal.hidden = true; };
  const removeIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7l10 10M17 7 7 17"/></svg>';
  const addIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg>';
  const setVariantIncluded = (option, included) => {
    const input = option.querySelector('[data-cogs-variant]');
    const button = option.querySelector('[data-remove-cogs-variant]');
    input.checked = included;
    option.classList.toggle('is-left-out', !included);
    if (button) {
      const name = button.dataset.variantName || '';
      button.innerHTML = included ? removeIcon : addIcon;
      button.setAttribute('aria-label', `${included ? 'Leave out' : 'Include'} ${name}`);
      button.title = included ? 'Leave out of this change' : 'Include in this change';
    }
  };
  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    if (!refs.cogsModal.hidden) close(refs.cogsModal);
    else if (!refs.packingModal.hidden) close(refs.packingModal);
  });
  refs.back?.addEventListener('click', () => {
    if (window.history.length > 1) window.history.back();
    else window.location.href = '../sku-db/';
  });
  root.addEventListener('click', (event) => {
    const packing = event.target.closest('[data-edit-packing]');
    if (packing) { const group = groupByKey(packing.dataset.editPacking); if (group) openPacking(group); return; }
    const cogs = event.target.closest('[data-edit-cogs]');
    if (cogs) { const group = groupByKey(cogs.dataset.editCogs); if (group) openCogs(group); return; }
    const row = event.target.closest('[data-toggle-cost-details]');
    if (row) toggleCogsDetails(row.dataset.toggleCostDetails);
  });
  root.addEventListener('keydown', (event) => {
    const row = event.target.closest('[data-toggle-cost-details]');
    if (!row || event.target !== row || !['Enter', ' '].includes(event.key)) return;
    event.preventDefault();
    toggleCogsDetails(row.dataset.toggleCostDetails);
  });
  refs.search.addEventListener('input', () => { state.search = refs.search.value; state.page = 0; render(); });
  refs.pagePrev?.addEventListener('click', () => { state.page -= 1; render(); });
  refs.pageNext?.addEventListener('click', () => { state.page += 1; render(); });
  refs.defaultForm.elements.packing_per_item.addEventListener('input', () => { state.justSaved = false; syncDefaultSave(); });
  refs.month.addEventListener('change', () => { state.justSaved = false; load(); });
  refs.refresh.addEventListener('click', () => load());
  refs.packingForm.elements.packing_required.addEventListener('change', syncPackingRequired);
  refs.packingForm.elements.custom_price.addEventListener('change', () => {
    syncPackingRequired();
    if (refs.packingForm.elements.custom_price.checked) refs.packingForm.elements.packing_per_item.focus();
  });
  refs.defaultForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    refs.defaultError.hidden = true;
    const submit = refs.defaultForm.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      const amount = parseRupiah(refs.defaultForm.elements.packing_per_item.value);
      if (amount === null) throw new Error('Enter the packing cost in rupiah, like 2.500.');
      const payload = await request(api, { method: 'POST', body: JSON.stringify({ action: 'save_packing_default', year: state.period.year, month: state.period.month, packing_per_item: amount }) });
      refs.defaultForm.elements.packing_per_item.blur();
      state.justSaved = true;
      applyPayload(payload);
    } catch (error) { refs.defaultError.textContent = error.message; refs.defaultError.hidden = false; }
    finally { submit.disabled = false; }
  });
  refs.packingForm.querySelectorAll('[name="change_mode"]').forEach((input) => input.addEventListener('change', syncPackingTiming));
  ['start_month', 'end_month'].forEach((name) => refs.packingForm.elements[name].addEventListener('change', syncPackingTiming));
  refs.cogsForm.querySelectorAll('[name="change_mode"]').forEach((input) => input.addEventListener('change', syncCogsTiming));
  refs.cogsSkus.addEventListener('click', (event) => {
    const remove = event.target.closest('[data-remove-cogs-variant]');
    if (!remove) return;
    const option = remove.closest('.product-costs-variant-option');
    const input = option?.querySelector('[data-cogs-variant]');
    if (!option || !input) return;
    setVariantIncluded(option, !input.checked);
    updateCogsSelection();
    remove.focus();
  });
  refs.cogsSelectAll.addEventListener('click', () => {
    refs.cogsSkus.querySelectorAll('.product-costs-variant-option').forEach((option) => setVariantIncluded(option, true));
    updateCogsSelection();
  });
  document.querySelectorAll('[data-close-packing]').forEach((node) => node.addEventListener('click', () => close(refs.packingModal)));
  document.querySelectorAll('[data-close-cost-cogs]').forEach((node) => node.addEventListener('click', () => close(refs.cogsModal)));
  refs.packingForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    refs.packingError.hidden = true;
    const data = new FormData(refs.packingForm);
    const mode = data.get('change_mode') || 'monthly';
    if (mode === 'retroactive' && !window.confirm(`Overwrite packing settings from January 2025 through ${state.period?.label || 'the selected month'}?`)) return;
    const submit = refs.packingForm.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      const payload = await request(api, { method: 'POST', body: JSON.stringify({ action: 'save_packing', source_sku: data.get('source_sku'), year: state.period.year, month: state.period.month, packing_required: data.get('packing_required') === 'on', custom_price: data.get('custom_price') === 'on', packing_per_item: data.get('packing_per_item'), change_mode: mode, start_month: data.get('start_month'), end_month: data.get('end_month') }) });
      applyPayload(payload);
      close(refs.packingModal);
      refs.status.textContent = mode === 'monthly' ? `Packing settings saved for ${state.period.label}.` : mode === 'period' ? 'Packing settings saved for the selected month range.' : `Packing settings applied retroactively through ${state.period.label}.`;
    } catch (error) { refs.packingError.textContent = error.message; refs.packingError.hidden = false; }
    finally { submit.disabled = false; }
  });
  refs.cogsForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    refs.cogsError.hidden = true;
    const data = new FormData(refs.cogsForm);
    const mode = data.get('change_mode');
    const selectedSkus = selectedCogsSkus();
    if (selectedSkus.length === 0) {
      refs.cogsError.textContent = 'Select at least one variant to update.';
      refs.cogsError.hidden = false;
      return;
    }
    if (mode === 'retroactive' && !window.confirm('Apply this COGS fully retroactively and supersede earlier schedules?')) return;
    const submit = refs.cogsForm.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      const newPrice = parseRupiah(data.get('new_price'));
      if (newPrice === null) throw new Error('Enter the new COGS in rupiah, like 10.400.');
      const payload = await request(api, { method: 'POST', body: JSON.stringify({ action: 'save_cogs', source_sku: data.get('source_sku'), selected_skus: selectedSkus, new_price: newPrice, change_mode: mode, start_date: data.get('start_date'), end_date: data.get('end_date'), year: state.period.year, month: state.period.month }) });
      applyPayload(payload);
      close(refs.cogsModal);
      refs.status.textContent = mode === 'quarterly' ? `COGS scheduled for ${payload.next_quarter?.label || 'next quarter'}.` : 'COGS timeline updated.';
    } catch (error) { refs.cogsError.textContent = error.message; refs.cogsError.hidden = false; }
    finally { submit.disabled = selectedCogsSkus().length === 0; }
  });
  load(true);
}
