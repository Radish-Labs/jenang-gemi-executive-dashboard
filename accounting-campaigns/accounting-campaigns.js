// "Ads without a campaign": the open ad charges, and the shortest way to give each of them one. Below them are the other
// marketing costs, such as creators and affiliates, where a campaign is optional.
// Accounting decides what counts as ad spend and what is still open. This page saves with the same action as the
// Campaign part of a bill or transaction, so paid bills and wallet charges work too.
const root = document.querySelector('[data-campaigns-page]');

if (root && window.CampaignPicker) {
  const { share, brandKey, nameOf } = window.CampaignPicker;
  const endpoint = root.dataset.campaignsEndpoint || '../api/accounting/';
  const PAGE_SIZE = 25;
  const TIMEZONE = 'Asia/Jakarta';
  const find = (name) => root.querySelector(`[data-campaigns-${name}]`);
  const refs = {
    connect: find('connect'), totals: find('totals'), openCard: find('open-card'),
    month: find('month'), monthField: find('month-field'), refresh: find('refresh'), search: find('search'),
    bulk: find('bulk'), bulkCount: find('bulk-count'), bulkNote: find('bulk-note'), bulkAccept: find('bulk-accept'), bulkAssign: find('bulk-assign'), bulkNone: find('bulk-none'), bulkClear: find('bulk-clear'),
    dialog: find('dialog'), form: find('form'), dialogTitle: find('dialog-title'), dialogCopy: find('dialog-copy'), dialogPicker: find('dialog-picker'), dialogSave: find('dialog-save')
  };
  // The two lists of the page, with their own words. The same code draws and saves both.
  const makeList = (prefix, words) => ({ ...words, page: 1, board: find(`${prefix}board`), body: find(`${prefix}body`), meta: find(`${prefix}meta`), pickAll: find(`${prefix}pick-all`), pager: find(`${prefix}pager`), pageText: find(`${prefix}page-text`) });
  const ads = makeList('', { name: 'ads', spend: 'Ad spend', one: 'ad charge', word: 'charge' });
  const costs = makeList('other-', { name: 'costs', spend: 'Costs', one: 'cost', word: 'cost', needed: 'Choose a campaign for this cost, or mark it as not for a campaign.' });
  const lists = [ads, costs];
  // One set per month and one for 'all', with both lists as the server answered them: { ads: { items, totals, more, months }, costs: { … } }.
  const state = { campaigns: [], sets: new Map(), month: 'all', search: '', picked: new Set(), busy: new Set(), saving: false, message: null };
  const loading = ads.body.innerHTML; // the grey lines that the page comes with
  let dialog = null;
  let loadNumber = 0;
  let refreshTimer = 0;

  const escapeHtml = (value) => String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
  const rupiah = (value) => `Rp ${Math.round(Number(value) || 0).toLocaleString('id-ID')}`;
  const compact = (value) => {
    const amount = Math.abs(Number(value) || 0);
    const fixed = (number, digits) => number.toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });
    if (amount >= 1e9) return `Rp ${fixed(amount / 1e9, amount >= 1e10 ? 1 : 2)}B`;
    if (amount >= 1e6) return `Rp ${fixed(amount / 1e6, 1)}M`;
    return amount >= 1e3 ? `Rp ${Math.round(amount / 1e3)}K` : `Rp ${Math.round(amount)}`;
  };
  const sum = (items, field) => items.reduce((total, item) => total + Number(item[field] || 0), 0);
  const count = (number, one, many = `${one}s`) => `${number.toLocaleString('id-ID')} ${number === 1 ? one : many}`;
  const thisMonth = () => new Intl.DateTimeFormat('en-CA', { timeZone: TIMEZONE }).format(new Date()).slice(0, 7);
  const monthName = (month) => new Intl.DateTimeFormat('en-GB', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${month}-01T00:00:00Z`));
  const dayName = (date) => new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', timeZone: 'UTC' }).format(new Date(`${date}T00:00:00Z`));
  const keyOf = (item) => `${item.entity_type}:${item.entity_id}`;
  const listFor = (items) => (items.every((item) => item.list === 'ads') ? ads : costs); // for its words: an ad charge is a cost too
  const toast = (title, options = {}) => window.edToast?.({ title, ...options });

  const request = async (query, body) => {
    const response = await fetch(`${endpoint}?${new URLSearchParams({ ...query, _ts: Date.now() })}`, {
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}) },
      ...(body ? { method: 'POST', body: JSON.stringify(body) } : {})
    });
    const payload = await response.json().catch(() => null);
    if (!response.ok || !payload || payload.ok === false) throw new Error(payload?.errors?.[0]?.message || payload?.error || 'Accounting did not answer. Try again in a moment.');
    return payload.data || {};
  };
  const readSet = async (month) => {
    const data = await request({ action: 'marketing_unmatched', ...(month === 'all' ? {} : { month }) });
    const read = (list, name) => ({ items: (Array.isArray(list?.items) ? list.items : []).map((item) => ({ ...item, list: name })), totals: list?.totals || {}, more: Number(list?.more || 0), months: { ...list?.months } });
    return { ads: read(data, 'ads'), costs: read(data.other_costs, 'costs') };
  };

  // ---------- what is on screen ----------
  const setOf = (list, month) => state.sets.get(month)?.[list.name];
  const inView = (list) => setOf(list, state.month)?.items
    || (setOf(list, 'all')?.items || []).filter((item) => item.month === state.month);
  const listed = (list) => {
    const words = state.search.trim().toLowerCase().split(/\s+/).filter(Boolean);
    return inView(list).filter((item) => words.every((word) => `${item.label} ${item.brand} ${item.category} ${item.amount} ${nameOf(state.campaigns, item.suggested)}`.toLowerCase().includes(word)));
  };
  // 'all' stops at the newest 500 charges, so an older month can hold some that are not in it.
  const everything = () => [...new Map([...[...state.sets.values()].flatMap((set) => [...set.ads.items, ...set.costs.items]), ...inView(ads), ...inView(costs)].map((item) => [keyOf(item), item])).values()];
  const picked = () => everything().filter((item) => state.picked.has(keyOf(item)));

  const drawMonths = () => {
    const counts = new Map(Object.entries({ [thisMonth()]: 0, ...setOf(ads, 'all')?.months }));
    // The number is about ads. A month with other costs only can be chosen too.
    [state.month, ...Object.keys(setOf(costs, 'all')?.months || {})].forEach((month) => { if (month !== 'all' && !counts.has(month)) counts.set(month, 0); });
    refs.month.innerHTML = [`<option value="all">All months</option>`, ...[...counts].sort(([a], [b]) => b.localeCompare(a))
      .map(([month, open]) => `<option value="${escapeHtml(month)}">${escapeHtml(monthName(month))}${open ? ` · ${open} open` : ''}</option>`)].join('');
    refs.month.value = state.month;
  };
  const drawTotals = () => {
    const set = setOf(ads, state.month);
    const totals = set?.totals;
    root.querySelectorAll('[data-campaigns-total]').forEach((node) => {
      const value = totals?.[node.dataset.campaignsTotal];
      node.textContent = value === undefined ? '—' : compact(value);
      node.title = value === undefined ? '' : rupiah(value);
    });
    const spend = Number(totals?.spend || 0);
    find('scope').textContent = state.month === 'all' ? 'All months' : monthName(state.month);
    find('share').textContent = spend > 0 ? [`${Math.floor((Number(totals.allocated || 0) / spend) * 100)}% of ad spend`, Number(totals.exempt || 0) > 0 ? `${compact(totals.exempt)} needs no campaign` : ''].filter(Boolean).join(' · ') : '';
    find('count').textContent = set ? count(set.items.length + set.more, 'ad charge') : '';
    refs.openCard.classList.toggle('is-warn', Boolean(set?.items.length));
  };

  // The three totals of a month sit at the head of its charges. They load when that month comes on screen.
  const monthTotals = (list, month) => {
    const totals = setOf(list, month)?.totals;
    if (!totals) return '';
    return `<span>${list.spend} <b>${rupiah(totals.spend)}</b></span><span>Assigned <b>${rupiah(totals.allocated)}</b></span>${Number(totals.exempt || 0) > 0 ? `<span>Not for a campaign <b>${rupiah(totals.exempt)}</b></span>` : ''}<span>Without a campaign <b>${rupiah(totals.unassigned)}</b></span>`;
  };
  const asking = new Set(); // both lists can show the same month, and one answer is enough for them
  const fillMonth = async (month) => {
    const number = loadNumber;
    const key = `${number} ${month}`;
    if (state.sets.has(month) || asking.has(key)) return;
    asking.add(key);
    const set = await readSet(month).catch(() => null);
    asking.delete(key);
    if (!set || number !== loadNumber) return;
    state.sets.set(month, set);
    lists.forEach((list) => {
      const node = list.body.querySelector(`[data-campaigns-month-totals="${month}"]`);
      if (node) node.innerHTML = monthTotals(list, month);
    });
  };
  const monthMarkup = (list, month, items) => {
    const chosen = items.filter((item) => state.picked.has(keyOf(item))).length;
    return `
      <tr class="fin-campaigns-month">
        <td class="fin-campaigns-check"><input type="checkbox" data-campaigns-pick-month="${escapeHtml(month)}"${chosen === items.length ? ' checked' : ''} aria-label="Select every ${list.word} in ${escapeHtml(monthName(month))}"></td>
        <th scope="rowgroup" colspan="5"><div><strong>${escapeHtml(monthName(month))}</strong><p data-campaigns-month-totals="${escapeHtml(month)}">${monthTotals(list, month)}</p></div></th>
      </tr>`;
  };
  const rowMarkup = (item) => {
    const key = keyOf(item);
    const busy = state.busy.has(key) ? ' is-loading' : '';
    const part = Number(item.allocated || 0) > 0;
    const suggested = item.suggested ? nameOf(state.campaigns, item.suggested) : '';
    const facts = [item.entity_type === 'bill' ? 'Bill' : '', item.category].filter(Boolean).map(escapeHtml).join(' · ');
    return `
      <tr class="admin-accounting-ledger-row${state.picked.has(key) ? ' is-picked' : ''}" data-campaigns-row="${escapeHtml(key)}">
        <td class="fin-campaigns-check"><input type="checkbox" data-campaigns-pick${state.picked.has(key) ? ' checked' : ''} aria-label="Select ${escapeHtml(item.label)}, ${escapeHtml(dayName(item.date))}, ${rupiah(item.unassigned)}"></td>
        <td class="fin-ledger-date"><time datetime="${escapeHtml(item.date)}">${escapeHtml(dayName(item.date))}</time></td>
        <td class="fin-ledger-what"><a class="fin-campaigns-open" href="../profit-loss/?open=${escapeHtml(encodeURIComponent(key))}" title="Open in Accounting">${escapeHtml(item.label || item.category)}</a><small class="fin-ledger-sub"><span class="fin-campaigns-phone">${escapeHtml(dayName(item.date))} · </span>${facts}<span class="fin-campaigns-narrow"> · ${escapeHtml(item.brand)}</span></small></td>
        <td class="fin-campaigns-brand">${escapeHtml(item.brand)}</td>
        <td class="fin-ledger-amount is-num"><b class="admin-accounting-ledger-amount">${rupiah(item.unassigned)}</b>${part ? `<small>left of ${rupiah(item.amount)}</small>` : ''}</td>
        <td class="fin-campaigns-do"><div>
          ${suggested
            ? `<button type="button" class="ed-btn is-small fin-campaigns-accept${busy}" data-campaigns-accept title="Assign ${rupiah(item.unassigned)} to ${escapeHtml(suggested)} (${escapeHtml(item.suggested)})" aria-label="Assign ${escapeHtml(item.label)} to ${escapeHtml(suggested)}, ${escapeHtml(item.suggested)}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5 10 17l9-10"/></svg><span>${escapeHtml(suggested)}</span></button><button type="button" class="ed-btn is-small is-quiet" data-campaigns-choose aria-label="Choose something else for ${escapeHtml(item.label)}">Other</button>`
            : `<button type="button" class="ed-btn is-small" data-campaigns-choose aria-label="Choose a campaign for ${escapeHtml(item.label)}">Choose campaign</button>`}
        </div></td>
      </tr>`;
  };
  // Only the ads say that nothing is open. The other costs are not there then.
  const emptyMarkup = () => {
    const all = setOf(ads, 'all');
    if (all?.more && !state.sets.has(state.month)) return loading; // an older month is on its way, and nobody knows yet what is in it
    const others = state.month !== 'all' && all ? all.items.length + all.more : 0;
    const [title, copy] = state.search.trim()
      ? ['No ad charge matches', listed(costs).length ? 'Look below, under Other marketing costs.' : 'Try another word.']
      : [`Every ad charge${state.month === 'all' ? '' : ` in ${monthName(state.month)}`} has a campaign`, others ? `${count(others, 'charge')} in other months ${others === 1 ? 'is' : 'are'} still open.` : 'New ones show up here.'];
    return `<tr class="fin-ledger-empty"><td colspan="6"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5 10 17l9-10"/></svg><strong>${escapeHtml(title)}</strong><span>${escapeHtml(copy)}</span>${others && !state.search.trim() ? '<button type="button" class="ed-btn is-small" data-campaigns-all-months>Show all months</button>' : ''}</td></tr>`;
  };
  const drawList = (list, still = false) => {
    const { body, pickAll } = list;
    const items = listed(list);
    const pages = Math.max(1, Math.ceil(items.length / PAGE_SIZE));
    list.page = Math.min(Math.max(1, list.page), pages);
    const start = (list.page - 1) * PAGE_SIZE;
    const months = [...new Set(items.map((item) => item.month))];
    let current = '';
    const focused = body.contains(document.activeElement) ? document.activeElement : null;
    const focusedRow = focused?.closest('[data-campaigns-row]')?.dataset.campaignsRow;
    const focusedName = focused && ['data-campaigns-accept', 'data-campaigns-choose', 'data-campaigns-pick', 'data-campaigns-pick-month', 'href'].find((name) => focused.hasAttribute(name));
    const focusedMonth = focused?.dataset.campaignsPickMonth;
    body.classList.toggle('is-still', still); // only a new list or page moves in; saving one row does not
    body.innerHTML = items.slice(start, start + PAGE_SIZE).map((item) => {
      const head = item.month !== current ? monthMarkup(list, item.month, items.filter((other) => other.month === item.month)) : '';
      current = item.month;
      return head + rowMarkup(item);
    }).join('') || (list === ads ? emptyMarkup() : '');
    body.querySelectorAll('[data-campaigns-pick-month]').forEach((node) => {
      const own = items.filter((item) => item.month === node.dataset.campaignsPickMonth);
      const chosen = own.filter((item) => state.picked.has(keyOf(item))).length;
      node.indeterminate = chosen > 0 && chosen < own.length;
      fillMonth(node.dataset.campaignsPickMonth);
    });
    if (focusedName) body.querySelector(focusedMonth ? `[data-campaigns-pick-month="${focusedMonth}"]` : `[data-campaigns-row="${focusedRow}"] [${focusedName}]`)?.focus({ preventScroll: true });
    const chosen = items.filter((item) => state.picked.has(keyOf(item))).length;
    pickAll.checked = items.length > 0 && chosen === items.length;
    pickAll.indeterminate = chosen > 0 && chosen < items.length;
    pickAll.disabled = !items.length;
    const more = setOf(list, state.month)?.more || 0;
    list.meta.textContent = items.length ? `${count(items.length, list.one)}${months.length > 1 ? ` in ${months.length} months` : ''} · ${rupiah(sum(items, 'unassigned'))}${more ? ` · ${more.toLocaleString('id-ID')} older ones follow when these are done` : ''}` : '';
    list.pager.hidden = pages < 2;
    list.pageText.textContent = `${list.page} / ${pages}`;
    list.pager.querySelector('[data-campaigns-page-step="-1"]').disabled = list.page <= 1;
    list.pager.querySelector('[data-campaigns-page-step="1"]').disabled = list.page >= pages;
    if (list === costs) list.board.hidden = !items.length; // nothing to say when there is none
  };
  const drawLists = (still) => lists.forEach((list) => drawList(list, still));

  // ---------- the bar for several charges ----------
  const brandOf = (items) => {
    const keyed = new Map(items.filter((item) => brandKey(item.brand)).map((item) => [brandKey(item.brand), item.brand]));
    return { brand: [...keyed.values()][0] || '', mixed: keyed.size > 1 };
  };
  const drawBulk = () => {
    const items = picked();
    const { text = '', isError = false } = state.message || {};
    refs.bulk.hidden = !items.length && !text;
    if (refs.bulk.hidden) return;
    const suggested = items.filter((item) => item.suggested).length;
    const { mixed } = brandOf(items);
    refs.bulkCount.textContent = `${count(items.length, listFor(items).word)} selected`;
    refs.bulkNote.textContent = text || (mixed ? 'A campaign belongs to one brand. Select one brand to assign them together.' : rupiah(sum(items, 'unassigned')));
    refs.bulk.classList.toggle('is-error', isError);
    refs.bulkAccept.hidden = !suggested;
    refs.bulkAccept.textContent = suggested === 1 ? 'Use the suggestion' : `Use ${suggested} suggestions`;
    refs.bulkAssign.disabled = state.saving || mixed;
    refs.bulkAccept.disabled = state.saving;
    refs.bulkNone.disabled = state.saving;
    refs.bulkClear.disabled = state.saving;
  };
  // A message about the last save stays until somebody does the next thing.
  const say = (text = '', isError = false) => { state.message = text ? { text, isError } : null; drawBulk(); };
  const draw = (still = false) => {
    drawMonths();
    drawTotals();
    drawLists(still);
    drawBulk();
  };

  // ---------- loading ----------
  const load = async ({ quiet = false } = {}) => {
    const number = loadNumber += 1;
    window.clearTimeout(refreshTimer);
    refs.refresh.classList.add('is-loading');
    try {
      const wanted = [...new Set(['all', state.month, ...(quiet ? state.sets.keys() : [])])];
      const [list, ...sets] = await Promise.all([
        request({ action: 'marketing_campaigns' }).catch((error) => { if (/^Unknown Accounting action/.test(error.message)) return {}; throw error; }),
        ...wanted.map((month) => readSet(month).catch((error) => error))
      ]);
      if (number !== loadNumber) return;
      state.campaigns = Array.isArray(list.campaigns) ? list.campaigns : [];
      const connected = state.campaigns.length > 0;
      refs.connect.hidden = connected;
      refs.totals.hidden = ads.board.hidden = refs.monthField.hidden = !connected;
      if (!connected) { costs.board.hidden = true; state.picked.clear(); drawBulk(); return; }
      const broken = sets.find((set) => set instanceof Error);
      if (broken) throw broken;
      state.sets = new Map(wanted.map((month, index) => [month, sets[index]]));
      const open = new Set(everything().map(keyOf));
      state.picked.forEach((key) => { if (!open.has(key)) state.picked.delete(key); });
      draw(quiet);
    } catch (error) {
      if (number !== loadNumber) return;
      if (quiet) { toast('The list was not refreshed', { message: error.message, tone: 'error' }); return; }
      refs.totals.hidden = ads.board.hidden = false;
      ads.body.innerHTML = `<tr class="fin-ledger-empty is-error"><td colspan="6"><strong>The ad charges did not load</strong><span>${escapeHtml(error.message)}</span><button type="button" class="ed-btn is-small" data-campaigns-retry>Try again</button></td></tr>`;
      ads.meta.textContent = '';
    } finally {
      if (number === loadNumber) refs.refresh.classList.remove('is-loading');
    }
  };
  const refreshSoon = () => {
    window.clearTimeout(refreshTimer);
    refreshTimer = window.setTimeout(() => { if (state.saving || dialog) refreshSoon(); else load({ quiet: true }); }, 1500);
  };

  // ---------- saving ----------
  // Several suggestions can be pressed quickly. They are saved one after the other.
  let turn = Promise.resolve();
  const inTurn = (work) => {
    const mine = turn.then(work);
    turn = mine.catch(() => {});
    return mine;
  };
  const post = (item, allocations, note) => request({}, {
    action: 'save_campaign_allocations',
    entity_type: item.entity_type,
    entity_id: Number(item.entity_id),
    allocations,
    ...(note === undefined ? {} : { no_campaign: true, note })
  });
  // What the entry has right now. It keeps the campaigns it already has, and Undo puts exactly this back.
  const readEntry = async (item) => {
    const entry = (await request({ action: item.entity_type, [`${item.entity_type}_id`]: item.entity_id }))[item.entity_type];
    if (!entry) throw new Error('This entry does not exist any more.');
    const links = (entry.campaign_allocations || []).map((row) => ({ campaign_code: row.campaign_code, campaign_name: row.campaign_name, amount: Number(row.amount) }));
    const amount = Number(item.entity_type === 'bill' ? entry.total_amount : entry.amount);
    return { amount, links, open: Math.max(0, amount - sum(links, 'amount')), note: entry.campaign_state === 'exempt' ? String(entry.campaign_note || '') : undefined };
  };
  // Somebody else may have done it since this list was read. Then there is nothing left to give away, and saying "Assigned" would
  // be wrong. The list is loaded again after every save.
  const mustBeOpen = ({ open, links, note }, item, whole = false) => {
    if (note !== undefined) throw new Error(`Somebody already marked this ${listFor([item]).word} as not for a campaign. The list is loading again.`);
    if (!open || (whole && links.length)) throw new Error(`Somebody already gave this ${listFor([item]).word} a campaign. The list is loading again.`);
  };
  const together = (links, more) => {
    const amounts = new Map(links.map((row) => [row.campaign_code, row.amount]));
    more.forEach((row) => amounts.set(row.campaign_code, (amounts.get(row.campaign_code) || 0) + row.amount));
    return [...amounts].filter(([, amount]) => amount > 0).map(([campaign_code, amount]) => ({ campaign_code, amount }));
  };
  // Shows the result at once. The server's own numbers follow with refreshSoon(). A bill is listed with what was paid,
  // while its campaigns are for the whole bill, so its paid part gets the same share.
  const settle = (saved, part, exempt) => {
    const key = keyOf(saved);
    const done = new Set();
    state.sets.forEach((both) => {
      const set = both[saved.list];
      const item = set.items.find((other) => keyOf(other) === key);
      if (!item) return;
      const allocated = exempt ? Number(item.allocated || 0) : Math.round(Number(item.amount) * Math.min(1, part));
      const left = exempt ? 0 : Number(item.amount) - allocated;
      const closed = Number(item.unassigned) - left;
      set.totals = { ...set.totals, allocated: Number(set.totals.allocated || 0) + (exempt ? 0 : closed), exempt: Number(set.totals.exempt || 0) + (exempt ? closed : 0), unassigned: Number(set.totals.unassigned || 0) - closed };
      set.items = left > 0 ? set.items.map((other) => (other === item ? { ...item, allocated, unassigned: left } : other)) : set.items.filter((other) => other !== item);
      if (left <= 0) done.add(item.month);
    });
    const { months = {} } = state.sets.get('all')?.[saved.list] || {};
    done.forEach((month) => { if (months[month]) months[month] -= 1; });
    state.picked.delete(key);
  };
  // One request per charge, so a refused one never holds up the others. plan() gives the complete new set.
  const save = async (items, plan, title) => {
    const done = [];
    const failed = [];
    state.saving = true;
    state.message = null;
    loadNumber += 1; // a list that is on its way was read before this
    for (const [index, item] of items.entries()) {
      if (items.length > 1) say(`Saving ${index + 1} of ${items.length}…`);
      try {
        const entry = await readEntry(item);
        const { allocations, note } = plan(entry, item);
        await post(item, allocations, note);
        done.push([item, entry]);
        settle(item, sum(allocations, 'amount') / entry.amount, note !== undefined);
      } catch (error) {
        failed.push([item, error.message]);
      }
    }
    state.saving = false;
    state.message = failed.length && items.length > 1 ? { text: `${count(failed.length, listFor(items).word)} not saved. ${failed[0][1]}`, isError: true } : null;
    draw(true);
    if (done.length) {
      toast(done.length === 1 ? title : `${count(done.length, listFor(items).word)}: ${title.charAt(0).toLowerCase()}${title.slice(1)}`, { duration: 7000, action: { label: 'Undo', onClick: () => inTurn(() => undo(done)) } });
    }
    refreshSoon();
    return failed;
  };
  const undo = async (done) => {
    let failed = '';
    for (const [item, entry] of done) await post(item, entry.links, entry.note).catch((error) => { failed = error.message; });
    if (failed) toast('Not everything was put back', { message: failed, tone: 'error' });
    await load({ quiet: true });
  };
  const useSuggestions = (items) => save(items, (entry, item) => {
    mustBeOpen(entry, item);
    return { allocations: together(entry.links, [{ campaign_code: item.suggested, amount: entry.open }]) };
  }, items.length === 1 ? `Assigned to ${nameOf(state.campaigns, items[0].suggested)}` : 'Assigned to the suggested campaigns');

  // ---------- the dialog: one charge, or several at once ----------
  const openDialog = async (items, exempt = false) => {
    const [item] = items;
    const several = items.length > 1;
    const { one, word, needed } = listFor(items);
    let entry = null;
    try {
      entry = several ? null : await readEntry(item);
    } catch (error) {
      toast(`This ${word} did not open`, { message: error.message, tone: 'error' });
      return;
    }
    const total = several ? sum(items, 'unassigned') : entry.amount;
    refs.dialogTitle.textContent = several ? count(items.length, one) : (item.label || item.category);
    refs.dialogCopy.textContent = several
      ? `${rupiah(total)} together. A split is used for each ${word} in the same proportion.`
      : [dayName(item.date), item.category, item.brand, `${entry.amount === Number(item.amount) ? '' : 'whole bill '}${rupiah(entry.amount)}`].filter(Boolean).join(' · ');
    const { brand, mixed } = brandOf(items);
    dialog = { items, several, picker: window.CampaignPicker.create(refs.dialogPicker, { campaigns: mixed ? [] : state.campaigns, brand, amount: total, required: true, needed, value: { allocations: entry?.links, exempt: exempt || entry?.note !== undefined, note: entry?.note } }) };
    refs.dialog.showModal();
    dialog.picker.focus();
  };
  const saveDialog = async () => {
    const { items, several, picker } = dialog;
    const problem = picker.problem();
    if (problem) { picker.showError(problem); picker.focus(); return; }
    const choice = picker.payload();
    const note = choice.campaign_exempt?.note;
    const chosen = choice.campaign_allocations || [];
    const rest = picker.total() - sum(chosen, 'amount');
    const title = note !== undefined ? 'Marked as not for a campaign' : `Assigned to ${chosen.length === 1 ? nameOf(state.campaigns, chosen[0]) : `${chosen.length} campaigns`}`;
    refs.dialogSave.disabled = true;
    // A partly assigned charge has a campaign, so "Not for a campaign" for several charges leaves it alone.
    const affected = several && note !== undefined ? items.filter((item) => !(Number(item.allocated || 0) > 0)) : items;
    if (several) refs.dialog.close();
    const failed = await inTurn(() => save(affected, (entry, item) => {
      if (several) mustBeOpen(entry, item, note !== undefined);
      if (note !== undefined) return { allocations: [], note };
      if (!several) return { allocations: chosen };
      const parts = share(entry.open, [...chosen.map((row) => row.amount), rest]);
      return { allocations: together(entry.links, chosen.map((row, index) => ({ campaign_code: row.campaign_code, amount: parts[index] }))) };
    }, title));
    refs.dialogSave.disabled = false;
    if (affected.length < items.length && !failed.length) say(`${count(items.length - affected.length, listFor(items).word)} not changed: a part already has a campaign.`);
    if (several) return;
    if (failed.length) { picker.showError(failed[0][1]); picker.focus(); return; }
    refs.dialog.close();
  };

  // ---------- events ----------
  const itemOf = (node) => lists.flatMap(inView).find((item) => keyOf(item) === node.closest('[data-campaigns-row]')?.dataset.campaignsRow);
  const setMonth = (month) => {
    state.month = month;
    lists.forEach((list) => { list.page = 1; });
    const url = new URL(window.location.href);
    if (month === 'all') url.searchParams.delete('month'); else url.searchParams.set('month', month);
    window.history.replaceState(window.history.state, '', url);
    draw();
    if (state.sets.has(month)) return;
    readSet(month).then((set) => { state.sets.set(month, set); if (state.month === month) draw(true); }).catch((error) => {
      toast('This month did not load', { message: error.message, tone: 'error' });
      if (state.month === month && !inView(ads).length) setMonth('all'); // nothing is known about it, so it can be chosen again
    });
  };
  const pick = (items, on) => {
    items.forEach((item) => { if (on) state.picked.add(keyOf(item)); else state.picked.delete(keyOf(item)); });
    state.message = null;
    drawLists(true);
    drawBulk();
  };

  lists.forEach((list) => list.body.addEventListener('keydown', (event) => { if (event.repeat && event.key === 'Enter') event.preventDefault(); })); // a long press is one press
  lists.forEach((list) => list.body.addEventListener('click', async (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const item = target && itemOf(target);
    const accept = target?.closest('[data-campaigns-accept]');
    if (accept && item && !state.busy.has(keyOf(item))) {
      state.busy.add(keyOf(item));
      accept.classList.add('is-loading');
      await inTurn(async () => {
        const place = [...list.body.querySelectorAll('[data-campaigns-row]')].findIndex((row) => row.dataset.campaignsRow === keyOf(item));
        const failed = await useSuggestions([item]);
        state.busy.delete(keyOf(item));
        if (failed.length) { toast('Not saved', { message: failed[0][1], tone: 'error' }); drawLists(true); }
        // The focus went away with the row. The next charge takes its place, so a keyboard user can go on pressing Enter.
        const next = list.body.querySelectorAll('[data-campaigns-row]');
        if (document.activeElement === document.body) next[Math.min(place, next.length - 1)]?.querySelector('[data-campaigns-accept], [data-campaigns-choose]')?.focus({ preventScroll: true });
      });
      return;
    }
    if (target?.closest('[data-campaigns-choose]') && item) openDialog([item]);
    if (target?.closest('[data-campaigns-all-months]')) setMonth('all');
    if (target?.closest('[data-campaigns-retry]')) load();
  }));
  lists.forEach((list) => list.body.addEventListener('change', (event) => {
    const box = event.target;
    if (!(box instanceof HTMLInputElement)) return;
    const { campaignsPickMonth: month } = box.dataset;
    pick(month ? listed(list).filter((item) => item.month === month) : [itemOf(box)].filter(Boolean), box.checked);
  }));
  lists.forEach((list) => list.pickAll.addEventListener('change', () => pick(listed(list), list.pickAll.checked)));
  refs.month.addEventListener('change', () => setMonth(refs.month.value));
  refs.search.addEventListener('input', () => { state.search = refs.search.value; lists.forEach((list) => { list.page = 1; }); drawLists(true); });
  lists.forEach((list) => list.pager.addEventListener('click', (event) => {
    const step = event.target instanceof Element ? event.target.closest('[data-campaigns-page-step]') : null;
    if (!step) return;
    list.page += Number(step.dataset.campaignsPageStep);
    drawList(list);
    list.board.scrollIntoView({ block: 'start' });
  }));
  refs.refresh.addEventListener('click', () => load({ quiet: state.sets.size > 0 }));
  refs.bulkAccept.addEventListener('click', () => inTurn(() => useSuggestions(picked().filter((item) => item.suggested))));
  refs.bulkAssign.addEventListener('click', () => openDialog(picked()));
  refs.bulkNone.addEventListener('click', () => openDialog(picked(), true));
  refs.bulkClear.addEventListener('click', () => pick(picked(), false));
  refs.form.addEventListener('submit', (event) => { event.preventDefault(); saveDialog(); });
  refs.dialog.addEventListener('click', (event) => {
    if (event.target === refs.dialog || (event.target instanceof Element && event.target.closest('[data-campaigns-dialog-close]'))) refs.dialog.close();
  });
  refs.dialog.addEventListener('close', () => { dialog?.picker.destroy(); dialog = null; });
  window.addEventListener('pageshow', (event) => { if (event.persisted) load({ quiet: true }); }); // back from Accounting

  const asked = new URLSearchParams(window.location.search).get('month') || '';
  if (/^\d{4}-(0[1-9]|1[0-2])$/.test(asked)) state.month = asked;
  load();
}
