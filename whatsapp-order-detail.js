document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-whatsapp-order-detail]');
  if (!root) return;

  const endpoint = root.dataset.endpoint || '../api/whatsapp-orders/';
  const invoicePrinterUrl = root.dataset.invoicePrinterUrl || 'https://store.jenanggemi.com/invoice-printer/';
  const orderId = new URLSearchParams(window.location.search).get('order')?.trim() || '';
  const refs = {
    loading: root.querySelector('[data-detail-loading]'),
    content: root.querySelector('[data-detail-content]'),
    error: root.querySelector('[data-detail-error]'),
    items: root.querySelector('[data-detail-items]'),
    editQuantities: root.querySelector('[data-detail-edit-quantities]'),
    quantityForm: root.querySelector('[data-detail-quantity-form]'),
    quantityActions: root.querySelector('[data-detail-quantity-actions]'),
    quantityNote: root.querySelector('[data-detail-quantity-note]'),
    quantityError: root.querySelector('[data-detail-quantity-error]'),
    quantityStatus: root.querySelector('[data-detail-quantity-status]'),
    quantityCancel: root.querySelector('[data-detail-quantity-cancel]'),
    quantitySave: root.querySelector('[data-detail-quantity-save]'),
    label: root.querySelector('[data-detail-label-link]'),
    invoice: root.querySelector('[data-detail-invoice-link]'),
    cancel: root.querySelector('[data-detail-cancel]'),
    send: root.querySelector('[data-detail-send]'),
    attach: root.querySelector('[data-detail-attach]'),
    queue: root.querySelector('[data-detail-queue]'),
    archive: root.querySelector('[data-detail-archive]'),
    archived: root.querySelector('[data-detail-archived]'),
    archiveDialog: root.querySelector('[data-detail-archive-dialog]'),
    archiveForm: root.querySelector('[data-detail-archive-form]'),
    archiveOrderId: root.querySelector('[data-detail-archive-id]'),
    archiveError: root.querySelector('[data-detail-archive-error]'),
    archiveCancel: root.querySelector('[data-detail-archive-cancel]'),
    archiveConfirm: root.querySelector('[data-detail-archive-confirm]'),
    paymentPill: root.querySelector('[data-detail-payment-pill]'),
    paymentLabel: root.querySelector('[data-detail-payment-label]'),
    paymentAmount: root.querySelector('[data-detail-payment-amount]'),
    paymentNote: root.querySelector('[data-detail-payment-note]'),
    markPaid: root.querySelector('[data-detail-mark-paid]'),
    paymentDialog: root.querySelector('[data-detail-payment-dialog]'),
    paymentForm: root.querySelector('[data-detail-payment-form]'),
    paymentOrderId: root.querySelector('[data-detail-payment-id]'),
    paymentDialogAmount: root.querySelector('[data-detail-payment-dialog-amount]'),
    paymentError: root.querySelector('[data-detail-payment-error]'),
    paymentCancel: root.querySelector('[data-detail-payment-cancel]'),
    paymentConfirm: root.querySelector('[data-detail-payment-confirm]'),
    cancelDialog: root.querySelector('[data-detail-cancel-dialog]'),
    cancelForm: root.querySelector('[data-detail-cancel-form]'),
    cancelId: root.querySelector('[data-detail-cancel-id]'),
    cancelCopy: root.querySelector('[data-detail-cancel-copy]'),
    cancelKeep: root.querySelector('[data-detail-cancel-keep]'),
    avatar: root.querySelector('[data-detail-avatar]'),
    channel: root.querySelector('[data-detail-channel]'),
    profileLink: root.querySelector('[data-detail-profile-link]'),
    copyAddress: root.querySelector('[data-detail-copy-address]'),
    labelName: root.querySelector('[data-detail-label-name]'),
    labelNone: root.querySelector('[data-detail-label-none]'),
    sendInvoice: root.querySelector('[data-detail-send-invoice]'),
    retry: root.querySelector('[data-detail-retry]'),
    openLabel: root.querySelector('[data-detail-open-label]'),
    notesRow: root.querySelector('[data-detail-notes-row]')
  };
  let currentOrder = null;
  let archiveSaving = false;
  let editingQuantities = false;
  // Unsaved quantities while editing, kept across re-renders.
  const quantityDraft = new Map();
  let quantitySaving = false;
  let paymentSaving = false;
  const currency = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });
  const integer = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
  const percentage = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
  const dateTime = { format: (date) => new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: 'Asia/Jakarta' }).format(date).replace('Sept', 'Sep').replace(/(\d{2}):(\d{2})$/, '$1.$2') };
  const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;').replaceAll("'", '&#039;');
  const money = (value) => currency.format(Number(value || 0));
  const formatDate = (value) => {
    const parsed = value ? new Date(value) : null;
    return parsed && Number.isFinite(parsed.getTime()) ? dateTime.format(parsed) : '—';
  };
  // Short record times read "02 Dec 10.31"; the year shows only when it is not this year.
  const dayFormat = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', timeZone: 'Asia/Jakarta' });
  const dayYearFormat = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' });
  const timeFormat = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: 'Asia/Jakarta' });
  const yearFormat = new Intl.DateTimeFormat('en-GB', { year: 'numeric', timeZone: 'Asia/Jakarta' });
  const formatShort = (value) => {
    const parsed = value ? new Date(value) : null;
    if (!parsed || !Number.isFinite(parsed.getTime())) return '—';
    const day = yearFormat.format(parsed) === yearFormat.format(new Date()) ? dayFormat.format(parsed) : dayYearFormat.format(parsed);
    return `${day.replace('Sept', 'Sep')} ${timeFormat.format(parsed).replace(':', '.')}`;
  };
  const fulfillment = (order, status = order.lifecycle_status || order.status) => {
    if (status === 'CANCELLED') return { text: order.archive_impact?.restore_stock ? 'Canceled · stock returned' : 'Canceled', tone: 'is-bad' };
    if (order.sales_channel === 'walk_in') return { text: 'Completed', tone: 'is-good' };
    return ({
      QUEUED: { text: 'Queued · not sent', tone: '' },
      PENDING_PUBLISH: { text: 'Sending to Store Ops', tone: '' },
      PUBLISH_FAILED: { text: 'Failed to send', tone: 'is-bad' },
      IS_LISTED: { text: 'Listed in Store Ops', tone: 'is-info' },
      IS_BEING_FULFILLED: { text: 'Packing in Store Ops', tone: '' },
      FULFILLED: { text: 'Shipped', tone: '' }
    })[status] || { text: String(status || 'Unknown').replaceAll('_', ' ').toLowerCase().replace(/^\w/, (c) => c.toUpperCase()), tone: '' };
  };
  const statusClass = (status) => String(status || 'unknown').toLowerCase().replaceAll('_', '-');
  const methodLabel = (method) => ({ cash: 'Cash', bank: 'Bank' }[String(method || '').toLowerCase()] || String(method || ''));
  const canMarkPaid = (order) => order?.pay_later === true && order?.can_confirm_payment === true
    && String(order?.payment_status || '').toLowerCase() === 'unpaid';
  const ordinal = (value) => {
    const number = Number(value);
    const tens = number % 100;
    const suffix = tens >= 11 && tens <= 13 ? 'th' : ({ 1: 'st', 2: 'nd', 3: 'rd' }[number % 10] || 'th');
    return `${integer.format(number)}${suffix}`;
  };
  const isCanceled = (order) => String(order?.status || '').toUpperCase() === 'CANCELLED' || String(order?.payment_status || '').toLowerCase() === 'canceled';
  // The customer receives this as a WhatsApp draft they can read before it is sent, so it is in Indonesian.
  const plainMoney = (value) => money(value).replace(/\u00a0/g, ' ');
  const invoiceMessage = (order) => {
    const items = Array.isArray(order.items) ? order.items : [];
    const subtotal = Number(order.merchandise_subtotal || order.merchandise_total || 0);
    const discount = Number(order.discount_total || 0);
    const shipping = Number(order.shipping_cost || 0);
    const total = Number(order.merchandise_total || 0) + shipping;
    const paymentStatus = String(order.payment_status || 'unpaid').toLowerCase();
    const paidVia = { cash: 'tunai', bank: 'transfer bank' }[String(order.payment_method || '').toLowerCase()] || '';
    const payment = paymentStatus === 'paid' ? `Lunas${paidVia ? ` (${paidVia})` : ''}` : paymentStatus === 'canceled' ? 'Dibatalkan' : 'Belum dibayar';
    const name = String(order.customer?.name || '').trim();
    return [
      `Halo${name ? ` ${name}` : ''},`,
      '',
      `Berikut rincian pesanan ${order.order_id}:`,
      // Lines at their listed price, so they add up to the subtotal before the discount line.
      ...items.map((item) => `- ${integer.format(Number(item.quantity || 0))}x ${item.product_name || item.sku} = ${plainMoney(Number(item.quantity || 0) * Number(item.unit_price || 0))}`),
      '',
      `Subtotal: ${plainMoney(subtotal)}`,
      ...(discount > 0 ? [`Diskon: -${plainMoney(discount)}`] : []),
      ...(order.sales_channel !== 'walk_in' || shipping > 0 ? [`Ongkos kirim: ${plainMoney(shipping)}`] : []),
      `Total: ${plainMoney(total)}`,
      '',
      `Status pembayaran: ${payment}`,
      '',
      'Terima kasih.'
    ].join('\n');
  };
  const initials = (name) => String(name || '').trim().split(/\s+/).filter((part) => /[\p{L}\p{N}]/u.test(part)).slice(0, 2)
    .map((part) => part.match(/[\p{L}\p{N}]/u)?.[0] || '').join('').toUpperCase() || '—';
  const setText = (selector, value) => {
    const node = root.querySelector(selector);
    if (node) node.textContent = value;
  };

  const renderOrder = (order) => {
    currentOrder = order;
    const items = Array.isArray(order.items) ? order.items : [];
    const subtotal = Number(order.merchandise_subtotal || 0);
    const merchandise = Number(order.merchandise_total || 0);
    const shipping = Number(order.shipping_cost || 0);
    const discount = Number(order.discount_total || 0);
    const cogs = items.reduce((sum, item) => sum + Number(item.unit_cogs || 0) * Number(item.quantity || 0), 0);
    const profit = merchandise - cogs;
    const margin = merchandise > 0 ? profit / merchandise * 100 : 0;
    const itemCount = items.reduce((sum, item) => sum + Number(item.quantity || 0), 0);

    document.title = `${order.order_id} | WhatsApp Order`;
    setText('[data-detail-topbar-title]', order.order_id);
    setText('[data-detail-order-id]', order.order_id);
    setText('[data-detail-customer-name]', order.customer?.name || 'WhatsApp customer');
    const isWalkIn = order.sales_channel === 'walk_in';
    if (refs.avatar) refs.avatar.textContent = initials(order.customer?.name);
    if (refs.channel) {
      const history = order.customer_history;
      const showHistory = history && Number(history.order_number) > 0 && !isCanceled(order);
      refs.channel.textContent = `${isWalkIn ? 'Walk-in customer' : 'WhatsApp customer'}${showHistory ? ` · ${ordinal(history.order_number)} order` : ''}`;
      refs.channel.title = showHistory
        ? (history.matched_by === 'phone' ? 'Counted across every channel by phone number, as in Customer profiles' : `Counted by name within ${isWalkIn ? 'walk-in' : 'WhatsApp'} orders, as in Customer profiles`)
        : '';
    }
    if (refs.sendInvoice) {
      const number = String(order.customer?.whatsapp || '');
      refs.sendInvoice.hidden = !number || isCanceled(order) || editingQuantities;
      refs.sendInvoice.href = number ? `https://wa.me/${encodeURIComponent(number)}?text=${encodeURIComponent(invoiceMessage(order))}` : '#';
    }
    if (refs.profileLink) {
      const lookup = order.customer?.whatsapp || order.customer?.name || '';
      refs.profileLink.href = `../customer-profiles/${lookup ? `?query=${encodeURIComponent(lookup)}` : ''}`;
    }
    if (refs.copyAddress) refs.copyAddress.disabled = !String(order.customer?.address || '').trim();
    setText('[data-detail-item-count]', `${integer.format(itemCount)} item${itemCount === 1 ? '' : 's'} · ${integer.format(items.length)} SKU${items.length === 1 ? '' : 's'}`);
    const lifecycleStatus = String(order.lifecycle_status || order.status || '');
    const status = root.querySelector('[data-detail-status]');
    if (status) {
      const state = fulfillment(order, lifecycleStatus);
      status.textContent = state.text;
      status.className = `whatsapp-history-status ${statusClass(lifecycleStatus)} ${state.tone}`;
    }

    setText('[data-detail-metric="merchandise"]', money(merchandise));
    setText('[data-detail-metric="shipping"]', money(shipping));
    setText('[data-detail-metric="customer_total"]', money(merchandise + shipping));
    const discountKind = order.discount_type === 'percentage'
      ? `${percentage.format(Number(order.discount_value || 0))}% order discount, spread over the lines`
      : order.discount_type === 'sale_price' ? `Order sale price ${money(order.discount_value)}, spread over the lines` : '';
    root.querySelector('[data-detail-metric="merchandise"]')?.closest('div')?.setAttribute('title', discount > 0 ? `${money(subtotal)} before ${money(discount)} of discounts${discountKind ? ` · ${discountKind}` : ''}` : '');
    ['name', 'phone', 'address'].forEach((key) => {
      setText(`[data-detail-customer="${key}"]`, order.customer?.[key] || '—');
    });
    setText('[data-detail-notes]', order.notes || '—');
    if (refs.notesRow) refs.notesRow.hidden = !String(order.notes || '').trim();
    setText('[data-detail-economics="merchandise"]', money(merchandise));
    setText('[data-detail-economics="cogs"]', `− ${money(cogs)}`);
    setText('[data-detail-economics="profit"]', money(profit));
    root.querySelector('[data-detail-economics="profit"]')?.setAttribute('title', merchandise > 0 ? `${percentage.format(margin)}% margin` : '');
    [['created', order.created_at], ['listed', order.listed_at], ['deadline', order.deadline_at], ['fulfilled', order.fulfilled_at], ['paid', order.paid_at]].forEach(([key, value]) => {
      setText(`[data-detail-time="${key}"]`, formatShort(value));
      root.querySelector(`[data-detail-time="${key}"]`)?.setAttribute('title', value ? formatDate(value) : '');
    });
    const profitNode = root.querySelector('[data-detail-economics="profit"]');
    profitNode?.classList.toggle('is-good', profit > 0);
    profitNode?.classList.toggle('is-bad', profit < 0);
    const paymentStatus = isCanceled(order) ? 'canceled' : String(order.payment_status || 'unpaid').toLowerCase() === 'paid' ? 'paid' : 'unpaid';
    const paymentText = { paid: 'Paid', canceled: 'Canceled', unpaid: 'Unpaid' }[paymentStatus];
    if (refs.paymentPill) {
      refs.paymentPill.textContent = paymentText;
      refs.paymentPill.className = `ed-pill ${{ paid: 'is-good', unpaid: 'is-warn', canceled: 'is-bad' }[paymentStatus] || ''}`;
      refs.paymentPill.title = paymentStatus === 'unpaid' && order.pay_later ? 'Pay later' : '';
      refs.paymentPill.hidden = false;
    }
    if (refs.paymentLabel) refs.paymentLabel.textContent = paymentStatus === 'paid' ? `Paid${order.payment_method ? ` by ${methodLabel(order.payment_method).toLowerCase()}` : ''}` : paymentStatus === 'canceled' ? 'Canceled' : 'Still to collect';
    if (refs.paymentAmount) {
      refs.paymentAmount.textContent = money(merchandise + shipping);
      refs.paymentAmount.className = paymentStatus === 'unpaid' ? 'is-tone-warn' : paymentStatus === 'canceled' ? 'is-dim' : '';
    }
    if (refs.paymentNote) {
      const note = paymentStatus === 'paid' && order.paid_at ? `Confirmed ${formatDate(order.paid_at)}`
        : paymentStatus === 'unpaid' && !canMarkPaid(order) ? (order.archived ? 'Archived orders cannot be marked paid.' : 'Recorded as unpaid when it was created.') : '';
      refs.paymentNote.textContent = note;
      refs.paymentNote.hidden = !note;
    }
    if (refs.markPaid) {
      refs.markPaid.hidden = !canMarkPaid(order);
      refs.markPaid.disabled = editingQuantities;
    }

    const labelUrl = `${endpoint}?${new URLSearchParams({ action: 'label', order: order.order_id })}`;
    if (refs.label) {
      refs.label.href = labelUrl;
      refs.label.hidden = !order.has_label;
      if (refs.labelName) refs.labelName.textContent = order.label_original_name || 'shipping-label.pdf';
    }
    if (refs.labelNone) {
      refs.labelNone.textContent = isWalkIn ? 'Not needed for walk-ins' : 'No label yet';
      refs.labelNone.hidden = Boolean(order.has_label);
    }
    if (refs.invoice) {
      const invoiceUrl = new URL(invoicePrinterUrl, window.location.href);
      invoiceUrl.searchParams.set('order_id', order.order_id);
      invoiceUrl.searchParams.set('print', '1');
      refs.invoice.href = invoiceUrl.toString();
      refs.invoice.hidden = false;
    }
    // Actions by state (DirectDialogs board): queued, sent, failed to send.
    const lifecycle = String(order.lifecycle_status || order.status || '');
    const needsLabel = order.queued === true && !order.has_label;
    if (refs.retry) {
      refs.retry.hidden = lifecycle !== 'PUBLISH_FAILED' || order.archived === true;
      refs.retry.disabled = false;
    }
    if (refs.send) {
      // Without a label the shipping dialog sends the order once the label is saved.
      refs.send.hidden = order.queued !== true || order.archived === true;
      refs.send.disabled = false;
      refs.send.title = needsLabel ? 'Add the shipping label first; it is sent once the label is saved' : '';
    }
    if (refs.attach) {
      // Stays available after the label is added so the shipping cost can still change.
      refs.attach.hidden = order.queued !== true || order.archived === true;
      refs.attach.textContent = 'Edit shipping';
      refs.attach.title = needsLabel
        ? 'A shipping label is needed before this order can go to Store Ops'
        : 'Change the shipping cost or replace the label before sending';
    }
    if (refs.queue) {
      refs.queue.hidden = order.can_queue !== true;
      refs.queue.disabled = false;
    }
    if (refs.openLabel) {
      refs.openLabel.hidden = !order.has_label || order.queued === true || isWalkIn || order.archived === true;
      refs.openLabel.href = labelUrl;
    }
    if (refs.cancel) {
      refs.cancel.hidden = order.can_cancel !== true || order.archived === true;
      refs.cancel.disabled = false;
      refs.cancel.classList.remove('is-loading');
    }
    if (refs.archive) {
      refs.archive.hidden = order.can_archive !== true;
      refs.archive.disabled = false;
      refs.archive.classList.remove('is-loading');
      refs.archive.textContent = order.can_restore_stock === false ? 'Archive order' : 'Archive order and return stock';
    }
    if (refs.archived) {
      refs.archived.hidden = order.archived !== true;
      refs.archived.title = order.archived_at ? `Archived ${formatDate(order.archived_at)}` : 'Archived';
    }
    if (refs.items) {
      refs.items.innerHTML = items.length ? items.map((item) => {
        const quantity = Number(item.quantity || 0);
        const gross = quantity * Number(item.unit_price || 0);
        const itemDiscount = Number(item.discount_total || 0);
        const name = escapeHtml(item.product_name || item.sku);
        const draft = quantityDraft.get(item.sku) ?? quantity;
        return `<tr>
          <td class="is-product"><strong>${name}</strong><small class="mono">${escapeHtml(item.sku)}</small></td>
          <td class="is-num is-qty" data-label="Qty">${editingQuantities
            ? `<span class="ed-sales-stepper${draft !== quantity ? ' is-changed' : ''}"><button type="button" data-detail-step="-1" data-sku="${escapeHtml(item.sku)}" aria-label="One less ${name}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 12h12"/></svg></button><input class="ed-sales-bare whatsapp-detail-quantity-input" type="number" min="1" max="9999" step="1" required inputmode="numeric" value="${draft}" data-detail-quantity="${escapeHtml(item.sku)}" data-saved="${quantity}" aria-label="Quantity for ${name}"><button type="button" data-detail-step="1" data-sku="${escapeHtml(item.sku)}" aria-label="One more ${name}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg></button></span>`
            : escapeHtml(integer.format(quantity))}</td>
          <td class="is-num" data-label="Unit price">${escapeHtml(money(item.unit_price))}</td>
          <td class="is-num" data-label="Gross">${escapeHtml(money(gross))}</td>
          <td class="is-num is-discount" data-label="Discount"${itemDiscount > 0 ? ` title="${escapeHtml(percentage.format(item.discount_rate || 0))}% effective"` : ''}>${escapeHtml(money(itemDiscount))}</td>
          <td class="is-num is-total" data-label="Net"><strong>${escapeHtml(money(item.line_total))}</strong></td>
        </tr>`;
      }).join('') : '<tr class="ed-sales-empty-row"><td colspan="6"><div class="ed-sales-empty"><strong>No product rows were saved for this order.</strong></div></td></tr>';
    }

    if (refs.editQuantities) refs.editQuantities.hidden = order.can_edit_quantities !== true || editingQuantities;
    if (refs.quantityActions) refs.quantityActions.hidden = !editingQuantities;
    refs.quantityForm?.classList.toggle('is-editing-quantities', editingQuantities);
    // Finish or discard the edit before another action can send this order.
    [refs.send, refs.attach, refs.queue, refs.cancel, refs.archive, refs.markPaid, refs.retry].forEach((button) => {
      if (button) button.disabled = editingQuantities;
    });
    if (refs.invoice) refs.invoice.hidden = editingQuantities;
    if (refs.loading) refs.loading.hidden = true;
    if (refs.content) refs.content.hidden = false;
  };

  refs.editQuantities?.addEventListener('click', () => {
    if (currentOrder?.can_edit_quantities !== true) return;
    quantityDraft.clear();
    editingQuantities = true;
    refs.quantityError.hidden = true;
    refs.quantityStatus.textContent = '';
    renderOrder(currentOrder);
    refs.items.querySelector('input')?.focus({ preventScroll: true });
  });
  // The − / + buttons step the quantity field; a changed quantity reads in amber until it is saved.
  const syncDraft = (input) => {
    const value = Number(input.value);
    quantityDraft.set(input.dataset.detailQuantity, value);
    input.closest('.ed-sales-stepper')?.classList.toggle('is-changed', value !== Number(input.dataset.saved));
  };
  refs.items?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-detail-step]');
    if (!button || !editingQuantities || quantitySaving) return;
    const input = button.parentElement.querySelector('[data-detail-quantity]');
    if (!input) return;
    input.value = String(Math.min(9999, Math.max(1, Math.trunc(Number(input.value) || 1) + Number(button.dataset.detailStep))));
    syncDraft(input);
  });
  refs.items?.addEventListener('input', (event) => {
    if (event.target.matches('[data-detail-quantity]')) syncDraft(event.target);
  });
  refs.quantityCancel?.addEventListener('click', () => {
    if (quantitySaving) return;
    quantityDraft.clear();
    editingQuantities = false;
    refs.quantityError.hidden = true;
    renderOrder(currentOrder);
    refs.editQuantities?.focus();
  });
  refs.quantityForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!editingQuantities || quantitySaving || !refs.quantityForm.reportValidity()) return;
    const inputs = [...refs.items.querySelectorAll('[data-detail-quantity]')];
    const items = inputs.map((input) => ({ sku: input.dataset.detailQuantity, quantity: Number(input.value) }));
    quantitySaving = true;
    refs.quantityError.hidden = true;
    refs.quantitySave.textContent = 'Saving…';
    const steppers = [...refs.items.querySelectorAll('[data-detail-step]')];
    [refs.quantitySave, refs.quantityCancel, ...inputs, ...steppers].forEach((control) => { control.disabled = true; });
    try {
      const response = await fetch(`${endpoint}?action=update_quantities`, {
        method: 'POST', credentials: 'same-origin', cache: 'no-store',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ order_id: orderId, updated_at: currentOrder.updated_at, items })
      });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok || !payload.ok) throw new Error(payload.error || 'Unable to save quantities.');
      quantityDraft.clear();
      editingQuantities = false;
      renderOrder({ ...currentOrder, ...payload.order, lifecycle_status: payload.order.status });
      refs.quantityStatus.textContent = 'Quantities saved. Order totals updated.';
      refs.editQuantities?.focus();
      window.refreshDirectOrderUnpaidIndicator?.();
    } catch (error) {
      refs.quantityError.textContent = error instanceof Error ? error.message : 'Unable to save quantities.';
      refs.quantityError.hidden = false;
    } finally {
      quantitySaving = false;
      refs.quantitySave.textContent = 'Save quantities';
      [refs.quantitySave, refs.quantityCancel, ...inputs, ...steppers].forEach((control) => { control.disabled = false; });
    }
  });

  const loadOrder = async () => {
    if (!orderId) throw new Error('No WhatsApp order was selected. Return to history and choose an order.');
    const params = new URLSearchParams({ action: 'order', order: orderId });
    const response = await fetch(`${endpoint}?${params}`, {
      credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || !payload.ok) throw new Error(payload.error || 'Unable to load this WhatsApp order.');
    renderOrder(payload.order || {});
  };

  const cancelCopy = () => currentOrder?.queued === true
    ? 'It is still queued and was never sent to Store Ops.'
    : 'Cancellation is allowed while the order is unclaimed in Store Ops, including after a claim is released.';
  // A designed confirm step; the browser confirm stays as a fallback if the dialog is missing.
  const confirmCancel = () => new Promise((resolve) => {
    if (!refs.cancelDialog?.showModal) {
      resolve(window.confirm(`Cancel ${orderId}? ${cancelCopy()}`));
      return;
    }
    if (refs.cancelId) refs.cancelId.textContent = currentOrder?.order_id || orderId;
    if (refs.cancelCopy) refs.cancelCopy.textContent = cancelCopy();
    let confirmed = false;
    const onSubmit = (event) => { event.preventDefault(); confirmed = true; refs.cancelDialog.close(); };
    const onKeep = () => refs.cancelDialog.close();
    refs.cancelForm?.addEventListener('submit', onSubmit);
    refs.cancelKeep?.addEventListener('click', onKeep);
    refs.cancelDialog.addEventListener('close', () => {
      refs.cancelForm?.removeEventListener('submit', onSubmit);
      refs.cancelKeep?.removeEventListener('click', onKeep);
      resolve(confirmed);
    }, { once: true });
    refs.cancelDialog.showModal();
  });
  const cancelOrder = async () => {
    if (!orderId || !refs.cancel || refs.cancel.disabled) return;
    if (!await confirmCancel()) return;
    refs.cancel.disabled = true;
    refs.cancel.classList.add('is-loading');
    if (refs.error) {
      refs.error.hidden = true;
      refs.error.textContent = '';
    }
    try {
      const response = await fetch(`${endpoint}?action=cancel`, {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ order_id: orderId })
      });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok || !payload.ok) {
        throw new Error(payload.error || 'Unable to cancel this WhatsApp order.');
      }
      renderOrder(payload.order || {});
    } catch (error) {
      refs.cancel.disabled = false;
      refs.cancel.classList.remove('is-loading');
      if (refs.error) {
        refs.error.textContent = error instanceof Error ? error.message : 'Unable to cancel this WhatsApp order.';
        refs.error.hidden = false;
      }
    }
  };

  refs.cancel?.addEventListener('click', cancelOrder);

  const moveOrder = async (action, button) => {
    if (!orderId || !button || button.disabled) return;
    button.disabled = true;
    button.classList.add('is-loading');
    if (refs.error) {
      refs.error.hidden = true;
      refs.error.textContent = '';
    }
    try {
      const response = await fetch(`${endpoint}?action=${action}`, {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ order_id: orderId })
      });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok || !payload.ok) throw new Error(payload.error || 'Unable to update this WhatsApp order.');
      await loadOrder();
      button.classList.remove('is-loading');
    } catch (error) {
      button.disabled = false;
      button.classList.remove('is-loading');
      if (refs.error) {
        refs.error.textContent = error instanceof Error ? error.message : 'Unable to update this WhatsApp order.';
        refs.error.hidden = false;
      }
    }
  };
  const openShipping = async (focusSend = false) => {
    if (!currentOrder || currentOrder.queued !== true) return;
    const result = await window.openWhatsappShippingDialog({ endpoint, order: currentOrder, focusSend });
    if (!result.saved) return;
    if (refs.error) {
      refs.error.textContent = result.error;
      refs.error.hidden = !result.error;
    }
    await loadOrder();
  };
  // Without a label, Send opens the shipping step; its "Save and send" sends once the label is saved.
  refs.send?.addEventListener('click', () => (currentOrder?.queued === true && !currentOrder?.has_label ? openShipping(true) : moveOrder('send', refs.send)));
  refs.queue?.addEventListener('click', () => moveOrder('queue', refs.queue));
  refs.retry?.addEventListener('click', () => moveOrder('retry', refs.retry));
  refs.attach?.addEventListener('click', () => openShipping(false));

  const closePaymentDialog = () => {
    if (paymentSaving) return;
    refs.paymentDialog?.close?.();
  };
  const openPaymentDialog = () => {
    if (!canMarkPaid(currentOrder) || editingQuantities) return;
    if (refs.paymentOrderId) refs.paymentOrderId.textContent = currentOrder.order_id || orderId;
    if (refs.paymentDialogAmount) refs.paymentDialogAmount.textContent = money(Number(currentOrder.merchandise_total || 0) + Number(currentOrder.shipping_cost || 0));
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
    const method = refs.paymentForm?.querySelector('input[name="payment_method"]:checked')?.value || '';
    if (!orderId || !method || paymentSaving) return;
    paymentSaving = true;
    if (refs.paymentConfirm) {
      refs.paymentConfirm.disabled = true;
      refs.paymentConfirm.classList.add('is-loading');
    }
    try {
      const response = await fetch(`${endpoint}?action=confirm_payment`, {
        method: 'POST', credentials: 'same-origin', cache: 'no-store',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ order_id: currentOrder?.order_id || orderId, payment_method: method })
      });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok || !payload.ok) throw new Error(payload.error || 'Payment could not be confirmed.');
      paymentSaving = false;
      refs.paymentDialog?.close?.();
      renderOrder({ ...currentOrder, ...(payload.order || {}), payment_status: 'paid', payment_method: payload.order?.payment_method || method, can_confirm_payment: false, lifecycle_status: currentOrder.lifecycle_status });
      window.refreshDirectOrderUnpaidIndicator?.();
    } catch (error) {
      if (refs.paymentError) {
        refs.paymentError.textContent = error instanceof Error ? error.message : 'Payment could not be confirmed.';
        refs.paymentError.hidden = false;
      }
    } finally {
      paymentSaving = false;
      if (refs.paymentConfirm) {
        refs.paymentConfirm.disabled = false;
        refs.paymentConfirm.classList.remove('is-loading');
      }
    }
  };
  refs.markPaid?.addEventListener('click', openPaymentDialog);
  refs.paymentCancel?.addEventListener('click', closePaymentDialog);
  refs.paymentDialog?.addEventListener('cancel', (event) => { if (paymentSaving) event.preventDefault(); });
  refs.paymentForm?.addEventListener('submit', (event) => {
    event.preventDefault();
    confirmPayment();
  });

  let copyTimer = 0;
  refs.copyAddress?.addEventListener('click', async () => {
    const address = String(currentOrder?.customer?.address || '').trim();
    if (!address) return;
    try {
      await navigator.clipboard.writeText(address);
      refs.copyAddress.textContent = 'Copied';
    } catch (_) {
      refs.copyAddress.textContent = 'Copy failed';
    }
    window.clearTimeout(copyTimer);
    copyTimer = window.setTimeout(() => { refs.copyAddress.textContent = 'Copy address'; }, 1800);
  });

  const closeArchiveDialog = () => {
    if (archiveSaving) return;
    refs.archiveDialog?.close?.();
  };
  const openArchiveDialog = () => {
    if (!currentOrder || currentOrder.can_archive !== true) return;
    if (refs.archiveOrderId) refs.archiveOrderId.textContent = currentOrder.order_id || orderId;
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
      const canRestore = currentOrder.can_restore_stock !== false;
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
    if (!orderId || archiveSaving) return;
    const checked = (name) => refs.archiveForm?.querySelector(`input[name="${name}"]`)?.checked === true;
    archiveSaving = true;
    if (refs.archiveConfirm) {
      refs.archiveConfirm.disabled = true;
      refs.archiveConfirm.textContent = 'Archiving…';
    }
    refs.archiveDialog?.setAttribute('aria-busy', 'true');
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
      refs.archiveDialog?.close?.();
      renderOrder({ ...currentOrder, ...(payload.order || {}) });
      window.refreshDirectOrderUnpaidIndicator?.();
    } catch (error) {
      if (refs.archiveError) {
        refs.archiveError.textContent = error instanceof Error ? error.message : 'Order could not be archived.';
        refs.archiveError.hidden = false;
      }
    } finally {
      archiveSaving = false;
      refs.archiveDialog?.removeAttribute('aria-busy');
      if (refs.archiveConfirm) {
        refs.archiveConfirm.disabled = false;
        refs.archiveConfirm.textContent = 'Archive order';
      }
    }
  };
  refs.archive?.addEventListener('click', openArchiveDialog);
  refs.archiveCancel?.addEventListener('click', closeArchiveDialog);
  refs.archiveForm?.addEventListener('submit', (event) => {
    event.preventDefault();
    archiveOrder();
  });

  loadOrder().catch((error) => {
    if (refs.loading) refs.loading.hidden = true;
    const unavailable = root.querySelector('[data-detail-unavailable]');
    if (unavailable) unavailable.hidden = false;
    setText('[data-detail-topbar-title]', orderId || 'Order details');
    if (refs.error) {
      refs.error.textContent = error instanceof Error ? error.message : 'Unable to load this WhatsApp order.';
      refs.error.hidden = false;
    }
  });
});
