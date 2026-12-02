document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-whatsapp-order-history]');
  if (!root) return;

  const endpoint = root.dataset.endpoint || '../api/whatsapp-orders/';
  const refs = {
    body: root.querySelector('[data-history-body]'),
    status: root.querySelector('[data-history-status]'),
    error: root.querySelector('[data-history-error]'),
    search: root.querySelector('[data-history-search]'),
    statusFilter: root.querySelector('[data-history-status-filter]'),
    archiveFilter: root.querySelector('[data-history-archive-filter]'),
    channelFilter: root.querySelector('[data-history-channel-filter]'),
    invoiceDialog: root.querySelector('[data-history-invoice-dialog]'),
    invoiceContent: root.querySelector('[data-history-invoice-content]'),
    invoiceTitle: root.querySelector('[data-history-invoice-title]'),
    invoiceSub: root.querySelector('[data-history-invoice-sub]'),
    invoicePrint: root.querySelector('[data-history-invoice-print]'),
    previous: root.querySelector('[data-history-previous]'),
    next: root.querySelector('[data-history-next]'),
    page: root.querySelector('[data-history-page]'),
    exportButton: root.querySelector('[data-history-export]'),
    unpaidCard: root.querySelector('[data-history-unpaid-card]'),
    sortButtons: [...root.querySelectorAll('[data-history-sort]')]
  };
  const initialParams = new URLSearchParams(window.location.search);
  const initialStatus = (initialParams.get('status') || '').toLowerCase().replace('cancelled', 'canceled');
  const state = {
    page: Math.max(1, Number(initialParams.get('page') || 1)),
    perPage: 50,
    query: initialParams.get('query') || '',
    status: ['paid', 'unpaid', 'canceled'].includes(initialStatus) ? initialStatus : '',
    archive: ['active', 'archived', 'all'].includes(initialParams.get('archive')) ? initialParams.get('archive') : 'active',
    channel: ['all', 'whatsapp', 'walk_in'].includes(initialParams.get('channel')) ? initialParams.get('channel') : 'all',
    orders: [],
    pagination: { page: 1, total_pages: 1, total: 0 },
    loading: false,
    sort: '',
    sortDir: 1,
    lifecycleSynced: false,
    requestController: null,
    searchTimer: 0
  };
  const currency = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });
  const integer = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
  const compactNumber = new Intl.NumberFormat('en-US', { maximumSignificantDigits: 3 });
  const dateTime = { format: (date) => new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: 'Asia/Jakarta' }).format(date).replace('Sept', 'Sep').replace(/(\d{2}):(\d{2})$/, '$1.$2') };
  const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;').replaceAll("'", '&#039;');
  const money = (value) => currency.format(Number(value || 0));
  // Compact values read in English style (Rp 41.8M); below a thousand the full amount is shorter.
  const compactMoney = (value) => {
    const amount = Number(value || 0);
    const size = Math.abs(amount);
    if (size >= 1e9) return `Rp ${compactNumber.format(amount / 1e9)}B`;
    if (size >= 1e6) return `Rp ${compactNumber.format(amount / 1e6)}M`;
    if (size >= 1e4) return `Rp ${compactNumber.format(amount / 1e3)}K`;
    return money(amount);
  };
  const dayFormat = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', timeZone: 'Asia/Jakarta' });
  const dayYearFormat = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' });
  const timeFormat = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: 'Asia/Jakarta' });
  const yearFormat = new Intl.DateTimeFormat('en-GB', { year: 'numeric', timeZone: 'Asia/Jakarta' });
  // "02 Dec 10.31", with the year only when it is not this year.
  const formatShort = (value) => {
    const parsed = value ? new Date(value) : null;
    if (!parsed || !Number.isFinite(parsed.getTime())) return '—';
    const day = yearFormat.format(parsed) === yearFormat.format(new Date()) ? dayFormat.format(parsed) : dayYearFormat.format(parsed);
    return `${day.replace('Sept', 'Sep')} ${timeFormat.format(parsed).replace(':', '.')}`;
  };
  const formatDate = (value) => {
    const parsed = value ? new Date(value) : null;
    return parsed && Number.isFinite(parsed.getTime()) ? dateTime.format(parsed) : '—';
  };
  const receiptDateFormat = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: 'Asia/Jakarta' });
  const receiptDate = (value) => {
    const parsed = value ? new Date(value) : null;
    return parsed && Number.isFinite(parsed.getTime()) ? receiptDateFormat.format(parsed).replace('Sept', 'Sep').replace(/(\d{2}):(\d{2})$/, '$1.$2') : '';
  };
  const isWalkIn = (order) => order.sales_channel === 'walk_in';
  const isCanceled = (order) => order.status === 'CANCELLED' || String(order.payment_status || '').toLowerCase() === 'canceled';
  // Fulfillment as text: Store Ops states, with walk-ins completed at the counter.
  const fulfillment = (order) => {
    if (order.status === 'CANCELLED') return { text: order.archive_impact?.restore_stock ? 'Canceled · stock returned' : 'Canceled', tone: 'is-bad' };
    if (isWalkIn(order)) return { text: 'Completed', tone: 'is-good' };
    return ({
      QUEUED: { text: 'Queued · not sent', tone: '' },
      PENDING_PUBLISH: { text: 'Sending to Store Ops', tone: '' },
      PUBLISH_FAILED: { text: 'Failed to send', tone: 'is-bad' },
      IS_LISTED: { text: 'Listed in Store Ops', tone: 'is-info' },
      IS_BEING_FULFILLED: { text: 'Packing in Store Ops', tone: '' },
      FULFILLED: { text: 'Shipped', tone: '' }
    })[order.status] || { text: String(order.status || 'Unknown').replaceAll('_', ' ').toLowerCase().replace(/^\w/, (c) => c.toUpperCase()), tone: '' };
  };
  const paymentState = (order) => {
    const status = String(order.payment_status || 'unpaid').toLowerCase();
    if (isCanceled(order)) return { key: 'canceled', text: 'Canceled', tone: 'is-bad' };
    if (status === 'paid') return { key: 'paid', text: 'Paid', tone: 'is-good' };
    return { key: 'unpaid', text: 'Unpaid', tone: 'is-warn' };
  };
  const methodLabel = (method) => ({ cash: 'cash', bank: 'bank', qris: 'QRIS', transfer: 'transfer' }[String(method || '').toLowerCase()] || String(method || ''));
  const paymentLabel = (order) => {
    const payment = paymentState(order);
    if (payment.key !== 'paid' || !order.payment_method) return payment.text.toLowerCase();
    const method = String(order.payment_method).toLowerCase();
    return method === 'cash' ? 'paid in cash' : `paid by ${method === 'bank' ? 'bank' : methodLabel(order.payment_method)}`;
  };
  const itemCountOf = (order) => Number(order.item_count || (Array.isArray(order.items) ? order.items : []).reduce((sum, item) => sum + Number(item.quantity || 0), 0));
  const totalOf = (order) => Number(order.customer_total ?? (Number(order.merchandise_total || 0) + Number(order.shipping_cost || 0)));

  const setError = (message = '') => {
    if (!refs.error) return;
    refs.error.textContent = message;
    refs.error.hidden = !message;
  };

  const syncUrl = () => {
    const params = new URLSearchParams();
    if (state.query) params.set('query', state.query);
    if (state.channel !== 'all') params.set('channel', state.channel);
    if (state.status) params.set('status', state.status);
    if (state.archive !== 'active') params.set('archive', state.archive);
    if (state.page > 1) params.set('page', String(state.page));
    const query = params.toString();
    window.history.replaceState(null, '', `${window.location.pathname}${query ? `?${query}` : ''}`);
  };

  const plural = (count, word) => `${integer.format(count)} ${word}${Number(count) === 1 ? '' : 's'}`;
  // The four tiles describe this month and the open work; they do not follow the table filters.
  const renderOverview = (overview) => {
    const set = (key, value) => { const node = root.querySelector(`[data-history-overview="${key}"]`); if (node) node.textContent = value; };
    if (!overview) {
      ['month_orders', 'month_total', 'unpaid_amount', 'queued'].forEach((key) => set(key, '—'));
      ['month_split', 'unpaid_count'].forEach((key) => set(key, 'Not available'));
      refs.unpaidCard?.classList.remove('is-warn');
      return;
    }
    const month = overview.month || {};
    set('month_orders', integer.format(Number(month.orders || 0)));
    set('month_split', `WhatsApp ${integer.format(Number(month.whatsapp || 0))} · walk-in ${integer.format(Number(month.walk_in || 0))}`);
    set('month_total', compactMoney(month.customer_total));
    const unpaidCount = Number(overview.unpaid?.count || 0);
    set('unpaid_amount', compactMoney(overview.unpaid?.amount));
    set('unpaid_count', `${plural(unpaidCount, 'order')} waiting`);
    refs.unpaidCard?.classList.toggle('is-warn', unpaidCount > 0);
    if (refs.unpaidCard) refs.unpaidCard.title = unpaidCount > 0 ? `${money(overview.unpaid?.amount)} still to collect` : '';
    set('queued', integer.format(Number(overview.queued || 0)));
  };

  const emptyRow = (title, text) => `<tr class="ed-sales-empty-row"><td colspan="9"><div class="ed-sales-empty"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2M8.5 11h5"/></svg><strong>${escapeHtml(title)}</strong>${text ? `<span>${escapeHtml(text)}</span>` : ''}</div></td></tr>`;

  // Column sorting re-orders the rows on this page, like the board's table.
  const sortValue = {
    order: (order) => String(order.order_id || ''),
    customer: (order) => String(order.customer?.name || '').toLowerCase(),
    fulfillment: (order) => fulfillment(order).text,
    items: itemCountOf,
    merchandise: (order) => Number(order.merchandise_total || 0),
    shipping: (order) => Number(order.shipping_cost || 0),
    total: totalOf,
    payment: (order) => paymentState(order).text,
    created: (order) => Date.parse(order.created_at || '') || 0
  };
  const sortedOrders = (orders) => {
    const read = sortValue[state.sort];
    if (!read) return orders;
    return [...orders].sort((left, right) => {
      const a = read(left);
      const b = read(right);
      const order = typeof a === 'number' && typeof b === 'number' ? a - b : String(a).localeCompare(String(b), 'id');
      return -order * state.sortDir;
    });
  };
  const renderSort = () => refs.sortButtons.forEach((button) => {
    const active = button.dataset.historySort === state.sort;
    button.closest('th')?.setAttribute('aria-sort', active ? (state.sortDir > 0 ? 'descending' : 'ascending') : 'none');
    button.classList.toggle('is-active', active);
    button.classList.toggle('is-up', active && state.sortDir < 0);
  });

  const renderOrders = (orders = []) => {
    if (!refs.body) return;
    if (!orders.length) {
      const filtered = state.channel !== 'all' || state.status || state.archive !== 'active';
      refs.body.innerHTML = state.query
        ? emptyRow(`Nothing matches “${state.query}”`, 'Try an order ID, customer name or SKU.')
        : filtered ? emptyRow('No orders match these filters', 'Try another channel, status or record view.') : emptyRow('No records yet', 'Direct orders and walk-in sales appear here.');
      return;
    }
    refs.body.innerHTML = sortedOrders(orders).map((order) => {
      const itemCount = itemCountOf(order);
      const isCounter = order.source === 'counter';
      const url = isCounter ? `?invoice=${encodeURIComponent(order.order_id)}` : `../whatsapp-order/?order=${encodeURIComponent(order.order_id)}`;
      const channelLabel = isWalkIn(order) ? 'Walk-in' : 'WhatsApp';
      const contact = order.customer?.phone || 'No phone';
      const name = order.customer?.name || (isWalkIn(order) ? 'Counter sale' : 'Customer');
      const state = fulfillment(order);
      const payment = paymentState(order);
      const paymentTitle = payment.key === 'paid' && order.payment_method ? paymentLabel(order).replace(/^p/, 'P') : (order.pay_later && payment.key === 'unpaid' ? 'Pay later' : '');
      const shipping = isWalkIn(order) && !Number(order.shipping_cost || 0) ? '<span class="is-dim">—</span>' : escapeHtml(money(order.shipping_cost));
      return `<tr class="whatsapp-history-row${isCanceled(order) ? ' is-canceled' : ''}${order.archived ? ' is-archived' : ''}" tabindex="0" data-order-url="${escapeHtml(url)}" ${isCounter ? `data-counter-invoice="${escapeHtml(order.order_id)}"` : ''} aria-label="Open ${escapeHtml(order.order_id)}">
        <td class="is-order"><a href="${escapeHtml(url)}">${escapeHtml(order.order_id)}</a><small>${escapeHtml(`${channelLabel}${order.archived ? ' · Archived' : ''}`)}</small></td>
        <td class="is-customer"><span class="whatsapp-history-name">${escapeHtml(name)}</span><small>${escapeHtml(contact)}</small></td>
        <td class="is-status" data-label="Fulfillment"><span class="whatsapp-history-status ${escapeHtml(String(order.status || 'unknown').toLowerCase().replaceAll('_', '-'))} ${state.tone}">${escapeHtml(state.text)}</span></td>
        <td class="is-items" data-label="Items">${escapeHtml(plural(itemCount, 'item'))}</td>
        <td class="is-num" data-label="Merchandise">${escapeHtml(money(order.merchandise_total))}</td>
        <td class="is-num" data-label="Shipping">${shipping}</td>
        <td class="is-num is-total" data-label="Customer total"><strong>${escapeHtml(money(totalOf(order)))}</strong></td>
        <td class="whatsapp-history-payment-cell" data-label="Payment"><span class="ed-pill ${payment.tone} whatsapp-history-payment-status is-${payment.key}"${paymentTitle ? ` title="${escapeHtml(paymentTitle)}"` : ''}>${escapeHtml(payment.text)}</span></td>
        <td class="is-date" data-label="Created"><time datetime="${escapeHtml(order.created_at || '')}" title="${escapeHtml(formatDate(order.created_at))}">${escapeHtml(formatShort(order.created_at))}</time></td>
      </tr>`;
    }).join('');
  };

  const recordWord = () => ({ active: 'active orders', archived: 'archived orders', all: 'orders' }[state.archive] || 'orders');
  const renderPagination = () => {
    const pagination = state.pagination;
    if (refs.page) {
      refs.page.textContent = `${integer.format(pagination.page)} / ${integer.format(pagination.total_pages)}`;
      refs.page.setAttribute('aria-label', `Page ${pagination.page} of ${pagination.total_pages}`);
    }
    root.classList.toggle('is-loading', state.loading);
    refs.body?.closest('table')?.setAttribute('aria-busy', state.loading ? 'true' : 'false');
    if (refs.previous) refs.previous.disabled = state.loading || pagination.page <= 1;
    if (refs.next) refs.next.disabled = state.loading || pagination.page >= pagination.total_pages;
  };

  const loadHistory = async () => {
    state.requestController?.abort();
    const controller = new AbortController();
    state.requestController = controller;
    state.loading = true;
    setError();
    if (refs.status) refs.status.textContent = 'Loading orders…';
    renderPagination();
    const params = new URLSearchParams({
      action: 'history', include_walk_ins: '1', page: String(state.page), per_page: String(state.perPage)
    });
    if (!state.lifecycleSynced) params.set('sync_lifecycle', '1');
    if (state.query) params.set('query', state.query);
    if (state.channel !== 'all') params.set('channel', state.channel);
    if (state.status) params.set('status', state.status);
    params.set('archive', state.archive);
    try {
      const response = await fetch(`${endpoint}?${params}`, {
        credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
        headers: { Accept: 'application/json' }
      });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok || !payload.ok) throw new Error(payload.error || 'Unable to load direct order history.');
      state.lifecycleSynced = true;
      state.pagination = payload.pagination || state.pagination;
      state.page = Number(state.pagination.page || 1);
      renderOverview(payload.overview || null);
      state.orders = Array.isArray(payload.orders) ? payload.orders : [];
      renderOrders(state.orders);
      if (refs.status) refs.status.textContent = `${integer.format(state.orders.length)} of ${integer.format(state.pagination.total || 0)} ${recordWord()}`;
      if (payload.warnings?.length) {
        setError(payload.warnings.join(' '));
        if (refs.status) refs.status.textContent += ' · Partial results';
      }
      syncUrl();
    } catch (error) {
      if (error?.name !== 'AbortError') {
        setError(error instanceof Error ? error.message : 'Unable to load direct order history.');
        if (refs.status) refs.status.textContent = 'History unavailable';
        if (!state.orders.length && refs.body) refs.body.innerHTML = emptyRow('Direct orders could not be loaded', 'Check the message above, then change a filter or reload to try again.');
        if (!state.orders.length) renderOverview(null);
      }
    } finally {
      if (state.requestController === controller) {
        state.loading = false;
        renderPagination();
      }
    }
  };

  if (refs.channelFilter) refs.channelFilter.value = state.channel;
  refs.channelFilter?.addEventListener('change', () => {
    state.channel = refs.channelFilter.value;
    state.page = 1;
    loadHistory();
  });
  if (refs.search) refs.search.value = state.query;
  // The full hint does not fit the search box on the narrowest phones.
  const narrowSearch = window.matchMedia('(max-width: 400px)');
  const fullPlaceholder = refs.search?.placeholder || '';
  const syncPlaceholder = () => { if (refs.search) refs.search.placeholder = narrowSearch.matches ? 'Order, customer, phone, SKU' : fullPlaceholder; };
  syncPlaceholder();
  narrowSearch.addEventListener?.('change', syncPlaceholder);
  if (refs.statusFilter) refs.statusFilter.value = state.status;
  if (refs.archiveFilter) refs.archiveFilter.value = state.archive;
  refs.search?.addEventListener('input', () => {
    window.clearTimeout(state.searchTimer);
    state.searchTimer = window.setTimeout(() => {
      state.query = refs.search.value.trim();
      state.page = 1;
      loadHistory();
    }, 300);
  });
  refs.statusFilter?.addEventListener('change', () => {
    state.status = refs.statusFilter.value;
    state.page = 1;
    loadHistory();
  });
  refs.archiveFilter?.addEventListener('change', () => {
    state.archive = refs.archiveFilter.value;
    state.page = 1;
    loadHistory();
  });
  refs.previous?.addEventListener('click', () => {
    if (state.page <= 1 || state.loading) return;
    state.page -= 1;
    loadHistory();
  });
  refs.next?.addEventListener('click', () => {
    if (state.page >= state.pagination.total_pages || state.loading) return;
    state.page += 1;
    loadHistory();
  });
  refs.sortButtons.forEach((button) => button.addEventListener('click', () => {
    const key = button.dataset.historySort || '';
    state.sortDir = state.sort === key ? -state.sortDir : 1;
    state.sort = key;
    renderSort();
    renderOrders(state.orders);
  }));
  let invoiceRequest = null;
  const openInvoice = async (number) => {
    invoiceRequest?.abort();
    const controller = new AbortController();
    invoiceRequest = controller;
    if (refs.invoiceTitle) refs.invoiceTitle.textContent = 'Walk-in receipt';
    if (refs.invoiceSub) refs.invoiceSub.textContent = 'Loading receipt…';
    if (refs.invoicePrint) refs.invoicePrint.hidden = true;
    refs.invoiceContent.innerHTML = '<div class="ed-sales-dialog-loading" role="status"><span class="ed-spin" aria-hidden="true"></span>Loading receipt…</div>';
    refs.invoiceDialog.showModal();
    try {
      const params = new URLSearchParams({ action: 'walk_in_invoice', invoice: number });
      const response = await fetch(`${endpoint}?${params}`, { credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
      const payload = await response.json();
      if (!response.ok || !payload.ok) throw new Error(payload.error || 'Receipt could not be loaded.');
      const invoice = payload.invoice;
      const lines = invoice.items || [];
      const lineDiscount = lines.reduce((sum, item) => sum + Number(item.discount_total || 0), 0);
      const orderDiscount = Math.max(0, Number(invoice.discount_total || 0) - lineDiscount);
      if (refs.invoiceTitle) refs.invoiceTitle.textContent = `Receipt ${invoice.order_id}`;
      if (refs.invoiceSub) refs.invoiceSub.textContent = [invoice.customer?.name || 'Walk-in customer', receiptDate(invoice.created_at), paymentLabel(invoice)].join(' · ');
      if (refs.invoicePrint) refs.invoicePrint.hidden = false;
      const sums = [
        ['Merchandise after discounts', money(Number(invoice.merchandise_total || 0) + orderDiscount)],
        ...(orderDiscount > 0 ? [['Order discount', `− ${money(orderDiscount)}`]] : []),
        ['Shipping', money(invoice.shipping_cost)],
        ...(Number(invoice.tax || 0) > 0 ? [['Tax', money(invoice.tax)]] : [])
      ];
      refs.invoiceContent.innerHTML = `
        <div class="whatsapp-history-table-wrap ed-sales-receipt-wrap"><table class="ed-sales-receipt-table"><thead><tr><th>Product</th><th class="is-num">Qty</th><th class="is-num">Unit price</th><th class="is-num">Discount</th><th class="is-num">Total</th></tr></thead>
        <tbody>${lines.length ? lines.map(item => `<tr><td data-label="Product">${escapeHtml(item.product_name || item.sku)}</td><td class="is-num" data-label="Qty">${escapeHtml(integer.format(item.quantity))}</td><td class="is-num" data-label="Unit price">${escapeHtml(money(item.unit_price))}</td><td class="is-num is-discount" data-label="Discount">${Number(item.discount_total || 0) > 0 ? escapeHtml(money(item.discount_total)) : '—'}</td><td class="is-num" data-label="Total">${escapeHtml(money(item.line_total))}</td></tr>`).join('') : '<tr><td colspan="5" class="is-dim">No product lines were stored for this receipt.</td></tr>'}</tbody></table></div>
        <dl class="whatsapp-history-invoice-totals ed-sales-totals">${sums.map(([label, value]) => `<div><dt>${escapeHtml(label)}</dt><dd>${escapeHtml(value)}</dd></div>`).join('')}<div class="is-total"><dt>Customer total</dt><dd>${escapeHtml(money(totalOf(invoice)))}</dd></div></dl>`;
    } catch (error) {
      if (error.name !== 'AbortError') refs.invoiceContent.innerHTML = `<p class="admin-form-error ed-sales-alert" role="alert">${escapeHtml(error.message || 'Receipt could not be loaded.')}</p>`;
    }
  };
  refs.invoicePrint?.addEventListener('click', () => window.print());
  refs.invoiceDialog?.addEventListener('close', () => invoiceRequest?.abort());
  refs.body?.addEventListener('click', (event) => {
    const counter = event.target.closest('[data-counter-invoice]');
    if (counter) {
      if ((event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) && event.target.closest('a')) return;
      event.preventDefault();
      openInvoice(counter.dataset.counterInvoice);
      return;
    }
    if (event.target.closest('a, button')) return;
    const row = event.target.closest('[data-order-url]');
    if (row?.dataset.orderUrl) window.location.href = row.dataset.orderUrl;
  });
  refs.body?.addEventListener('keydown', (event) => {
    if (!['Enter', ' '].includes(event.key)) return;
    if (event.target.closest('button')) return;
    const counter = event.target.closest('[data-counter-invoice]');
    if (counter) { event.preventDefault(); openInvoice(counter.dataset.counterInvoice); return; }
    const row = event.target.closest('[data-order-url]');
    if (!row?.dataset.orderUrl) return;
    event.preventDefault();
    window.location.href = row.dataset.orderUrl;
  });

  // Export every record that matches the current filters, read page by page from the history API.
  const csvCell = (value) => {
    let text = value === null || value === undefined ? '' : String(value);
    // Keep spreadsheet apps from running a customer-typed value as a formula.
    if (/^[=@\t\r]/.test(text) || (/^[+-]/.test(text) && !/^[+-]?[\d\s().-]+$/.test(text))) text = `'${text}`;
    return /[",\r\n]/.test(text) ? `"${text.replaceAll('"', '""')}"` : text;
  };
  const csvRows = (rows) => '\ufeff' + rows.map((row) => row.map(csvCell).join(',')).join('\r\n') + '\r\n';
  const download = (text, filename) => {
    const url = URL.createObjectURL(new Blob([text], { type: 'text/csv;charset=utf-8' }));
    const link = Object.assign(document.createElement('a'), { href: url, download: filename });
    document.body.append(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  };
  let exporting = false;
  const exportCsv = async () => {
    if (exporting || !refs.exportButton) return;
    exporting = true;
    const label = refs.exportButton.querySelector('span');
    refs.exportButton.disabled = true;
    refs.exportButton.setAttribute('aria-busy', 'true');
    setError();
    const orders = [];
    try {
      for (let page = 1, totalPages = 1; page <= totalPages; page += 1) {
        if (label) label.textContent = totalPages > 1 ? `Exporting ${page} / ${totalPages}…` : 'Exporting…';
        const params = new URLSearchParams({ action: 'history', include_walk_ins: '1', page: String(page), per_page: '100', archive: state.archive });
        if (state.query) params.set('query', state.query);
        if (state.channel !== 'all') params.set('channel', state.channel);
        if (state.status) params.set('status', state.status);
        const response = await fetch(`${endpoint}?${params}`, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok || !payload.ok) throw new Error(payload.error || 'Direct orders could not be exported.');
        // A partial source would make the file look complete when it is not.
        if (payload.warnings?.length) throw new Error(`${payload.warnings.join(' ')} The export was not created.`);
        totalPages = Number(payload.pagination?.total_pages || 1);
        orders.push(...(Array.isArray(payload.orders) ? payload.orders : []));
      }
      const header = ['Order ID', 'Channel', 'Customer', 'Phone', 'Address', 'Fulfillment', 'Items', 'Merchandise', 'Discount', 'Shipping', 'Tax', 'Customer total', 'Payment status', 'Payment method', 'Pay later', 'Created', 'Archived at'];
      const rows = orders.map((order) => {
        const isCounter = order.source === 'counter';
        const channel = order.sales_channel === 'walk_in' ? (isCounter ? 'Walk-in (counter)' : 'Walk-in') : 'WhatsApp';
        const total = order.customer_total ?? (Number(order.merchandise_total || 0) + Number(order.shipping_cost || 0));
        return [
          order.order_id, channel, order.customer?.name || '', order.customer?.phone || '', order.customer?.address || '',
          fulfillment(order).text, Number(order.item_count || 0), Number(order.merchandise_total || 0), Number(order.discount_total || 0),
          Number(order.shipping_cost || 0), order.tax ?? '', Number(total || 0), String(order.payment_status || 'unpaid'),
          order.payment_method || '', order.pay_later ? 'Yes' : 'No', order.created_at || '', order.archived ? (order.archived_at || 'Yes') : ''
        ];
      });
      const stamp = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(new Date());
      download(csvRows([header, ...rows]), `direct-orders-${state.archive}-${stamp}.csv`);
      if (refs.status) refs.status.textContent = `${integer.format(orders.length)} order${orders.length === 1 ? '' : 's'} exported`;
    } catch (error) {
      setError(error instanceof Error ? error.message : 'Direct orders could not be exported.');
    } finally {
      exporting = false;
      refs.exportButton.disabled = false;
      refs.exportButton.removeAttribute('aria-busy');
      if (label) label.textContent = 'Export CSV';
    }
  };
  refs.exportButton?.addEventListener('click', exportCsv);

  loadHistory();
  if (initialParams.get('invoice')) openInvoice(initialParams.get('invoice'));
});
