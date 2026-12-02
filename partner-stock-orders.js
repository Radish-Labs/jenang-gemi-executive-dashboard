// Orders & balance (Executive Dashboard 4.0): Class B stock orders, balance deposits and wallets, for every
// partner or one (?partner=CODE). A card opens its record in a dialog: a stock order to ship (upload the label
// and send it to Store Ops) or a deposit to review (investigate, approve a corrected amount, or reject).
document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-partner-stock]');
  if (!root) return;
  const endpoint = root.dataset.endpoint || '../api/partner-stock/';
  const $ = (selector, scope = document) => scope.querySelector(selector);
  const $$ = (selector, scope = document) => [...scope.querySelectorAll(selector)];
  const query = new URLSearchParams(window.location.search);
  const state = {
    data: { orders: [], deposits: [], wallets: [], summary: {} },
    tab: query.has('deposit') ? 'deposits' : 'orders',
    filter: 'all',
    search: '',
    partner: root.dataset.partnerCode || query.get('partner') || '',
    openId: query.get('deposit') || query.get('order') || '',
    partners: new Map()
  };
  const modal = $('[data-record-modal]');
  const dialog = $('[data-record-dialog]');

  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
  const money = (value) => `Rp ${Math.round(Number(value || 0)).toLocaleString('id-ID')}`;
  const parse = (value) => {
    if (!value) return null;
    const date = new Date(String(value).includes('T') ? value : `${String(value).replace(' ', 'T')}Z`);
    return Number.isNaN(date.getTime()) ? null : date;
  };
  const zone = { timeZone: 'Asia/Jakarta' };
  const dayKey = (date) => new Intl.DateTimeFormat('en-CA', { ...zone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(date);
  const clock = (date) => new Intl.DateTimeFormat('en-GB', { ...zone, hour: '2-digit', minute: '2-digit', hour12: false }).format(date).replace(':', '.');
  // en-GB writes September as "Sept"; the boards use three letters.
  const dayMonth = (date) => new Intl.DateTimeFormat('en-GB', { ...zone, day: 'numeric', month: 'short' }).format(date).replace('Sept', 'Sep');
  // "Today 09.12", "Yesterday", "30 Nov": the board's card times.
  const when = (value) => {
    const date = parse(value);
    if (!date) return '';
    const today = dayKey(new Date());
    const yesterday = dayKey(new Date(Date.now() - 864e5));
    if (dayKey(date) === today) return `Today ${clock(date)}`;
    if (dayKey(date) === yesterday) return 'Yesterday';
    return dayMonth(date);
  };
  const stamp = (value) => { const date = parse(value); return date ? `${dayMonth(date)}, ${clock(date)}` : ''; };
  const plural = (count, word) => `${Number(count).toLocaleString('id-ID')} ${word}${Number(count) === 1 ? '' : 's'}`;
  const units = (order) => (order.items || []).reduce((sum, item) => sum + Number(item.quantity || 0), 0);
  const itemsText = (order) => {
    const items = order.items || [];
    if (items.length === 1) return `${Number(items[0].quantity || 0).toLocaleString('id-ID')} × ${items[0].sku_label || items[0].product || items[0].sku_code || 'Product'}`;
    return `${plural(units(order), 'item')}, ${plural(items.length, 'SKU')}`;
  };
  const weightText = (order) => `${(Number(order.shipping_weight_grams || 0) / 1000).toLocaleString('en', { maximumFractionDigits: 1 })} kg`;

  // Stock order status: Needs action (arrange shipment), In Store Ops, Done, Cancelled.
  const orderStatus = (order) => {
    const status = String(order.status || '').toUpperCase();
    if (status === 'FULFILLED') return { key: 'done', label: 'Done', tone: 'is-good', action: 'View', detail: 'Delivered by Store Ops' };
    if (['IS_LISTED', 'IS_BEING_FULFILLED'].includes(status)) return { key: 'store', label: 'In Store Ops', tone: 'is-info', action: 'Track', detail: status === 'IS_BEING_FULFILLED' ? 'Store Ops packing, label printed' : 'Waiting for Store Ops' };
    if (status === 'CANCELLED') return { key: 'done', label: 'Cancelled', tone: '', action: 'View', detail: 'Cancelled' };
    return { key: 'attention', label: 'Needs action', tone: 'is-warn', action: 'Send to Store Ops', primary: true, detail: 'paid from balance' };
  };
  const depositStatus = (deposit) => ({
    pending: { key: 'attention', label: 'Needs review', tone: 'is-warn', action: 'Review', primary: true },
    investigating: { key: 'attention', label: 'Investigating', tone: 'is-info', action: 'Review', primary: true },
    approved: { key: 'done', label: 'Approved', tone: 'is-good', action: 'View' },
    rejected: { key: 'done', label: 'Rejected', tone: 'is-bad', action: 'View' }
  }[deposit.status] || { key: 'done', label: deposit.status || 'Unknown', tone: '', action: 'View' });

  // The shared toast (admin-chrome.js, Dialogs board).
  const toast = (title, message) => { window.edToast?.({ title, message }); };
  const request = async (options = {}) => {
    const url = `${endpoint}?${new URLSearchParams(state.partner ? { partner: state.partner } : {})}`;
    const response = await fetch(url, { method: options.method || 'GET', credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', ...(options.body instanceof FormData ? {} : { 'Content-Type': 'application/json' }) }, body: options.body });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || payload.ok === false) throw new Error(payload.error || `HTTP ${response.status}`);
    return payload;
  };
  const matches = (...values) => values.join(' ').toLowerCase().includes(state.search.trim().toLowerCase());

  /* ---------- list ---------- */
  const FILTERS = [['all', 'All'], ['attention', 'Needs action'], ['store', 'In Store Ops'], ['done', 'Done']];
  const renderChips = () => {
    const host = $('[data-order-filters]');
    host.hidden = state.tab !== 'orders';
    if (state.tab !== 'orders') return;
    const counts = { all: state.data.orders.length, attention: 0, store: 0, done: 0 };
    state.data.orders.forEach((order) => { counts[orderStatus(order).key] += 1; });
    host.innerHTML = FILTERS.map(([key, label]) => `<button type="button" class="ps-chip" aria-pressed="${state.filter === key}" data-filter="${key}">${label}<b>${counts[key]}</b></button>`).join('');
  };
  const orderCard = (order) => {
    const status = orderStatus(order);
    return `<article class="ps-card">
      <div class="ps-card-copy">
        <div class="ps-card-title"><strong>${esc(order.partner_name || order.partner_code)}</strong><span class="g-mono">${esc(order.id)}</span><span class="ed-pill ${status.tone}">${esc(status.label)}</span></div>
        <p>${esc(itemsText(order))} · ${esc(status.detail)}</p>
      </div>
      <div class="ps-card-side">
        <span><strong>${esc(money(order.total))}</strong><small>${esc(when(order.submitted_at))}</small></span>
        <button type="button" class="ps-card-btn ${status.primary ? 'is-primary' : ''}" data-open-order="${esc(order.id)}">${esc(status.action)}</button>
      </div>
    </article>`;
  };
  const depositCard = (deposit) => {
    const status = depositStatus(deposit);
    return `<article class="ps-card">
      <div class="ps-card-copy">
        <div class="ps-card-title"><strong>${esc(deposit.partner_name || deposit.partner_code)}</strong><span class="g-mono">Deposit #${esc(deposit.id)}</span><span class="ed-pill ${status.tone}">${esc(status.label)}</span></div>
        <p>Balance top-up · ${esc(deposit.proof_name || 'proof attached')}</p>
      </div>
      <div class="ps-card-side">
        <span><strong>${esc(money(deposit.approved_amount ?? deposit.requested_amount))}</strong><small>${esc(when(deposit.submitted_at))}</small></span>
        <button type="button" class="ps-card-btn ${status.primary ? 'is-primary' : ''}" data-open-deposit="${esc(deposit.id)}">${esc(status.action)}</button>
      </div>
    </article>`;
  };
  const balanceText = (balance) => (balance > 0.005 ? `+ ${money(balance)}` : balance < -0.005 ? `− ${money(Math.abs(balance))}` : 'Rp 0');
  const balanceTone = (balance) => (balance > 0.005 ? 'is-good-text' : balance < -0.005 ? 'is-warn-text' : '');
  const renderList = () => {
    const list = $('[data-list]');
    renderChips();
    if (state.tab === 'wallets') {
      const wallets = state.data.wallets.filter((wallet) => matches(wallet.partner_name, wallet.partner_code));
      list.innerHTML = wallets.length ? wallets.map((wallet) => `<article class="ps-card"><div class="ps-card-copy"><div class="ps-card-title"><strong>${esc(wallet.partner_name)}</strong><span class="g-mono">${esc(wallet.partner_code)}</span></div><p>Updated ${esc(when(wallet.updated_at) || 'never')}</p></div><div class="ps-card-side"><span><strong class="${balanceTone(Number(wallet.balance))}">${esc(balanceText(Number(wallet.balance)))}</strong><small>${Number(wallet.balance) < 0 ? 'They owe' : 'To spend'}</small></span></div></article>`).join('') : '<div class="g-card g-table-empty"><strong>No balances</strong><span>Approved deposits create a balance.</span></div>';
      return;
    }
    if (state.tab === 'deposits') {
      const deposits = state.data.deposits.filter((deposit) => matches(deposit.partner_name, deposit.partner_code, deposit.id, deposit.proof_name, deposit.status));
      list.innerHTML = deposits.length ? deposits.map(depositCard).join('') : `<div class="g-card g-table-empty"><strong>${state.search ? `Nothing matches “${esc(state.search)}”` : 'No deposits yet'}</strong><span>${state.search ? 'Try a partner, deposit number or file name.' : 'Deposits partners claim show here for review.'}</span></div>`;
      return;
    }
    const orders = state.data.orders.filter((order) => (state.filter === 'all' || orderStatus(order).key === state.filter)
      && matches(order.id, order.partner_name, order.partner_code, order.recipient_name, ...(order.items || []).flatMap((item) => [item.sku_code, item.sku_label])));
    list.innerHTML = orders.length ? orders.map(orderCard).join('') : `<div class="g-card g-table-empty"><strong>${state.search ? `Nothing matches “${esc(state.search)}”` : 'No stock orders here'}</strong><span>${state.search ? 'Try an order ID, SKU or recipient.' : 'Stock orders partners place show here.'}</span></div>`;
  };
  const renderBalances = () => {
    const host = $('[data-balances]');
    host.innerHTML = state.data.wallets.length ? state.data.wallets.map((wallet) => `<div class="ps-balance-row"><span>${esc(wallet.partner_name)}</span><strong class="${balanceTone(Number(wallet.balance))}">${esc(balanceText(Number(wallet.balance)))}</strong></div>`).join('') : '<p class="g-caption">No balances yet.</p>';
  };
  const renderPartnerSelect = () => {
    const select = $('[data-partner-select]');
    if (!select) return;
    [...state.data.wallets, ...state.data.orders, ...state.data.deposits].forEach((row) => { if (row.partner_code) state.partners.set(row.partner_code, row.partner_name || row.partner_code); });
    if (state.data.partner?.code) state.partners.set(state.data.partner.code, state.data.partner.name);
    if (state.partner && !state.partners.has(state.partner)) state.partners.set(state.partner, state.partner);
    const options = [...state.partners.entries()].sort((a, b) => a[1].localeCompare(b[1]));
    select.innerHTML = `<option value="">All partners</option>${options.map(([code, name]) => `<option value="${esc(code)}">${esc(name)}</option>`).join('')}`;
    select.value = state.partner;
  };
  const render = () => {
    const summary = state.data.summary || {};
    $('[data-tab-order-count]').textContent = String(state.data.orders.length);
    $('[data-tab-deposit-count]').textContent = String(state.data.deposits.length);
    $$('[data-tab]').forEach((button) => { button.classList.toggle('is-active', button.dataset.tab === state.tab); button.setAttribute('aria-pressed', String(button.dataset.tab === state.tab)); });
    document.title = `${state.data.partner?.name ? `${state.data.partner.name} · ` : ''}Orders & balance`;
    root.dataset.awaiting = String(summary.awaiting_orders || 0);
    renderList();
    renderBalances();
    renderPartnerSelect();
  };

  /* ---------- dialogs ---------- */
  const timeline = (events) => (events || []).map((event, index, all) => `<li><i class="${index === all.length - 1 ? 'is-latest' : ''}" aria-hidden="true"></i><span>${esc(event.title)}<small class="g-mono">${esc(stamp(event.created_at))} · ${esc(event.actor || 'system')}</small></span></li>`).join('');
  const openModal = (html) => {
    dialog.innerHTML = html;
    modal.hidden = false;
    (dialog.querySelector('[data-autofocus]') || dialog.querySelector('button, input, textarea'))?.focus();
  };
  const closeModal = () => { modal.hidden = true; dialog.innerHTML = ''; };
  const openOrder = (id) => {
    const order = state.data.orders.find((candidate) => String(candidate.id) === String(id));
    if (!order) return;
    const status = orderStatus(order);
    const address = [`${order.recipient_name || ''}${order.recipient_phone ? ` · ${order.recipient_phone}` : ''}`, order.recipient_email || '', order.recipient_address || ''].filter(Boolean).join('\n');
    dialog.classList.remove('is-wide');
    openModal(`
      <header class="ps-dialog-head"><div><small class="g-mono">${esc(order.id)}</small><h2 id="ps-dialog-title">${esc(order.partner_name || order.partner_code)}</h2><p>Placed ${esc(stamp(order.submitted_at))} · paid from balance</p></div><span class="ps-status-text ${status.key === 'attention' ? 'is-warn-text' : status.key === 'store' ? 'is-info-text' : 'is-good-text'}">${status.key === 'attention' ? 'Arrange shipment' : esc(status.label)}</span><button type="button" class="g-icon-close" data-close-record aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button></header>
      <div class="ps-product-card">${(order.items || []).map((item) => `<div class="ps-line"><span>${esc(item.sku_label || item.product || item.sku_code)}<small class="g-mono">${esc(item.sku_code)}</small></span><b class="g-mono">× ${Number(item.quantity || 0).toLocaleString('id-ID')}</b></div>`).join('')}<div class="ps-line is-total"><span>Paid from balance</span><b class="g-mono">${esc(money(order.total))}</b></div></div>
      <div class="ps-ship"><div class="ps-ship-head"><span>Ship to · est. ${esc(weightText(order))}</span><button type="button" class="ps-copy" data-copy="${esc(address)}">Copy</button></div><p>${esc(address) || 'No address recorded'}</p></div>
      ${order.label ? `<a class="ps-upload" href="${esc(order.label.url)}" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6"/></svg><span>${esc(order.label.name)}<small>Shipping label · ${esc(stamp(order.label.created_at))}</small></span></a>` : ''}
      ${status.key === 'attention' ? `<form class="ps-label-form" data-label-form><label class="ps-upload is-input"><input type="file" name="label" accept=".pdf,application/pdf" required data-label-input><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V5M8 9l4-4 4 4M5 15v4h14v-4"/></svg><span data-label-name>Choose the shipping label PDF<small>Then send it to Store Ops in one step</small></span></label><p class="admin-form-error" data-form-error hidden></p><button type="submit" class="ed-btn is-primary g-full" data-label-submit disabled>Upload label and send to Store Ops</button></form>` : ''}
      ${(order.events || []).length ? `<section class="ps-history"><span class="ps-lab">History</span><ol class="ps-timeline">${timeline(order.events)}</ol></section>` : ''}`);
  };
  const openDeposit = (id) => {
    const deposit = state.data.deposits.find((candidate) => String(candidate.id) === String(id));
    if (!deposit) return;
    const status = depositStatus(deposit);
    const resolved = ['approved', 'rejected'].includes(deposit.status);
    const amount = Number(deposit.approved_amount ?? deposit.requested_amount);
    const steps = [['pending', 'Needs review'], ['investigating', 'Investigating'], ['approved', 'Approved'], ['rejected', 'Rejected']];
    dialog.classList.add('is-wide');
    openModal(`
      <div class="ps-deposit">
        <form class="ps-deposit-main" data-deposit-form>
          <header class="ps-dialog-head"><div><small class="g-mono">Deposit #${esc(deposit.id)}</small><h2 id="ps-dialog-title">${esc(deposit.partner_name || deposit.partner_code)} · ${esc(money(deposit.requested_amount))} claimed</h2><p>Submitted ${esc(stamp(deposit.submitted_at))} · <a class="g-quiet-link" href="${esc(deposit.proof_url)}" target="_blank" rel="noopener">${deposit.proof_url ? 'proof attached ↗' : 'no proof'}</a></p></div><button type="button" class="g-icon-close" data-close-record aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button></header>
          <div class="ps-steps" role="radiogroup" aria-label="Status">${steps.map(([key, label]) => `<span role="radio" aria-checked="${deposit.status === key}" aria-disabled="true">${label}</span>`).join('')}</div>
          <div class="ps-deposit-fields">
            <label class="g-field"><span>Amount to credit</span><span class="g-prefix-field"><b>Rp</b><input type="text" name="amount" inputmode="numeric" autocomplete="off" required value="${esc(groupDigits(Math.round(amount)))}" ${resolved ? 'disabled' : ''} data-deposit-amount data-autofocus></span><small data-amount-hint class="is-warn-text"></small></label>
            <label class="g-field"><span>Review note · the partner sees this</span><textarea name="note" rows="3" maxlength="1000" placeholder="What you checked, and why the amount changed" ${resolved ? 'disabled' : ''}>${esc(deposit.review_note)}</textarea></label>
          </div>
          <p class="admin-form-error" data-form-error hidden></p>
          ${resolved ? `<div class="ps-line is-total"><span>${esc(status.label)}</span><b class="g-mono">${esc(money(amount))}</b></div>` : `<div class="ps-deposit-actions"><button type="button" class="ed-btn" data-deposit-action="investigate_deposit">Save investigation</button><span class="g-grow"></span><button type="button" class="ed-btn is-danger" data-deposit-action="reject_deposit">Reject</button><button type="button" class="ed-btn is-primary" data-deposit-action="approve_deposit" data-approve-label>Approve ${esc(money(amount))}</button></div>`}
        </form>
        <aside class="ps-history"><span class="ps-lab">History</span><ol class="ps-timeline">${timeline(deposit.events) || '<li><span class="g-caption">No history yet.</span></li>'}</ol></aside>
      </div>`);
    syncDepositAmount();
  };
  const groupDigits = (value) => { const digits = String(value ?? '').replace(/\D/g, '').replace(/^0+(?=\d)/, ''); return digits ? Number(digits).toLocaleString('id-ID') : ''; };
  const rupiahValue = (value) => Number(String(value ?? '').replace(/\D/g, '') || 0);
  const syncDepositAmount = () => {
    const form = $('[data-deposit-form]', dialog);
    if (!form) return;
    const deposit = state.data.deposits.find((candidate) => String(candidate.id) === String(state.openId));
    const amount = rupiahValue(form.elements.amount.value);
    const claimed = Number(deposit?.requested_amount || 0);
    const hint = $('[data-amount-hint]', form);
    if (hint) hint.textContent = amount && claimed && Math.abs(amount - claimed) > 0.005 ? `${money(Math.abs(claimed - amount))} ${amount < claimed ? 'less' : 'more'} than claimed` : '';
    const approve = $('[data-approve-label]', form);
    if (approve) approve.textContent = `Approve ${money(amount)}`;
  };
  const openRecord = (kind, id) => {
    state.openId = String(id);
    if (kind === 'deposit') openDeposit(id); else openOrder(id);
  };

  /* ---------- events ---------- */
  root.addEventListener('click', (event) => {
    const button = event.target.closest('button');
    if (!button) return;
    if (button.dataset.tab) { state.tab = button.dataset.tab; state.filter = 'all'; render(); }
    if (button.dataset.filter) { state.filter = button.dataset.filter; renderList(); }
    if (button.dataset.openOrder) openRecord('order', button.dataset.openOrder);
    if (button.dataset.openDeposit) openRecord('deposit', button.dataset.openDeposit);
  });
  $('[data-search]')?.addEventListener('input', (event) => { state.search = event.target.value; renderList(); });
  $('[data-partner-select]')?.addEventListener('change', (event) => {
    state.partner = event.target.value;
    const url = new URL(window.location.href);
    if (state.partner) url.searchParams.set('partner', state.partner); else url.searchParams.delete('partner');
    url.searchParams.delete('order'); url.searchParams.delete('deposit');
    window.history.replaceState({}, '', url);
    load();
  });
  modal?.addEventListener('click', async (event) => {
    if (event.target.closest('[data-close-record]')) { closeModal(); return; }
    const copy = event.target.closest('[data-copy]');
    if (copy) {
      try { await navigator.clipboard.writeText(copy.dataset.copy); copy.textContent = 'Copied'; } catch (_) { copy.textContent = 'Copy failed'; }
      setTimeout(() => { copy.textContent = 'Copy'; }, 1400);
      return;
    }
    const action = event.target.closest('[data-deposit-action]');
    if (!action) return;
    const form = action.closest('[data-deposit-form]');
    const error = $('[data-form-error]', form);
    const note = form.elements.note.value;
    if (action.dataset.depositAction === 'reject_deposit' && !note.trim()) { error.hidden = false; error.textContent = 'Add a reason before rejecting.'; return; }
    $$('button', form).forEach((node) => { node.disabled = true; });
    try {
      const payload = await request({ method: 'POST', body: JSON.stringify({ action: action.dataset.depositAction, deposit_id: Number(state.openId), amount: rupiahValue(form.elements.amount.value), note, partner_code: state.partner }) });
      state.data = payload.data || state.data;
      render();
      closeModal();
      toast(action.dataset.depositAction === 'approve_deposit' ? 'Balance approved' : action.dataset.depositAction === 'reject_deposit' ? 'Deposit rejected' : 'Investigation saved', `Deposit #${state.openId}`);
    } catch (failure) {
      $$('button', form).forEach((node) => { node.disabled = false; });
      error.hidden = false;
      error.textContent = failure.message;
    }
  });
  modal?.addEventListener('input', (event) => {
    if (!event.target.matches('[data-deposit-amount]')) return;
    // The board's grouped Rupiah (4.850.000) while typing; the caret keeps its place from the end.
    const input = event.target;
    const fromEnd = input.value.length - (input.selectionStart ?? input.value.length);
    input.value = groupDigits(input.value);
    const at = Math.max(0, input.value.length - fromEnd);
    input.setSelectionRange?.(at, at);
    syncDepositAmount();
  });
  modal?.addEventListener('change', (event) => {
    if (!event.target.matches('[data-label-input]')) return;
    const file = event.target.files?.[0];
    const form = event.target.closest('form');
    $('[data-label-name]', form).innerHTML = file ? `${esc(file.name)}<small>${(file.size / 1048576).toFixed(1)} MB · PDF</small>` : 'Choose the shipping label PDF<small>Then send it to Store Ops in one step</small>';
    $('[data-label-submit]', form).disabled = !file;
  });
  modal?.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!form.matches('[data-label-form]')) return;
    event.preventDefault();
    const body = new FormData(form);
    body.set('action', 'arrange_shipment');
    body.set('order_id', String(state.openId));
    body.set('partner_code', state.partner);
    const submit = $('[data-label-submit]', form);
    submit.disabled = true;
    submit.textContent = 'Uploading…';
    try {
      const payload = await request({ method: 'POST', body });
      state.data = payload.data || state.data;
      render();
      closeModal();
      toast('Sent to Store Ops', 'The label is stored and the order is ready to pack.');
    } catch (failure) {
      submit.disabled = false;
      submit.textContent = 'Upload label and send to Store Ops';
      $('[data-form-error]', form).hidden = false;
      $('[data-form-error]', form).textContent = failure.message;
    }
  });
  document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && modal && !modal.hidden) closeModal(); });

  const load = async () => {
    try {
      const payload = await request();
      state.data = { orders: [], deposits: [], wallets: [], summary: {}, ...(payload.data || {}) };
      render();
      // A link from a notification opens its record (?order=… or ?deposit=…) once.
      if (state.openId) {
        const kind = query.has('deposit') ? 'deposit' : 'order';
        const id = state.openId;
        state.openId = '';
        query.delete('order'); query.delete('deposit');
        openRecord(kind, id);
      }
    } catch (error) {
      $('[data-list]').innerHTML = `<div class="g-card g-table-empty is-error"><strong>Orders and balances could not be loaded</strong><span>${esc(error.message)}</span></div>`;
    }
  };
  load();
});
