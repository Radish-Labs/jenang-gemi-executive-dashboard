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
    paymentDialog: root.querySelector('[data-history-payment-dialog]'),
    paymentForm: root.querySelector('[data-history-payment-form]'),
    paymentOrderId: root.querySelector('[data-history-payment-id]'),
    paymentAmount: root.querySelector('[data-history-payment-amount]'),
    paymentError: root.querySelector('[data-history-payment-error]'),
    paymentCancel: root.querySelector('[data-history-payment-cancel]'),
    paymentConfirm: root.querySelector('[data-history-payment-confirm]'),
    archiveDialog: root.querySelector('[data-history-archive-dialog]'),
    archiveForm: root.querySelector('[data-history-archive-form]'),
    archiveOrderId: root.querySelector('[data-history-archive-id]'),
    archiveError: root.querySelector('[data-history-archive-error]'),
    archiveCancel: root.querySelector('[data-history-archive-cancel]'),
    archiveConfirm: root.querySelector('[data-history-archive-confirm]')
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
    paymentSaving: false,
    paymentOrderId: '',
    archiveSaving: false,
    archiveOrderId: '',
    lifecycleSynced: false,
    requestController: null,
    searchTimer: 0
  };
  const currency = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });
  const integer = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
  const dateTime = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta'
  });
  const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;').replaceAll("'", '&#039;');
  const money = (value) => currency.format(Number(value || 0));
  const dayFormat = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', timeZone: 'Asia/Jakarta' });
  const dayYearFormat = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' });
  const timeFormat = new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' });
  const formatShort = (value) => {
    const parsed = value ? new Date(value) : null;
    if (!parsed || !Number.isFinite(parsed.getTime())) return { day: '—', time: '' };
    const day = parsed.getFullYear() === new Date().getFullYear() ? dayFormat.format(parsed) : dayYearFormat.format(parsed);
    return { day, time: timeFormat.format(parsed) };
  };
  const formatDate = (value) => {
    const parsed = value ? new Date(value) : null;
    return parsed && Number.isFinite(parsed.getTime()) ? dateTime.format(parsed) : '—';
  };
  const statusLabel = (status) => ({
    QUEUED: 'Queued', PENDING_PUBLISH: 'Sending', PUBLISH_FAILED: 'Needs retry', IS_LISTED: 'Listed',
    IS_BEING_FULFILLED: 'Processing', FULFILLED: 'Fulfilled', CANCELLED: 'Canceled'
  }[status] || String(status || 'Unknown').replaceAll('_', ' '));
  const statusClass = (status) => String(status || 'unknown').toLowerCase().replaceAll('_', '-');
  const paymentLabel = (order) => {
    const status = String(order.payment_status || 'unpaid').toLowerCase();
    const method = { cash: 'Cash', bank: 'Bank' }[String(order.payment_method || '').toLowerCase()] || String(order.payment_method || '');
    if (status === 'paid') return `Paid${method ? ` · ${method}` : ''}`;
    if (status === 'canceled') return 'Canceled';
    return order.pay_later ? 'Pay later' : 'Unpaid';
  };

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

  const renderSummary = (summary = {}) => {
    root.querySelectorAll('[data-history-summary]').forEach((node) => {
      const key = node.dataset.historySummary || '';
      node.textContent = ['customer_total', 'discount_total', 'merchandise_total', 'shipping_total'].includes(key)
        ? money(summary[key])
        : integer.format(Number(summary[key] || 0));
    });
  };

  const statusTone = (status) => ({
    QUEUED: 'is-muted', PENDING_PUBLISH: 'is-muted', PUBLISH_FAILED: 'is-bad', IS_LISTED: 'is-info',
    IS_BEING_FULFILLED: '', FULFILLED: 'is-good', CANCELLED: 'is-bad'
  }[status] ?? '');
  const archiveIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M5 7l1 13h12l1-13M9 11h6M8 4h8l1 3H7l1-3Z"/></svg>';
  const emptyRow = (title, text) => `<tr class="ed-sales-empty-row"><td colspan="10"><div class="ed-sales-empty"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2M8.5 11h5"/></svg><strong>${escapeHtml(title)}</strong><span>${escapeHtml(text)}</span></div></td></tr>`;

  const renderOrders = (orders = []) => {
    if (!refs.body) return;
    if (!orders.length) {
      refs.body.innerHTML = emptyRow('No direct orders match these filters.', 'Try another channel, status or search, or switch Records to All.');
      return;
    }
    refs.body.innerHTML = orders.map((order) => {
      const items = Array.isArray(order.items) ? order.items : [];
      const itemCount = Number(order.item_count || items.reduce((sum, item) => sum + Number(item.quantity || 0), 0));
      const isCounter = order.source === 'counter';
      const url = isCounter ? `?invoice=${encodeURIComponent(order.order_id)}` : `../whatsapp-order/?order=${encodeURIComponent(order.order_id)}`;
      const channelLabel = order.sales_channel === 'walk_in' ? (isCounter ? 'Walk-in · Counter' : 'Walk-in') : 'WhatsApp';
      const contact = order.customer?.phone || order.customer?.address || 'No contact details';
      const paymentStatus = String(order.payment_status || 'unpaid').toLowerCase();
      const canConfirmPayment = order.pay_later === true
        && order.can_confirm_payment === true
        && paymentStatus === 'unpaid';
      const paymentTone = { paid: 'is-good', unpaid: 'is-warn', canceled: 'is-bad' }[paymentStatus] || '';
      const payment = `<span class="ed-pill ${paymentTone} whatsapp-history-payment-status is-${escapeHtml(paymentStatus)}">${escapeHtml(paymentLabel(order))}</span>`;
      const payAction = canConfirmPayment
        ? `<button type="button" class="ed-btn is-small whatsapp-history-pay-btn" data-history-confirm-payment="${escapeHtml(order.order_id)}">Mark paid</button>`
        : '';
      const archiveAction = order.can_archive === true
        ? `<button type="button" class="ed-sales-icon-btn whatsapp-history-icon-btn is-archive" data-history-archive="${escapeHtml(order.order_id)}" aria-label="Archive ${escapeHtml(order.order_id)}" title="Archive order">${archiveIcon}</button>`
        : order.archived ? `<span class="ed-sales-icon-mark whatsapp-history-archived-mark" title="Archived ${escapeHtml(formatDate(order.archived_at))}" role="img" aria-label="Archived">${archiveIcon}</span>` : '';
      const total = order.customer_total ?? (Number(order.merchandise_total || 0) + Number(order.shipping_cost || 0));
      const discount = Number(order.discount_total || 0);
      return `<tr class="whatsapp-history-row${paymentStatus === 'canceled' || order.status === 'CANCELLED' ? ' is-canceled' : ''}${order.archived ? ' is-archived' : ''}" tabindex="0" role="link" data-order-url="${escapeHtml(url)}" ${isCounter ? `data-counter-invoice="${escapeHtml(order.order_id)}"` : ''} aria-label="Open ${escapeHtml(order.order_id)}">
        <td class="is-order"><a href="${escapeHtml(url)}"><strong>${escapeHtml(order.order_id)}</strong></a><small>${escapeHtml(`${channelLabel}${order.archived ? ` · Archived ${formatDate(order.archived_at)}` : order.label_original_name ? ` · ${order.label_original_name}` : ''}`)}</small></td>
        <td class="is-customer"><strong>${escapeHtml(order.customer?.name || (order.sales_channel === 'walk_in' ? 'Walk-in customer' : 'Customer'))}</strong><small>${escapeHtml(contact)}</small></td>
        <td class="is-status" data-label="Fulfillment"><span class="whatsapp-history-status ${escapeHtml(statusClass(order.status))} ${statusTone(order.status)}">${escapeHtml(statusLabel(order.status))}</span></td>
        <td class="is-num" data-label="Items">${escapeHtml(integer.format(itemCount))}</td>
        <td class="is-num" data-label="Merchandise"><strong>${escapeHtml(money(order.merchandise_total))}</strong>${discount > 0 ? `<small title="Discount">−${escapeHtml(money(discount))}</small>` : ''}</td>
        <td class="is-num" data-label="Shipping">${order.sales_channel === 'walk_in' && !Number(order.shipping_cost || 0) ? '<span class="is-dim">—</span>' : escapeHtml(money(order.shipping_cost))}</td>
        <td class="is-num is-total" data-label="Customer total"><strong>${escapeHtml(money(total))}</strong></td>
        <td class="whatsapp-history-payment-cell" data-label="Payment">${payment}</td>
        <td class="is-date" data-label="Created"><time datetime="${escapeHtml(order.created_at || '')}" title="${escapeHtml(formatDate(order.created_at))}">${escapeHtml(formatShort(order.created_at).day)}<small>${escapeHtml(formatShort(order.created_at).time)}</small></time></td>
        <td class="is-actions"><span class="whatsapp-history-row-actions">${payAction}${archiveAction}</span></td>
      </tr>`;
    }).join('');
  };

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
      renderSummary(payload.summary || {});
      state.orders = Array.isArray(payload.orders) ? payload.orders : [];
      renderOrders(state.orders);
      if (refs.status) refs.status.textContent = `${integer.format(state.pagination.total || 0)} order${Number(state.pagination.total || 0) === 1 ? '' : 's'} found`;
      if (payload.warnings?.length) {
        setError(payload.warnings.join(' '));
        if (refs.status) refs.status.textContent += ' · Partial results';
      }
      syncUrl();
    } catch (error) {
      if (error?.name !== 'AbortError') {
        setError(error instanceof Error ? error.message : 'Unable to load direct order history.');
        if (refs.status) refs.status.textContent = 'History unavailable';
        if (!state.orders.length && refs.body) refs.body.innerHTML = emptyRow('Direct orders could not be loaded.', 'Check the message above, then change a filter or reload to try again.');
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
  const closePaymentDialog = () => {
    if (state.paymentSaving) return;
    state.paymentOrderId = '';
    refs.paymentDialog?.close?.();
  };
  const openPaymentDialog = (orderId) => {
    const order = state.orders.find((item) => String(item.order_id || '') === orderId);
    if (!order || order.pay_later !== true || order.can_confirm_payment !== true) return;
    state.paymentOrderId = orderId;
    if (refs.paymentOrderId) refs.paymentOrderId.textContent = orderId;
    if (refs.paymentAmount) {
      const amount = order.customer_total ?? (Number(order.merchandise_total || 0) + Number(order.shipping_cost || 0));
      refs.paymentAmount.textContent = amount > 0 ? money(amount) : 'This order';
    }
    if (refs.paymentError) {
      refs.paymentError.textContent = '';
      refs.paymentError.hidden = true;
    }
    const bank = refs.paymentForm?.querySelector('input[name="payment_method"][value="bank"]');
    if (bank instanceof HTMLInputElement) bank.checked = true;
    refs.paymentDialog?.showModal?.();
    if (bank instanceof HTMLInputElement) bank.focus({ preventScroll: true });
  };
  const confirmPayment = async () => {
    const orderId = state.paymentOrderId;
    const method = refs.paymentForm?.querySelector('input[name="payment_method"]:checked')?.value || '';
    if (!orderId || !method || state.paymentSaving) return;
    state.paymentSaving = true;
    if (refs.paymentConfirm) {
      refs.paymentConfirm.disabled = true;
      refs.paymentConfirm.textContent = 'Confirming…';
    }
    try {
      const response = await fetch(`${endpoint}?action=confirm_payment`, {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ order_id: orderId, payment_method: method })
      });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok || !payload.ok) throw new Error(payload.error || 'Payment could not be confirmed.');
      const paidOrder = payload.order || {};
      state.orders = state.orders.map((order) => String(order.order_id || '') === orderId
        ? { ...order, ...paidOrder, payment_status: 'paid', can_confirm_payment: false }
        : order);
      renderOrders(state.orders);
      state.paymentOrderId = '';
      refs.paymentDialog?.close?.();
      window.refreshDirectOrderUnpaidIndicator?.();
      if (state.status) await loadHistory();
    } catch (error) {
      if (refs.paymentError) {
        refs.paymentError.textContent = error instanceof Error ? error.message : 'Payment could not be confirmed.';
        refs.paymentError.hidden = false;
      }
    } finally {
      state.paymentSaving = false;
      if (refs.paymentConfirm) {
        refs.paymentConfirm.disabled = false;
        refs.paymentConfirm.textContent = 'Confirm paid';
      }
    }
  };
  refs.paymentCancel?.addEventListener('click', closePaymentDialog);
  refs.paymentForm?.addEventListener('submit', (event) => {
    event.preventDefault();
    confirmPayment();
  });
  const closeArchiveDialog = () => {
    if (state.archiveSaving) return;
    state.archiveOrderId = '';
    refs.archiveDialog?.close?.();
  };
  const openArchiveDialog = (orderId) => {
    const order = state.orders.find((item) => String(item.order_id || '') === orderId);
    if (!order || order.can_archive !== true) return;
    state.archiveOrderId = orderId;
    if (refs.archiveOrderId) refs.archiveOrderId.textContent = orderId;
    if (refs.archiveError) {
      refs.archiveError.textContent = '';
      refs.archiveError.hidden = true;
    }
    const charts = refs.archiveForm?.querySelector('input[name="hide_charts"]');
    const financials = refs.archiveForm?.querySelector('input[name="hide_financials"]');
    const stock = refs.archiveForm?.querySelector('input[name="restore_stock"]');
    if (charts instanceof HTMLInputElement) charts.checked = true;
    if (financials instanceof HTMLInputElement) financials.checked = true;
    if (stock instanceof HTMLInputElement) {
      // Walk-ins never take stock out, so there is nothing to redeem.
      const canRestore = order.can_restore_stock !== false;
      stock.checked = false;
      stock.disabled = !canRestore;
      const option = stock.closest('label');
      if (option) {
        option.classList.toggle('is-disabled', !canRestore);
        option.title = canRestore ? '' : 'Walk-in orders never take stock out, so there is no stock to redeem.';
        const hint = option.querySelector('small[data-default-text]');
        if (hint) hint.textContent = canRestore ? hint.dataset.defaultText : 'Walk-in orders never take stock out, so there is no stock to redeem.';
      }
    }
    refs.archiveDialog?.showModal?.();
  };
  const archiveOrder = async () => {
    const orderId = state.archiveOrderId;
    if (!orderId || state.archiveSaving) return;
    const checked = (name) => refs.archiveForm?.querySelector(`input[name="${name}"]`)?.checked === true;
    state.archiveSaving = true;
    if (refs.archiveConfirm) {
      refs.archiveConfirm.disabled = true;
      refs.archiveConfirm.textContent = 'Archiving…';
    }
    try {
      const response = await fetch(`${endpoint}?action=archive`, {
        method: 'POST', credentials: 'same-origin', cache: 'no-store',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({
          order_id: orderId,
          hide_charts: checked('hide_charts'),
          hide_financials: checked('hide_financials'),
          restore_stock: checked('restore_stock')
        })
      });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok || !payload.ok) throw new Error(payload.error || 'Order could not be archived.');
      state.archiveOrderId = '';
      refs.archiveDialog?.close?.();
      window.refreshDirectOrderUnpaidIndicator?.();
      await loadHistory();
    } catch (error) {
      if (refs.archiveError) {
        refs.archiveError.textContent = error instanceof Error ? error.message : 'Order could not be archived.';
        refs.archiveError.hidden = false;
      }
    } finally {
      state.archiveSaving = false;
      if (refs.archiveConfirm) {
        refs.archiveConfirm.disabled = false;
        refs.archiveConfirm.textContent = 'Archive order';
      }
    }
  };
  refs.archiveCancel?.addEventListener('click', closeArchiveDialog);
  refs.archiveForm?.addEventListener('submit', (event) => {
    event.preventDefault();
    archiveOrder();
  });
  let invoiceRequest = null;
  const openInvoice = async (number) => {
    invoiceRequest?.abort();
    const controller = new AbortController();
    invoiceRequest = controller;
    if (refs.invoiceTitle) refs.invoiceTitle.textContent = 'Walk-in receipt';
    if (refs.invoiceSub) refs.invoiceSub.textContent = number;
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
      if (refs.invoiceTitle) refs.invoiceTitle.innerHTML = `Receipt <span class="mono">${escapeHtml(invoice.order_id)}</span>`;
      if (refs.invoiceSub) refs.invoiceSub.textContent = [invoice.customer?.name || 'Walk-in customer', formatDate(invoice.created_at), paymentLabel(invoice)].join(' · ');
      if (refs.invoicePrint) refs.invoicePrint.hidden = false;
      refs.invoiceContent.innerHTML = `
        <div class="whatsapp-history-table-wrap ed-sales-receipt-wrap"><table class="ed-sales-receipt-table"><thead><tr><th>Product</th><th class="is-num">Qty</th><th class="is-num">Unit price</th><th class="is-num">Discount</th><th class="is-num">Total</th></tr></thead>
        <tbody>${lines.length ? lines.map(item => `<tr><td data-label="Product"><strong>${escapeHtml(item.product_name)}</strong><small class="mono">${escapeHtml(item.sku)}</small></td><td class="is-num" data-label="Qty">${escapeHtml(integer.format(item.quantity))}</td><td class="is-num" data-label="Unit price">${escapeHtml(money(item.unit_price))}</td><td class="is-num" data-label="Discount">${Number(item.discount_total || 0) > 0 ? escapeHtml(money(item.discount_total)) : '<span class="is-dim">—</span>'}</td><td class="is-num" data-label="Total"><strong>${escapeHtml(money(item.line_total))}</strong></td></tr>`).join('') : '<tr><td colspan="5" class="is-dim">No product lines were stored for this receipt.</td></tr>'}</tbody></table></div>
        <dl class="whatsapp-history-invoice-totals ed-sales-totals"><div><dt>Merchandise after discounts</dt><dd>${escapeHtml(money(invoice.merchandise_total))}</dd></div><div><dt>Shipping</dt><dd>${escapeHtml(money(invoice.shipping_cost))}</dd></div><div><dt>Tax</dt><dd>${escapeHtml(money(invoice.tax))}</dd></div><div class="is-total"><dt>Customer total</dt><dd><strong>${escapeHtml(money(invoice.customer_total))}</strong></dd></div></dl>`;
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
    const paymentButton = event.target.closest('[data-history-confirm-payment]');
    if (paymentButton) {
      openPaymentDialog(paymentButton.dataset.historyConfirmPayment || '');
      return;
    }
    const archiveButton = event.target.closest('[data-history-archive]');
    if (archiveButton) {
      openArchiveDialog(archiveButton.dataset.historyArchive || '');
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
          statusLabel(order.status), Number(order.item_count || 0), Number(order.merchandise_total || 0), Number(order.discount_total || 0),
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
