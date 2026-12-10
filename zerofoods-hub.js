/*
 * Websites & storefronts: the Zero Foods hub site (one cart for ZERO, ZFIT and Jenang Gemi).
 *
 * admin.js owns the site and section tabs. When the hub site is showing it sends a
 * "jg:zerofoods-hub" event naming the open tab; this file loads that tab from
 * /api/zerofoods-commerce/ and draws it. Every value from the server is escaped before it
 * reaches the page, and links are only made from https addresses.
 */

const root = document.querySelector('[data-zerofoods-hub]');

if (root) {
  const endpoint = root.dataset.endpoint || '../api/zerofoods-commerce/';
  const csrf = root.dataset.csrf || '';
  const $ = (selector, scope = root) => scope.querySelector(selector);
  const state = { overview: null, checkouts: null, vouchers: null, resellers: null, goTo: null, tab: '', loading: {} };

  const BRANDS = { zero: 'ZERO', zfit: 'ZFIT', jenanggemi: 'Jenang Gemi' };
  const SCOPES = { all: 'Every brand', zero: 'ZERO and ZFIT', jenanggemi: 'Jenang Gemi' };
  const PAYMENT = { PAID: ['Paid', 'is-good'], PENDING: ['Waiting for payment', 'is-warn'], FAILED: ['Payment failed', 'is-bad'], EXPIRED: ['Payment expired', ''] };
  const PARCEL = {
    confirmed: ['Courier booked', 'is-info'], scheduled: ['Pickup scheduled', 'is-info'], allocated: ['Courier assigned', 'is-info'],
    picking_up: ['Courier on the way', 'is-info'], picked: ['Picked up', 'is-info'], dropping_off: ['Out for delivery', 'is-info'],
    in_transit: ['On the way', 'is-info'], on_hold: ['On hold', 'is-warn'], delivered: ['Delivered', 'is-good'],
    returned: ['Returned', 'is-bad'], rejected: ['Rejected', 'is-bad'], cancelled: ['Cancelled', 'is-bad'],
    courier_not_found: ['Finding a courier', 'is-warn'], disposed: ['Disposed', 'is-bad']
  };
  const RESELLER_TYPES = { reseller: 'Reseller', dropshipper: 'Drop-shipper', cafe: 'Cafe or restaurant', distributor: 'Distributor' };

  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const rupiah = (value) => `Rp${Math.round(Number(value) || 0).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.')}`;
  const count = (value) => Math.round(Number(value) || 0).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  const httpsLink = (value) => (/^https:\/\/[^\s"'<>]+$/i.test(String(value || '')) ? String(value) : '');
  const when = (iso) => {
    const date = iso ? new Date(iso) : null;
    if (!date || Number.isNaN(date.getTime())) return '';
    return `${date.toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', hour12: false, timeZone: 'Asia/Jakarta' })} WIB`;
  };
  const pill = ([label, tone]) => `<span class="ed-pill ${tone}">${esc(label)}</span>`;
  const lines = (text) => String(text || '').split(/\r?\n/).map((line) => line.trim()).filter(Boolean);

  const showError = (message = '') => {
    const box = $('[data-hub-error]');
    if (!box) return;
    box.textContent = message;
    box.hidden = message === '';
  };
  const formError = (form, message = '') => {
    const box = form.querySelector('.admin-form-error');
    if (!box) return;
    box.textContent = message;
    box.hidden = message === '';
  };

  const call = async (action, { query = {}, body = null } = {}) => {
    const url = new URL(endpoint, window.location.href);
    url.searchParams.set('action', action);
    Object.entries(query).forEach(([key, value]) => { if (value !== '' && value != null) url.searchParams.set(key, value); });
    const init = { method: body ? 'POST' : 'GET', credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (body) {
      init.headers['Content-Type'] = 'application/json';
      init.headers['X-JG-CSRF-Token'] = csrf;
      init.body = JSON.stringify(body);
    }
    let response;
    try {
      response = await fetch(url, init);
    } catch (error) {
      throw new Error('The dashboard server could not be reached. Check the connection and try again.');
    }
    const data = await response.json().catch(() => ({}));
    if (response.status === 401) throw new Error('Your sign-in has ended. Reload the page and sign in again.');
    if (!response.ok || data.ok === false) throw new Error(data.error || `The request failed (${response.status}).`);
    return data;
  };

  // One request per list at a time; a second ask while one is running waits for the same answer.
  const load = (key, action, query = {}) => {
    if (!state.loading[key]) {
      state.loading[key] = call(action, { query }).finally(() => { delete state.loading[key]; });
    }
    return state.loading[key];
  };

  /* ---------------------------------------------------------------- overview */

  const drawOverview = () => {
    const data = state.overview;
    if (!data) return;
    root.querySelectorAll('[data-hub-kpi]').forEach((node) => {
      const key = node.dataset.hubKpi;
      const value = data.counts?.[key];
      node.textContent = value == null ? '—' : (key === 'revenue_7d' ? rupiah(value) : count(value));
    });
    const manage = { zerofoods: ['zero_foods', 'hub_products', 'Product pages'], zero: ['zero', 'catalog', 'Prices and stock'], zfit: ['zero', 'catalog', 'Prices and stock'], jenanggemi: ['jenang_gemi', 'items', 'Prices and stock'] };
    $('[data-hub-sites]').innerHTML = (data.sites || []).map((site) => {
      const link = httpsLink(site.url);
      const [toSite, toTab, label] = manage[site.id] || [];
      return `<tr>
        <td><strong>${esc(site.name)}</strong></td>
        <td class="ed-ws-mono">${link ? `<a href="${esc(link)}" target="_blank" rel="noopener">${esc(link.replace(/^https:\/\//, ''))}</a>` : esc(site.url)}</td>
        <td class="ed-ws-wrap">${esc(site.role)}</td>
        <td class="is-num ed-ws-mono">${count(site.products_live)} of ${count(site.products_total)}</td>
        <td>${toSite ? `<button type="button" class="ed-ws-tbtn" data-hub-go="${esc(toSite)}:${esc(toTab)}">${esc(label)}</button>` : ''}</td>
      </tr>`;
    }).join('') || '<tr><td colspan="5" class="admin-empty">No sites are set up.</td></tr>';

    const ready = data.readiness || { steps: [] };
    const missing = (ready.steps || []).filter((step) => !step.ok).length;
    const mode = data.mode === 'production' ? 'live payments' : 'sandbox (test payments only)';
    $('[data-hub-ready-line]').textContent = data.enabled
      ? `Taking orders · ${mode}${missing ? ` · ${missing} thing${missing === 1 ? '' : 's'} still missing` : ''}`
      : `Switched off · ${missing ? `${missing} thing${missing === 1 ? '' : 's'} to finish before it can open` : 'everything it needs is in place'} · ${mode}`;
    $('[data-hub-ready-steps]').innerHTML = (ready.steps || []).map((step) => {
      const list = Array.isArray(step.missing) && step.missing.length
        ? `<small>No weight yet: ${esc(step.missing.slice(0, 12).join(', '))}${step.missing.length > 12 ? ` and ${step.missing.length - 12} more` : ''}</small>`
        : '';
      return `<li class="${step.ok ? '' : 'is-missing'}"><span>${esc(step.label)}${step.ok ? '' : ' <span class="ed-hub-sr">(missing)</span>'}${list}</span></li>`;
    }).join('');
  };

  const loadOverview = async () => {
    state.overview = await load('overview', 'admin_overview');
    drawOverview();
    drawProducts();
  };

  /* ---------------------------------------------------------------- product pages */

  const productForm = $('[data-hub-product-form]');
  const productCard = $('[data-hub-product-card]');

  const drawProducts = () => {
    const body = $('[data-hub-products]');
    if (!state.overview || !body) return;
    const storeNames = {};
    Object.entries(state.overview.store_products || {}).forEach(([store, list]) => (list || []).forEach((entry) => { storeNames[`${store}|${entry.slug}`] = entry.name; }));
    body.innerHTML = (state.overview.products || []).map((product) => {
      const sells = storeNames[`${product.store}|${product.product_slug}`];
      const status = !product.visible ? ['Hidden', ''] : (product.live ? ['On sale', 'is-good'] : ['Shown, nothing to sell', 'is-warn']);
      const ingredients = Array.isArray(product.ingredients) && product.ingredients.length
        ? `${product.ingredients.length} listed`
        : '<span class="ed-pill is-warn">Not published</span>';
      return `<tr>
        <td class="ed-ws-wrap"><strong>${esc(product.name)}</strong><span class="ed-hub-sub ed-ws-mono">${esc(product.id)}</span></td>
        <td>${esc(BRANDS[product.brand] || product.brand)}</td>
        <td class="ed-ws-wrap">${sells ? esc(sells) : `<span class="ed-pill is-bad">No store product "${esc(product.product_slug)}"</span>`}</td>
        <td>${ingredients}</td>
        <td>${pill(status)}</td>
        <td><button type="button" class="ed-ws-tbtn" data-hub-product-edit="${esc(product.id)}">Edit</button></td>
      </tr>`;
    }).join('') || '<tr><td colspan="6" class="admin-empty">No product pages yet. Add the first one.</td></tr>';
  };

  const fillStoreProducts = (brand, selected = '') => {
    const store = brand === 'jenanggemi' ? 'jenanggemi' : 'zero';
    const list = state.overview?.store_products?.[store] || [];
    const options = list.map((entry) => `<option value="${esc(entry.slug)}">${esc(entry.name)} (${esc(entry.slug)})</option>`);
    if (selected && !list.some((entry) => entry.slug === selected)) options.unshift(`<option value="${esc(selected)}">${esc(selected)} (not in the store)</option>`);
    const select = $('[data-hub-product-slug]');
    select.innerHTML = options.join('') || '<option value="">No products in this store yet</option>';
    if (selected) select.value = selected;
  };

  const openProduct = (product) => {
    const isNew = !product;
    productForm.reset();
    formError(productForm);
    const labs = $('[data-hub-product-lab]');
    const reports = state.overview?.lab_reports || (state.overview?.labs || []).map((id) => ({ id }));
    labs.innerHTML = '<option value="">None published</option>' + reports.map((lab) => `<option value="${esc(lab.id)}">${esc(lab.product || lab.id)}${lab.tested ? ` · tested ${esc(lab.tested)}` : ''}</option>`).join('');
    const field = (name) => productForm.elements[name];
    field('id').readOnly = !isNew;
    if (!isNew) {
      field('id').value = product.id;
      field('brand').value = product.brand;
      ['name', 'kind', 'tagline', 'description', 'ingredients_note', 'colouring', 'option_label', 'size_label'].forEach((name) => { field(name).value = product[name] || ''; });
      field('ingredients').value = (product.ingredients || []).join('\n');
      field('facts').value = (product.facts || []).map((fact) => `${fact[0]}: ${fact[1]}`).join('\n');
      field('images').value = Object.entries(product.images || {}).map(([option, link]) => `${option} = ${link}`).join('\n');
      field('gallery').value = (product.gallery || []).join('\n');
      field('lab').value = product.lab || '';
      field('sort_order').value = product.sort_order ?? 100;
      field('visible').checked = Boolean(product.visible);
    }
    fillStoreProducts(field('brand').value, isNew ? '' : product.product_slug);
    productForm.dataset.editing = isNew ? '' : product.id;
    $('[data-hub-product-title]').textContent = isNew ? 'New product page' : product.name;
    $('[data-hub-product-meta]').textContent = isNew
      ? 'Pick the store product it sells. Its sizes, prices and stock come from that store.'
      : (product.updated_by ? `Last changed by ${product.updated_by}${product.updated_at ? ` · ${when(product.updated_at)}` : ''}` : '');
    $('[data-hub-product-visible-label]').textContent = field('visible').checked ? 'Shown on the site' : 'Hidden from the site';
    productCard.hidden = false;
    productCard.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    (isNew ? field('id') : field('name')).focus({ preventScroll: true });
  };

  const readProductForm = () => {
    const field = (name) => productForm.elements[name];
    const existing = (state.overview?.products || []).find((product) => product.id === productForm.dataset.editing);
    const images = {};
    lines(field('images').value).forEach((line) => {
      const at = line.indexOf('=');
      if (at > 0) images[line.slice(0, at).trim()] = line.slice(at + 1).trim();
    });
    const facts = lines(field('facts').value).map((line) => {
      const at = line.indexOf(':');
      return at > 0 ? [line.slice(0, at).trim(), line.slice(at + 1).trim()] : null;
    }).filter(Boolean);
    return {
      id: field('id').value.trim().toLowerCase(),
      brand: field('brand').value,
      store: field('brand').value === 'jenanggemi' ? 'jenanggemi' : 'zero',
      product_slug: field('product_slug').value,
      name: field('name').value,
      kind: field('kind').value,
      tagline: field('tagline').value,
      description: field('description').value,
      ingredients: lines(field('ingredients').value),
      ingredients_note: field('ingredients_note').value,
      colouring: field('colouring').value,
      facts,
      // The nutrition table has no editor here yet; keep what the page already has.
      nutrition: existing?.nutrition || null,
      lab: field('lab').value,
      option_label: field('option_label').value,
      size_label: field('size_label').value,
      images,
      gallery: lines(field('gallery').value),
      sort_order: Number(field('sort_order').value || 100),
      visible: field('visible').checked
    };
  };

  productForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    formError(productForm);
    const button = productForm.querySelector('[type="submit"]');
    button.disabled = true;
    try {
      await call('admin_product_save', { body: { product: readProductForm() } });
      productCard.hidden = true;
      await loadOverview();
    } catch (error) {
      formError(productForm, error.message);
    } finally {
      button.disabled = false;
    }
  });
  productForm?.elements.brand.addEventListener('change', (event) => fillStoreProducts(event.target.value));
  productForm?.elements.visible.addEventListener('change', (event) => {
    $('[data-hub-product-visible-label]').textContent = event.target.checked ? 'Shown on the site' : 'Hidden from the site';
  });

  /* ---------------------------------------------------------------- orders */

  const drawOrders = () => {
    const body = $('[data-hub-orders]');
    const list = state.checkouts;
    if (!body || !list) return;
    body.innerHTML = list.map((order) => {
      const paid = order.payment_status === 'PAID';
      const booked = paid && order.shipment_status !== '';
      const parcel = !paid ? '' : (booked ? pill(PARCEL[order.shipment_status] || [order.shipment_status.replace(/_/g, ' '), '']) : pill(['Courier not booked', 'is-bad']));
      const track = httpsLink(order.tracking_url);
      const actions = [
        booked ? `<a class="ed-ws-tbtn" href="${esc(`${endpoint}?action=label&order=${encodeURIComponent(order.checkout_id)}`)}" target="_blank" rel="noopener">Label</a>` : '',
        paid && !booked ? `<button type="button" class="ed-ws-tbtn" data-hub-order-retry="${esc(order.checkout_id)}">Book the courier again</button>` : '',
        track ? `<a class="ed-ws-tbtn" href="${esc(track)}" target="_blank" rel="noopener">Tracking page</a>` : ''
      ].join('');
      // One short line per part of the total, so a narrow column never breaks a line mid-word.
      const breakdown = [
        ...(order.brand_orders || []).map((entry) => `${entry.platform === 'jenang_gemi_website' ? 'Jenang Gemi' : 'ZERO / ZFIT'} ${rupiah(entry.net_revenue)}`),
        order.shipping_price > 0 ? `Shipping ${rupiah(order.shipping_price)}` : '',
        order.voucher ? `Voucher ${order.voucher}` : ''
      ].filter(Boolean).map((line) => `<span class="ed-hub-sub ed-hub-line">${esc(line)}</span>`).join('');
      return `<tr>
        <td class="ed-ws-mono"><span class="ed-ws-order-id">${esc(order.checkout_id)}</span><span class="ed-hub-sub">${esc(when(order.created_at))}</span></td>
        <td class="ed-ws-wrap">${esc(order.customer)}<span class="ed-hub-sub ed-ws-mono">${esc(order.phone)}</span><span class="ed-hub-sub">${esc(order.destination)}</span></td>
        <td class="ed-ws-wrap">${esc(order.courier)}${order.waybill_id ? `<span class="ed-hub-sub ed-ws-mono">${esc(order.waybill_id)}</span>` : ''}</td>
        <td class="is-num ed-ws-mono">${esc(rupiah(order.payment_total))}${breakdown}</td>
        <td class="ed-ws-wrap"><span class="ed-hub-pills">${pill(PAYMENT[order.payment_status] || [order.payment_status, ''])}${parcel}</span>${paid && !booked && order.shipment_error ? `<span class="ed-hub-sub">${esc(order.shipment_error)}</span>` : ''}</td>
        <td><span class="ed-hub-actions">${actions}</span></td>
      </tr>`;
    }).join('') || '<tr><td colspan="6" class="admin-empty">No orders here yet.</td></tr>';
    const foot = $('[data-hub-orders-foot]');
    if (foot) foot.textContent = list.length ? `${count(list.length)} order${list.length === 1 ? '' : 's'} · newest first${list.length >= 100 ? ' · showing the latest 100' : ''}` : '';
  };

  const loadOrders = async () => {
    const filter = $('[data-hub-orders-filter]')?.value || '';
    state.checkouts = (await load(`orders:${filter}`, 'admin_checkouts', { filter, limit: 100 })).checkouts || [];
    drawOrders();
  };

  /* ---------------------------------------------------------------- voucher codes */

  const voucherForm = $('[data-hub-voucher-form]');
  const voucherCard = $('[data-hub-voucher-card]');

  const voucherStatus = (voucher) => {
    const now = Date.now();
    if (!voucher.is_enabled) return ['Switched off', ''];
    if (new Date(voucher.starts_at).getTime() > now) return ['Not started', 'is-info'];
    if (new Date(voucher.ends_at).getTime() < now) return ['Ended', ''];
    if (voucher.max_uses > 0 && voucher.uses_count >= voucher.max_uses) return ['Used up', 'is-warn'];
    return ['Running', 'is-good'];
  };

  const drawVouchers = () => {
    const body = $('[data-hub-vouchers]');
    if (!body || !state.vouchers) return;
    body.innerHTML = state.vouchers.map((voucher) => `<tr>
        <td class="ed-ws-mono">${esc(voucher.code_hint)}</td>
        <td class="ed-ws-wrap">${esc(voucher.label || '—')}</td>
        <td class="is-num ed-ws-mono">${esc(Number(voucher.discount_percent))}%<span class="ed-hub-sub">${voucher.stacking_mode === 'override' ? 'replaces discounts' : 'on top of discounts'}</span></td>
        <td>${esc(SCOPES[voucher.store_scope] || voucher.store_scope)}</td>
        <td class="is-num ed-ws-mono">${voucher.min_subtotal > 0 ? esc(rupiah(voucher.min_subtotal)) : '—'}</td>
        <td class="is-num ed-ws-mono">${count(voucher.uses_count)}${voucher.max_uses > 0 ? ` of ${count(voucher.max_uses)}` : ''}</td>
        <td class="ed-ws-wrap">${esc(when(voucher.starts_at))}<span class="ed-hub-sub">to ${esc(when(voucher.ends_at))}</span></td>
        <td>${pill(voucherStatus(voucher))}</td>
        <td><button type="button" class="ed-ws-tbtn" data-hub-voucher-edit="${esc(voucher.id)}">Edit</button></td>
      </tr>`).join('') || '<tr><td colspan="9" class="admin-empty">No voucher codes yet. Add the first one.</td></tr>';
  };

  const loadVouchers = async () => {
    state.vouchers = (await load('vouchers', 'admin_vouchers')).vouchers || [];
    drawVouchers();
  };

  const jakartaInput = (date) => {
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(date).map((part) => [part.type, part.value]));
    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
  };

  const openVoucher = (voucher) => {
    const isNew = !voucher;
    voucherForm.reset();
    formError(voucherForm);
    const field = (name) => voucherForm.elements[name];
    voucherForm.dataset.editing = isNew ? '' : String(voucher.id);
    if (isNew) {
      field('starts_at').value = jakartaInput(new Date());
      field('ends_at').value = jakartaInput(new Date(Date.now() + 7 * 86400000));
    } else {
      field('label').value = voucher.label || '';
      field('discount_percent').value = voucher.discount_percent;
      field('store_scope').value = voucher.store_scope;
      field('min_subtotal').value = voucher.min_subtotal;
      field('max_uses').value = voucher.max_uses;
      field('starts_at').value = voucher.starts_local || '';
      field('ends_at').value = voucher.ends_local || '';
      voucherForm.querySelectorAll('[name="stacking_mode"]').forEach((radio) => { radio.checked = radio.value === voucher.stacking_mode; });
      field('is_enabled').checked = Boolean(voucher.is_enabled);
    }
    field('code').required = isNew;
    $('[data-hub-voucher-code-hint]').textContent = isNew ? '3 to 40 letters, numbers, dashes' : `now ${voucher.code_hint} · leave empty to keep it`;
    $('[data-hub-voucher-title]').textContent = isNew ? 'New voucher code' : `Voucher ${voucher.code_hint}`;
    $('[data-hub-voucher-meta]').textContent = isNew ? 'The code is shown here only while you type it. Afterwards only a hint is kept.' : `Used ${count(voucher.uses_count)} time${voucher.uses_count === 1 ? '' : 's'} so far`;
    $('[data-hub-voucher-enabled-label]').textContent = field('is_enabled').checked ? 'Voucher on' : 'Voucher off';
    voucherCard.hidden = false;
    voucherCard.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    (isNew ? field('code') : field('label')).focus({ preventScroll: true });
  };

  voucherForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    formError(voucherForm);
    const field = (name) => voucherForm.elements[name];
    const button = voucherForm.querySelector('[type="submit"]');
    button.disabled = true;
    try {
      await call('admin_voucher_save', { body: { voucher: {
        id: Number(voucherForm.dataset.editing || 0),
        code: field('code').value.trim(),
        label: field('label').value,
        discount_percent: Number(field('discount_percent').value),
        stacking_mode: voucherForm.querySelector('[name="stacking_mode"]:checked')?.value || 'compound',
        store_scope: field('store_scope').value,
        min_subtotal: Number(String(field('min_subtotal').value).replace(/\D/g, '') || 0),
        max_uses: Number(field('max_uses').value || 0),
        starts_at: field('starts_at').value,
        ends_at: field('ends_at').value,
        is_enabled: field('is_enabled').checked
      } } });
      voucherCard.hidden = true;
      voucherForm.reset();
      await loadVouchers();
    } catch (error) {
      formError(voucherForm, error.message);
    } finally {
      button.disabled = false;
    }
  });
  voucherForm?.elements.is_enabled.addEventListener('change', (event) => {
    $('[data-hub-voucher-enabled-label]').textContent = event.target.checked ? 'Voucher on' : 'Voucher off';
  });

  /* ---------------------------------------------------------------- reseller requests */

  const drawResellers = () => {
    const box = $('[data-hub-resellers]');
    if (!box || !state.resellers) return;
    box.innerHTML = state.resellers.map((request) => {
      const digits = String(request.phone || '').replace(/\D/g, '').replace(/^0/, '62');
      const rows = [
        ['Wants to be', RESELLER_TYPES[request.type] || request.type],
        ['City', request.city],
        ['WhatsApp', digits.length >= 9 ? `<a href="https://wa.me/${esc(digits)}" target="_blank" rel="noopener">${esc(request.phone)}</a>` : esc(request.phone), true],
        ['Email', request.email],
        ['Volume', request.volume],
        ['Brands', request.brands],
        ['Sells on', request.channels],
        ['Message', request.message, false, true],
        ['Sent', when(request.created_at)]
      ].filter((row) => row[1]).map(([label, value, isHtml, keepLines]) => `<dt>${esc(label)}</dt><dd${keepLines ? ' class="ed-hub-lines"' : ''}>${isHtml ? value : esc(value)}</dd>`).join('');
      return `<div class="ed-hub-request">
        <div><h3>${esc(request.name)}${request.business ? ` · ${esc(request.business)}` : ''}</h3><dl>${rows}</dl></div>
        <form data-hub-reseller-form="${esc(request.id)}">
          <label class="ed-ws-field"><span class="ed-ws-lab">Status</span><select name="status">${['new', 'contacted', 'approved', 'declined'].map((status) => `<option value="${status}"${status === request.status ? ' selected' : ''}>${status[0].toUpperCase()}${status.slice(1)}</option>`).join('')}</select></label>
          <label class="ed-ws-field"><span class="ed-ws-lab">Staff note</span><textarea name="staff_note" rows="2" maxlength="1000">${esc(request.staff_note)}</textarea></label>
          <p class="admin-form-error" hidden></p>
          <div class="ed-ws-actions"><button type="submit" class="ed-ws-pbtn">Save</button></div>
        </form>
      </div>`;
    }).join('') || '<p class="admin-empty">No requests here yet.</p>';
  };

  const loadResellers = async () => {
    const status = $('[data-hub-resellers-filter]')?.value || '';
    state.resellers = (await load(`resellers:${status}`, 'admin_resellers', { status })).resellers || [];
    drawResellers();
  };

  /* ---------------------------------------------------------------- events */

  const LOADERS = { hub_overview: loadOverview, hub_products: loadOverview, hub_orders: loadOrders, hub_vouchers: loadVouchers, hub_resellers: loadResellers };
  const refresh = (tab = state.tab) => {
    const loader = LOADERS[tab];
    if (!loader) return Promise.resolve();
    showError();
    return loader().catch((error) => showError(error.message));
  };

  window.addEventListener('jg:zerofoods-hub', (event) => {
    state.tab = event.detail?.tab || 'hub_overview';
    state.goTo = event.detail?.goTo || state.goTo;
    refresh();
  });

  root.addEventListener('click', async (event) => {
    const go = event.target.closest('[data-hub-go]');
    if (go && state.goTo) {
      const [site, tab] = go.dataset.hubGo.split(':');
      state.goTo(site, tab);
      return;
    }
    if (event.target.closest('[data-hub-product-new]')) { openProduct(null); return; }
    const editProduct = event.target.closest('[data-hub-product-edit]');
    if (editProduct) {
      const product = (state.overview?.products || []).find((entry) => entry.id === editProduct.dataset.hubProductEdit);
      if (product) openProduct(product);
      return;
    }
    if (event.target.closest('[data-hub-product-cancel]')) { productCard.hidden = true; return; }
    if (event.target.closest('[data-hub-voucher-new]')) { openVoucher(null); return; }
    const editVoucher = event.target.closest('[data-hub-voucher-edit]');
    if (editVoucher) {
      const voucher = (state.vouchers || []).find((entry) => String(entry.id) === editVoucher.dataset.hubVoucherEdit);
      if (voucher) openVoucher(voucher);
      return;
    }
    if (event.target.closest('[data-hub-voucher-cancel]')) { voucherCard.hidden = true; voucherForm.reset(); return; }
    const retry = event.target.closest('[data-hub-order-retry]');
    if (retry) {
      retry.disabled = true;
      showError();
      try {
        await call('admin_retry_shipment', { body: { order_id: retry.dataset.hubOrderRetry } });
      } catch (error) {
        showError(error.message);
      }
      await loadOrders().catch((error) => showError(error.message));
    }
  });

  root.addEventListener('submit', async (event) => {
    const form = event.target.closest('[data-hub-reseller-form]');
    if (!form) return;
    event.preventDefault();
    formError(form);
    const button = form.querySelector('[type="submit"]');
    button.disabled = true;
    try {
      await call('admin_reseller_update', { body: { id: Number(form.dataset.hubResellerForm), status: form.elements.status.value, staff_note: form.elements.staff_note.value } });
      await loadResellers();
    } catch (error) {
      formError(form, error.message);
      button.disabled = false;
    }
  });

  $('[data-hub-orders-filter]')?.addEventListener('change', () => refresh('hub_orders'));
  $('[data-hub-resellers-filter]')?.addEventListener('change', () => refresh('hub_resellers'));
}
