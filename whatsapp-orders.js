document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-whatsapp-orders]');
  if (!root) return;

  const endpoint = root.dataset.endpoint || '../api/whatsapp-orders/';
  const form = root.querySelector('[data-order-form]');
  const skuList = root.querySelector('[data-sku-list]');
  const skuSearch = root.querySelector('[data-sku-search]');
  const companyFilter = root.querySelector('[data-company-filter]');
  const productFilter = root.querySelector('[data-product-filter]');
  const flavorFilter = root.querySelector('[data-flavor-filter]');
  const cartList = root.querySelector('[data-cart-list]');
  const cartCount = root.querySelector('[data-cart-count]');
  const labelInput = root.querySelector('[data-label-input]');
  const labelName = root.querySelector('[data-label-name]');
  const labelHint = root.querySelector('[data-label-hint]');
  const shippingHint = root.querySelector('[data-shipping-hint]');
  const merchandiseSubtotal = root.querySelector('[data-merchandise-subtotal]');
  const merchandiseTotal = root.querySelector('[data-merchandise-total]');
  const discountTotal = root.querySelector('[data-discount-total]');
  const discountValue = root.querySelector('[data-discount-value]');
  const discountPrefix = root.querySelector('[data-discount-prefix]');
  const discountHelp = root.querySelector('[data-discount-help]');
  const shippingTotal = root.querySelector('[data-shipping-total]');
  const customerTotal = root.querySelector('[data-customer-total]');
  const submitButton = root.querySelector('[data-submit-order]');
  const formError = root.querySelector('[data-form-error]');
  const orderList = root.querySelector('[data-order-list]');
  const refreshButton = root.querySelector('[data-refresh-orders]');
  const shippingInput = form?.elements.namedItem('shipping_cost');
  const customerNameInput = form?.elements.namedItem('customer_name');
  const channelInputs = root.querySelectorAll('input[name="sales_channel"]');
  const builderTitle = root.querySelector('[data-builder-title]');
  const builderDescription = root.querySelector('[data-builder-description]');
  const fulfillmentKicker = root.querySelector('[data-fulfillment-kicker]');
  const fulfillmentTitle = root.querySelector('[data-fulfillment-title]');
  const payLaterInput = root.querySelector('[data-pay-later]');
  const paymentMethod = root.querySelector('[data-payment-method]');
  const queueInput = root.querySelector('[data-queue-order]');
  const queueHint = root.querySelector('[data-queue-hint]');
  const orderListError = root.querySelector('[data-order-list-error]');
  const orderListStatus = root.querySelector('[data-order-list-status]');
  const submitHint = root.querySelector('[data-submit-hint]');
  const submitLabel = root.querySelector('[data-submit-label]');
  const submitCount = root.querySelector('[data-submit-count]');
  const submitTotal = root.querySelector('[data-submit-total]');
  const phoneLabel = root.querySelector('[data-phone-label]');
  const labelDrop = root.querySelector('[data-label-drop]');

  const state = {
    skus: [], cart: new Map(), company: '', product: '', flavor: '', submitting: false,
    discountMode: 'percentage', editingSku: '', salesChannel: 'whatsapp', expanded: new Set()
  };
  const currency = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });
  const dateTime = { format: (date) => new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: 'Asia/Jakarta' }).format(date).replace('Sept', 'Sep').replace(/(\d{2}):(\d{2})$/, '$1.$2') };
  const dayKey = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' });
  const dayFormat = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', timeZone: 'Asia/Jakarta' });
  const timeFormat = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: 'Asia/Jakarta' });
  // Recent orders read "09.50" today, "Yesterday", then "28 Nov".
  const createdLabel = (value) => {
    const parsed = value ? new Date(value) : null;
    if (!parsed || !Number.isFinite(parsed.getTime())) return '—';
    const today = dayKey.format(new Date());
    const yesterday = dayKey.format(new Date(Date.now() - 864e5));
    const day = dayKey.format(parsed);
    if (day === today) return timeFormat.format(parsed).replace(':', '.');
    if (day === yesterday) return 'Yesterday';
    return dayFormat.format(parsed).replace('Sept', 'Sep');
  };
  const integer = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
  const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;').replaceAll("'", '&#039;');
  const money = (value) => currency.format(Number(value || 0));
  const percent = (value) => Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
  const roundMoney = (value) => Math.round(Math.max(0, Number(value || 0)) * 100) / 100;
  const itemListPrice = (item) => roundMoney(item?.list_price ?? item?.catalog_sale_price ?? item?.unit_price ?? 0);
  const itemSalePrice = (item) => Math.min(itemListPrice(item), roundMoney(item?.sale_price ?? itemListPrice(item)));
  const itemAmounts = (item) => {
    const quantity = Math.max(1, Number(item.quantity || 1));
    const listPrice = itemListPrice(item);
    const salePrice = itemSalePrice(item);
    const gross = roundMoney(quantity * listPrice);
    const net = roundMoney(quantity * salePrice);
    const discountTotal = roundMoney(gross - net);
    const rate = gross > 0 ? Math.round((discountTotal / gross * 100) * 10000) / 10000 : 0;
    return { listPrice, salePrice, gross, rate, discountTotal, net };
  };
  const itemDiscountRate = (item) => itemAmounts(item).rate;
  const setItemSalePrice = (item, value) => {
    item.sale_price = Math.min(itemListPrice(item), roundMoney(value));
    item.discount_rate = itemDiscountRate(item);
  };
  const setItemDiscountRate = (item, value) => {
    const rate = Math.min(100, Math.max(0, Number(value || 0)));
    item.discount_rate = rate;
    item.sale_price = roundMoney(itemListPrice(item) * (1 - rate / 100));
  };

  const request = async (url, options = {}) => {
    const response = await fetch(url, { credentials: 'same-origin', ...options });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || !data.ok) throw new Error(data.error || 'Request failed.');
    return data;
  };

  const setError = (message = '') => {
    if (!formError) return;
    formError.textContent = message;
    formError.hidden = !message;
  };

  const setListError = (message = '') => {
    if (!orderListError) return;
    orderListError.textContent = message;
    orderListError.hidden = !message;
  };

  const isQueueing = () => state.salesChannel === 'whatsapp' && Boolean(queueInput?.checked);

  const discount = (subtotal) => {
    const raw = String(discountValue?.value || '').trim();
    if (raw === '') return { type: '', value: 0, total: 0, valid: true, message: '' };
    const value = Number(raw);
    if (!Number.isFinite(value) || value < 0) return { type: state.discountMode, value: 0, total: 0, valid: false, message: 'Enter a valid non-negative discount value.' };
    if (state.discountMode === 'percentage') {
      if (value > 100) return { type: state.discountMode, value, total: 0, valid: false, message: 'Discount percentage cannot be more than 100%.' };
      return { type: state.discountMode, value, total: Math.round(subtotal * value) / 100, valid: true, message: '' };
    }
    if (value > subtotal) return { type: state.discountMode, value, total: 0, valid: false, message: 'Sale price cannot be more than the merchandise subtotal.' };
    return { type: state.discountMode, value, total: Math.max(0, subtotal - value), valid: true, message: '' };
  };

  const totals = () => {
    const lines = [...state.cart.values()].map(itemAmounts);
    const subtotal = lines.reduce((sum, item) => sum + item.gross, 0);
    const itemDiscount = lines.reduce((sum, item) => sum + item.discountTotal, 0);
    const afterItemDiscount = subtotal - itemDiscount;
    const orderDiscount = discount(afterItemDiscount);
    const totalDiscount = itemDiscount + (orderDiscount.valid ? orderDiscount.total : 0);
    const merchandise = subtotal - totalDiscount;
    const shipping = state.salesChannel === 'walk_in' ? 0 : Math.max(0, Number(shippingInput?.value || 0));
    return { subtotal, itemDiscount, discount: orderDiscount, totalDiscount, merchandise, shipping, customer: merchandise + shipping };
  };

  const updateSubmitState = () => {
    const isWhatsapp = state.salesChannel === 'whatsapp';
    const needsLabel = isWhatsapp && !isQueueing();
    const hasPaymentMethod = Boolean(form?.querySelector('input[name="payment_method"]:checked'));
    const ready = state.cart.size > 0 && (!needsLabel || Boolean(labelInput?.files?.[0])) && Boolean(customerNameInput?.value.trim())
      && totals().discount.valid && (Boolean(payLaterInput?.checked) || hasPaymentMethod);
    const queueing = isQueueing();
    if (submitButton) {
      submitButton.disabled = state.submitting || !ready;
      submitButton.classList.toggle('is-queue', queueing);
      const label = state.submitting
        ? (queueing ? 'Saving to queue…' : isWhatsapp ? 'Sending to Store Ops…' : 'Recording walk-in sale…')
        : (queueing ? 'Save to queue' : isWhatsapp ? 'Send to Store Ops' : 'Complete walk-in sale');
      if (submitLabel) submitLabel.textContent = label;
      submitButton.setAttribute('aria-busy', state.submitting ? 'true' : 'false');
    }
    if (submitHint) {
      submitHint.textContent = queueing
        ? 'Held in the queue until you release it'
        : isWhatsapp ? 'Store Ops sees it on the Listed board right away' : 'Recorded as a completed counter sale';
    }
  };

  const syncQueueChoice = () => {
    const queueing = isQueueing();
    if (labelInput) labelInput.required = state.salesChannel === 'whatsapp' && !queueing;
    if (labelHint && !labelInput?.files?.[0]) labelHint.textContent = queueing
      ? 'Optional while queued · add it before sending'
      : 'Required for WhatsApp delivery orders';
    if (shippingInput) shippingInput.required = state.salesChannel === 'whatsapp' && !queueing;
    if (shippingHint) shippingHint.textContent = queueing
      ? 'Optional while queued · set it with the label before sending'
      : 'Added to the customer total and metrics';
    form?.classList.toggle('is-queueing', queueing);
    queueInput?.closest('[data-queue-toggle]')?.classList.toggle('is-on', queueing);
    if (queueHint) queueHint.textContent = queueing ? 'Queue order · held until you release it' : 'Queue order · off, sends to Store Ops now';
    updateSubmitState();
  };

  const syncPaymentChoice = () => updateSubmitState();

  const syncSalesChannel = () => {
    state.salesChannel = form?.elements.namedItem('sales_channel')?.value === 'walk_in' ? 'walk_in' : 'whatsapp';
    const isWalkIn = state.salesChannel === 'walk_in';
    form?.classList.toggle('is-walk-in', isWalkIn);
    channelInputs.forEach((input) => input.closest('[data-channel-option]')?.classList.toggle('is-active', input.checked));
    if (builderTitle) builderTitle.textContent = isWalkIn ? 'Record walk-in order' : 'Create WhatsApp order';
    if (builderDescription) builderDescription.textContent = isWalkIn
      ? 'Record the customer and products at the counter. The sale is completed immediately and appears in Orders and Customer Profiles.'
      : 'Enter the customer, choose products, and upload the shipping label. Saved prices sync to Store Ops for customer invoice printing.';
    if (phoneLabel) phoneLabel.textContent = isWalkIn ? 'Phone' : 'WhatsApp phone';
    if (fulfillmentKicker) fulfillmentKicker.textContent = isWalkIn ? 'Pricing' : 'Fulfillment';
    if (fulfillmentTitle) fulfillmentTitle.textContent = isWalkIn ? 'Order discount' : 'Label, deadline, and metrics';
    syncQueueChoice();
    renderTotals();
  };

  const renderTotals = () => {
    const values = totals();
    const units = [...state.cart.values()].reduce((sum, item) => sum + Number(item.quantity || 0), 0);
    if (merchandiseSubtotal) merchandiseSubtotal.textContent = money(values.subtotal);
    if (discountTotal) discountTotal.textContent = values.totalDiscount > 0 ? `− ${money(values.totalDiscount)}` : money(0);
    if (merchandiseTotal) merchandiseTotal.textContent = money(values.merchandise);
    if (shippingTotal) shippingTotal.textContent = money(values.shipping);
    if (customerTotal) customerTotal.textContent = money(values.customer);
    if (submitCount) submitCount.textContent = `${integer.format(units)} item${units === 1 ? '' : 's'} · total`;
    if (submitTotal) submitTotal.textContent = money(values.customer);
    updateSubmitState();
  };

  const uniqueLabels = (values) => [...new Set(values.map((value) => String(value || '').trim()).filter(Boolean))]
    .sort((left, right) => left.localeCompare(right));

  const chip = (attr, value, label, active, extra = '') => `<button type="button" class="${active ? 'is-active' : ''}" aria-pressed="${active ? 'true' : 'false'}" ${attr}="${escapeHtml(value)}"${extra}>${escapeHtml(label)}</button>`;
  // Company, product and flavour chips flow in one wrapped row, like the board.
  const renderFilters = () => {
    const companies = uniqueLabels(state.skus.map((sku) => sku.brand_name));
    const companySource = state.company
      ? state.skus.filter((sku) => sku.brand_name === state.company)
      : state.skus;
    const products = uniqueLabels(companySource.map((sku) => sku.base_product_name));
    if (state.product && !products.includes(state.product)) state.product = '';
    const flavorSource = state.product
      ? companySource.filter((sku) => sku.base_product_name === state.product)
      : companySource;
    const flavors = uniqueLabels(flavorSource.map((sku) => sku.flavor_name));
    if (state.flavor && !flavors.includes(state.flavor)) state.flavor = '';
    // The real catalog has dozens of products and flavours: a row shows its first few chips (and the chosen one)
    // and a "+N more" chip opens the rest in place.
    const row = (key, attr, values, allLabel, current, limit) => {
      const open = state.expanded.has(key) || values.length <= limit + 1;
      const shown = open ? values : values.filter((value, index) => index < limit || value === current);
      const more = open ? (values.length > limit + 1 ? `<button type="button" class="is-more" data-chip-more="${key}" aria-expanded="true">Fewer</button>` : '')
        : `<button type="button" class="is-more" data-chip-more="${key}" aria-expanded="false">+${integer.format(values.length - shown.length)} more</button>`;
      return ['', ...shown].map((value) => chip(attr, value, value || allLabel, current === value)).join('') + more;
    };
    if (companyFilter) companyFilter.innerHTML = row('company', 'data-company-value', companies, 'All', state.company, 8);
    if (productFilter) productFilter.innerHTML = row('product', 'data-product-value', products, 'All products', state.product, 7);
    if (flavorFilter) flavorFilter.innerHTML = row('flavor', 'data-flavor-value', flavors, 'All flavours', state.flavor, 9);
  };

  // Phones follow the phone board: fields carry their name as a placeholder and every product shows a stepper.
  const phone = window.matchMedia('(max-width: 767px)');
  const syncPlaceholders = () => root.querySelectorAll('[data-phone-placeholder]').forEach((field) => {
    if (!field.dataset.widePlaceholder) field.dataset.widePlaceholder = field.getAttribute('placeholder') || '';
    if (phone.matches) field.setAttribute('placeholder', field.dataset.phonePlaceholder);
    else if (field.dataset.widePlaceholder) field.setAttribute('placeholder', field.dataset.widePlaceholder);
    else field.removeAttribute('placeholder');
  });
  const plusIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg>';
  const minusIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 12h12"/></svg>';
  const renderCatalog = () => {
    if (!skuList) return;
    const query = String(skuSearch?.value || '').trim().toLowerCase();
    const rows = state.skus.filter((sku) => {
      if (state.company && sku.brand_name !== state.company) return false;
      if (state.product && sku.base_product_name !== state.product) return false;
      if (state.flavor && sku.flavor_name !== state.flavor) return false;
      return !query || [sku.sku, sku.tag, sku.product_name, sku.brand_name, sku.flavor_name]
        .some((value) => String(value || '').toLowerCase().includes(query));
    });
    skuList.innerHTML = rows.length ? rows.map((sku) => {
      const selected = state.cart.get(sku.sku);
      const stock = Number(sku.current_stock || 0);
      const stockTone = stock <= 0 ? 'is-out' : (Number(sku.stock_trigger || 0) > 0 && stock <= Number(sku.stock_trigger)) ? 'is-low' : '';
      const name = escapeHtml(sku.product_name || sku.sku);
      return `<article class="whatsapp-sku-card${selected ? ' is-selected' : ''}">
        <div><strong>${name}</strong><small class="whatsapp-sku-stock ${stockTone}" title="${escapeHtml(sku.sku)}${sku.tag ? ` · ${escapeHtml(sku.tag)}` : ''}"><span class="mono">${escapeHtml(money(sku.sale_price))}</span> · ${stock <= 0 ? 'out of stock' : `${escapeHtml(integer.format(stock))} left`}</small></div>
        ${selected || phone.matches
          ? `<div class="whatsapp-sku-stepper${selected ? '' : ' is-zero'}" role="group" aria-label="Quantity of ${name}"><button type="button" data-sku-delta="-1" data-sku="${escapeHtml(sku.sku)}" aria-label="One less ${name}"${selected ? '' : ' disabled'}>${minusIcon}</button><span class="mono" aria-live="polite">${escapeHtml(selected?.quantity || 0)}</span><button type="button" data-add-sku="${escapeHtml(sku.sku)}" aria-label="One more ${name}">${plusIcon}</button></div>`
          : `<button type="button" class="whatsapp-sku-add" data-add-sku="${escapeHtml(sku.sku)}" aria-label="Add ${name}">${plusIcon}Add</button>`}
      </article>`;
    }).join('') : `<p class="ed-sales-empty-inline">${query ? `Nothing matches “${escapeHtml(skuSearch.value.trim())}”. Try a SKU, flavour or tag.` : 'No products in this filter.'}</p>`;
  };

  // Board lines: "2× name  sum". A line opens its editor for quantity, sale price and an item discount.
  const renderCart = () => {
    if (!cartList) return;
    const items = [...state.cart.values()];
    const units = items.reduce((sum, item) => sum + Number(item.quantity || 0), 0);
    if (cartCount) cartCount.textContent = `${integer.format(units)} item${units === 1 ? '' : 's'}`;
    if (state.editingSku && !state.cart.has(state.editingSku)) state.editingSku = '';
    cartList.innerHTML = items.length ? items.map((item) => {
      const amounts = itemAmounts(item);
      const open = state.editingSku === item.sku;
      const name = escapeHtml(item.product_name);
      return `<div class="whatsapp-cart-row${amounts.rate > 0 ? ' has-discount' : ''}${open ? ' is-open' : ''}" data-cart-row="${escapeHtml(item.sku)}">
        <button type="button" class="whatsapp-cart-line" data-cart-edit="${escapeHtml(item.sku)}" aria-expanded="${open ? 'true' : 'false'}" title="${name}"><b class="mono">${escapeHtml(integer.format(item.quantity))}×</b><span>${name}</span>${amounts.rate > 0 ? `<i class="mono" data-cart-discount-label="${escapeHtml(item.sku)}">−${escapeHtml(percent(amounts.rate))}%</i>` : ''}<em class="mono">${escapeHtml(money(amounts.net))}</em></button>
        ${open ? `<div class="whatsapp-cart-row-controls">
          <label class="whatsapp-quantity-field"><span>Qty</span><div><button type="button" data-cart-delta="-1" data-cart-sku="${escapeHtml(item.sku)}" aria-label="One less ${name}">${minusIcon}</button><input class="ed-sales-bare" type="number" min="1" step="1" value="${escapeHtml(item.quantity)}" data-cart-quantity="${escapeHtml(item.sku)}" aria-label="Quantity of ${name}"><button type="button" data-cart-delta="1" data-cart-sku="${escapeHtml(item.sku)}" aria-label="One more ${name}">${plusIcon}</button></div></label>
          <label class="whatsapp-price-field"><span>Sale price</span><div><b>Rp</b><input class="ed-sales-bare" type="number" min="0" max="${escapeHtml(amounts.listPrice)}" step="1" value="${escapeHtml(amounts.salePrice)}" data-cart-price="${escapeHtml(item.sku)}" aria-label="Sale price per unit of ${name}"></div></label>
          <label class="whatsapp-item-discount"><span>Discount</span><div><input class="ed-sales-bare" type="number" min="0" max="100" step="0.01" inputmode="decimal" value="${escapeHtml(amounts.rate)}" data-cart-discount="${escapeHtml(item.sku)}" aria-label="Item discount percentage for ${name}"><b>%</b></div></label>
          <button type="button" class="whatsapp-remove-sku" data-remove-sku="${escapeHtml(item.sku)}" aria-label="Remove ${name}"><span class="whatsapp-trash-icon" aria-hidden="true"></span></button>
        </div>` : ''}
      </div>`;
    }).join('') : '<p class="ed-sales-empty-inline">Add products from the list</p>';
    renderTotals();
  };

  // The orders on screen, so a queued order's shipping dialog opens with its saved values.
  const listedOrders = new Map();
  const paymentPill = (order) => {
    const status = String(order.status || '') === 'CANCELLED' || String(order.payment_status || '').toLowerCase() === 'canceled' ? 'canceled'
      : String(order.payment_status || '').toLowerCase() === 'paid' ? 'paid' : 'unpaid';
    return `<span class="ed-pill ${{ paid: 'is-good', unpaid: 'is-warn', canceled: 'is-bad' }[status]} whatsapp-payment-badge is-${status}">${{ paid: 'Paid', unpaid: 'Unpaid', canceled: 'Canceled' }[status]}</span>`;
  };
  // Queued and failed orders carry their next step (DirectDialogs board: actions by state).
  const actionStrip = (order) => {
    const id = escapeHtml(order.order_id);
    if (order.status === 'QUEUED') {
      const needsLabel = !order.has_label;
      return `<tr class="whatsapp-recent-actions"><td colspan="5"><div class="ed-sales-state-strip"><span><i class="is-warn" aria-hidden="true"></i><strong>Queued</strong><small>${needsLabel ? 'Needs its label before Store Ops can see it' : 'Store Ops can’t see it yet'}</small></span><span class="ed-sales-state-actions">${needsLabel
        ? `<button type="button" class="ed-btn is-primary whatsapp-queue-send" data-order-shipping="${id}" data-shipping-send title="A shipping label is needed before this order can go to Store Ops">Add label and shipping cost</button>`
        : `<button type="button" class="ed-btn is-primary whatsapp-queue-send" data-send-order="${id}">Send to Store Ops</button><button type="button" class="ed-btn" data-order-shipping="${id}" title="Change the shipping cost or replace the label before sending">Edit shipping</button>`}<a class="ed-btn" href="../whatsapp-order/?order=${encodeURIComponent(order.order_id)}">Edit quantities</a></span></div></td></tr>`;
    }
    if (order.status === 'PUBLISH_FAILED') {
      return `<tr class="whatsapp-recent-actions"><td colspan="5"><div class="ed-sales-state-strip"><span><i class="is-bad" aria-hidden="true"></i><strong>Failed to send</strong><small>${escapeHtml(order.publication_error || 'Store Ops did not confirm it')}</small></span><span class="ed-sales-state-actions"><button type="button" class="ed-btn is-primary" data-retry-order="${id}">Retry Store Ops</button></span></div></td></tr>`;
    }
    return '';
  };

  const renderOrders = (orders, month = null) => {
    if (!orderList) return;
    listedOrders.clear();
    orders.forEach((order) => listedOrders.set(order.order_id, order));
    if (orderListStatus) {
      // "Last 4 of 193 this month" while every row is from this month; older rows make it two facts.
      const thisMonth = Number(month?.orders || 0);
      const monthStart = month?.start || '';
      const allThisMonth = monthStart && orders.every((order) => dayKey.format(new Date(order.created_at)) >= monthStart);
      orderListStatus.textContent = !orders.length ? 'No active orders'
        : !month ? `Last ${integer.format(orders.length)} active orders`
          : allThisMonth ? `Last ${integer.format(orders.length)} of ${integer.format(thisMonth)} this month`
            : `Last ${integer.format(orders.length)} orders · ${integer.format(thisMonth)} this month`;
    }
    orderList.innerHTML = orders.length ? orders.map((order) => {
      const total = Number(order.customer_total ?? (Number(order.merchandise_total || 0) + Number(order.shipping_cost || 0)));
      const isCounter = order.source === 'counter';
      const href = isCounter ? `../whatsapp-order-history/?invoice=${encodeURIComponent(order.order_id)}` : `../whatsapp-order/?order=${encodeURIComponent(order.order_id)}`;
      return `<tr class="whatsapp-recent-row${['QUEUED', 'PUBLISH_FAILED'].includes(order.status) ? ' has-actions' : ''}">
        <td class="is-order"><a class="mono" href="${escapeHtml(href)}">${escapeHtml(order.order_id)}</a></td>
        <td class="is-customer">${escapeHtml(order.customer?.name || (order.sales_channel === 'walk_in' ? 'Counter sale' : 'Customer'))}</td>
        <td class="is-num">${escapeHtml(money(total))}</td>
        <td>${paymentPill(order)}</td>
        <td class="is-date"><time datetime="${escapeHtml(order.created_at || '')}" title="${escapeHtml(order.created_at ? dateTime.format(new Date(order.created_at)) : '')}">${escapeHtml(createdLabel(order.created_at))}</time></td>
      </tr>${actionStrip(order)}`;
    }).join('') : '<tr class="ed-sales-empty-row"><td colspan="5"><div class="ed-sales-empty"><strong>No direct orders yet</strong><span>Orders you create here appear in this list.</span></div></td></tr>';
  };

  const loadCatalog = async () => {
    try {
      const data = await request(`${endpoint}?action=catalog`);
      state.skus = Array.isArray(data.skus) ? data.skus : [];
      renderFilters();
      renderCatalog();
    } catch (error) {
      if (skuList) skuList.innerHTML = `<div class="ed-sales-empty is-error"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5m0 3h.01"/></svg><strong>The SKU catalog could not be loaded.</strong><span>${escapeHtml(error.message)} Reload the page to try again.</span></div>`;
    }
  };

  const loadOrders = async () => {
    if (refreshButton) {
      refreshButton.disabled = true;
      refreshButton.classList.add('is-loading');
    }
    orderList?.closest('section')?.classList.add('is-loading');
    try {
      const params = new URLSearchParams({ action: 'history', include_walk_ins: '1', sync_lifecycle: '1', archive: 'active', page: '1', per_page: '10' });
      const data = await request(`${endpoint}?${params}`);
      renderOrders(Array.isArray(data.orders) ? data.orders : [], data.overview?.month || null);
    } catch (error) {
      if (orderList) orderList.innerHTML = `<tr class="ed-sales-empty-row"><td colspan="5"><div class="ed-sales-empty is-error"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5m0 3h.01"/></svg><strong>Recent orders could not be loaded</strong><span>${escapeHtml(error.message)} Press Refresh to try again.</span></div></td></tr>`;
      if (orderListStatus) orderListStatus.textContent = 'Not updated';
    } finally {
      if (refreshButton) {
        refreshButton.disabled = false;
        refreshButton.classList.remove('is-loading');
      }
      orderList?.closest('section')?.classList.remove('is-loading');
    }
  };

  skuList?.addEventListener('click', (event) => {
    const minus = event.target.closest('[data-sku-delta]');
    if (minus) {
      const item = state.cart.get(minus.dataset.sku || '');
      if (!item) return;
      const nextQuantity = Number(item.quantity || 1) - 1;
      if (nextQuantity < 1) state.cart.delete(item.sku);
      else state.cart.set(item.sku, { ...item, quantity: nextQuantity });
      renderCatalog();
      renderCart();
      (skuList.querySelector(`[data-sku-delta][data-sku="${CSS.escape(item.sku)}"]:not(:disabled)`) || skuList.querySelector(`[data-add-sku="${CSS.escape(item.sku)}"]`))?.focus();
      return;
    }
    const button = event.target.closest('[data-add-sku]');
    if (!button) return;
    const sku = state.skus.find((row) => row.sku === button.dataset.addSku);
    if (!sku) return;
    const existing = state.cart.get(sku.sku);
    state.cart.set(sku.sku, existing
      ? { ...existing, quantity: Number(existing.quantity || 0) + 1 }
      : { ...sku, quantity: 1, list_price: roundMoney(sku.sale_price), unit_price: roundMoney(sku.sale_price), sale_price: roundMoney(sku.sale_price), discount_rate: 0 });
    renderCatalog();
    renderCart();
    skuList.querySelector(`[data-add-sku="${CSS.escape(sku.sku)}"]`)?.focus();
  });

  cartList?.addEventListener('click', (event) => {
    const line = event.target.closest('[data-cart-edit]');
    if (line) {
      const sku = line.dataset.cartEdit || '';
      state.editingSku = state.editingSku === sku ? '' : sku;
      renderCart();
      cartList.querySelector(`[data-cart-edit="${CSS.escape(sku)}"]`)?.focus();
      return;
    }
    const deltaButton = event.target.closest('[data-cart-delta]');
    if (deltaButton) {
      const sku = deltaButton.dataset.cartSku || '';
      const item = state.cart.get(sku);
      if (!item) return;
      const nextQuantity = Number(item.quantity || 1) + Number(deltaButton.dataset.cartDelta || 0);
      if (nextQuantity < 1) state.cart.delete(sku);
      else state.cart.set(sku, { ...item, quantity: nextQuantity });
      renderFilters();
      renderCatalog();
      renderCart();
      cartList.querySelector(`[data-cart-delta="${deltaButton.dataset.cartDelta}"][data-cart-sku="${CSS.escape(sku)}"]`)?.focus();
      return;
    }
    const button = event.target.closest('[data-remove-sku]');
    if (!button) return;
    state.cart.delete(button.dataset.removeSku);
    state.editingSku = '';
    renderCatalog();
    renderCart();
  });

  // Typing a price or a discount updates the line and the totals without redrawing the field being typed in.
  const syncLine = (sku) => {
    const item = state.cart.get(sku);
    const line = cartList?.querySelector(`[data-cart-edit="${CSS.escape(sku)}"]`);
    if (!item || !line) return;
    const amounts = itemAmounts(item);
    line.querySelector('b').textContent = `${integer.format(item.quantity)}×`;
    line.querySelector('em').textContent = money(amounts.net);
    let label = line.querySelector('[data-cart-discount-label]');
    if (amounts.rate > 0 && !label) {
      label = Object.assign(document.createElement('i'), { className: 'mono' });
      label.dataset.cartDiscountLabel = sku;
      line.querySelector('em').before(label);
    }
    if (label) {
      label.textContent = `−${percent(amounts.rate)}%`;
      label.hidden = amounts.rate <= 0;
    }
  };
  cartList?.addEventListener('input', (event) => {
    const input = event.target;
    const sku = input.dataset.cartDiscount || input.dataset.cartPrice;
    if (!sku || !state.cart.has(sku)) return;
    const item = state.cart.get(sku);
    if (input.dataset.cartPrice) setItemSalePrice(item, input.value);
    if (input.dataset.cartDiscount) setItemDiscountRate(item, input.value);
    state.cart.set(sku, item);
    syncLine(sku);
    renderTotals();
  });

  cartList?.addEventListener('change', (event) => {
    const input = event.target;
    const sku = input.dataset.cartQuantity || input.dataset.cartPrice || input.dataset.cartDiscount;
    if (!sku || !state.cart.has(sku)) return;
    const item = state.cart.get(sku);
    if (input.dataset.cartQuantity) {
      item.quantity = Math.max(1, Math.trunc(Number(input.value || 1)));
      input.value = String(item.quantity);
    }
    if (input.dataset.cartPrice) setItemSalePrice(item, input.value);
    if (input.dataset.cartDiscount) setItemDiscountRate(item, input.value);
    state.cart.set(sku, item);
    // Change fires on blur, often while another control is being clicked: update in place, never redraw the editor here.
    syncLine(sku);
    const units = [...state.cart.values()].reduce((sum, row) => sum + Number(row.quantity || 0), 0);
    if (cartCount) cartCount.textContent = `${integer.format(units)} item${units === 1 ? '' : 's'}`;
    renderCatalog();
    renderTotals();
  });

  cartList?.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || !state.editingSku) return;
    event.preventDefault();
    event.target.blur?.();
    const sku = state.editingSku;
    state.editingSku = '';
    renderCart();
    cartList.querySelector(`[data-cart-edit="${CSS.escape(sku)}"]`)?.focus();
  });

  skuSearch?.addEventListener('input', renderCatalog);
  root.querySelector('.whatsapp-filter-row')?.addEventListener('click', (event) => {
    const more = event.target.closest('[data-chip-more]');
    if (!more) return;
    const key = more.dataset.chipMore;
    if (state.expanded.has(key)) state.expanded.delete(key); else state.expanded.add(key);
    renderFilters();
    root.querySelector(`[data-chip-more="${key}"]`)?.focus();
  });
  companyFilter?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-company-value]');
    if (!button) return;
    state.company = button.dataset.companyValue || '';
    state.product = '';
    state.flavor = '';
    renderFilters();
    renderCatalog();
  });
  productFilter?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-product-value]');
    if (!button) return;
    state.product = button.dataset.productValue || '';
    state.flavor = '';
    renderFilters();
    renderCatalog();
  });
  flavorFilter?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-flavor-value]');
    if (!button) return;
    state.flavor = button.dataset.flavorValue || '';
    renderFilters();
    renderCatalog();
  });
  customerNameInput?.addEventListener('input', updateSubmitState);
  shippingInput?.addEventListener('input', renderTotals);
  root.querySelectorAll('[data-discount-mode]').forEach((button) => {
    button.addEventListener('click', () => {
      const nextMode = button.dataset.discountMode === 'sale_price' ? 'sale_price' : 'percentage';
      if (nextMode !== state.discountMode && discountValue instanceof HTMLInputElement) discountValue.value = '';
      state.discountMode = nextMode;
      root.querySelectorAll('[data-discount-mode]').forEach((item) => {
        item.classList.toggle('is-active', item === button);
        item.setAttribute('aria-pressed', item === button ? 'true' : 'false');
      });
      if (discountPrefix) discountPrefix.textContent = state.discountMode === 'sale_price' ? 'Rp' : '%';
      if (discountHelp) discountHelp.textContent = state.discountMode === 'sale_price'
        ? 'What the merchandise costs after item discounts'
        : 'Off the merchandise after item discounts';
      if (discountValue instanceof HTMLInputElement) discountValue.max = state.discountMode === 'percentage' ? '100' : '99999999999999';
      setError();
      renderTotals();
    });
  });
  discountValue?.addEventListener('input', () => {
    setError();
    renderTotals();
  });
  labelInput?.addEventListener('change', () => {
    const file = labelInput.files?.[0];
    if (labelName) labelName.textContent = file ? file.name : 'Choose the label PDF';
    if (file && labelHint) labelHint.textContent = `PDF attached · ${integer.format(Math.max(1, Math.round(file.size / 1024)))} KB`;
    labelDrop?.classList.toggle('is-chosen', Boolean(file));
    if (!file) syncQueueChoice();
    updateSubmitState();
  });
  channelInputs.forEach((input) => input.addEventListener('change', syncSalesChannel));
  payLaterInput?.addEventListener('change', syncPaymentChoice);
  queueInput?.addEventListener('change', syncQueueChoice);
  paymentMethod?.addEventListener('change', updateSubmitState);
  labelDrop?.addEventListener('dragover', (event) => { event.preventDefault(); labelDrop.classList.add('is-dragging'); });
  labelDrop?.addEventListener('dragleave', () => labelDrop.classList.remove('is-dragging'));
  labelDrop?.addEventListener('drop', (event) => {
    event.preventDefault();
    labelDrop.classList.remove('is-dragging');
    if (labelInput && event.dataTransfer?.files?.length) {
      labelInput.files = event.dataTransfer.files;
      labelInput.dispatchEvent(new Event('change'));
    }
  });

  form?.addEventListener('submit', async (event) => {
    event.preventDefault();
    setError();
    const needsLabel = state.salesChannel === 'whatsapp' && !isQueueing();
    if (!form.reportValidity() || !state.cart.size || (needsLabel && !labelInput?.files?.[0])) return;
    const values = totals();
    if (!values.discount.valid) {
      setError(values.discount.message);
      return;
    }
    state.submitting = true;
    updateSubmitState();
    const fields = new FormData(form);
    const label = labelInput?.files?.[0];
    const payload = {
      sales_channel: state.salesChannel,
      customer_name: fields.get('customer_name'), customer_phone: fields.get('customer_phone'),
      customer_address: fields.get('customer_address'), notes: fields.get('notes'),
      shipping_cost: Number(fields.get('shipping_cost') || 0),
      deadline_hours: Number(fields.get('deadline_hours') || 24),
      pay_later: Boolean(payLaterInput?.checked),
      queue: isQueueing(),
      payment_method: payLaterInput?.checked ? '' : String(fields.get('payment_method') || ''),
      discount: values.discount.type ? { type: values.discount.type, value: values.discount.value } : null,
      items: [...state.cart.values()].map((item) => ({
        sku: item.sku, quantity: item.quantity, unit_price: itemListPrice(item), sale_price: itemSalePrice(item),
        discount_rate: itemDiscountRate(item)
      }))
    };
    const body = new FormData();
    body.append('payload', JSON.stringify(payload));
    if (label) body.append('label', label, label.name);
    try {
      await request(`${endpoint}?action=create`, { method: 'POST', body });
      form.reset();
      state.salesChannel = 'whatsapp';
      state.cart.clear();
      state.editingSku = '';
      state.discountMode = 'percentage';
      root.querySelectorAll('[data-discount-mode]').forEach((button) => {
        button.classList.toggle('is-active', button.dataset.discountMode === 'percentage');
        button.setAttribute('aria-pressed', button.dataset.discountMode === 'percentage' ? 'true' : 'false');
      });
      if (discountPrefix) discountPrefix.textContent = '%';
      if (discountHelp) discountHelp.textContent = 'Off the merchandise after item discounts';
      if (labelName) labelName.textContent = 'Choose the label PDF';
      labelDrop?.classList.remove('is-chosen');
      syncSalesChannel();
      syncPaymentChoice();
      renderFilters();
      renderCatalog();
      renderCart();
      await loadOrders();
    } catch (error) {
      setError(error.message);
      await loadOrders();
    } finally {
      state.submitting = false;
      updateSubmitState();
    }
  });

  orderList?.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-order-shipping]');
    const order = button ? listedOrders.get(button.dataset.orderShipping || '') : null;
    if (!order) return;
    setListError();
    const result = await window.openWhatsappShippingDialog({ endpoint, order: { ...order, queued: true } });
    if (!result.saved) return;
    setListError(result.error);
    await loadOrders();
  });
  orderList?.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-retry-order], [data-send-order]');
    if (!button || button.disabled) return;
    const action = button.dataset.sendOrder ? 'send' : 'retry';
    button.disabled = true;
    setListError();
    try {
      await request(`${endpoint}?action=${action}`, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ order_id: button.dataset.sendOrder || button.dataset.retryOrder })
      });
    } catch (error) {
      setListError(error.message);
    } finally {
      await loadOrders();
    }
  });
  refreshButton?.addEventListener('click', loadOrders);

  syncPlaceholders();
  phone.addEventListener?.('change', () => { syncPlaceholders(); renderCatalog(); });
  renderCart();
  syncSalesChannel();
  syncPaymentChoice();
  loadCatalog();
  loadOrders();
});
