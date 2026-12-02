document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-partner-profiles]');
  if (!root) return;

  const endpoint = root.dataset.partnersEndpoint || '../api/partners/';
  const partnerList = document.querySelector('[data-partner-list]');
  const partnerSearch = document.querySelector('[data-partner-search]');
  const partnerCount = document.querySelector('[data-partner-count]');
  const partnerModal = document.querySelector('[data-partner-modal]');
  const partnerForm = document.querySelector('[data-partner-form]');
  const partnerFormError = document.querySelector('[data-partner-form-error]');
  const salesEndpoint = root.dataset.salesEndpoint || '../api/partner-sales/';
  const PAGE_SIZE = 9;
  const partnerNameInput = document.querySelector('[data-partner-name-input]');
  const partnerSlugInput = document.querySelector('[data-partner-slug-input]');
  const partnerPasswordInput = document.querySelector('[data-partner-password-input]');
  const partnerPreviewName = document.querySelector('[data-partner-preview-name]');
  const partnerPreviewSlug = document.querySelector('[data-partner-preview-slug]');
  const partnerPreviewPassword = document.querySelector('[data-partner-preview-password]');
  const partnerCreateStage = document.querySelector('[data-partner-create-stage]');
  const partnerCreateReady = document.querySelector('[data-partner-create-ready]');

  const brandChoiceGrid = document.querySelector('[data-brand-choice-grid]');
  const productChoiceGrid = document.querySelector('[data-product-choice-grid]');
  const brandSearch = document.querySelector('[data-brand-search]');
  const productSearch = document.querySelector('[data-product-search]');
  const selectedSkuList = document.querySelector('[data-partner-selected-skus]');
  const brandSummary = document.querySelector('[data-partner-brand-summary]');
  const productSummary = document.querySelector('[data-partner-product-summary]');
  const skuSummary = document.querySelector('[data-partner-sku-summary]');
  const pricingList = document.querySelector('[data-partner-pricing-list]');
  const gatedActions = Array.from(document.querySelectorAll('[data-partner-gated-action]'));
  const lockedFields = Array.from(document.querySelectorAll('[data-partner-locked-field] input, [data-partner-locked-field] textarea, [data-partner-locked-field] select'));

  const state = {
    partners: [],
    skuCatalog: {
      brands: [],
      skus: []
    },
    selections: {
      brands: [],
      products: [],
      skus: []
    },
    pricing: {},
    search: {
      partners: '',
      brands: '',
      products: ''
    },
    activeStep: 'brands',
    totals: new Map(),
    page: 0,
    sort: '',
    dir: 1,
    activeProductId: '',
    slugManuallyEdited: false,
    classFilter: 'all'
  };

  const stepOrder = ['brands', 'products'];

  const syncContactRequirements = () => {
    if (!(partnerForm instanceof HTMLFormElement)) return;
    const required = partnerForm.elements.partner_class?.value === 'B';
    ['contact_email', 'contact_phone', 'contact_address'].forEach((name) => {
      const field = partnerForm.elements[name];
      if (field instanceof HTMLElement) field.toggleAttribute('required', required);
    });
  };

  const generatePortalPassword = () => {
    const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%';
    const bytes = new Uint32Array(14);
    window.crypto.getRandomValues(bytes);
    return Array.from(bytes, (value) => alphabet[value % alphabet.length]).join('');
  };

  const slugify = (value) => String(value || '')
    .trim()
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .slice(0, 160);

  const updateCreatePreview = () => {
    const name = partnerNameInput?.value.trim() || 'New partner';
    const slug = partnerSlugInput?.value.trim() || slugify(name);
    const passwordReady = Boolean(partnerPasswordInput?.value.trim());

    if (partnerPreviewName) partnerPreviewName.textContent = name;
    if (partnerPreviewSlug) partnerPreviewSlug.textContent = slug ? `/${slug}/` : '/';
    if (partnerPreviewPassword) partnerPreviewPassword.textContent = passwordReady ? 'Password ready' : 'Password pending';
  };

  const escapeHtml = (value) => String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');

  const formatCurrency = (value) => new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0
  }).format(Number(value || 0));

  const formatNumber = (value) => {
    const number = Number(value || 0);
    if (!Number.isFinite(number)) return '0';
    return number.toLocaleString('id-ID', {
      maximumFractionDigits: number % 1 === 0 ? 0 : 2
    });
  };

  const skuUnitCount = (sku = {}) => Math.max(1, Number(sku.unit_count || 1));

  const skuUnitFormula = (sku = {}) => {
    const astra = Number(sku.astra_value || 0);
    const volume = Number(sku.volume || 0);
    if (!astra || !volume) return `${formatNumber(skuUnitCount(sku))} billable unit`;
    return `${formatNumber(volume)} / ASTRA ${formatNumber(astra)} = ${formatNumber(skuUnitCount(sku))} units`;
  };

  const requestJson = async (options = {}) => {
    const response = await fetch(endpoint, {
      method: options.method || 'GET',
      headers: {
        Accept: 'application/json',
        ...(options.body ? { 'Content-Type': 'application/json' } : {})
      },
      credentials: 'same-origin',
      body: options.body ? JSON.stringify(options.body) : undefined
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(payload.error || `HTTP ${response.status}`);
    return payload;
  };

  const setError = (message) => {
    if (!partnerFormError) return;
    partnerFormError.hidden = !message;
    partnerFormError.textContent = message || '';
  };

  const catalogBrands = () => state.skuCatalog.brands || [];
  const catalogSkus = () => state.skuCatalog.skus || [];

  const selectedBrandRecords = () => catalogBrands().filter((brand) => state.selections.brands.includes(brand.id));
  const filteredProducts = () => selectedBrandRecords()
    .flatMap((brand) => (brand.products || []).map((product) => ({ ...product, brand_id: brand.id, brand_name: brand.name })));

  const partnerBrands = (partner = {}) => Array.isArray(partner.companies) ? partner.companies : [];

  const partnerProductEntries = (partner = {}) => Object.entries(partner.product_access || {})
    .flatMap(([brand, products]) => Object.entries(products || {}).map(([product, config]) => ({
      brand,
      product,
      sizes: Array.isArray(config?.sizes) ? config.sizes : []
    })));

  const partnerSkuRecords = (partner = {}) => Array.isArray(partner.selected_sku_records) ? partner.selected_sku_records : [];

  const partnerMatchesDirectorySearch = (partner = {}) => {
    const term = state.search.partners.trim().toLowerCase();
    if (!term) return true;
    const products = partnerProductEntries(partner);
    const skus = partnerSkuRecords(partner);
    const haystack = [
      partner.name,
      partner.code,
      partner.store_path,
      ...partnerBrands(partner),
      ...products.flatMap((entry) => [entry.brand, entry.product, ...entry.sizes]),
      ...skus.flatMap((sku) => [sku.sku, sku.label, sku.product_name])
    ].join(' ').toLowerCase();
    return haystack.includes(term);
  };

  const visibleBrandSkus = () => {
    const allowedBrands = new Set(state.selections.brands);
    return catalogSkus().filter((sku) => allowedBrands.has(sku.brand_id));
  };

  const productSkus = (product) => visibleBrandSkus()
    .filter((sku) => sku.brand_id === product.brand_id && sku.product_key === product.id);

  const selectedSkuSet = () => new Set(state.selections.skus);

  const selectedProductRecords = () => {
    const selected = selectedSkuSet();
    return filteredProducts().filter((product) => productSkus(product).some((sku) => selected.has(sku.sku)));
  };

  const selectedSkuRecords = () => catalogSkus().filter((sku) => state.selections.skus.includes(sku.sku));

  const activeProduct = () => filteredProducts().find((product) => product.id === state.activeProductId) || null;

  const matchesSearch = (value, searchTerm) => String(value || '').toLowerCase().includes(searchTerm.trim().toLowerCase());

  const hydrateSelections = () => {
    const validBrandIds = new Set(catalogBrands().map((brand) => brand.id));
    state.selections.brands = state.selections.brands.filter((brandId) => validBrandIds.has(brandId));

    const validSkus = new Set(visibleBrandSkus().map((sku) => sku.sku));
    state.selections.skus = state.selections.skus.filter((skuCode) => validSkus.has(skuCode));
    syncSelectedProductsFromSkus();
  };

  const syncSelectedProductsFromSkus = () => {
    const selected = selectedSkuSet();
    state.selections.products = filteredProducts()
      .filter((product) => productSkus(product).some((sku) => selected.has(sku.sku)))
      .map((product) => product.id);
    if (state.activeProductId && !filteredProducts().some((product) => product.id === state.activeProductId)) {
      state.activeProductId = '';
    }
  };

  const updateGatedControls = () => {
    const unlocked = state.selections.skus.length > 0;
    [...gatedActions, ...lockedFields].forEach((control) => {
      if ('disabled' in control) control.disabled = !unlocked;
    });
  };

  const renderStepState = () => {
    stepOrder.forEach((step, index) => {
      const indicator = document.querySelector(`[data-partner-step-indicator="${step}"]`);
      const panel = document.querySelector(`[data-partner-step-panel="${step}"]`);
      if (panel instanceof HTMLElement) {
        panel.hidden = step !== state.activeStep;
      }
      if (indicator instanceof HTMLElement) {
        indicator.classList.toggle('is-active', step === state.activeStep);
        indicator.classList.toggle('is-complete', index < stepOrder.indexOf(state.activeStep));
      }
    });
    if (partnerCreateStage) {
      partnerCreateStage.textContent = state.activeStep === 'products' ? 'Access' : 'Brand';
    }
  };

  const renderBrands = () => {
    if (!brandChoiceGrid) return;
    const brands = catalogBrands().filter((brand) => {
      if (!state.search.brands) return true;
      return [brand.name, brand.code].some((value) => matchesSearch(value, state.search.brands));
    });
    if (!brands.length) {
      brandChoiceGrid.innerHTML = `<div class="partner-access-empty">${state.search.brands ? 'No matches.' : 'No brands.'}</div>`;
      return;
    }

    brandChoiceGrid.innerHTML = brands.map((brand) => `
      <label class="partner-access-choice">
        <input type="checkbox" data-partner-brand value="${escapeHtml(brand.id || '')}" ${state.selections.brands.includes(brand.id) ? 'checked' : ''}>
        <span class="partner-access-choice-body">
          <span class="partner-access-choice-title">${escapeHtml(brand.name || '')}</span>
          <span class="partner-access-choice-meta">${escapeHtml(brand.code || '--')} · ${(brand.products || []).length} products</span>
        </span>
      </label>
    `).join('');
  };

  const renderProducts = () => {
    if (!productChoiceGrid) return;
    const products = filteredProducts().filter((product) => {
      if (!state.search.products) return true;
      return [product.display_name || product.name, product.name, product.brand_name, product.code].some((value) => matchesSearch(value, state.search.products));
    });
    if (!state.selections.brands.length) {
      productChoiceGrid.innerHTML = '<div class="partner-access-empty">Select a brand.</div>';
      return;
    }
    if (!products.length) {
      productChoiceGrid.innerHTML = `<div class="partner-access-empty">${state.search.products ? 'No matches.' : 'No products.'}</div>`;
      return;
    }

    const selected = selectedSkuSet();
    const currentProduct = activeProduct();
    productChoiceGrid.innerHTML = `
      <div class="partner-two-pane-picker ${currentProduct ? 'has-active-product' : ''}">
        <div class="partner-product-pane">
          ${products.map((product) => {
      const skus = productSkus(product);
      const selectedCount = skus.filter((sku) => selected.has(sku.sku)).length;
      const isChecked = skus.length > 0 && selectedCount === skus.length;
      const isPartial = selectedCount > 0 && selectedCount < skus.length;
      return `
        <article class="partner-product-row ${selectedCount > 0 ? 'has-selection' : ''} ${product.id === state.activeProductId ? 'is-active' : ''}">
          <button type="button" class="partner-product-select" data-partner-product-select="${escapeHtml(product.id || '')}">
            <span>
              <strong>${escapeHtml(product.display_name || product.name || '')}</strong>
              <small>${escapeHtml(product.brand_name || '')} · ${selectedCount}/${skus.length} SKUs</small>
            </span>
          </button>
          <label class="partner-product-mini-toggle" title="Select all SKUs for this product">
            <input type="checkbox" data-partner-product-toggle value="${escapeHtml(product.id || '')}" ${isChecked ? 'checked' : ''} ${isPartial ? 'data-indeterminate="true"' : ''}>
          </label>
        </article>
      `;
    }).join('')}
        </div>
        <div class="partner-sku-pane">
          ${currentProduct ? renderSkuPane(currentProduct, selected) : '<div class="partner-access-empty">Select a product.</div>'}
        </div>
      </div>
    `;

    productChoiceGrid.querySelectorAll('[data-indeterminate="true"]').forEach((input) => {
      if (input instanceof HTMLInputElement) input.indeterminate = true;
    });
  };

  const renderSkuPane = (product, selected) => {
    const skus = productSkus(product);
    const selectedCount = skus.filter((sku) => selected.has(sku.sku)).length;
    const allSelected = skus.length > 0 && selectedCount === skus.length;
    return `
      <div class="partner-sku-pane-head">
        <div>
          <strong>${escapeHtml(product.display_name || product.name || '')}</strong>
          <span>${escapeHtml(product.brand_name || '')} · ${selectedCount}/${skus.length} SKUs selected</span>
        </div>
        <button type="button" class="admin-ghost-btn partner-sku-pane-toggle" data-partner-product-action="${allSelected ? 'clear' : 'select'}" data-product-id="${escapeHtml(product.id || '')}">${allSelected ? 'Clear' : 'Select All'}</button>
      </div>
      <div class="partner-sku-choice-list">
        ${skus.map((sku) => `
          <label class="partner-sku-choice">
            <input type="checkbox" data-partner-sku value="${escapeHtml(sku.sku || '')}" ${selected.has(sku.sku) ? 'checked' : ''}>
            <span>
              <strong>${escapeHtml(sku.sku || '')}</strong>
              <small>${escapeHtml(sku.label || sku.product_name || '')}</small>
            </span>
          </label>
        `).join('')}
      </div>
    `;
  };

  const renderSummary = () => {
    const brands = selectedBrandRecords();
    const products = selectedProductRecords();
    const skuRecords = selectedSkuRecords();

    if (brandSummary) {
      brandSummary.textContent = String(brands.length);
    }
    if (productSummary) {
      productSummary.textContent = String(products.length);
    }
    if (skuSummary) {
      skuSummary.textContent = String(skuRecords.length);
    }
    if (partnerCreateReady) {
      partnerCreateReady.textContent = `${skuRecords.length} SKU${skuRecords.length === 1 ? '' : 's'}`;
    }

    if (!selectedSkuList) return;
    if (!skuRecords.length) {
      selectedSkuList.innerHTML = '<div class="partner-access-empty">No SKU links.</div>';
      return;
    }

    selectedSkuList.innerHTML = skuRecords.map((sku) => `
      <div class="partner-access-tag">
        <strong>${escapeHtml(sku.sku || '')}</strong>
        <span>${escapeHtml(sku.product_name || sku.label || '')}</span>
      </div>
    `).join('');
  };

  const syncPricing = () => {
    const nextPricing = {};
    selectedSkuSet().forEach((skuCode) => {
      nextPricing[skuCode] = Number(state.pricing[skuCode] || 0);
    });
    state.pricing = nextPricing;
  };

  const renderPricing = () => {
    if (!pricingList) return;
    const skuRecords = selectedSkuRecords();
    if (!skuRecords.length) {
      pricingList.innerHTML = '<div class="partner-access-empty">No prices.</div>';
      return;
    }

    pricingList.innerHTML = skuRecords.map((sku) => {
      const skuPrice = Number(state.pricing[sku.sku] || 0);
      return `
      <label class="partner-pricing-row">
        <span>
          <strong>${escapeHtml(sku.label || sku.product_name || sku.sku || '')}</strong>
          <small>${escapeHtml(sku.sku || '')} · ${escapeHtml(skuUnitFormula(sku))}</small>
        </span>
        <span class="partner-pricing-control">
          <input type="number" min="0" step="100" inputmode="decimal" value="${escapeHtml(skuPrice)}" data-partner-sku-price="${escapeHtml(sku.sku || '')}" aria-label="Partner SKU price for ${escapeHtml(sku.label || sku.sku || '')}">
          <small class="partner-pricing-derived">SKU price ${escapeHtml(formatCurrency(skuPrice))}</small>
        </span>
      </label>
    `;
    }).join('');
  };

  const syncPriceInput = (input) => {
    const skuCode = input.getAttribute('data-partner-sku-price');
    if (!skuCode) return false;
    const skuPrice = Math.max(0, Number(input.value || 0));
    state.pricing[skuCode] = skuPrice;
    const derived = input.closest('.partner-pricing-control')?.querySelector('.partner-pricing-derived');
    if (derived instanceof HTMLElement) {
      derived.textContent = `SKU price ${formatCurrency(skuPrice)}`;
    }
    return true;
  };

  const renderSelectionUi = () => {
    hydrateSelections();
    syncPricing();
    renderStepState();
    renderBrands();
    renderProducts();
    renderSummary();
    renderPricing();
    updateGatedControls();
  };

  const syncSelection = (type, values) => {
    state.selections[type] = [...new Set(values)];
    if (type === 'brands') {
      hydrateSelections();
    }
    renderSelectionUi();
  };

  const selectedSkuPayload = () => [...new Set(state.selections.skus)];

  const openStep = (step) => {
    state.activeStep = step;
    renderStepState();
    updateGatedControls();
  };

  const renderDirectoryTotals = (partners) => {
    if (partnerCount) partnerCount.textContent = String(partners.length);
  };

  // Balance and last order come from the program summary (same settlement rules as Partner Sales).
  const compactMoney = (value) => {
    const abs = Math.abs(Number(value || 0));
    const unit = (divisor, suffix) => { const x = abs / divisor; return `Rp ${x >= 100 ? Math.round(x) : x.toFixed(1)}${suffix}`; };
    if (abs >= 1e9) return unit(1e9, 'B');
    if (abs >= 1e6) return unit(1e6, 'M');
    if (abs >= 1e3) return `Rp ${Math.round(abs / 1e3)}K`;
    return `Rp ${Math.round(abs)}`;
  };
  const dayMonth = (iso) => {
    const date = iso ? new Date(iso) : null;
    return date && !Number.isNaN(date.getTime()) ? new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', timeZone: 'Asia/Jakarta' }).format(date).replace('Sept', 'Sep') : '–';
  };
  const directoryRow = (partner) => {
    const totals = state.totals.get(String(partner.code || '').toUpperCase()) || {};
    return {
      partner,
      name: String(partner.name || ''),
      code: String(partner.code || ''),
      cls: String(partner.partner_class || 'B') === 'A' ? 'A' : 'B',
      billing: partner.billing_period_type === 'calendar_week' ? 'Weekly' : 'Monthly',
      skus: partnerSkuRecords(partner).length,
      owed: Number(totals.outstanding_amount || 0),
      last: String(totals.last_order_at || '')
    };
  };
  const TEXT_SORT = ['name', 'code', 'cls', 'billing'];
  const sortKey = (row, key) => (['skus', 'owed'].includes(key) ? row[key] : key === 'last' ? row.last : String(row[key] || '').toLowerCase());

  const renderPartners = (partners = state.partners) => {
    if (!partnerList) return;
    const classCounts = { all: partners.length, B: partners.filter((partner) => String(partner.partner_class || 'B') !== 'A').length };
    classCounts.A = partners.length - classCounts.B;
    document.querySelectorAll('[data-partner-class-count]').forEach((node) => { node.textContent = String(classCounts[node.dataset.partnerClassCount] ?? 0); });
    const visiblePartners = partners.filter(partnerMatchesDirectorySearch).filter((partner) => state.classFilter === 'all' || (state.classFilter === 'A') === (String(partner.partner_class || 'B') === 'A'));
    renderDirectoryTotals(visiblePartners);
    const rows = visiblePartners.map(directoryRow);
    if (state.sort) {
      // First click: numbers and dates largest first, text A to Z; a second click flips it.
      rows.sort((a, b) => {
        const x = sortKey(a, state.sort);
        const y = sortKey(b, state.sort);
        return (TEXT_SORT.includes(state.sort) ? String(x).localeCompare(String(y)) : (y > x ? 1 : y < x ? -1 : 0)) * state.dir;
      });
    }
    const pages = Math.max(1, Math.ceil(rows.length / PAGE_SIZE));
    state.page = Math.min(state.page, pages - 1);
    const shown = rows.slice(state.page * PAGE_SIZE, state.page * PAGE_SIZE + PAGE_SIZE);
    const foot = document.querySelector('[data-partner-foot]');
    if (foot) foot.textContent = `${shown.length} of ${partners.length} partners`;
    const pager = document.querySelector('[data-partner-pager]');
    if (pager) {
      pager.hidden = pages < 2;
      pager.querySelector('[data-partner-page-text]').textContent = `${state.page + 1} / ${pages}`;
      pager.querySelector('[data-partner-page="-1"]').disabled = state.page === 0;
      pager.querySelector('[data-partner-page="1"]').disabled = state.page >= pages - 1;
    }
    document.querySelectorAll('[data-partner-head] th').forEach((th) => {
      const key = th.querySelector('[data-sort]')?.dataset.sort;
      th.setAttribute('aria-sort', key && key === state.sort ? ((state.dir > 0) === TEXT_SORT.includes(key) ? 'ascending' : 'descending') : 'none');
    });

    if (!rows.length) {
      const term = state.search.partners.trim();
      partnerList.innerHTML = `<tr class="g-empty-row"><td colspan="8"><div class="g-table-empty"><strong>${partners.length ? (term ? `Nothing matches “${escapeHtml(term)}”` : 'No partners in this class') : 'No partners yet'}</strong><span>${partners.length ? 'Try another name, code, brand or SKU.' : 'Add the first partner to open their portal.'}</span></div></td></tr>`;
      return;
    }

    partnerList.innerHTML = shown.map((row, index) => {
      const { partner } = row;
      const city = String(partner.contact_address || '').split(',').map((part) => part.trim()).filter(Boolean).pop() || '';
      const contact = [partner.contact_email || partner.contact_phone || '', city].filter(Boolean).join(' · ');
      return `
        <tr class="partner-directory-row" data-partner-sales-url="../partner-sales/?code=${encodeURIComponent(row.code)}" tabindex="0" role="link" aria-label="View sales breakdown for ${escapeHtml(row.name || 'partner')}" style="animation-delay:${index * 20}ms">
          <td class="g-cell-title"><strong class="partner-directory-name">${escapeHtml(row.name || 'Partner')}</strong><span class="g-cell-sub">${escapeHtml(contact || 'No contact yet')}</span></td>
          <td class="g-cell-mono">${escapeHtml(row.code)}</td>
          <td><span class="ed-pill ${row.cls === 'B' ? 'is-info' : ''}">Class ${row.cls === 'B' ? 'B · stocks' : 'A · dropship'}</span></td>
          <td>${row.billing}</td>
          <td class="is-num" data-label="SKUs">${row.skus.toLocaleString('id-ID')}</td>
          <td class="is-num ${row.owed > 0.005 ? 'is-warn-text' : ''}">${state.totalsError ? '–' : row.owed > 0.005 ? `owes ${escapeHtml(compactMoney(row.owed))}` : 'Rp 0'}</td>
          <td class="g-cell-mono" data-label="Last order">${escapeHtml(dayMonth(row.last))}</td>
          <td class="partner-directory-row-actions"><a class="g-row-btn" href="../partner-profile/?code=${encodeURIComponent(row.code)}">Open</a></td>
        </tr>
      `;
    }).join('');
  };

  document.querySelector('[data-partner-head]')?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-sort]');
    if (!button) return;
    state.dir = state.sort === button.dataset.sort ? -state.dir : 1;
    state.sort = button.dataset.sort;
    state.page = 0;
    renderPartners();
  });
  document.querySelector('[data-partner-pager]')?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-partner-page]');
    if (!button || button.disabled) return;
    state.page += Number(button.dataset.partnerPage);
    renderPartners();
  });

  document.querySelectorAll('[data-partner-class-filter]').forEach((button) => button.addEventListener('click', () => {
    state.classFilter = button.dataset.partnerClassFilter;
    state.page = 0;
    document.querySelectorAll('[data-partner-class-filter]').forEach((item) => {
      item.classList.toggle('is-active', item === button);
      item.setAttribute('aria-pressed', String(item === button));
    });
    renderPartners();
  }));

  partnerSearch?.addEventListener('input', () => {
    state.search.partners = partnerSearch.value || '';
    state.page = 0;
    renderPartners();
  });

  const openPartnerSalesFromRow = (event) => {
    const row = event.target.closest('[data-partner-sales-url]');
    if (!row || event.target.closest('a, button, input, select, textarea, label')) return;
    const url = row.getAttribute('data-partner-sales-url');
    if (url) window.location.href = url;
  };

  partnerList?.addEventListener('click', openPartnerSalesFromRow);
  partnerList?.addEventListener('keydown', (event) => {
    if (!['Enter', ' '].includes(event.key)) return;
    const row = event.target.closest('[data-partner-sales-url]');
    if (!row || event.target !== row) return;
    event.preventDefault();
    openPartnerSalesFromRow(event);
  });

  const loadTotals = async () => {
    try {
      const year = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta', year: 'numeric' }).format(new Date());
      const response = await fetch(`${salesEndpoint}?action=program_summary&year=${encodeURIComponent(year)}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok || payload.ok === false) throw new Error(payload.error || `HTTP ${response.status}`);
      state.totals = new Map((payload.partners || []).map((row) => [String(row.code || '').toUpperCase(), row]));
      state.totalsError = '';
    } catch (error) {
      state.totalsError = error.message || 'Could not load balances';
    }
  };
  const loadPartners = async () => {
    const [payload] = await Promise.all([requestJson(), loadTotals()]);
    state.partners = payload.database?.partners || [];
    state.skuCatalog = payload.sku_catalog || state.skuCatalog;
    renderPartners();
    renderSelectionUi();
  };

  const closePartnerModal = () => {
    if (!partnerModal) return;
    partnerModal.hidden = true;
    partnerForm?.reset();
    state.selections = { brands: [], products: [], skus: [] };
    state.pricing = {};
    state.activeProductId = '';
    state.activeStep = 'brands';
    state.slugManuallyEdited = false;
    setError('');
    renderSelectionUi();
    updateCreatePreview();
  };

  const openPartnerModal = () => {
    if (!partnerModal) return;
    partnerModal.hidden = false;
    state.selections = { brands: [], products: [], skus: [] };
    state.pricing = {};
    state.activeStep = 'brands';
    state.activeProductId = '';
    state.slugManuallyEdited = false;
    if (partnerForm instanceof HTMLFormElement) {
      partnerForm.reset();
      partnerForm.elements.portal_password.value = generatePortalPassword();
    }
    renderSelectionUi();
    updateCreatePreview();
    partnerNameInput?.focus();
  };

  partnerNameInput?.addEventListener('input', () => {
    if (!state.slugManuallyEdited && partnerSlugInput instanceof HTMLInputElement) {
      partnerSlugInput.value = slugify(partnerNameInput.value);
    }
    updateCreatePreview();
  });

  partnerSlugInput?.addEventListener('input', () => {
    state.slugManuallyEdited = true;
    partnerSlugInput.value = slugify(partnerSlugInput.value);
    updateCreatePreview();
  });

  partnerPasswordInput?.addEventListener('input', updateCreatePreview);

  document.querySelectorAll('[data-open-partner-modal]').forEach((button) => {
    button.addEventListener('click', openPartnerModal);
  });

  document.querySelectorAll('[data-close-partner-modal]').forEach((button) => {
    button.addEventListener('click', closePartnerModal);
  });

  document.querySelectorAll('[data-partner-next-step]').forEach((button) => {
    button.addEventListener('click', () => {
      const targetStep = button.getAttribute('data-partner-next-step') || '';
      if (targetStep === 'products' && !state.selections.brands.length) {
        setError('Select at least one brand before continuing.');
        return;
      }
      setError('');
      openStep(targetStep);
    });
  });

  document.querySelectorAll('[data-partner-prev-step]').forEach((button) => {
    button.addEventListener('click', () => {
      setError('');
      openStep(button.getAttribute('data-partner-prev-step') || 'brands');
    });
  });

  [brandSearch, productSearch].forEach((input) => {
    input?.addEventListener('input', () => {
      state.search.brands = brandSearch?.value || '';
      state.search.products = productSearch?.value || '';
      renderSelectionUi();
    });
  });

  partnerModal?.addEventListener('change', (event) => {
    const target = event.target;
    if (!(target instanceof HTMLInputElement)) return;

    if (target.matches('[data-partner-brand]')) {
      syncSelection('brands', Array.from(document.querySelectorAll('[data-partner-brand]:checked')).map((input) => input.value));
      return;
    }

    if (target.matches('[data-partner-product-toggle]')) {
      const product = filteredProducts().find((item) => item.id === target.value);
      if (!product) return;
      state.activeProductId = product.id;
      const nextSkus = new Set(state.selections.skus);
      productSkus(product).forEach((sku) => {
        if (target.checked) nextSkus.add(sku.sku);
        else nextSkus.delete(sku.sku);
      });
      state.selections.skus = [...nextSkus];
      syncSelectedProductsFromSkus();
      renderSelectionUi();
      return;
    }

    if (target.matches('[data-partner-sku]')) {
      const nextSkus = new Set(state.selections.skus);
      if (target.checked) nextSkus.add(target.value);
      else nextSkus.delete(target.value);
      state.selections.skus = [...nextSkus];
      syncSelectedProductsFromSkus();
      renderSelectionUi();
      return;
    }

    if (syncPriceInput(target)) {
      return;
    }
  });

  partnerModal?.addEventListener('input', (event) => {
    const target = event.target;
    if (target instanceof HTMLInputElement) {
      syncPriceInput(target);
    }
  });

  partnerModal?.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const productButton = target?.closest('[data-partner-product-select]');
    if (productButton instanceof HTMLButtonElement) {
      state.activeProductId = productButton.dataset.partnerProductSelect || '';
      renderSelectionUi();
      return;
    }

    const actionButton = target?.closest('[data-partner-product-action]');
    if (!(actionButton instanceof HTMLButtonElement)) return;
    const product = filteredProducts().find((item) => item.id === actionButton.dataset.productId);
    if (!product) return;
    const nextSkus = new Set(state.selections.skus);
    const shouldSelect = actionButton.dataset.partnerProductAction === 'select';
    productSkus(product).forEach((sku) => {
      if (shouldSelect) nextSkus.add(sku.sku);
      else nextSkus.delete(sku.sku);
    });
    state.activeProductId = product.id;
    state.selections.skus = [...nextSkus];
    syncSelectedProductsFromSkus();
    renderSelectionUi();
  });

  partnerForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    setError('');

    if (!state.selections.brands.length) {
      setError('Select at least one brand.');
      openStep('brands');
      return;
    }
    if (!state.selections.products.length) {
      setError('Select at least one SKU.');
      openStep('products');
      return;
    }
    if (!state.selections.skus.length) {
      setError('Select at least one SKU.');
      openStep('products');
      return;
    }
    try {
      const formData = new window.FormData(partnerForm);
      await requestJson({
        method: 'POST',
        body: {
          action: 'create',
          partner_class: formData.get('partner_class'),
          name: formData.get('name'),
          partner_slug: formData.get('partner_slug'),
          portal_password: formData.get('portal_password'),
          selected_skus: selectedSkuPayload(),
          pricing: state.pricing,
          contact_email: formData.get('contact_email'),
          contact_phone: formData.get('contact_phone'),
          contact_address: formData.get('contact_address'),
          notes: formData.get('notes')
        }
      });
      closePartnerModal();
      await loadPartners();
    } catch (error) {
      setError(error instanceof Error ? error.message : 'Unable to create partner.');
    }
  });

  document.querySelector('[data-generate-portal-password]')?.addEventListener('click', () => {
    if (!(partnerForm instanceof HTMLFormElement)) return;
    partnerForm.elements.portal_password.value = generatePortalPassword();
    updateCreatePreview();
  });

  partnerForm?.elements.partner_class?.addEventListener('change', syncContactRequirements);
  syncContactRequirements();

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && partnerModal && !partnerModal.hidden) closePartnerModal();
  });

  // "Copy as new" on a partner profile: open Add partner with that partner's class, SKUs and prices.
  const prefillFromPartner = (code) => {
    const source = state.partners.find((partner) => String(partner.code || '').toUpperCase() === String(code || '').toUpperCase());
    if (!source || !(partnerForm instanceof HTMLFormElement)) return;
    partnerForm.elements.partner_class.value = String(source.partner_class || 'B') === 'A' ? 'A' : 'B';
    state.selections.skus = [...new Set(source.selected_skus || [])];
    state.selections.brands = catalogBrands().filter((brand) => catalogSkus().some((sku) => sku.brand_id === brand.id && state.selections.skus.includes(sku.sku))).map((brand) => brand.id);
    state.pricing = { ...(source.pricing || {}) };
    syncSelectedProductsFromSkus();
    syncContactRequirements();
    renderSelectionUi();
    updateCreatePreview();
  };

  loadPartners().then(() => {
    if (window.location.hash === '#add') {
      openPartnerModal();
      const copy = new URLSearchParams(window.location.search).get('copy');
      if (copy) prefillFromPartner(copy);
    }
  }).catch((error) => {
    setError(error instanceof Error ? error.message : 'Unable to load partners.');
    if (partnerList) partnerList.innerHTML = `<tr class="g-empty-row"><td colspan="8"><div class="g-table-empty is-error"><strong>Partners could not be loaded</strong><span>${escapeHtml(error instanceof Error ? error.message : 'Unable to load partners.')}</span></div></td></tr>`;
  });
});
