document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-shipment-arrangement]');
  if (!root) return;

  const schedule = window.JgShipmentSchedule;
  const endpoint = root.dataset.shipmentArrangementEndpoint || '../api/shipment-arrangement/';
  const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
  const CARRIERS = [
    ['pos_indonesia', 'POS'],
    ['jnt_express', 'J&T Express'],
    ['jnt_cargo', 'J&T Cargo']
  ];
  const state = {
    data: null,
    windowNow: new Date(),
    day: schedule.dayKey(new Date()),
    followToday: true,
    account: '',
    query: '',
    filter: 'all',
    otherLimit: 8,
    lastLoaded: null,
    loadError: '',
    incomplete: false,
    board: null,
    tab: 'schedule',
    advancedPlatform: 'shopee',
    workingPolicy: null,
    reschedule: null,
    pickupEvent: null,
    pickupEventSequence: 0,
    orderDetailCache: new Map(),
    savedNote: '',
    saving: false,
    loading: false
  };
  const refs = {
    // The live pill and Refresh sit in the top bar, as on the boards.
    live: document.querySelector('[data-arrangement-live]'),
    refresh: document.querySelector('[data-arrangement-refresh]'),
    scheduleActions: document.querySelectorAll('[data-arrangement-schedule-action]'),
    access: root.querySelector('[data-arrangement-access]'),
    accessLabel: root.querySelector('[data-arrangement-access-label]'),
    notice: root.querySelector('[data-shipment-notice]'),
    date: root.querySelector('[data-shipment-date]'),
    account: root.querySelector('[data-shipment-account]'),
    search: root.querySelector('[data-shipment-search]'),
    map: root.querySelector('[data-arrangement-map]'),
    eventOverlay: root.querySelector('[data-arrangement-event-overlay]'),
    inspector: root.querySelector('[data-arrangement-inspector]'),
    move: root.querySelector('[data-arrangement-move]'),
    eventTitle: root.querySelector('[data-arrangement-event-title]'),
    eventSubtitle: root.querySelector('[data-arrangement-event-subtitle]'),
    eventProgress: root.querySelector('[data-arrangement-event-progress]'),
    eventOrders: root.querySelector('[data-arrangement-event-orders]'),
    orderDetail: root.querySelector('[data-arrangement-order-detail]'),
    windowLabel: root.querySelector('[data-arrangement-window-label]'),
    status: root.querySelector('[data-shipment-status]'),
    pickDay: root.querySelector('[data-shipment-pick-day]'),
    unlock: root.querySelector('[data-arrangement-unlock]'),
    unlockForm: root.querySelector('[data-arrangement-unlock-form]'),
    unlockError: root.querySelector('[data-arrangement-unlock-error]'),
    rulesUnavailable: root.querySelector('[data-shipment-rules-unavailable]'),
    policyForm: root.querySelector('[data-arrangement-policy-form]'),
    ruleGrid: root.querySelector('[data-arrangement-rule-grid]'),
    dayMap: root.querySelector('[data-arrangement-day-map]'),
    advancedGrid: root.querySelector('[data-arrangement-advanced-grid]'),
    savebar: root.querySelector('[data-arrangement-savebar]'),
    dirty: root.querySelector('[data-arrangement-dirty]'),
    policyMeta: root.querySelector('[data-arrangement-policy-meta]'),
    error: root.querySelector('[data-arrangement-error]'),
    save: root.querySelector('[data-arrangement-save]'),
    cancel: root.querySelector('[data-arrangement-cancel]'),
    applyMonday: root.querySelector('[data-arrangement-apply-monday]')
  };
  if (refs.eventOverlay && refs.eventOverlay.parentElement !== document.body) {
    document.body.append(refs.eventOverlay);
  }

  function jakartaParts(value, includeTime = false) {
    const options = {
      timeZone: 'Asia/Jakarta',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      ...(includeTime ? { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' } : {})
    };
    const parts = new Intl.DateTimeFormat('en-CA', options)
      .formatToParts(new Date(value))
      .reduce((result, part) => ({ ...result, [part.type]: part.value }), {});
    return {
      date: `${parts.year}-${parts.month}-${parts.day}`,
      hour: Number(parts.hour || 0),
      minute: Number(parts.minute || 0)
    };
  }

  const escapeHtml = (value) => String(value ?? '')
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;').replace(/'/g, '&#039;');

  const parseUtc = schedule.parse;

  const formatDate = (date, options) => new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Jakarta',
    ...options
  }).format(date);

  const formatMoney = (value, currency = 'IDR') => new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: currency || 'IDR',
    maximumFractionDigits: 0
  }).format(Number(value || 0));

  const formatEventTime = (value) => {
    const date = value instanceof Date ? value : parseUtc(value);
    return date
      ? formatDate(date, { weekday: 'short', day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })
      : 'Time unavailable';
  };

  const zeroRulesFor = (policy = state.workingPolicy) => {
    const zero = policy?.account_overrides?.shopee?.['zero-shopee'] || {};
    const weekend = zero.weekend_dependent || {};
    const guards = policy?.guards || {};
    return {
      selectionPriority: String(zero.selection_priority || 'PICKUP_FIRST'),
      weekdayPickupOnly: zero.weekday_pickup_only !== false,
      deadlineDropoffFallback: zero.deadline_dropoff_fallback !== false,
      weekdayRetryDays: Math.max(1, Number(guards.weekday_retry_days || 1)),
      packageRetryMinutes: Math.max(1, Number(guards.package_not_ready_retry_minutes || 10)),
      weekendEnabled: weekend.enabled !== false,
      weekendAutomatic: weekend.automatic_arrangement !== false,
      weekendCutoff: String(weekend.cutoff || '12:00'),
      weekendPickupFallback: weekend.pickup_fallback !== false
    };
  };

  const orderDeadline = schedule.deadline;
  const pickupConfirmed = schedule.confirmed;
  const pickupGroupCounts = group => {
    const orders = group?.orders || [];
    const pickedUp = orders.filter(pickupConfirmed).length;
    return { total: orders.length, pickedUp, awaiting: orders.length - pickedUp };
  };
  const board = () => schedule.build(state.data?.orders || [], {
    now: state.windowNow, day: state.day, account: state.account, query: state.query, filter: state.filter
  });
  const timeLabel = value => formatDate(value, { hour: '2-digit', minute: '2-digit' });
  const shortAccount = order => `${String(order.platform || 'Marketplace').replace(/^shopee$/, 'Shopee').replace(/^tiktok$/, 'TikTok')} · ${String(order.account_key || 'Unknown shop').replace(/[-_](shopee|tiktok)$/i, '').replace(/[-_]/g, ' ')}`;
  const canReschedule = order => !pickupConfirmed(order) && schedule.classify(order, state.windowNow).label !== 'Cancellation pending' && String(order.platform).toLowerCase() === 'shopee'
    && (String(order.handover_method).toUpperCase() === 'PICKUP' || Boolean(schedule.window(order).start));
  // ---- Schedule (Shipments board): one row per courier and shop, one block per pickup window ----
  const CHANNEL_SWATCH = { 'jenang-gemi-shopee': 'var(--ed-p1)', 'zero-shopee': 'var(--ed-p2)', 'jenang-gemi-tiktok': 'var(--ed-p3)', 'zero-tiktok': 'var(--ed-p4)' };
  const swatchFor = (order) => CHANNEL_SWATCH[String(order?.account_key || '').toLowerCase()] || 'var(--ed-p0)';
  const dayButtonLabel = (day) => {
    const date = schedule.bounds(day).start;
    const prefix = day === schedule.dayKey(state.windowNow) ? 'Today' : formatDate(date, { weekday: 'short' });
    return `${prefix}, ${formatDate(date, { day: 'numeric', month: 'short' })}`;
  };
  // A block's count and state, as on the board: "38 Done", "12 11.00", "3 Missed", "64 Until 15.00".
  const blockFace = (group) => {
    const health = group.health;
    if (group.pending === 0) return { tone: 'mint', count: group.orders.length, label: 'Done' };
    if (health.tone === 'red') return { tone: 'red', count: group.pending, label: 'Missed' };
    if (health.key === 'review') return { tone: 'amber', count: group.pending, label: 'Review' };
    if (health.tone === 'amber') return { tone: 'amber', count: group.pending, label: hm(group.end || group.start) };
    return { tone: 'grey', count: group.pending, label: group.end ? `Until ${hm(group.end)}` : hm(group.start) };
  };
  // A narrow block keeps its count and shows only the time; the full state is its tooltip.
  const shortFace = (face, group) => (face.label.startsWith('Until ') ? { ...face, label: hm(group.end) } : face);
  const renderSchedule = () => {
    if (!refs.map || !state.data) return;
    const model = board();
    state.board = model;
    const { start, end } = model.range;
    const focused = document.activeElement?.dataset?.shipmentFocus;
    const hourOf = (date) => (date - start) / 3600000;
    // 08.00 to 20.00 unless a window falls outside it; ticks every two hours.
    let from = 8, to = 20;
    model.groups.forEach((group) => {
      from = Math.min(from, Math.max(0, Math.floor(hourOf(group.start))));
      to = Math.max(to, Math.min(24, Math.ceil(hourOf(group.end || new Date(+group.start + 3600000)))));
    });
    from -= from % 2;
    to += to % 2;
    const span = to - from;
    const pct = (hours) => Math.max(0, Math.min(100, (hours - from) / span * 100));
    const ticks = Array.from({ length: span / 2 + 1 }, (_, index) => from + index * 2)
      .map((hour) => `<span style="left:${pct(hour)}%">${String(hour % 24 === 0 && hour ? 24 : hour).padStart(2, '0')}.00</span>`).join('');
    const nowHours = hourOf(state.windowNow);
    const stacked = window.matchMedia('(max-width: 680px)').matches;
    const trackPx = Math.max(200, (refs.map.clientWidth || 900) - 162);
    const nowVisible = nowHours >= from && nowHours <= to;
    const windowText = (group) => {
      const part = (date) => `${schedule.dayKey(date) !== state.day ? `${formatDate(date, { weekday: 'short' })} ` : ''}${hm(date)}`;
      return group.end ? `${part(group.start)} to ${part(group.end)}` : `${part(group.start)}, end unknown`;
    };
    // Rows: one per courier and shop; overlapping windows of the same row stack into an extra line.
    const rows = [];
    model.groups.map((group, index) => ({ group, index })).sort((a, b) => a.group.start - b.group.start).forEach((item) => {
      const first = item.group.orders[0] || {};
      const key = [first.platform, first.account_key, item.group.carrier].join('|');
      const left = pct(hourOf(item.group.start));
      const right = Math.max(left + 100 / span * 0.75, pct(hourOf(item.group.end || new Date(+item.group.start + 3600000))));
      let row = rows.find((candidate) => candidate.key === key && candidate.right <= left);
      if (!row) {
        row = { key, first, carrier: item.group.carrier, right: 0, blocks: [], lead: !rows.some((candidate) => candidate.key === key) };
        rows.push(row);
      }
      row.right = right;
      row.blocks.push({ ...item, left, width: right - left });
    });
    const rowsHtml = rows.map((row) => `
      <div class="shipment-row-label${row.lead ? '' : ' is-more'}">${row.lead ? `<i style="background:${swatchFor(row.first)}" aria-hidden="true"></i><span><strong title="${escapeHtml(row.carrier)}">${escapeHtml(row.carrier)}</strong><small>${escapeHtml(shopName(row.first))}</small></span>` : ''}</div>
      <div class="shipment-track${row.lead ? '' : ' is-more'}">${row.blocks.map(({ group, index, left, width }, position) => {
        const fullFace = blockFace(group);
        const face = !stacked && width / 100 * trackPx < 64 + fullFace.label.length * 6.5 ? shortFace(fullFace, group) : fullFace;
        const label = `${group.carrier}, ${shopName(group.orders[0])}, ${windowText(group)}. ${group.health.label}. ${group.pickedUp} of ${group.orders.length} picked up · ${group.pending} awaiting · ${group.prepared} of ${group.pending} prepared${group.deadline ? ` · ${group.orders.length > 1 ? 'first ship by' : 'ship by'} ${dayMonth(group.deadline)}, ${hm(group.deadline)}` : ''}. Open the pickup inspector.`;
        return `<button type="button" class="shipment-lane is-${face.tone}" data-shipment-group="${index}" data-shipment-focus="${escapeHtml(`group-${encodeURIComponent(group.key)}`)}" style="left:${left}%;width:${width}%;--sh-delay:${(position * 0.06).toFixed(2)}s" aria-label="${escapeHtml(label)}" title="${escapeHtml(`${group.carrier} · ${windowText(group)} · ${group.health.label}`)}"><b>${face.count}</b><span class="shipment-lane-state">${escapeHtml(face.label)}</span><span class="shipment-window-time">${escapeHtml(windowText(group))}</span></button>`;
      }).join('')}</div>`).join('');
    const remaining = model.other;
    const shown = remaining.slice(0, state.otherLimit);
    const list = shown.map((order, index) => {
      const health = schedule.classify(order, state.windowNow);
      const confirmed = pickupConfirmed(order);
      return `<button type="button" class="shipment-order is-${health.tone}" data-shipment-order="${index}" data-shipment-focus="${escapeHtml(`order-${encodeURIComponent(orderIdentity(order))}`)}">
        <span><strong>${escapeHtml(order.order_id)}</strong><small>${escapeHtml(shopName(order))}${order.package_id ? ` · ${escapeHtml(order.package_id)}` : ''}</small></span>
        <span><strong>${escapeHtml(health.label)}</strong><small>${escapeHtml(health.detail)}</small></span>
        <span><strong>${escapeHtml(confirmed ? 'Pickup confirmed' : schedule.window(order).start ? `${order.shipping_provider_name || 'Courier'} · ${windowPhrase(order)}` : order.shipping_provider_name || 'Courier not supplied')}</strong>
          <small>${escapeHtml(confirmed ? formatEventTime(order.pickup_confirmed_at || order.picked_up_at) : `Ship by ${shipByText(order)}`)}</small></span>
        <span class="shipment-order-arrow" aria-hidden="true">›</span>
      </button>`;
    }).join('');
    const hasScope = state.account || state.query || state.filter !== 'all';
    refs.map.innerHTML = `
      ${model.groups.length ? `<div class="shipment-grid" role="group" aria-label="Pickup windows, ${escapeHtml(dayButtonLabel(state.day))}" style="--sh-now:${pct(nowHours) / 100}">
        <span class="shipment-hours-spacer" aria-hidden="true"></span>
        <div class="shipment-hours" aria-hidden="true">${ticks}</div>
        ${rowsHtml}
        ${nowVisible ? `<div class="shipment-now" aria-hidden="true"><span>${hm(state.windowNow)}</span></div>` : ''}
      </div>` : `<div class="shipment-empty ${remaining.length ? 'is-compact' : ''}">
        <strong>${hasScope ? 'No pickup windows match this view' : model.counts.pending ? 'No pickup windows on this day' : model.counts.complete ? 'Pickups on this day are complete' : 'No shipments to show for this day'}</strong>
        <p>${remaining.length ? model.counts.pending ? 'Shipments outside this day or without a booked window are listed below.' : 'Confirmed collections are listed below.' : hasScope ? 'Try another day, shop or status.' : 'No outstanding shipments were returned. Choose another day to see recent pickups.'}</p>
      </div>`}
      ${remaining.length ? `<section class="shipment-other" aria-labelledby="shipment-other-title">
        <header><h4 id="shipment-other-title">${!model.counts.pending ? 'Pickup confirmations' : model.groups.length ? 'Outside this timeline' : 'Shipment list'} <span>${remaining.length}</span></h4><p>${model.counts.pending ? 'Earlier or later pickups, drop-offs and shipments without a window. Most urgent first.' : 'Marketplace confirmations for the selected day.'}</p></header>
        ${list}
        ${remaining.length > shown.length ? `<button type="button" class="sa-btn shipment-show-more" data-shipment-more>Show ${Math.min(20, remaining.length - shown.length)} more · ${remaining.length - shown.length} remaining</button>` : ''}
      </section>` : ''}`;
    if (focused) refs.map.querySelector(`[data-shipment-focus="${focused}"]`)?.focus({ preventScroll: true });
    if (refs.windowLabel) refs.windowLabel.textContent = dayButtonLabel(state.day);
    const today = schedule.dayKey(state.windowNow);
    root.querySelector('[data-shipment-today]')?.toggleAttribute('hidden', state.day === today);
    if (refs.date) refs.date.value = state.day;
    if (refs.status && refs.status.value !== state.filter) refs.status.value = state.filter;
    root.querySelectorAll('[data-shipment-filter]').forEach(button => {
      const key = button.dataset.shipmentFilter;
      button.setAttribute('aria-pressed', String(state.filter === key));
      button.classList.toggle('is-selected', state.filter === key);
    });
    Object.entries(model.counts).forEach(([key, count]) => {
      const metric = root.querySelector(`[data-arrangement-metric="${key}"]`);
      if (metric) metric.textContent = new Intl.NumberFormat('id-ID').format(count);
    });
    const completedLabel = root.querySelector('[data-shipment-completed-label]');
    if (completedLabel) completedLabel.textContent = state.day === today ? 'Picked up today' : `Picked up ${dayButtonLabel(state.day).replace(/^[A-Za-z]+, /, '')}`;
  };

  // ---- Pickup inspector and Change pickup (ShipmentDialogs board) ----
  const hm = (date) => formatDate(date, { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).replace(':', '.');
  const dayMonth = (date) => formatDate(date, { day: 'numeric', month: 'short' });
  const dayLong = (date) => formatDate(date, { weekday: 'short', day: 'numeric', month: 'short' });
  const isDropoff = (order) => ['DROP_OFF', 'DROPOFF'].includes(String(order?.handover_method || '').toUpperCase());
  const dayWord = (date) => {
    const key = schedule.dayKey(date);
    if (key === schedule.dayKey(state.windowNow)) return 'today';
    if (key === schedule.dayKey(new Date(+state.windowNow + 86400000))) return 'tomorrow';
    if (key === schedule.dayKey(new Date(+state.windowNow - 86400000))) return 'yesterday';
    return dayLong(date);
  };
  // "13.00 to 15.00" today; the day is named when it is another day or the window crosses midnight.
  const windowPhrase = (order) => {
    const { start, end } = schedule.window(order);
    if (!start) return isDropoff(order) ? 'no courier window' : 'no window supplied';
    const today = schedule.dayKey(start) === schedule.dayKey(state.windowNow);
    if (!end) return `${today ? '' : `${dayLong(start)}, `}${hm(start)}, end unknown`;
    if (schedule.dayKey(start) === schedule.dayKey(end)) return `${today ? '' : `${dayLong(start)}, `}${hm(start)} to ${hm(end)}`;
    return `${dayLong(start)} ${hm(start)} to ${dayLong(end)} ${hm(end)}`;
  };
  const shopName = (order) => {
    const key = String(order?.account_key || '').toLowerCase();
    const platform = String(order?.platform || '').toLowerCase();
    const brand = key.includes('zero') ? 'ZERO' : key.includes('jenang') ? 'JG' : '';
    const market = { shopee: 'Shopee', tiktok: 'TikTok', tokopedia: 'Tokopedia', website: 'Website', whatsapp: 'WhatsApp' }[platform];
    if (brand && ['shopee', 'tiktok', 'tokopedia'].includes(platform)) return `${brand} ${market}`;
    return market || shortAccount(order || {});
  };
  const shipByText = (order) => {
    const due = orderDeadline(order);
    return due ? `${dayMonth(due)}, ${hm(due)}` : 'Not supplied';
  };
  // One status per order, as on the board: collected, waiting, or not packed yet.
  const rowStatus = (order) => {
    if (pickupConfirmed(order)) {
      const at = parseUtc(order.pickup_confirmed_at) || parseUtc(order.picked_up_at);
      return { label: at ? `Picked up ${hm(at)}` : 'Picked up', tone: 'mint' };
    }
    const health = schedule.classify(order, state.windowNow);
    if (health.label === 'Cancellation pending') return { label: health.label, tone: 'amber' };
    if (!schedule.prepared(order)) return { label: 'Not packed yet', tone: 'red' };
    if (health.tone === 'red') return { label: health.label, tone: 'red' };
    return { label: 'Waiting', tone: 'amber' };
  };
  const itemSummary = (detail) => {
    const items = (Array.isArray(detail?.items) ? detail.items : []).filter((item) => !item.is_free_gift);
    if (!items.length) return '';
    const first = items[0];
    return `${first.name || 'Unnamed item'} × ${Number(first.quantity || 0)}${items.length > 1 ? ` +${items.length - 1} more` : ''}`;
  };
  const cachedDetail = (order) => state.orderDetailCache.get(orderIdentity(order));
  const rowSub = (order) => itemSummary(cachedDetail(order)) || order.package_id || shortAccount(order);

  const orderIdentity = (order) => [
    order?.platform || '',
    order?.account_key || '',
    order?.order_id || '',
    order?.package_id || ''
  ].join('|');

  const moneyBlock = (detail, order) => {
    const financials = detail?.financials || {};
    const marketplace = String(detail?.order?.platform || order.platform).toLowerCase() === 'tiktok' ? 'TikTok' : 'Shopee';
    const currency = detail?.order?.currency || 'IDR';
    const netSource = String(financials.sources?.net_revenue?.source || 'missing');
    const note = !financials.available ? `${marketplace} has not sent this order's money yet`
      : financials.funds_released ? `Released ${formatMoney(financials.funds_released_amount || financials.net_revenue, currency)}`
        : netSource === 'gross_revenue_fallback' || netSource === 'missing' ? `Provisional until ${marketplace} releases the funds`
          : `Waiting for ${marketplace} to release the funds`;
    const value = (amount) => (financials.available ? formatMoney(amount, currency) : '—');
    return `<div class="sa-money">
      <span>Gross sale<b>${value(financials.gross_revenue)}</b></span>
      <span>${marketplace} deductions<b>${financials.available ? `− ${formatMoney(financials.marketplace_fees, currency)}` : '—'}</b></span>
      <span class="is-net">Seller net<b>${value(financials.net_revenue)}</b></span>
      <small>${escapeHtml(note)}</small>
    </div>`;
  };

  const renderOrderPanel = (order, eventState, group) => {
    const status = rowStatus(order);
    const detail = eventState.detail;
    const item = itemSummary(detail);
    const canMove = canReschedule(order);
    const facts = `<dl class="sa-dl shipment-inspector-facts">
        <dt>Courier</dt><dd>${escapeHtml(order.shipping_provider_name || group?.carrier || 'Not supplied')} · ${isDropoff(order) ? 'drop-off' : 'pickup'}</dd>
        <dt>Ship by</dt><dd class="sa-mono">${escapeHtml(shipByText(order))}</dd>
        <dt>Status</dt><dd class="is-${status.tone}">${escapeHtml(status.label)}</dd>
      </dl>`;
    const href = order.order_id ? `../order/?order_id=${encodeURIComponent(order.order_id)}` : '';
    const head = `${href ? `<a class="sa-detail-id sa-mono" href="${escapeHtml(href)}" target="_blank" rel="noopener" title="Open the full order breakdown">${escapeHtml(order.order_id)}</a>` : `<span class="sa-detail-id sa-mono">${escapeHtml(order.order_id || '')}</span>`}`;
    if (eventState.loading) {
      return `${head}<span class="sa-skel is-title" aria-hidden="true"></span>${facts}
        <div class="sa-money is-loading" aria-label="Loading the order's money"><span class="sa-skel"></span><span class="sa-skel"></span><span class="sa-skel"></span></div>
        ${canMove ? '<button type="button" class="sa-btn is-sm" data-inspector-change-pickup>Change pickup</button>' : ''}`;
    }
    if (eventState.error) {
      return `${head}${facts}
        <div class="sa-detail-error" role="alert"><strong>The order details did not load</strong><span>${escapeHtml(eventState.error)}</span>
        <button type="button" class="sa-btn is-sm" data-retry-pickup-order>Retry</button></div>
        ${canMove ? '<button type="button" class="sa-btn is-sm" data-inspector-change-pickup>Change pickup</button>' : ''}`;
    }
    return `<div class="admin-arrangement-order-breakdown">${head}
      <strong class="sa-detail-item">${escapeHtml(item || 'No product lines stored yet')}</strong>
      ${facts}
      ${moneyBlock(detail, order)}
      ${canMove ? '<button type="button" class="sa-btn is-sm" data-inspector-change-pickup>Change pickup</button>' : ''}</div>`;
  };

  const renderPickupEvent = () => {
    if (!refs.eventOverlay || !state.pickupEvent) return;
    const eventState = state.pickupEvent;
    const group = eventState.group;
    const orders = Array.isArray(group?.orders) ? group.orders : [];
    const counts = pickupGroupCounts(group);
    const first = orders[0] || {};
    const { start } = schedule.window(first);
    refs.eventOverlay.hidden = false;
    refs.eventOverlay.setAttribute('aria-hidden', 'false');
    if (refs.inspector) refs.inspector.hidden = Boolean(state.reschedule);
    if (refs.move) refs.move.hidden = !state.reschedule;
    if (refs.eventTitle) refs.eventTitle.textContent = `${group.carrier || first.shipping_provider_name || 'Courier'} ${isDropoff(first) ? 'drop-off' : 'pickup'} · ${windowPhrase(first)}`;
    if (refs.eventSubtitle) refs.eventSubtitle.textContent = [shopName(first), start ? dayWord(start) : '', `${counts.pickedUp} of ${counts.total} picked up`].filter(Boolean).join(' · ');
    const percent = counts.total ? Math.round(counts.pickedUp / counts.total * 100) : 0;
    if (refs.eventProgress) {
      refs.eventProgress.style.setProperty('--sa-progress', `${percent}%`);
      refs.eventProgress.setAttribute('aria-valuenow', String(percent));
    }
    if (refs.eventOrders) {
      refs.eventOrders.innerHTML = orders.length ? orders.map((order, index) => {
        const selected = eventState.selectedIndex === index;
        const status = rowStatus(order);
        return `<button type="button" class="sa-dlg-row${selected ? ' is-selected' : ''}" data-pickup-event-order="${index}" aria-current="${selected ? 'true' : 'false'}">
          <i class="sa-dot is-${status.tone}" aria-hidden="true"></i>
          <span class="sa-dlg-row-copy"><span class="sa-mono">${escapeHtml(order.order_id || '')}</span><small data-row-sub>${escapeHtml(rowSub(order))}</small></span>
          <span class="sa-dlg-row-status is-${status.tone}">${escapeHtml(status.label)}</span>
        </button>`;
      }).join('') : '<p class="sa-dlg-empty">The marketplace returned no orders for this pickup.</p>';
    }
    if (!refs.orderDetail) return;
    const selectedOrder = orders[eventState.selectedIndex];
    refs.orderDetail.innerHTML = selectedOrder ? renderOrderPanel(selectedOrder, eventState, group) : '';
    refs.orderDetail.hidden = !selectedOrder;
    if (state.reschedule) renderRescheduler();
  };

  const closePickupEvent = () => {
    const returnFocus = state.pickupEvent?.returnFocus;
    const returnKey = returnFocus?.dataset?.shipmentFocus;
    state.pickupEvent = null;
    state.reschedule = null;
    if (refs.eventOverlay) {
      refs.eventOverlay.hidden = true;
      refs.eventOverlay.setAttribute('aria-hidden', 'true');
    }
    if (refs.move) { refs.move.hidden = true; refs.move.innerHTML = ''; }
    document.documentElement.classList.remove('has-arrangement-dialog');
    renderSchedule();
    const target = returnKey ? Array.from(refs.map?.querySelectorAll('[data-shipment-focus]') || []).find(element => element.dataset.shipmentFocus === returnKey) : returnFocus;
    if (target instanceof HTMLElement && document.contains(target)) queueMicrotask(() => target.focus({ preventScroll: true }));
  };

  const fetchOrderDetail = (order) => requestJson(`${endpoint}?${new URLSearchParams({
    action: 'order-detail',
    platform: order.platform || '',
    account_key: order.account_key || '',
    order_id: order.order_id || '',
    package_id: order.package_id || ''
  }).toString()}`);

  // The list names each order's product, as on the board: the details load one at a time in the background.
  const prefetchEventItems = async (eventId) => {
    const orders = state.pickupEvent?.group?.orders || [];
    for (const order of orders.slice(0, 40)) {
      if (!state.pickupEvent || state.pickupEvent.id !== eventId) return;
      const key = orderIdentity(order);
      if (state.orderDetailCache.has(key)) continue;
      try {
        const detail = await fetchOrderDetail(order);
        state.orderDetailCache.set(key, detail);
      } catch (error) {
        continue;
      }
      const index = state.pickupEvent?.group?.orders?.indexOf(order);
      const sub = index >= 0 ? refs.eventOrders?.querySelector(`[data-pickup-event-order="${index}"] [data-row-sub]`) : null;
      if (sub) sub.textContent = rowSub(order);
    }
  };

  const openPickupInspector = (kind, groupIndex, returnFocus = null) => {
    const selected = kind === 'order' ? state.board?.other[Number(groupIndex)] : null;
    const group = kind === 'window' ? state.board?.groups[Number(groupIndex)] : selected ? { orders: [selected], carrier: selected.shipping_provider_name } : null;
    if (!group) return;
    const id = ++state.pickupEventSequence;
    state.reschedule = null;
    state.pickupEvent = {
      id,
      kind: kind === 'window' ? 'window' : 'order',
      group,
      selectedIndex: group.orders.length ? 0 : null,
      selectedOrderKey: group.orders.length ? orderIdentity(group.orders[0]) : '',
      detail: null,
      loading: group.orders.length > 0,
      error: '',
      returnFocus
    };
    document.documentElement.classList.add('has-arrangement-dialog');
    renderPickupEvent();
    refs.inspector?.focus();
    if (group.orders.length) loadPickupEventOrder(0).then(() => prefetchEventItems(id));
  };

  const loadPickupEventOrder = async (index) => {
    const eventState = state.pickupEvent;
    const order = eventState?.group?.orders?.[index];
    if (!eventState || !order) return;
    const eventId = eventState.id;
    const orderKey = orderIdentity(order);
    const cached = state.orderDetailCache.get(orderKey);
    state.pickupEvent = { ...eventState, selectedIndex: index, selectedOrderKey: orderKey, detail: cached || null, loading: !cached, error: '' };
    renderPickupEvent();
    if (cached) return;
    try {
      const detail = await fetchOrderDetail(order);
      state.orderDetailCache.set(orderKey, detail);
      if (!state.pickupEvent || state.pickupEvent.id !== eventId || state.pickupEvent.selectedOrderKey !== orderKey) return;
      state.pickupEvent = { ...state.pickupEvent, detail, loading: false, error: '' };
    } catch (error) {
      if (!state.pickupEvent || state.pickupEvent.id !== eventId || state.pickupEvent.selectedOrderKey !== orderKey) return;
      state.pickupEvent = { ...state.pickupEvent, detail: null, loading: false, error: error.message };
    }
    renderPickupEvent();
  };

  // Change pickup: Shopee's other windows for one package; a window after ship-by is shown but not allowed.
  const optionTimes = (option) => ({
    start: parseUtc(option.start_at || option.pickup_start_at || option.start_time),
    end: parseUtc(option.end_at || option.pickup_end_at || option.end_time)
  });
  const optionAllowed = (option, order) => {
    const due = orderDeadline(order);
    const { start } = optionTimes(option);
    return option.allowed !== false && !(due && start && start > due);
  };
  const renderRescheduler = () => {
    if (!refs.move) return;
    const reschedule = state.reschedule;
    refs.move.hidden = !reschedule;
    if (refs.inspector) refs.inspector.hidden = Boolean(reschedule);
    if (!reschedule) { refs.move.innerHTML = ''; return; }
    const order = reschedule.order || {};
    const head = `<div><h3 id="arrangement-move-title">Move ${escapeHtml(order.order_id || 'order')}</h3>
      <p id="arrangement-move-subtitle" class="sa-sub">Now ${escapeHtml(reschedule.payload?.current?.label || `${order.shipping_provider_name || 'courier'} ${windowPhrase(order)}`)} · ship by ${escapeHtml(shipByText(order))}</p></div>`;
    const actions = (submit) => `<div class="sa-dlg-actions"><button type="button" class="sa-btn" data-close-rescheduler>Cancel</button>${submit ? `<button type="button" class="sa-pbtn" data-reschedule-submit${reschedule.saving || reschedule.choice === 'current' ? ' disabled' : ''}>${reschedule.saving ? 'Updating…' : 'Update pickup'}</button>` : ''}</div>`;
    if (reschedule.locked) {
      refs.move.innerHTML = `${head}<p class="sa-move-note">Changing a booked pickup needs the permission for pickup rules. Unlock it under Pickup rules, then come back.</p>
        <div class="sa-dlg-actions"><button type="button" class="sa-btn" data-close-rescheduler>Cancel</button><button type="button" class="sa-pbtn" data-open-rules>Open Pickup rules</button></div>`;
      return;
    }
    if (reschedule.loading) {
      refs.move.innerHTML = `${head}<div class="sa-options is-loading" aria-busy="true"><span class="sa-skel is-option"></span><span class="sa-skel is-option"></span><span class="sa-skel is-option"></span></div><p class="sa-move-note" role="status">Asking Shopee for other windows…</p>${actions(false)}`;
      return;
    }
    if (reschedule.error && !reschedule.payload) {
      refs.move.innerHTML = `${head}<p class="sa-error" role="alert">${escapeHtml(reschedule.error)}</p>${actions(false)}`;
      return;
    }
    const options = Array.isArray(reschedule.payload?.options) ? reschedule.payload.options : [];
    const list = [{ key: 'current', title: reschedule.payload?.current?.label || `${order.shipping_provider_name || 'Courier'} · ${windowPhrase(order)}`, sub: 'Current window', allowed: true },
      ...options.map((option, index) => {
        const allowed = optionAllowed(option, order);
        const { start } = optionTimes(option);
        return { key: String(index), title: option.label || 'Shopee pickup window', sub: !allowed ? 'After ship-by · not allowed' : start ? 'Still before ship-by' : (option.address || 'Offered by Shopee'), allowed };
      })];
    refs.move.innerHTML = `${head}
      <div class="sa-options" role="radiogroup" aria-label="New window">
        ${list.map((item) => {
          const checked = reschedule.choice === item.key;
          return `<button type="button" role="radio" class="sa-option${checked ? ' is-selected' : ''}" aria-checked="${checked}" tabindex="${checked ? 0 : -1}" data-reschedule-option="${item.key}"${item.allowed ? '' : ' disabled'}>
            <span class="sa-radio" aria-hidden="true"><i></i></span>
            <span class="sa-option-copy"><strong>${escapeHtml(item.title)}</strong><small class="${item.allowed ? '' : 'is-red'}">${escapeHtml(item.sub)}</small></span>
          </button>`;
        }).join('')}
      </div>
      ${options.length ? '' : '<p class="sa-move-note">Shopee offered no other window for this package.</p>'}
      ${reschedule.error ? `<p class="sa-error" role="alert">${escapeHtml(reschedule.error)}</p>` : ''}
      ${actions(true)}`;
  };

  const openRescheduler = async (order) => {
    if (!state.data?.access?.branch) {
      state.reschedule = { order, locked: true };
      renderRescheduler();
      refs.move?.focus();
      return;
    }
    const pending = { order, loading: true };
    state.reschedule = pending;
    renderRescheduler();
    refs.move?.focus();
    const query = new URLSearchParams({
      action: 'pickup-options',
      platform: order.platform || '',
      account_key: order.account_key || '',
      order_id: order.order_id || '',
      package_id: order.package_id || ''
    });
    try {
      const payload = await requestJson(`${endpoint}?${query.toString()}`);
      if (state.reschedule !== pending) return;
      const options = Array.isArray(payload.options) ? payload.options : [];
      const firstAllowed = options.findIndex((option) => optionAllowed(option, order));
      state.reschedule = { order, payload, choice: firstAllowed >= 0 ? String(firstAllowed) : 'current' };
    } catch (error) {
      if (state.reschedule !== pending) return;
      state.reschedule = { order, error: error.message };
    }
    renderRescheduler();
    refs.move?.querySelector('[role="radio"][aria-checked="true"]:not([disabled])')?.focus();
  };

  const closeRescheduler = () => {
    state.reschedule = null;
    renderRescheduler();
    if (state.pickupEvent) renderPickupEvent();
    refs.orderDetail?.querySelector('[data-inspector-change-pickup]')?.focus();
  };

  const submitReschedule = async () => {
    const reschedule = state.reschedule;
    const order = reschedule?.order;
    const selected = reschedule?.payload?.options?.[Number(reschedule.choice)];
    if (!selected || !order || reschedule.saving) return;
    state.reschedule = { ...reschedule, saving: true, error: '' };
    renderRescheduler();
    try {
      await requestJson(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'pickup-reschedule',
          platform: order.platform,
          account_key: order.account_key,
          order_id: order.order_id,
          package_id: order.package_id,
          address_id: selected.address_id,
          pickup_time_id: selected.pickup_time_id
        })
      });
      state.orderDetailCache.clear();
      state.reschedule = null;
      await load();
      if (state.pickupEvent) renderPickupEvent(); else renderAll();
    } catch (error) {
      if (state.reschedule) state.reschedule = { ...state.reschedule, saving: false, error: error.message };
      renderRescheduler();
    }
  };

  const LIVE_WORDS = { live: 'Live', refreshing: 'Updating', checking: 'Updating', cached: 'Paused', stale: 'Paused', offline: 'Offline' };
  const renderStatus = () => {
    const age = state.lastLoaded ? Date.now() - state.lastLoaded : null;
    const stale = Boolean(state.loadError) || (age !== null && age > 3 * 60000);
    if (refs.live) {
      // The top-bar pill, as everywhere else: "Live 10.42", "Updating", "Paused 10.40", "Offline 10.40".
      const status = navigator.onLine === false ? 'offline' : state.loading ? 'refreshing' : !state.lastLoaded ? 'checking' : stale ? 'stale' : 'live';
      refs.live.dataset.overviewFreshness = status;
      const label = refs.live.querySelector('[data-live-label]');
      const clock = refs.live.querySelector('.ed-live-clock');
      if (label) label.textContent = LIVE_WORDS[status];
      if (clock) clock.textContent = ['refreshing', 'checking'].includes(status) || !state.lastLoaded ? '' : hm(new Date(state.lastLoaded));
      refs.live.title = state.loadError ? `Could not refresh: ${state.loadError}` : 'Live: shipments refresh every minute';
    }
    if (refs.notice) {
      const messages = [];
      if (state.loadError) messages.push(`${state.data ? 'Could not refresh. Showing the last successful snapshot' : 'Could not load shipments'}${state.lastLoaded ? ` from ${timeLabel(new Date(state.lastLoaded))} WIB` : ''}. ${state.loadError} Use Refresh to retry.`);
      else if (stale) messages.push('This snapshot is over 3 minutes old. Refresh to check the latest pickup confirmations.');
      if (state.incomplete) messages.push('The service returned a limited shipment list. Counts may be incomplete; refresh after the shipment service has updated.');
      if (state.data?.hard_set?.enabled === false) messages.push('Automatic arrangement is paused. Existing bookings are still tracked.');
      refs.notice.textContent = messages.join(' ');
      refs.notice.hidden = !messages.length;
    }
  };

  const renderAll = () => {
    renderStatus();
    renderSchedule();
  };

  const requestJson = async (url, options = {}) => {
    const controller = new AbortController();
    const timeout = window.setTimeout(() => controller.abort(), 30000);
    try {
      const response = await fetch(url, {
        ...options,
        cache: 'no-store',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', ...(options.headers || {}) },
        signal: controller.signal
      });
      const payload = await response.json().catch(() => null);
      if (!response.ok || !payload || payload.ok === false) throw new Error(payload?.error || 'Shipment service is unavailable.');
      return payload;
    } catch (error) {
      if (error.name === 'AbortError') throw new Error('Shipment service timed out.');
      throw error;
    } finally {
      window.clearTimeout(timeout);
    }
  };

  const load = async ({ showRules = false } = {}) => {
    if (state.loading) return;
    state.loading = true;
    refs.refresh?.setAttribute('disabled', '');
    refs.map?.setAttribute('aria-busy', 'true');
    renderStatus();
    try {
      let payload = await requestJson(`${endpoint}?limit=500`);
      if (!Array.isArray(payload.orders)) throw new Error('Shipment service returned an incomplete response.');
      const orders = [...payload.orders];
      const first = payload;
      let cursor = 0;
      while (payload.pagination?.has_more) {
        const next = Number(payload.pagination.next_after_id);
        const through = Number(payload.pagination.through_id);
        if (!Number.isSafeInteger(next) || next <= cursor || !Number.isSafeInteger(through) || through < next) throw new Error('Shipment pagination could not be completed.');
        cursor = next;
        payload = await requestJson(`${endpoint}?limit=500&after_id=${cursor}&through_id=${through}`);
        if (!Array.isArray(payload.orders) || !payload.pagination) throw new Error('Some shipment records could not be loaded.');
        orders.push(...payload.orders);
      }
      state.data = { ...first, orders };
      state.incomplete = !first.pagination && first.orders.length >= 500;
      state.lastLoaded = Date.now();
      state.windowNow = new Date();
      if (state.followToday) state.day = schedule.dayKey(state.windowNow);
      state.loadError = '';
      const accounts = [...new Map(orders.map(order => [`${order.platform}|${order.account_key}`, shortAccount(order)])).entries()].sort((a, b) => a[1].localeCompare(b[1]));
      if (state.account && !accounts.some(([key]) => key === state.account)) accounts.push([state.account, refs.account?.selectedOptions[0]?.textContent || state.account]);
      if (refs.account) {
        refs.account.innerHTML = '<option value="">All shops</option>' + accounts.map(([key, label]) => `<option value="${escapeHtml(key)}">${escapeHtml(label)}</option>`).join('');
        refs.account.value = state.account;
      }
      renderAll();
      // A background poll must not overwrite an unsaved rule edit.
      if (state.tab === 'rules' && (showRules || !state.workingPolicy)) showEditorAccess();
      if (state.pickupEvent) {
        const refreshed = new Map(orders.map(order => [orderIdentity(order), order]));
        state.pickupEvent.group.orders = state.pickupEvent.group.orders.map(order => refreshed.get(orderIdentity(order)) || order);
        renderPickupEvent();
      }
    } catch (error) {
      state.loadError = error.message;
      if (!state.data && refs.map) refs.map.innerHTML = '<div class="shipment-empty"><strong>Shipment status unavailable</strong><p>Refresh to retry. Counts will appear once the shipment service responds.</p></div>';
    } finally {
      state.loading = false;
      refs.refresh?.removeAttribute('disabled');
      refs.map?.setAttribute('aria-busy', 'false');
      renderStatus();
    }
  };

  // ---- Pickup rules (PickupRules board) ----
  // Every control edits state.workingPolicy directly; the decision path, the unsaved count and the
  // hints update in place so the sliding thumbs and switches animate.
  const DAY_SHORT = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
  const METHODS = [['PICKUP', 'Pickup'], ['DROP_OFF', 'Drop-off'], ['HOLD', 'Hold']];
  const SEGMENTS = [
    { key: 'selectionPriority', name: 'zero-selection-priority', label: 'First choice', options: [['PICKUP_FIRST', 'Pickup first', 'Book a courier pickup when one fits'], ['DROP_OFF_FIRST', 'Drop-off first', 'Take it to a drop-off point first']] },
    { key: 'weekdayPickupOnly', name: 'zero-weekday-only', label: 'Pickup days', options: [[true, 'Weekdays only', 'Monday to Friday pickups'], [false, 'Any day', 'Earliest marketplace slot, weekends too']] },
    { key: 'deadlineDropoffFallback', name: 'zero-deadline-dropoff', label: 'At the deadline', options: [[true, 'Use drop-off', 'Switch to drop-off when Shopee offers it'], [false, 'Keep waiting', 'Never switch at the deadline']] },
    { key: 'weekendAutomatic', name: 'zero-weekend-automatic', label: 'Saturday last chance', options: [[true, 'Book it', 'Arrange it automatically before the cutoff'], [false, 'Flag for me', 'Leave it for review under Needs attention']] }
  ];
  const SWITCHES = [
    { key: 'weekendEnabled', name: 'zero-weekend-enabled', label: 'Weekend Dependent rule', sub: 'Treat Saturday orders due Saturday or Sunday as urgent' },
    { key: 'weekendPickupFallback', name: 'zero-weekend-pickup', label: 'Saturday pickup fallback', sub: 'Use a Saturday pickup when drop-off is unavailable' }
  ];
  const savedPolicy = () => state.data?.policy?.policy || {};
  const editorBranch = () => Boolean(state.data?.access?.branch);
  const clockShown = (value) => String(value || '').replace(':', '.');
  const parseClock = (text) => {
    const match = String(text || '').trim().match(/^(\d{1,2})(?:[.:]?(\d{2}))?$/);
    if (!match) return null;
    const hour = Number(match[1]), minute = Number(match[2] || 0);
    return hour > 23 || minute > 59 ? null : `${String(hour).padStart(2, '0')}:${String(minute).padStart(2, '0')}`;
  };
  const writeZeroRules = (rules) => {
    const policy = state.workingPolicy;
    policy.account_overrides ||= {};
    policy.account_overrides.shopee ||= {};
    const prior = policy.account_overrides.shopee['zero-shopee'] || {};
    policy.account_overrides.shopee['zero-shopee'] = {
      ...prior,
      method: prior.method || 'MARKETPLACE_AVAILABLE',
      selection_priority: rules.selectionPriority,
      weekday_pickup_only: rules.weekdayPickupOnly,
      deadline_dropoff_fallback: rules.deadlineDropoffFallback,
      weekend_dependent: {
        ...(prior.weekend_dependent || {}),
        enabled: rules.weekendEnabled,
        automatic_arrangement: rules.weekendAutomatic,
        cutoff: rules.weekendCutoff,
        pickup_fallback: rules.weekendPickupFallback
      }
    };
    policy.guards ||= {};
    policy.guards.weekday_retry_days = rules.weekdayRetryDays;
    policy.guards.package_not_ready_retry_minutes = rules.packageRetryMinutes;
  };
  const setZeroRule = (key, value) => writeZeroRules({ ...zeroRulesFor(), [key]: value });
  const regularFor = (platform) => {
    const policy = state.workingPolicy;
    policy.platforms ||= {};
    policy.platforms[platform] ||= {};
    const regular = policy.platforms[platform].regular ||= {};
    regular.pickup_days ||= {};
    regular.windows ||= {};
    regular.methods ||= {};
    regular.carriers ||= {};
    return regular;
  };
  const windowFor = (platform, day) => {
    const regular = regularFor(platform);
    regular.windows[day] ||= { enabled: true, start: '08:00', end: '16:00' };
    return regular.windows[day];
  };
  const carrierMethods = (platform, carrier) => {
    const regular = regularFor(platform);
    regular.carriers[carrier] ||= { methods: {} };
    regular.carriers[carrier].methods ||= {};
    return regular.carriers[carrier].methods;
  };
  // Every editable value, flattened, so "3 unsaved changes" counts what really differs from the saved policy.
  const policyLeaves = (policy) => {
    const out = {};
    Object.entries(zeroRulesFor(policy)).forEach(([key, value]) => { out[`zero.${key}`] = String(value); });
    ['shopee', 'tiktok'].forEach((platform) => {
      const regular = policy?.platforms?.[platform]?.regular || {};
      DAYS.forEach((_, index) => {
        const day = String(index + 1);
        const windowRule = regular.windows?.[day] || {};
        out[`${platform}.pickup.${day}`] = String(regular.pickup_days?.[day] || 'EARLIEST_WEEKDAY');
        out[`${platform}.on.${day}`] = String(windowRule.enabled !== false);
        out[`${platform}.start.${day}`] = String(windowRule.start || '');
        out[`${platform}.end.${day}`] = String(windowRule.end || '');
        out[`${platform}.method.${day}`] = String(regular.methods?.[day] || 'PICKUP');
        CARRIERS.forEach(([carrier]) => { out[`${platform}.${carrier}.${day}`] = String(regular.carriers?.[carrier]?.methods?.[day] || ''); });
      });
    });
    return out;
  };
  const unsavedCount = () => {
    if (!state.workingPolicy) return 0;
    const saved = policyLeaves(savedPolicy());
    const working = policyLeaves(state.workingPolicy);
    return Object.keys(working).filter((key) => saved[key] !== working[key]).length;
  };

  const segmentIndex = (segment, rules) => Math.max(0, segment.options.findIndex((option) => option[0] === rules[segment.key]));
  const segmentHint = (segment, index, rules) => (segment.key === 'weekendAutomatic' && index === 0
    ? `Arrange it automatically before ${clockShown(rules.weekendCutoff)}`
    : segment.options[index][2]);
  const segmentHtml = (segment, rules, position) => {
    const index = segmentIndex(segment, rules);
    return `<div class="sa-seg-field" data-seg-field="${segment.key}">
      <span class="sa-lab" id="sa-seg-${position}">${segment.label}</span>
      <div class="sa-seg" role="radiogroup" aria-labelledby="sa-seg-${position}" data-seg="${segment.key}" data-name="${segment.name}" style="--sa-i:${index}">
        <span class="sa-seg-thumb" aria-hidden="true"></span>
        ${segment.options.map((option, optionIndex) => `<button type="button" role="radio" aria-checked="${optionIndex === index}" tabindex="${optionIndex === index ? 0 : -1}" data-seg-index="${optionIndex}">${option[1]}</button>`).join('')}
      </div>
      <small class="sa-hint" data-seg-hint>${escapeHtml(segmentHint(segment, index, rules))}</small>
    </div>`;
  };
  const switchHtml = (item, rules) => `<button type="button" role="switch" class="sa-switch" aria-checked="${Boolean(rules[item.key])}" data-switch="${item.key}" data-name="${item.name}">
      <span class="sa-switch-track" aria-hidden="true"><span class="sa-switch-knob"></span></span>
      <span class="sa-switch-copy"><span>${item.label}</span><small>${item.sub}</small></span>
    </button>`;
  const chevron = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4"/></svg>';

  const decisionSteps = (rules) => [
    { title: rules.selectionPriority === 'DROP_OFF_FIRST' ? 'Look for a drop-off' : 'Look for a usable pickup', sub: rules.weekdayPickupOnly ? 'Weekday slots before ship-by' : 'Any slot before ship-by', on: true },
    { title: 'Retry while another weekday fits', sub: rules.weekdayPickupOnly ? `Check again in ${rules.weekdayRetryDays} day${rules.weekdayRetryDays === 1 ? '' : 's'}, only while it is before ship-by` : 'Off · any-day pickups need no wait', on: rules.weekdayPickupOnly },
    { title: 'Drop-off when waiting would miss ship-by', sub: rules.deadlineDropoffFallback ? 'Only if Shopee offers drop-off' : 'Off · keeps waiting', on: rules.deadlineDropoffFallback },
    { title: 'Saturday as the last chance', sub: !rules.weekendEnabled ? 'Weekend Dependent rule · off'
      : rules.weekendAutomatic ? `Weekend Dependent rule · ${rules.weekendPickupFallback ? 'drop-off or Saturday pickup' : 'drop-off only'} before ${clockShown(rules.weekendCutoff)}`
        : 'Weekend Dependent rule · flagged for review', on: rules.weekendEnabled },
    { title: 'Leave it for you to arrange', sub: 'If nothing above worked · it shows under Needs attention', on: true }
  ];

  const renderZeroDecisionPreview = () => {
    const preview = refs.ruleGrid?.querySelector('[data-zero-decision-preview]');
    if (!preview || !state.workingPolicy) return;
    const rules = zeroRulesFor();
    decisionSteps(rules).forEach((step, index) => {
      const item = preview.children[index];
      if (!item) return;
      item.classList.toggle('is-on', step.on);
      item.querySelector('strong').textContent = step.title;
      item.querySelector('small').textContent = step.sub;
    });
  };

  // Update every control in place from state.workingPolicy.
  const syncEditor = () => {
    if (!state.workingPolicy || !refs.ruleGrid) return;
    const rules = zeroRulesFor();
    SEGMENTS.forEach((segment) => {
      const group = refs.ruleGrid.querySelector(`[data-seg="${segment.key}"]`);
      if (!group) return;
      const index = segmentIndex(segment, rules);
      group.style.setProperty('--sa-i', String(index));
      group.querySelectorAll('[data-seg-index]').forEach((button) => {
        const on = Number(button.dataset.segIndex) === index;
        button.setAttribute('aria-checked', String(on));
        button.tabIndex = on ? 0 : -1;
      });
      const hint = group.parentElement.querySelector('[data-seg-hint]');
      if (hint) hint.textContent = segmentHint(segment, index, rules);
    });
    SWITCHES.forEach((item) => refs.ruleGrid.querySelector(`[data-switch="${item.key}"]`)?.setAttribute('aria-checked', String(Boolean(rules[item.key]))));
    // The Saturday controls only matter while the Weekend Dependent rule is on.
    refs.ruleGrid.querySelectorAll('[data-weekend-dependent]').forEach((element) => element.classList.toggle('is-muted', !rules.weekendEnabled));
    renderZeroDecisionPreview();
    syncDirty();
  };

  const syncDirty = () => {
    if (!refs.dirty) return;
    const count = unsavedCount();
    const invalid = refs.policyForm?.querySelectorAll('[aria-invalid="true"]').length || 0;
    refs.dirty.textContent = invalid ? `Check ${invalid} highlighted time${invalid === 1 ? '' : 's'}`
      : count ? `${count} unsaved change${count === 1 ? '' : 's'}` : (state.savedNote || 'No unsaved changes');
    refs.dirty.classList.toggle('is-amber', Boolean(count || invalid));
    if (refs.save) refs.save.disabled = !editorBranch() || !count || Boolean(invalid) || state.saving;
    if (refs.cancel) refs.cancel.disabled = !editorBranch() || (!count && !invalid) || state.saving;
  };

  const pickupChoices = (orderDay) => [
    ['EARLIEST_WEEKDAY', 'Earliest weekday'],
    ...Array.from({ length: 7 }, (_, offset) => {
      const day = ((orderDay - 1 + offset) % 7) + 1;
      return [String(day), offset === 0 ? 'Same day' : offset === 1 ? 'Next day' : DAYS[day - 1]];
    })
  ];
  const isShifted = (value, orderDay) => value !== 'EARLIEST_WEEKDAY' && value !== String(orderDay);
  const renderDayMap = () => {
    if (!refs.dayMap) return;
    const cell = (platform, day, name) => {
      const value = String(regularFor(platform).pickup_days[String(day)] || 'EARLIEST_WEEKDAY');
      return `<span role="cell"><label class="sa-fld sa-select${isShifted(value, day) ? ' is-shift' : ''}"><span class="ed-sr">${name} pickup for ${DAYS[day - 1]} orders</span>
        <select name="${platform}-pickup-${day}" data-pickup-platform="${platform}" data-pickup-day="${day}">${pickupChoices(day).map(([optionValue, label]) => `<option value="${optionValue}"${optionValue === value ? ' selected' : ''}>${label}</option>`).join('')}</select>${chevron}</label></span>`;
    };
    refs.dayMap.innerHTML = `<div role="row" class="sa-daymap-row is-head"><span role="columnheader">Ordered</span><span role="columnheader">Shopee pickup</span><span role="columnheader">TikTok pickup</span></div>
      ${DAYS.map((day, index) => `<div role="row" class="sa-daymap-row" data-pickup-rule-day="${index + 1}"><span role="rowheader">${DAY_SHORT[index]}</span>${cell('shopee', index + 1, 'Shopee')}${cell('tiktok', index + 1, 'TikTok')}</div>`).join('')}`;
  };

  const methodSelect = (name, value, label, withOff, off) => `<label class="sa-fld sa-select${value !== 'PICKUP' || off ? ' is-dim' : ''}"><span class="ed-sr">${label}</span>
    <select name="${name}">${METHODS.map(([optionValue, text]) => `<option value="${optionValue}"${!off && optionValue === value ? ' selected' : ''}>${text}</option>`).join('')}${withOff ? `<option value="OFF"${off ? ' selected' : ''}>Off</option>` : ''}</select>${chevron}</label>`;
  const renderAdvancedEditor = () => {
    if (!refs.advancedGrid || !state.workingPolicy) return;
    const platform = state.advancedPlatform === 'tiktok' ? 'tiktok' : 'shopee';
    const index = platform === 'tiktok' ? 1 : 0;
    refs.advancedGrid.innerHTML = `
      <div class="sa-seg is-small" role="radiogroup" aria-label="Marketplace" data-hours-platform style="--sa-i:${index}">
        <span class="sa-seg-thumb" aria-hidden="true"></span>
        <button type="button" role="radio" aria-checked="${index === 0}" tabindex="${index === 0 ? 0 : -1}" data-seg-index="0" data-advanced-platform-tab="shopee">Shopee</button>
        <button type="button" role="radio" aria-checked="${index === 1}" tabindex="${index === 1 ? 0 : -1}" data-seg-index="1" data-advanced-platform-tab="tiktok">TikTok</button>
      </div>
      <div class="sa-hours-rows is-${platform}">
        ${DAYS.map((day, dayIndex) => {
          const key = String(dayIndex + 1);
          const windowRule = windowFor(platform, key);
          const off = windowRule.enabled === false;
          const regular = regularFor(platform);
          const times = `<label class="sa-fld"><span class="ed-sr">${day} from</span><input class="sa-time" name="${platform}-start-${key}" value="${escapeHtml(clockShown(windowRule.start))}" inputmode="numeric" maxlength="5" autocomplete="off"${off ? ' disabled' : ''}></label>
            <label class="sa-fld"><span class="ed-sr">${day} to</span><input class="sa-time" name="${platform}-end-${key}" value="${escapeHtml(clockShown(windowRule.end))}" inputmode="numeric" maxlength="5" autocomplete="off"${off ? ' disabled' : ''}></label>`;
          const methods = platform === 'shopee'
            ? methodSelect(`shopee-method-${key}`, String(regular.methods[key] || 'PICKUP'), `${day} handover`, true, off)
            : `<label class="sa-fld sa-select${off ? ' is-dim' : ''}"><span class="ed-sr">${day} booking</span><select name="tiktok-enabled-${key}"><option value="on"${off ? '' : ' selected'}>On</option><option value="off"${off ? ' selected' : ''}>Off</option></select>${chevron}</label>`;
          const carriers = platform === 'tiktok'
            ? `<div class="sa-carriers${off ? ' is-off' : ''}">${CARRIERS.map(([carrier, label]) => `<span class="sa-carrier"><span class="sa-carrier-name">${label}</span>${methodSelect(`${carrier}-${key}`, String(carrierMethods(platform, carrier)[key] || 'PICKUP'), `${day} ${label}`, false, false)}</span>`).join('')}</div>`
            : '';
          return `<div class="sa-hours-row${off ? ' is-off' : ''}" data-advanced-platform="${platform}" data-advanced-day="${key}"><span class="sa-hours-day">${DAY_SHORT[dayIndex]}</span>${times}${methods}${carriers}</div>`;
        }).join('')}
      </div>`;
    syncReadOnly();
  };

  const renderEditor = () => {
    if (!state.workingPolicy || !refs.ruleGrid) return;
    const rules = zeroRulesFor();
    refs.ruleGrid.innerHTML = `
      <div class="sa-segs">${SEGMENTS.map((segment, index) => segmentHtml(segment, rules, index).replace('class="sa-seg-field"', `class="sa-seg-field"${segment.key === 'weekendAutomatic' ? ' data-weekend-dependent' : ''}`)).join('')}</div>
      <div class="sa-switches">${SWITCHES.map((item) => switchHtml(item, rules).replace('class="sa-switch"', `class="sa-switch"${item.key === 'weekendPickupFallback' ? ' data-weekend-dependent' : ''}`)).join('')}</div>
      <div class="sa-timing">
        <label class="sa-timing-field"><span class="sa-lab">Weekday retry <em>all shops</em></span><span class="sa-fld"><input name="weekday-retry-days" value="${rules.weekdayRetryDays}" inputmode="numeric" maxlength="1" autocomplete="off"><b>days</b></span></label>
        <label class="sa-timing-field"><span class="sa-lab">Package not ready <em>all shops</em></span><span class="sa-fld"><input name="package-retry-minutes" value="${rules.packageRetryMinutes}" inputmode="numeric" maxlength="4" autocomplete="off"><b>min</b></span></label>
        <label class="sa-timing-field" data-weekend-dependent><span class="sa-lab">Saturday cutoff</span><span class="sa-fld"><input class="sa-time" name="zero-weekend-cutoff" value="${escapeHtml(clockShown(rules.weekendCutoff))}" inputmode="numeric" maxlength="5" autocomplete="off"></span></label>
      </div>
      <ol class="sa-path" aria-label="Decision path" data-zero-decision-preview>
        ${decisionSteps(rules).map((step, index) => `<li class="sa-step${step.on ? ' is-on' : ''}"><span class="sa-step-rail" aria-hidden="true"><i class="sa-step-num">${index + 1}</i><i class="sa-step-line"></i></span><span class="sa-step-card"><strong>${escapeHtml(step.title)}</strong><small>${escapeHtml(step.sub)}</small></span></li>`).join('')}
      </ol>`;
    renderDayMap();
    renderAdvancedEditor();
    syncEditor();
  };

  const syncReadOnly = () => {
    const branch = editorBranch();
    refs.policyForm?.classList.toggle('is-read-only', !branch);
    refs.policyForm?.querySelectorAll('input, select, button').forEach((control) => {
      if (control.closest('.sa-hours-row.is-off') && control.matches('.sa-time')) { control.disabled = true; return; }
      control.disabled = !branch;
    });
    syncDirty();
  };

  const accessText = () => {
    const policy = state.data?.policy || {};
    const saved = parseUtc(policy.updated_at);
    const by = String(policy.updated_by || '').replace(/^(Branch tier|Master access):\s*/i, '').trim();
    const revision = `revision ${Number(policy.revision || 0)}${saved ? `, saved ${dayMonth(saved)}` : ''}${by ? ` by ${by}` : ''}`;
    return editorBranch() ? `Unlocked as ${state.data?.access?.username || 'Master'} · ${revision}` : `Locked · ${revision}`;
  };

  const showEditorAccess = () => {
    const branch = editorBranch();
    const ready = ['shopee', 'tiktok'].every(platform => state.data?.policy?.policy?.platforms?.[platform]?.regular);
    if (refs.access) {
      refs.access.hidden = !ready || state.tab !== 'rules';
      refs.access.classList.toggle('is-locked', !branch);
      if (refs.accessLabel) refs.accessLabel.textContent = accessText();
    }
    if (!ready) {
      if (refs.rulesUnavailable) refs.rulesUnavailable.hidden = false;
      if (refs.policyForm) refs.policyForm.hidden = true;
      if (refs.unlock) refs.unlock.hidden = true;
      return;
    }
    if (refs.rulesUnavailable) refs.rulesUnavailable.hidden = true;
    if (refs.unlock) refs.unlock.hidden = branch;
    if (refs.savebar) refs.savebar.hidden = !branch;
    if (refs.policyForm) refs.policyForm.hidden = false;
    state.workingPolicy = structuredClone(state.data?.policy?.policy || {});
    renderEditor();
    refs.policyForm?.classList.toggle('is-read-only', !branch);
    syncReadOnly();
    if (refs.policyMeta) {
      refs.policyMeta.textContent = `${branch ? 'Editable' : 'Read-only'} · Revision ${Number(state.data?.policy?.revision || 0)} · ${state.data?.policy?.updated_by || 'defaults'}`;
    }
  };

  const setTimeField = (input, apply) => {
    const value = parseClock(input.value);
    input.setAttribute('aria-invalid', value ? 'false' : 'true');
    input.closest('.sa-fld')?.classList.toggle('is-invalid', !value);
    if (value) apply(value);
    return value;
  };
  const editorChange = (event) => {
    const target = event.target;
    if (!(target instanceof HTMLElement) || !state.workingPolicy) return;
    const name = target.getAttribute('name') || '';
    let match;
    if (name === 'weekday-retry-days' || name === 'package-retry-minutes') {
      const max = name === 'weekday-retry-days' ? 7 : 1440;
      const number = Number(String(target.value).trim());
      const valid = Number.isInteger(number) && number >= 1 && number <= max;
      target.setAttribute('aria-invalid', valid ? 'false' : 'true');
      target.closest('.sa-fld')?.classList.toggle('is-invalid', !valid);
      if (valid) setZeroRule(name === 'weekday-retry-days' ? 'weekdayRetryDays' : 'packageRetryMinutes', number);
    } else if (name === 'zero-weekend-cutoff') {
      setTimeField(target, (value) => setZeroRule('weekendCutoff', value));
    } else if ((match = name.match(/^(shopee|tiktok)-pickup-(\d)$/))) {
      const key = match[2];
      regularFor(match[1]);
      state.workingPolicy.platforms[match[1]].regular.pickup_days[key] = target.value;
      target.closest('.sa-select')?.classList.toggle('is-shift', isShifted(target.value, Number(key)));
    } else if ((match = name.match(/^(shopee|tiktok)-(start|end)-(\d)$/))) {
      setTimeField(target, (value) => { windowFor(match[1], match[3])[match[2]] = value; });
      if (event.type === 'change' && target.getAttribute('aria-invalid') === 'false') target.value = clockShown(windowFor(match[1], match[3])[match[2]]);
    } else if ((match = name.match(/^shopee-method-(\d)$/))) {
      const windowRule = windowFor('shopee', match[1]);
      windowRule.enabled = target.value !== 'OFF';
      if (target.value !== 'OFF') regularFor('shopee').methods[match[1]] = target.value;
      renderAdvancedEditor();
      refs.advancedGrid.querySelector(`[name="${name}"]`)?.focus();
    } else if ((match = name.match(/^tiktok-enabled-(\d)$/))) {
      windowFor('tiktok', match[1]).enabled = target.value === 'on';
      renderAdvancedEditor();
      refs.advancedGrid.querySelector(`[name="${name}"]`)?.focus();
    } else if ((match = name.match(/^(pos_indonesia|jnt_express|jnt_cargo)-(\d)$/))) {
      carrierMethods('tiktok', match[1])[match[2]] = target.value;
      target.closest('.sa-select')?.classList.toggle('is-dim', target.value !== 'PICKUP');
    }
    state.savedNote = '';
    syncEditor();
  };

  const pickSegment = (group, index) => {
    if (!group || !state.workingPolicy || !editorBranch()) return;
    if (group.matches('[data-hours-platform]')) {
      state.advancedPlatform = index === 1 ? 'tiktok' : 'shopee';
      renderAdvancedEditor();
      refs.advancedGrid.querySelector('[data-hours-platform] [aria-checked="true"]')?.focus();
      return;
    }
    const segment = SEGMENTS.find((item) => item.key === group.dataset.seg);
    if (!segment) return;
    setZeroRule(segment.key, segment.options[index][0]);
    state.savedNote = '';
    syncEditor();
  };
  const segmentKeys = (event) => {
    const button = event.target instanceof HTMLElement ? event.target.closest('[role="radio"][data-seg-index]') : null;
    if (!button || !['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(event.key)) return;
    event.preventDefault();
    const group = button.parentElement;
    const buttons = Array.from(group.querySelectorAll('[data-seg-index]'));
    const current = buttons.indexOf(button);
    const next = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1
      : (current + (['ArrowLeft', 'ArrowUp'].includes(event.key) ? -1 : 1) + buttons.length) % buttons.length;
    pickSegment(group, next);
    group.querySelectorAll('[data-seg-index]')[next]?.focus();
  };

  const setTab = (tab) => {
    state.tab = tab === 'rules' ? 'rules' : 'schedule';
    root.dataset.arrangementTab = state.tab;
    root.querySelectorAll('[data-arrangement-tab]').forEach((button) => {
      const active = button.dataset.arrangementTab === state.tab;
      button.classList.toggle('is-active', active);
      button.setAttribute('aria-selected', active ? 'true' : 'false');
      button.tabIndex = active ? 0 : -1;
    });
    root.querySelectorAll('[data-arrangement-page]').forEach((page) => {
      page.hidden = page.dataset.arrangementPage !== state.tab;
    });
    refs.scheduleActions.forEach((action) => { action.hidden = state.tab === 'rules'; });
    if (refs.access) refs.access.hidden = state.tab !== 'rules';
    if (state.tab === 'rules') showEditorAccess();
  };

  refs.refresh?.addEventListener('click', () => { state.orderDetailCache.clear(); load(); });
  refs.map?.addEventListener('click', event => {
    const group = event.target.closest('[data-shipment-group]');
    if (group) return openPickupInspector('window', Number(group.dataset.shipmentGroup), group);
    const order = event.target.closest('[data-shipment-order]');
    if (order) return openPickupInspector('order', Number(order.dataset.shipmentOrder), order);
    if (event.target.closest('[data-shipment-more]')) {
      const firstNew = state.otherLimit;
      state.otherLimit += 20;
      renderSchedule();
      refs.map.querySelector(`[data-shipment-order="${firstNew}"]`)?.focus({ preventScroll: true });
    }
  });
  root.querySelectorAll('[data-shipment-filter]').forEach(button => button.addEventListener('click', () => {
    state.filter = state.filter === button.dataset.shipmentFilter ? 'all' : button.dataset.shipmentFilter;
    state.otherLimit = 8;
    renderSchedule();
  }));
  const changeDay = (day, followToday = false) => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(day) || Number.isNaN(+schedule.bounds(day).start)) return;
    state.day = day;
    state.followToday = followToday;
    state.otherLimit = 8;
    renderSchedule();
  };
  root.querySelectorAll('[data-shipment-day]').forEach(button => button.addEventListener('click', () => {
    changeDay(schedule.dayKey(new Date(+schedule.bounds(state.day).start + Number(button.dataset.shipmentDay) * 86400000)));
  }));
  root.querySelector('[data-shipment-today]')?.addEventListener('click', () => changeDay(schedule.dayKey(new Date()), true));
  refs.date?.addEventListener('change', () => changeDay(refs.date.value));
  // The day label opens the shared date picker (pick a day twice for a single day), else the browser's own.
  refs.pickDay?.addEventListener('click', () => {
    if (window.edDateRange) {
      window.edDateRange.open({ anchor: refs.pickDay, start: state.day, end: state.day, presets: false, max: '2099-12-31', onApply: ({ start: picked }) => { if (picked) changeDay(picked, picked === schedule.dayKey(new Date())); } });
      return;
    }
    try { refs.date?.showPicker(); } catch (error) { refs.date?.focus(); }
  });
  refs.status?.addEventListener('change', () => { state.filter = refs.status.value || 'all'; state.otherLimit = 8; renderSchedule(); });
  refs.account?.addEventListener('change', () => { state.account = refs.account.value; state.otherLimit = 8; renderSchedule(); });
  refs.search?.addEventListener('input', () => { state.query = refs.search.value; state.otherLimit = 8; renderSchedule(); });
  refs.eventOverlay?.addEventListener('click', (event) => {
    if (event.target === refs.eventOverlay) {
      if (state.reschedule) closeRescheduler(); else closePickupEvent();
      return;
    }
    if (event.target.closest('[data-arrangement-event-close]')) {
      closePickupEvent();
      return;
    }
    if (event.target.closest('[data-inspector-change-pickup]')) {
      const order = state.pickupEvent?.group?.orders?.[state.pickupEvent.selectedIndex];
      if (order) openRescheduler(order);
      return;
    }
    if (event.target.closest('[data-close-rescheduler]')) {
      closeRescheduler();
      return;
    }
    if (event.target.closest('[data-open-rules]')) {
      closePickupEvent();
      setTab('rules');
      root.querySelector('[data-arrangement-unlock-form] input')?.focus();
      return;
    }
    const option = event.target.closest('[data-reschedule-option]');
    if (option && !option.disabled && state.reschedule) {
      state.reschedule = { ...state.reschedule, choice: option.dataset.rescheduleOption, error: '' };
      renderRescheduler();
      refs.move?.querySelector(`[data-reschedule-option="${option.dataset.rescheduleOption}"]`)?.focus();
      return;
    }
    if (event.target.closest('[data-reschedule-submit]')) {
      submitReschedule();
      return;
    }
    const orderButton = event.target.closest('[data-pickup-event-order]');
    if (orderButton) {
      loadPickupEventOrder(Number(orderButton.dataset.pickupEventOrder));
      refs.eventOrders?.querySelector(`[data-pickup-event-order="${orderButton.dataset.pickupEventOrder}"]`)?.focus();
      return;
    }
    if (event.target.closest('[data-retry-pickup-order]')) {
      const index = state.pickupEvent?.selectedIndex;
      if (Number.isInteger(index)) loadPickupEventOrder(index);
    }
  });
  document.addEventListener('keydown', (event) => {
    if (!state.pickupEvent || !refs.eventOverlay) return;
    if (event.key === 'Escape') {
      if (state.reschedule) closeRescheduler(); else closePickupEvent();
      return;
    }
    const option = event.target.closest?.('[data-reschedule-option]');
    if (option && ['ArrowDown', 'ArrowUp', 'ArrowLeft', 'ArrowRight'].includes(event.key)) {
      event.preventDefault();
      const options = Array.from(refs.move.querySelectorAll('[data-reschedule-option]:not([disabled])'));
      const current = options.indexOf(option);
      const next = options[(current + (['ArrowDown', 'ArrowRight'].includes(event.key) ? 1 : -1) + options.length) % options.length];
      if (next) {
        state.reschedule = { ...state.reschedule, choice: next.dataset.rescheduleOption, error: '' };
        renderRescheduler();
        refs.move.querySelector(`[data-reschedule-option="${next.dataset.rescheduleOption}"]`)?.focus();
      }
      return;
    }
    const orderButton = event.target.closest?.('[data-pickup-event-order]');
    if (orderButton && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
      event.preventDefault();
      const buttons = Array.from(refs.eventOverlay.querySelectorAll('[data-pickup-event-order]'));
      const current = buttons.indexOf(orderButton);
      const next = event.key === 'ArrowDown'
        ? Math.min(buttons.length - 1, current + 1)
        : Math.max(0, current - 1);
      loadPickupEventOrder(Number(buttons[next]?.dataset.pickupEventOrder));
      refs.eventOrders?.querySelector(`[data-pickup-event-order="${next}"]`)?.focus();
      return;
    }
    if (event.key !== 'Tab') return;
    const focusable = Array.from(refs.eventOverlay.querySelectorAll(
      'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])'
    )).filter((element) => element instanceof HTMLElement && element.offsetParent !== null);
    if (!focusable.length) return;
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && (document.activeElement === last || !focusable.includes(document.activeElement))) {
      event.preventDefault();
      first.focus();
    }
  });
  root.querySelectorAll('[data-arrangement-tab]').forEach((button) => button.addEventListener('click', () => {
    setTab(button.dataset.arrangementTab);
  }));
  root.querySelector('.sa-tabs-list')?.addEventListener('keydown', (event) => {
    if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
    event.preventDefault();
    setTab(state.tab === 'rules' ? 'schedule' : 'rules');
    root.querySelector(`[data-arrangement-tab="${state.tab}"]`)?.focus();
  });
  // Rules editor: segments, switches, fields.
  const editorClick = (event) => {
    const radio = event.target.closest('[role="radio"][data-seg-index]');
    if (radio && !radio.disabled) { pickSegment(radio.parentElement, Number(radio.dataset.segIndex)); return; }
    const toggle = event.target.closest('[data-switch]');
    if (toggle && !toggle.disabled && state.workingPolicy) {
      const key = toggle.dataset.switch;
      setZeroRule(key, !zeroRulesFor()[key]);
      state.savedNote = '';
      syncEditor();
    }
  };
  [refs.ruleGrid, refs.advancedGrid].forEach((grid) => {
    grid?.addEventListener('click', editorClick);
    grid?.addEventListener('keydown', segmentKeys);
    grid?.addEventListener('change', editorChange);
  });
  refs.dayMap?.addEventListener('change', editorChange);
  refs.applyMonday?.addEventListener('click', () => {
    if (!state.workingPolicy) return;
    const platform = state.advancedPlatform === 'tiktok' ? 'tiktok' : 'shopee';
    const monday = { ...windowFor(platform, '1') };
    const regular = regularFor(platform);
    DAYS.forEach((_, index) => {
      const key = String(index + 1);
      if (key === '1') return;
      regular.windows[key] = { ...monday };
      if (platform === 'shopee') regular.methods[key] = regular.methods['1'] || 'PICKUP';
      else CARRIERS.forEach(([carrier]) => { carrierMethods(platform, carrier)[key] = carrierMethods(platform, carrier)['1'] || 'PICKUP'; });
    });
    state.savedNote = '';
    renderAdvancedEditor();
    syncEditor();
  });
  refs.cancel?.addEventListener('click', () => {
    if (refs.error) refs.error.hidden = true;
    state.savedNote = '';
    showEditorAccess();
  });
  refs.unlockForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = new FormData(refs.unlockForm);
    const submit = refs.unlockForm.querySelector('[type="submit"]');
    submit?.setAttribute('disabled', '');
    if (refs.unlockError) refs.unlockError.hidden = true;
    try {
      await requestJson('../api/hard-set/?action=unlock', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ username: form.get('username'), password: form.get('password') })
      });
      refs.unlockForm.reset();
      await load({ showRules: true });
    } catch (error) {
      if (refs.unlockError) {
        refs.unlockError.textContent = error.message;
        refs.unlockError.hidden = false;
      }
    } finally {
      submit?.removeAttribute('disabled');
    }
  });
  refs.policyForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!state.workingPolicy || !editorBranch() || refs.policyForm.querySelector('[aria-invalid="true"]')) return;
    writeZeroRules(zeroRulesFor());
    if (refs.error) refs.error.hidden = true;
    state.saving = true;
    if (refs.save) refs.save.textContent = 'Saving…';
    syncDirty();
    try {
      const result = await requestJson(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          policy: state.workingPolicy,
          expected_revision: Number(state.data?.policy?.revision || 0)
        })
      });
      state.data = { ...state.data, policy: result.policy || state.data?.policy };
      state.workingPolicy = null;
      await load({ showRules: true });
      state.savedNote = `Saved · revision ${Number(state.data?.policy?.revision || 0)}`;
    } catch (error) {
      if (refs.error) {
        refs.error.textContent = `Not saved. ${error.message}`;
        refs.error.hidden = false;
      }
    } finally {
      state.saving = false;
      if (refs.save) refs.save.textContent = 'Save rules';
      syncDirty();
    }
  });

  let resizeFrame = 0;
  window.addEventListener('resize', () => {
    if (resizeFrame || state.tab !== 'schedule' || !root.classList.contains('is-active')) return;
    resizeFrame = window.requestAnimationFrame(() => { resizeFrame = 0; renderSchedule(); });
  });
  window.setInterval(() => {
    if (document.hidden || !root.classList.contains('is-active')) return;
    state.windowNow = new Date();
    if (state.followToday) state.day = schedule.dayKey(state.windowNow);
    renderStatus();
    if (state.tab === 'schedule' && !state.pickupEvent) renderSchedule();
  }, 30000);
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden && root.classList.contains('is-active') && (!state.lastLoaded || Date.now() - state.lastLoaded > 60000)) load();
  });
  window.addEventListener('jg-shipment-arrangement-refresh', load);
  window.setInterval(() => {
    if (!document.hidden && root.classList.contains('is-active')) load();
  }, 60000);
  if (root.classList.contains('is-active')) load();
});
