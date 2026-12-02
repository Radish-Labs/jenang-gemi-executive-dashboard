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
      <label class="whatsapp-shipping-dialog-field ed-sales-drop is-dialog" data-shipping-drop>
        <input type="file" name="label" accept=".pdf,application/pdf" data-shipping-label>
        <span class="ed-sales-drop-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path data-shipping-icon d="M12 16V5M8 9l4-4 4 4M5 15v4h14v-4"/></svg></span>
        <span class="ed-sales-drop-copy"><strong data-shipping-label-name>Shipping label PDF</strong><small data-shipping-label-hint></small></span>
        <span class="ed-sales-drop-btn" aria-hidden="true" data-shipping-drop-btn>Choose</span>
      </label>
      <label class="whatsapp-shipping-dialog-field ed-sales-field">
        <span>Shipping cost</span>
        <span class="ed-sales-money is-right"><b>Rp</b><input class="ed-sales-bare mono" type="number" name="shipping_cost" min="0" max="99999999999999" step="1" inputmode="numeric" data-shipping-cost></span>
        <small>Added to the customer total and printed on the invoice. Use 0 for free shipping.</small>
      </label>
      <p class="admin-form-error ed-sales-alert" data-shipping-error role="alert" hidden></p>
      <div class="whatsapp-shipping-dialog-actions admin-modal-actions">
        <button type="button" class="admin-link-btn whatsapp-shipping-close" data-shipping-cancel>Cancel</button>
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
  window.openWhatsappShippingDialog = ({ endpoint, order, focusSend = false }) => new Promise((resolve) => {
    const node = build();
    const labelInput = node.querySelector('[data-shipping-label]');
    const costInput = node.querySelector('[data-shipping-cost]');
    const error = node.querySelector('[data-shipping-error]');
    const buttons = [...node.querySelectorAll('button')];
    const hasLabel = order.has_label === true;
    let busy = false;
    let result = { saved: false, error: '' };

    node.querySelector('[data-shipping-order-id]').textContent = order.order_id;
    node.querySelector('[data-shipping-copy]').textContent = 'Queued order · Store Ops can’t see it until it is sent';
    const labelName = node.querySelector('[data-shipping-label-name]');
    const labelHint = node.querySelector('[data-shipping-label-hint]');
    const dropButton = node.querySelector('[data-shipping-drop-btn]');
    const icon = node.querySelector('[data-shipping-icon]');
    const sendButton = node.querySelector('[data-shipping-send]');
    const drop = node.querySelector('[data-shipping-drop]');
    const kilobytes = (size) => `${Math.max(1, Math.round(Number(size || 0) / 1024)).toLocaleString('id-ID')} KB`;
    // Board: an empty drop asks for the PDF; once there is one it names the file and offers Replace.
    const showFile = () => {
      const file = labelInput.files?.[0];
      const attached = Boolean(file) || hasLabel;
      labelName.textContent = file ? file.name : (hasLabel ? (order.label_original_name || 'shipping-label.pdf') : 'Shipping label PDF');
      labelHint.textContent = file ? `PDF attached · ${kilobytes(file.size)}` : (hasLabel ? 'PDF attached' : 'Needed before the order can be sent · 10 MB max');
      dropButton.textContent = attached ? 'Replace' : 'Choose';
      icon.setAttribute('d', attached ? 'M7 3h7l4 4v14H7zM14 3v5h5' : 'M12 16V5M8 9l4-4 4 4M5 15v4h14v-4');
      drop.classList.toggle('is-chosen', attached);
      sendButton.disabled = !attached;
    };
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
        showFile();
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
    (focusSend && hasLabel ? sendButton : hasLabel ? costInput : labelInput).focus();
  });
})();
