// Shared dialog that gives a queued direct order its shipping label and shipping
// cost, and can send the order to Store Ops in the same step.
(() => {
  const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;').replaceAll("'", '&#039;');

  const post = async (url, options) => {
    const response = await fetch(url, { method: 'POST', credentials: 'same-origin', cache: 'no-store', ...options });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || !data.ok) throw new Error(data.error || 'Unable to update this WhatsApp order.');
    return data;
  };

  let dialog = null;
  const build = () => {
    if (dialog) return dialog;
    dialog = document.createElement('dialog');
    dialog.className = 'whatsapp-shipping-dialog ed-sales-dialog';
    dialog.setAttribute('aria-labelledby', 'whatsapp-shipping-dialog-title');
    dialog.innerHTML = `<form method="dialog" novalidate>
      <div class="whatsapp-shipping-dialog-head ed-sales-dialog-head">
        <div>
          <h2 id="whatsapp-shipping-dialog-title">Shipping for <span class="mono" data-shipping-order-id></span></h2>
          <p class="whatsapp-shipping-dialog-copy" data-shipping-copy></p>
        </div>
      </div>
      <label class="whatsapp-shipping-dialog-field ed-sales-drop" data-shipping-drop>
        <input type="file" name="label" accept=".pdf,application/pdf" data-shipping-label>
        <span class="ed-sales-drop-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 15V4m0 0L8 8m4-4 4 4M5 15v3a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-3"/></svg></span>
        <span class="ed-sales-drop-copy"><strong data-shipping-label-name>Shipping label PDF</strong><small data-shipping-label-hint></small></span>
        <span class="ed-sales-drop-btn" aria-hidden="true">Choose</span>
      </label>
      <label class="whatsapp-shipping-dialog-field ed-sales-field">
        <span>Shipping cost</span>
        <span class="ed-sales-money"><b>Rp</b><input class="ed-sales-bare" type="number" name="shipping_cost" min="0" max="99999999999999" step="1" inputmode="numeric" data-shipping-cost></span>
        <small>Added to the customer total and printed on the invoice. Use 0 for free shipping.</small>
      </label>
      <p class="admin-form-error ed-sales-alert" data-shipping-error role="alert" hidden></p>
      <div class="whatsapp-shipping-dialog-actions admin-modal-actions">
        <button type="button" class="admin-link-btn" data-shipping-cancel>Cancel</button>
        <button type="button" class="admin-ghost-btn" data-shipping-save>Save, keep queued</button>
        <button type="button" class="admin-primary-btn whatsapp-queue-send" data-shipping-send>Save and send to Store Ops</button>
      </div>
    </form>`;
    document.body.append(dialog);
    return dialog;
  };

  /**
   * Resolves once the dialog closes: `saved` tells the caller to reload the
   * order, and `error` carries a Store Ops send failure that happened after
   * the label and cost were already saved.
   */
  window.openWhatsappShippingDialog = ({ endpoint, order }) => new Promise((resolve) => {
    const node = build();
    const labelInput = node.querySelector('[data-shipping-label]');
    const costInput = node.querySelector('[data-shipping-cost]');
    const error = node.querySelector('[data-shipping-error]');
    const buttons = [...node.querySelectorAll('button')];
    const hasLabel = order.has_label === true;
    let busy = false;
    let result = { saved: false, error: '' };

    node.querySelector('[data-shipping-order-id]').textContent = order.order_id;
    node.querySelector('[data-shipping-copy]').innerHTML = `Queued order · Store Ops can’t see <span class="mono">${escapeHtml(order.order_id)}</span> until it is sent.`;
    const labelName = node.querySelector('[data-shipping-label-name]');
    const drop = node.querySelector('[data-shipping-drop]');
    const showFile = () => {
      const file = labelInput.files?.[0];
      labelName.textContent = file ? file.name : (hasLabel ? 'Replace the shipping label' : 'Shipping label PDF');
      drop.classList.toggle('is-chosen', Boolean(file));
    };
    node.querySelector('[data-shipping-label-hint]').textContent = hasLabel
      ? `Current label: ${order.label_original_name || 'shipping-label.pdf'} · choose a PDF only to replace it`
      : 'PDF · maximum 10 MB · needed before the order can be sent';
    labelInput.value = '';
    showFile();
    costInput.value = String(Math.round(Number(order.shipping_cost || 0)));
    error.hidden = true;

    const fail = (message) => {
      error.textContent = message;
      error.hidden = false;
    };
    const submit = async (send, trigger) => {
      if (busy) return;
      const file = labelInput.files?.[0];
      const cost = costInput.value.trim();
      if (!file && !hasLabel) return fail('Choose the PDF shipping label.');
      if (cost === '' || !Number.isFinite(Number(cost)) || Number(cost) < 0) return fail('Enter the shipping cost. Use 0 for free shipping.');
      busy = true;
      error.hidden = true;
      buttons.forEach((button) => { button.disabled = true; });
      trigger?.classList.add('is-loading');
      try {
        const body = new FormData();
        body.append('order_id', order.order_id);
        body.append('shipping_cost', cost);
        if (file) body.append('label', file, file.name);
        await post(`${endpoint}?action=attach_label`, { body });
        result.saved = true;
        if (send) {
          try {
            await post(`${endpoint}?action=send`, {
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ order_id: order.order_id })
            });
          } catch (sendError) {
            result.error = `Label and shipping cost were saved, but the order was not sent: ${sendError.message}`;
          }
        }
        node.close();
      } catch (saveError) {
        fail(saveError.message);
      } finally {
        busy = false;
        trigger?.classList.remove('is-loading');
        buttons.forEach((button) => { button.disabled = false; });
      }
    };

    const controller = new AbortController();
    const { signal } = controller;
    node.querySelector('[data-shipping-cancel]').addEventListener('click', () => { if (!busy) node.close(); }, { signal });
    node.querySelector('[data-shipping-save]').addEventListener('click', (event) => submit(false, event.currentTarget), { signal });
    node.querySelector('[data-shipping-send]').addEventListener('click', (event) => submit(true, event.currentTarget), { signal });
    labelInput.addEventListener('change', () => { error.hidden = true; showFile(); }, { signal });
    // A PDF dropped anywhere on the label area is used as if it had been chosen.
    drop.addEventListener('dragover', (event) => { event.preventDefault(); drop.classList.add('is-dragging'); }, { signal });
    drop.addEventListener('dragleave', () => drop.classList.remove('is-dragging'), { signal });
    drop.addEventListener('drop', (event) => {
      event.preventDefault();
      drop.classList.remove('is-dragging');
      if (event.dataTransfer?.files?.length) {
        labelInput.files = event.dataTransfer.files;
        labelInput.dispatchEvent(new Event('change'));
      }
    }, { signal });
    node.addEventListener('cancel', (event) => { if (busy) event.preventDefault(); }, { signal });
    node.querySelector('form').addEventListener('submit', (event) => event.preventDefault(), { signal });
    node.addEventListener('close', () => {
      controller.abort();
      resolve(result);
    }, { once: true });
    node.showModal();
    (hasLabel ? costInput : labelInput).focus();
  });
})();
