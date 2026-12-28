// Online payments: how much of our money is still with somebody else (for example EZkart), what needs a person, every payment,
// and the transfers that brought the money to our bank. All sums are made by api/zero-payments/; this file only shows them.
const root = document.querySelector('[data-online-page]');

if (root) {
  const part = (name, from = root) => from.querySelector(`[data-online-${name}]`);
  const parts = (name, from = root) => [...from.querySelectorAll(`[data-online-${name}]`)];
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[character]);
  const number = (value) => Math.abs(Number(value) || 0).toLocaleString('id-ID');
  const money = (value) => `${Number(value) < 0 ? '−' : ''}Rp\u00a0${number(value)}`;
  /** "Rp" and its number stay on one line. */
  const keepAmounts = (sentence) => sentence.replace(/Rp (?=\d)/g, 'Rp\u00a0');
  const count = (amount, word) => `${number(amount)} ${word}${Number(amount) === 1 ? '' : 's'}`;
  const thisYear = new Date().getFullYear();
  // "12 Dec", with the year only when it is another one.
  const day = (date) => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(date || '')) return '';
    const value = new Date(`${date}T00:00:00Z`);
    const year = value.getUTCFullYear() === thisYear ? {} : { year: 'numeric' };
    return value.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC', ...year });
  };
  /** A moment in our time: "19:05" today, "29 Dec, 01:20" on another day. */
  const moment = (time) => {
    const inJakarta = (options) => new Date(time).toLocaleString('en-GB', { timeZone: 'Asia/Jakarta', ...options });
    const isToday = new Date(time).toLocaleDateString('en-CA', { timeZone: 'Asia/Jakarta' }) === state.overview.today;
    return inJakarta({ hour: '2-digit', minute: '2-digit', ...(isToday ? {} : { day: 'numeric', month: 'short' }) });
  };

  const state = { overview: null, show: 'held', search: '', page: 1, rows: [], loadId: 0, transferKey: '', choices: null, ask: null };
  const content = part('content');
  const recordDialog = part('record-dialog');
  const recordForm = recordDialog.querySelector('form');
  const askDialog = part('ask-dialog');
  const askForm = askDialog.querySelector('form');

  // ---------------------------------------------------------------------------------------------- talking to the server

  const ask = async (action, { query = {}, body } = {}) => {
    const url = new URL(root.dataset.endpoint, window.location.href);
    url.search = new URLSearchParams({ action, ...query });
    let response;
    let answer = null;
    try {
      response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json', 'X-JG-CSRF-Token': root.dataset.csrf } : {}) },
        body: body ? JSON.stringify(body) : undefined
      });
      answer = await response.json();
    } catch { /* no answer, or not one we can read: said below */ }
    if (answer?.ok) return answer.data;
    const error = new Error(
      response?.status === 401 ? 'You are signed out. Reload the page and sign in again.'
        : response?.status === 403 ? 'This page was open too long. Reload it and try again.'
          : answer?.error || 'No answer from Executive. Check the connection and try again.'
    );
    error.field = answer?.field || '';
    throw error;
  };
  /** What was kept back, in one word: only the fee, or the fee and more. */
  const keptWord = (transfer) => (transfer.other_deduction ? 'cost' : 'fee');
  const say = (title, message = '', tone = 'success') => window.edToast?.({ title, message, tone });
  /** One click, one request: the button waits for the answer. */
  const busy = async (button, work) => {
    if (button.disabled) return;
    button.disabled = true;
    button.classList.add('is-loading');
    try {
      await work();
    } finally {
      button.disabled = false;
      button.classList.remove('is-loading');
    }
  };

  // ------------------------------------------------------------------------------------------------- the top of the page

  const showHolders = ({ holders }) => {
    part('holders').innerHTML = holders.map((holder) => {
      const waiting = holder.still_there < 0 ? 'Paid back to customers after it was passed on. It comes off the next transfer.'
        : holder.payments === 0 ? 'Nothing is waiting there.'
          : `${count(holder.payments, 'payment')}, oldest ${day(holder.oldest_day)}`;
      const facts = [
        ['Paid by customers', money(holder.paid), ''],
        ...(holder.refunded ? [[`Paid back by ${holder.held_by}`, money(-holder.refunded), '']] : []),
        ['Passed on to us', holder.transferred ? money(-holder.transferred) : money(0), holder.fees ? `${money(holder.fees)} of it was fees` : '']
      ];
      return `<article class="fin-online-holder">
        <div class="fin-online-holder-main"><h2>At ${escapeHtml(holder.held_by)}</h2><strong>${money(holder.still_there)}</strong><p>${escapeHtml(waiting)}</p></div>
        <dl>${facts.map(([name, amount, note]) => `<div><dt>${escapeHtml(name)}${note ? `<small>${note}</small>` : ''}</dt><dd>${amount}</dd></div>`).join('')}</dl>
      </article>`;
    }).join('');
  };

  const showAttention = ({ attention }) => {
    part('attention').hidden = attention.length === 0;
    part('attention-list').innerHTML = attention.map((item, index) => `<li>
      <div>
        <h3>${escapeHtml(item.title)}<span>${[item.is_test ? 'Test' : '', item.order_id, item.customer, day(item.day)].filter(Boolean).map(escapeHtml).join(' · ')}</span></h3>
        <p>${keepAmounts(escapeHtml(item.happened))}</p>
        <p class="fin-online-attention-do">${keepAmounts(escapeHtml(item.to_do))}</p>
      </div>
      <div class="fin-online-attention-buttons">
        ${item.kind === 'courier' ? `<button type="button" class="ed-btn is-small is-quiet" data-online-sent="${index}">Sent another way</button>` : ''}
        <button type="button" class="ed-btn is-small" data-online-attention-do="${index}">${item.kind === 'courier' ? 'Book the courier' : 'Done'}</button>
      </div>
    </li>`).join('');
  };

  const showNote = ({ switched_on: switchedOn, mode, tests_count: testsCount }) => {
    const note = part('note');
    const text = testsCount ? 'This is a test installation: test payments count like real ones.'
      : switchedOn && mode !== 'production' ? 'Test mode is on. The website takes test payments only. They are listed under Test and never count as money.' : '';
    note.textContent = text;
    note.hidden = text === '';
  };

  const showHelp = ({ holders }) => {
    const [holder] = holders;
    if (!holder) return;
    part('help').innerHTML = [
      `A customer pays on the website, and the money first lands with ${escapeHtml(holder.held_by)}. It is our sale from that day. It counts as money in the bank on the day it arrives there.`,
      'When it arrives, record the transfer on this page. The fee then goes into Profit &amp; loss by itself, so do not type it in again in Accounting.',
      `When ${escapeHtml(holder.held_by)} pays a customer back, record it in <a href="../profit-loss/">Accounting</a>: “Customer refund paid”, paid from “${escapeHtml(holder.account)}”, category “Refund Paid”, and the order number under “More details”. It comes off what ${escapeHtml(holder.held_by)} still owes us, and the bank does not change.`
    ].map((line) => `<li>${line}</li>`).join('');
  };

  // -------------------------------------------------------------------------------------------------------- the payments

  const columns = ['Order', 'Day', 'Method', 'Amount', 'Fee', 'State', ''];
  part('columns').innerHTML = columns.map((name) => `<th scope="col"${['Amount', 'Fee'].includes(name) ? ' class="is-num"' : ''}>${name || '<span class="fin-sr">Actions</span>'}</th>`).join('');
  const heldLabel = () => (state.overview?.holders.length === 1 ? `At ${state.overview.holders[0].held_by}` : 'Not passed on yet');

  const showFilters = ({ counts }) => {
    const names = { held: heldLabel(), transferred: 'Transferred', waiting: 'Waiting', refunded: 'Paid back', test: 'Test' };
    // The last two are rare, so they appear only when there is something in them.
    const shown = Object.keys(names).filter((name) => !['refunded', 'test'].includes(name) || counts[name] > 0);
    if (!shown.includes(state.show)) state.show = 'held';
    part('filters').innerHTML = shown.map((name) => `<button type="button" data-online-show="${name}" aria-pressed="${name === state.show}">${escapeHtml(names[name])}<span class="ed-count">${number(counts[name])}</span></button>`).join('');
  };

  const paymentState = (row) => {
    if (row.state === 'transferred') return `Arrived ${day(row.transfer_day)}`;
    if (row.state === 'refunded') return 'Paid back';
    if (row.state === 'test') return ['paid', 'test_paid'].includes(row.page_state) ? 'Paid' : 'Not paid';
    if (row.state === 'held') {
      const days = Math.round((Date.parse(state.overview.today) - Date.parse(row.day)) / 86400000);
      return `At ${row.held_by} ${days < 1 ? 'since today' : `for ${count(days, 'day')}`}`;
    }
    if (row.until && new Date(row.until) < new Date()) return 'Time to pay is over';
    const until = row.until ? `can pay until ${moment(row.until)}` : 'waiting';
    return row.page_state === 'failed' ? `Failed, ${until}` : until[0].toUpperCase() + until.slice(1);
  };

  const showPayments = ({ rows, total, page, pages }) => {
    state.rows = rows;
    state.page = page;
    const empty = state.search ? ['Nothing found', 'Try a part of the order number or the name.']
      : {
        held: ['Nothing is waiting', 'New online payments appear here as soon as they are paid.'],
        transferred: ['No transfers yet', 'Payments appear here when you record the transfer that brought them.'],
        waiting: ['Nobody is paying right now', 'Orders whose payment page is open, but not paid, appear here.'],
        refunded: ['Nothing was paid back', ''],
        test: ['No test payments', '']
      }[state.show];
    part('payments').innerHTML = rows.map((row, index) => {
      const order = ['waiting', 'test'].includes(row.state) ? `<span class="fin-ledger-title">${escapeHtml(row.order_id)}</span>`
        : `<a class="fin-ledger-title" href="../order/?order_id=${encodeURIComponent(row.order_id)}">${escapeHtml(row.order_id)}</a>`;
      const fee = row.fee === null ? '<span title="Known when the transfer is recorded">–</span>' : money(row.fee);
      return `<tr class="admin-accounting-ledger-row">
        <td class="fin-ledger-what">${order}<span class="fin-ledger-sub">${escapeHtml(row.customer)}</span><span class="fin-ledger-phone-sub">${[day(row.day), row.method, row.customer].filter(Boolean).map(escapeHtml).join(' · ')}</span></td>
        <td class="fin-ledger-date">${day(row.day)}</td>
        <td class="fin-ledger-account">${escapeHtml(row.method || '–')}</td>
        <td class="is-num fin-ledger-amount"><span class="admin-accounting-ledger-amount">${money(row.amount)}</span>${row.refunded && row.state !== 'refunded' ? `<span class="fin-online-under">${money(row.refunded)} paid back</span>` : ''}<span class="fin-online-under fin-online-phone">${row.fee === null ? '' : `Fee ${money(row.fee)}`}</span></td>
        <td class="is-num fin-online-fee">${fee}</td>
        <td class="fin-online-state">${escapeHtml(paymentState(row))}</td>
        <td class="fin-online-act">${row.state === 'waiting' ? `<button type="button" class="ed-btn is-small" data-online-check="${index}">Check with DOKU</button>` : ''}</td>
      </tr>`;
    }).join('') || `<tr class="fin-ledger-empty"><td colspan="${columns.length}"><strong>${escapeHtml(empty[0])}</strong><span>${escapeHtml(empty[1])}</span></td></tr>`;
    part('payments-count').textContent = count(total, 'payment');
    part('foot').hidden = total === 0;
    part('pager').hidden = pages < 2;
    part('page-text').textContent = `${page} / ${pages}`;
    parts('page-step').forEach((button) => { button.disabled = page + Number(button.dataset.onlinePageStep) < 1 || page + Number(button.dataset.onlinePageStep) > pages; });
  };

  const loadPayments = async () => {
    const loadId = ++state.loadId;
    try {
      const list = await ask('payments', { query: { show: state.show, search: state.search, page: state.page } });
      if (loadId === state.loadId) showPayments(list);
    } catch (error) {
      if (loadId !== state.loadId) return;
      part('payments').innerHTML = `<tr class="fin-ledger-empty is-error"><td colspan="${columns.length}"><strong>The payments could not be loaded</strong><span>${escapeHtml(error.message)}</span></td></tr>`;
      part('foot').hidden = true;
    }
  };

  // ------------------------------------------------------------------------------------------------------- the transfers

  const showTransfers = ({ transfers }) => {
    part('transfers').innerHTML = transfers.map((transfer) => {
      const isVoid = transfer.state !== 'posted';
      const kept = transfer.provider_fee + transfer.other_deduction;
      const words = [transfer.reference, transfer.note].filter(Boolean).map(escapeHtml);
      if (isVoid) words.unshift(`<i class="is-void">Void</i>: ${escapeHtml(transfer.void_reason)}`);
      const warning = { removed: 'The fee was removed in Accounting, so it is not in Profit & loss.', changed: 'The fee was changed in Accounting.' }[transfer.fee_booking];
      return `<tr class="admin-accounting-ledger-row${isVoid ? ' is-void' : ''}">
        <td class="fin-ledger-date">${day(transfer.received_on)}</td>
        <td class="fin-ledger-what"><span class="fin-ledger-title">${escapeHtml(transfer.held_by)} to ${escapeHtml(transfer.bank)}</span>${words.length ? `<span class="fin-ledger-sub">${words.join(' · ')}</span>` : ''}${warning ? `<span class="fin-ledger-sub"><i class="is-warn">${escapeHtml(warning)}</i></span>` : ''}
          <span class="fin-ledger-phone-sub">${[day(transfer.received_on), ...words].join(' · ')}${warning ? ` <i class="is-warn">${escapeHtml(warning)}</i>` : ''}</span></td>
        <td class="fin-online-covers"><button type="button" aria-expanded="false" data-online-open="${transfer.id}">${count(transfer.payments.length, 'payment')}</button></td>
        <td class="is-num fin-online-fee">${money(transfer.gross)}</td>
        <td class="is-num fin-online-fee">${money(kept)}${transfer.other_deduction ? `<span class="fin-online-under">${money(transfer.other_deduction)} ${escapeHtml(transfer.other_reason)}</span>` : ''}</td>
        <td class="is-num fin-ledger-amount"><span class="admin-accounting-ledger-amount">${money(transfer.amount_received)}</span><span class="fin-online-under fin-online-phone">Kept back ${money(kept)}</span></td>
        <td class="fin-online-act">${isVoid ? '' : `<button type="button" class="ed-btn is-small is-quiet" data-online-void="${transfer.id}">Void</button>`}</td>
      </tr>
      <tr class="fin-online-inside" data-online-inside="${transfer.id}" hidden><td colspan="7"><ul>
        ${transfer.payments.map((payment) => `<li><span>${escapeHtml(payment.order_id)}</span><b>${money(payment.paid)}</b><small>fee ${money(payment.fee)}</small></li>`).join('')}
        ${transfer.refunds.map((refund) => `<li><span>Paid back to the customer${refund.order_id ? ` of ${escapeHtml(refund.order_id)}` : ''}, ${day(refund.date)}</span><b>${money(-refund.amount)}</b><small></small></li>`).join('')}
      </ul></td></tr>`;
    }).join('') || '<tr class="fin-ledger-empty"><td colspan="7"><strong>No transfers yet</strong><span>When money arrives in the bank, press “Record a transfer”.</span></td></tr>';
  };

  // ----------------------------------------------------------------------------------------------------- the whole page

  const load = async () => {
    const buttons = parts('refresh');
    buttons.forEach((button) => button.classList.add('is-loading'));
    try {
      const overview = await ask('overview');
      state.overview = overview;
      const isEmpty = !overview.switched_on && overview.transfers.length === 0 && overview.attention.length === 0
        && overview.holders.every((holder) => holder.paid === 0) && Object.values(overview.counts).every((amount) => amount === 0);
      part('failed').hidden = true;
      part('off').hidden = !isEmpty;
      content.hidden = isEmpty;
      // Without anybody who holds money for us there is nothing to pass on (an older order may still need its courier).
      const nobody = overview.holders.length === 0;
      part('record').hidden = nobody;
      part('holders').hidden = nobody;
      part('help').closest('details').hidden = nobody;
      showNote(overview);
      if (isEmpty) return;
      showHolders(overview);
      showAttention(overview);
      showHelp(overview);
      showFilters(overview);
      showTransfers(overview);
      await loadPayments();
    } catch (error) {
      if (state.overview) {
        say('Could not refresh', error.message, 'error');
        return;
      }
      content.hidden = true;
      part('failed').hidden = false;
      part('failed-text').textContent = error.message;
    } finally {
      buttons.forEach((button) => button.classList.remove('is-loading'));
    }
  };

  // -------------------------------------------------------------------------------------------------- recording a transfer

  const digits = (text) => String(text).replace(/\D/g, '').replace(/^0+(?=\d)/, '');
  const typed = (name) => Number(digits(recordForm.elements[name].value));
  /** Dots while typing, and the cursor stays behind the same digit. */
  const formatMoney = (input) => {
    const after = digits(input.value.slice(input.selectionStart ?? input.value.length)).length;
    const clean = digits(input.value).slice(0, 13);
    input.value = clean === '' ? '' : Number(clean).toLocaleString('id-ID');
    if (document.activeElement !== input) return;
    let position = input.value.length;
    for (let left = after; position > 0 && left > 0; position -= 1) if (/\d/.test(input.value[position - 1])) left -= 1;
    input.setSelectionRange(position, position);
  };

  const showError = (form, message = '', field = '') => {
    const box = part('error', form);
    box.textContent = message;
    box.hidden = message === '';
    form.querySelectorAll('[aria-invalid]').forEach((input) => input.removeAttribute('aria-invalid'));
    const input = form.elements[field];
    if (input instanceof HTMLElement && input.matches('input, select')) {
      input.setAttribute('aria-invalid', 'true');
      input.focus();
    }
  };

  const chosen = () => [...recordForm.querySelectorAll('[data-online-pick]:checked')];
  const showSum = () => {
    const picked = chosen();
    const boxes = [...recordForm.querySelectorAll('[data-online-pick="payment"]')];
    const pickedPayments = picked.filter((box) => box.dataset.onlinePick === 'payment');
    const all = part('pick-all');
    all.checked = boxes.length > 0 && pickedPayments.length === boxes.length;
    all.indeterminate = pickedPayments.length > 0 && !all.checked;
    part('pick-count').textContent = `${pickedPayments.length} of ${boxes.length}`;
    const total = picked.reduce((sum, box) => sum + Number(box.dataset.amount), 0);
    const kept = typed('provider_fee') + typed('other_deduction');
    const expected = total - kept;
    const arrived = typed('amount_received');
    part('reason').hidden = typed('other_deduction') === 0;
    const isTyped = recordForm.elements.amount_received.value !== '';
    const difference = arrived - expected;
    const [verdict, tone] = !isTyped || pickedPayments.length === 0 ? ['', '']
      : difference === 0 ? ['It fits', 'is-good']
        : [difference < 0 ? `${money(-difference)} is missing` : `${money(difference)} too much`, 'is-warn'];
    part('sum').innerHTML = `<div><dt>Chosen payments</dt><dd>${money(total)}</dd></div>
      <div><dt>Kept back</dt><dd>${money(-kept)}</dd></div>
      <div class="is-total"><dt>Should arrive</dt><dd>${money(expected)}</dd></div>
      <div class="${tone}"><dt>${verdict ? 'Compared with what arrived' : 'Fill in what arrived to compare'}</dt><dd>${verdict}</dd></div>`;
  };

  const showChoices = () => {
    const { payments, refunds, banks } = state.choices;
    part('pick-list').innerHTML = payments.map((payment) => `<label><input type="checkbox" value="${escapeHtml(payment.order_id)}" data-online-pick="payment" data-amount="${payment.amount}" checked>
        <span><b>${escapeHtml(payment.order_id)}</b><small>${[day(payment.day), payment.method, payment.customer].filter(Boolean).map(escapeHtml).join(' · ')}</small></span>
        <span class="fin-online-pick-amount">${money(payment.amount)}${payment.refunded ? `<small>${money(payment.refunded)} paid back</small>` : ''}</span></label>`).join('')
      + refunds.map((refund) => `<label><input type="checkbox" value="${refund.id}" data-online-pick="refund" data-amount="${-refund.open}" checked>
        <span><b>${refund.open > 0 ? 'Paid back to a customer' : 'Refund that was taken off before'}</b><small>${[day(refund.date), refund.order_id].filter(Boolean).map(escapeHtml).join(' · ')}</small></span>
        <span class="fin-online-pick-amount">${money(-refund.open)}</span></label>`).join('')
      || '<p>There are no payments waiting to be passed on.</p>';
    const bank = recordForm.elements.bank_account_key;
    const before = bank.value;
    bank.innerHTML = banks.map((account) => `<option value="${escapeHtml(account.key)}">${escapeHtml(account.name)}</option>`).join('');
    if (banks.some((account) => account.key === before)) bank.value = before;
    showSum();
  };
  const loadChoices = async (heldBy) => {
    part('record-holder').textContent = heldBy;
    state.choices = await ask('transfer_choices', { query: { held_by: heldBy } });
    showChoices();
  };

  const prepareRecord = async () => {
    const holders = state.overview.holders.map((holder) => holder.held_by);
    const first = [...state.overview.holders].sort((left, right) => right.still_there - left.still_there)[0].held_by;
    recordForm.reset();
    showError(recordForm);
    // The same key goes with every try to save this one form, so a double click or a retry cannot make a second transfer.
    state.transferKey = `web-${window.crypto.randomUUID ? window.crypto.randomUUID() : [...window.crypto.getRandomValues(new Uint8Array(16))].map((byte) => byte.toString(16).padStart(2, '0')).join('')}`;
    part('holder-field').hidden = holders.length < 2;
    recordForm.elements.held_by.innerHTML = holders.map((name) => `<option>${escapeHtml(name)}</option>`).join('');
    recordForm.elements.held_by.value = first;
    recordForm.elements.received_on.max = state.overview.today;
    recordForm.elements.received_on.value = state.overview.today;
    await loadChoices(first);
  };

  const saveRecord = async () => {
    showError(recordForm);
    const values = Object.fromEntries(new FormData(recordForm));
    try {
      const transfer = await ask('record_transfer', { body: {
        ...values,
        transfer_key: state.transferKey,
        order_ids: chosen().filter((box) => box.dataset.onlinePick === 'payment').map((box) => box.value),
        refund_ids: chosen().filter((box) => box.dataset.onlinePick === 'refund').map((box) => Number(box.value))
      } });
      recordDialog.close();
      const kept = transfer.provider_fee + transfer.other_deduction;
      say('Transfer saved', `${money(transfer.amount_received)} counts in ${transfer.bank} now.${kept ? ` The ${keptWord(transfer)} of ${money(kept)} is in Profit & loss.` : ''}`);
      await load();
    } catch (error) {
      showError(recordForm, error.message, error.field);
    }
  };

  // ------------------------------------------------------------------------------------------- questions with one answer

  /** A small dialog that asks for a few words: what you did, or why. */
  const openAsk = ({ title, text, label, save, danger = false, work }) => {
    askForm.reset();
    showError(askForm);
    part('ask-title').textContent = title;
    part('ask-text').textContent = text;
    part('ask-label').textContent = label;
    const button = part('ask-save');
    button.textContent = save;
    button.className = `ed-btn ${danger ? 'is-danger' : 'is-primary'}`;
    state.ask = work;
    askDialog.showModal();
  };
  const askVoid = (transfer) => {
    const kept = transfer.provider_fee + transfer.other_deduction;
    openAsk({
      title: 'Void this transfer?',
      text: `${count(transfer.payments.length, 'payment')} ${transfer.payments.length === 1 ? 'goes' : 'go'} back to “At ${transfer.held_by}”. ${money(transfer.amount_received)} no longer counts in ${transfer.bank}${kept ? `, and the ${keptWord(transfer)} of ${money(kept)} leaves Profit & loss` : ''}. The transfer stays in the list.`,
      label: 'Why?',
      save: 'Void transfer',
      danger: true,
      work: async (reason) => {
        await ask('void_transfer', { body: { transfer_id: transfer.id, reason } });
        say('Transfer voided');
      }
    });
  };
  const askDone = (item) => openAsk({
    title: item.title,
    text: `${item.order_id}. ${item.to_do}`,
    label: 'What did you do?',
    save: 'Done',
    work: async (note) => {
      await ask('done', { body: { id: item.id, note } });
      say('Marked as done');
    }
  });
  const askSent = (item) => openAsk({
    title: 'Sent another way?',
    text: `${item.order_id} leaves this list, and Executive does not book a courier for it any more.`,
    label: 'How was it sent?',
    save: 'Save',
    work: async (note) => {
      await ask('sent_another_way', { body: { order_id: item.order_id, note } });
      say('Marked as sent');
    }
  });
  const bookCourier = async (item) => {
    try {
      const answer = await ask('book_courier', { body: { order_id: item.order_id } });
      say('Courier booked', answer.message);
    } catch (error) {
      say('The courier is not booked', error.message, 'error');
    }
    await load();
  };

  // --------------------------------------------------------------------------------------------------------- the buttons

  root.addEventListener('click', async (event) => {
    const button = event.target.closest('button');
    if (!button) return;
    const is = (name) => button.hasAttribute(`data-online-${name}`);
    if (is('refresh')) await load();
    if (is('record')) {
      let isReady = false;
      await busy(button, async () => {
        try {
          await prepareRecord();
          isReady = true;
        } catch (error) {
          say('Could not open the form', error.message, 'error');
        }
      });
      // The button had to wait and lost the focus. It gets it back, so that closing the form returns there.
      button.focus();
      if (isReady) {
        recordDialog.showModal();
        recordForm.elements.amount_received.focus();
      }
    }
    if (is('close')) button.closest('dialog').close();
    if (is('attention-do')) {
      const item = state.overview.attention[Number(button.dataset.onlineAttentionDo)];
      if (item.kind === 'courier') await busy(button, () => bookCourier(item)); else askDone(item);
    }
    if (is('sent')) askSent(state.overview.attention[Number(button.dataset.onlineSent)]);
    if (is('show')) {
      state.show = button.dataset.onlineShow;
      state.page = 1;
      showFilters(state.overview);
      part('filters').querySelector('[aria-pressed="true"]').focus();
      await loadPayments();
    }
    if (is('page-step')) {
      state.page += Number(button.dataset.onlinePageStep);
      await loadPayments();
    }
    if (is('check')) await busy(button, async () => {
      try {
        const answer = await ask('check', { body: { invoice_number: state.rows[Number(button.dataset.onlineCheck)].invoice_number } });
        say(answer.message, '', answer.needs_attention ? 'error' : 'info');
        await load();
      } catch (error) {
        say('DOKU was not asked', error.message, 'error');
      }
    });
    if (is('open')) {
      const isOpen = button.getAttribute('aria-expanded') === 'true';
      button.setAttribute('aria-expanded', String(!isOpen));
      root.querySelector(`[data-online-inside="${button.dataset.onlineOpen}"]`).hidden = isOpen;
    }
    if (is('void')) askVoid(state.overview.transfers.find((transfer) => transfer.id === Number(button.dataset.onlineVoid)));
  });

  let searchTimer = 0;
  part('search').addEventListener('input', (event) => {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(() => {
      state.search = event.target.value.trim();
      state.page = 1;
      loadPayments();
    }, 250);
  });

  recordForm.addEventListener('input', (event) => {
    if (event.target.matches('[data-online-money]')) formatMoney(event.target);
    if (event.target.matches('[data-online-pick-all]')) {
      recordForm.querySelectorAll('[data-online-pick="payment"]').forEach((box) => { box.checked = event.target.checked; });
    }
    if (event.target.name === 'held_by') {
      loadChoices(event.target.value).catch((error) => showError(recordForm, error.message));
      return;
    }
    if (state.choices) showSum();
  });
  recordForm.addEventListener('submit', (event) => {
    event.preventDefault();
    busy(recordForm.querySelector('[type="submit"]'), saveRecord);
  });
  askForm.addEventListener('submit', (event) => {
    event.preventDefault();
    busy(part('ask-save'), async () => {
      showError(askForm);
      const answer = askForm.elements.answer.value.trim();
      if (answer === '') {
        showError(askForm, 'Write a few words, so that others understand it later.', 'answer');
        return;
      }
      try {
        await state.ask(answer);
        askDialog.close();
        await load();
      } catch (error) {
        showError(askForm, error.message, 'answer');
      }
    });
  });

  load();
}
