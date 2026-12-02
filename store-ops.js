document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-store-ops-dashboard]');
  if (!root) return;

  const endpoint = root.dataset.storeOpsEndpoint || '../api/store-ops/';
  const themeStorageKey = 'jg-admin-theme';
  const refs = {
    status: document.querySelector('[data-store-ops-status]'),
    form: document.querySelector('[data-store-ops-filters]'),
    dateFrom: document.querySelector('[data-store-ops-date-from]'),
    dateTo: document.querySelector('[data-store-ops-date-to]'),
    employees: document.querySelector('[data-store-ops-employees]'),
    source: document.querySelector('[data-store-ops-source]'),
    query: document.querySelector('[data-store-ops-query]'),
    reset: document.querySelector('[data-store-ops-reset]'),
    statusControls: document.querySelector('[data-store-ops-status-controls]'),
    tableBody: document.querySelector('[data-store-ops-table-body]'),
    tableMeta: document.querySelector('[data-store-ops-table-meta]'),
    drawer: document.querySelector('[data-store-ops-drawer]'),
    drawerTitle: document.querySelector('[data-store-ops-drawer-title]'),
    events: document.querySelector('[data-store-ops-events]'),
    throughput: document.querySelector('[data-store-ops-throughput]'),
    throughputDetail: document.querySelector('[data-store-ops-throughput-detail]')
  };
  let statusFilter = '';
  let employeesRendered = false;
  let requestVersion = 0;
  let loading = false;
  let appliedFilters = null;

  const escapeHtml = (value) => String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');

  const normalizeTheme = (theme) => {
    if (theme === 'minimal-white' || theme === 'classic-white' || theme === 'light') return 'light';
    if (theme === 'minimal-black' || theme === 'prism' || theme === 'dark') return 'dark';
    return 'dark';
  };

  const applyTheme = () => {
    if (document.querySelector('[data-admin-dashboard]')) return;
    document.documentElement.dataset.adminTheme = normalizeTheme(window.localStorage.getItem(themeStorageKey) || 'dark');
  };

  const formatTime = (value) => {
    if (!value) return '-';
    const date = new Date(`${String(value).replace(' ', 'T')}Z`);
    if (Number.isNaN(date.getTime())) return String(value);
    return new Intl.DateTimeFormat('id-ID', {
      dateStyle: 'short',
      timeStyle: 'short',
      timeZone: 'Asia/Jakarta'
    }).format(date);
  };

  const selectedEmployees = () => {
    if (!(refs.employees instanceof HTMLSelectElement)) return [];
    return Array.from(refs.employees.selectedOptions).map((option) => option.value).filter(Boolean);
  };

  const syncEmployeeSummary = () => {
    const selected = Array.from(refs.employees?.selectedOptions || []);
    const summary = document.querySelector('[data-store-ops-employee-summary]');
    if (summary) summary.textContent = selected.length === 1 ? selected[0].textContent : selected.length ? `${selected.length} employees` : 'Everyone';
  };
  refs.employees?.addEventListener('change', syncEmployeeSummary);

  const buildParams = (extra = {}) => {
    const params = new URLSearchParams();
    params.set('view', 'store-ops');
    if (refs.dateFrom?.value) params.set('date_from', refs.dateFrom.value);
    if (refs.dateTo?.value) params.set('date_to', refs.dateTo.value);
    const employees = selectedEmployees();
    if (employees.length) params.set('employees', employees.join(','));
    if (statusFilter) params.set('status', statusFilter);
    if (refs.source?.value.trim()) params.set('source', refs.source.value.trim());
    if (refs.query?.value.trim()) params.set('q', refs.query.value.trim());
    Object.entries(extra).forEach(([key, value]) => {
      if (value !== undefined && value !== null && String(value) !== '') params.set(key, String(value));
    });
    return params;
  };

  const fetchStoreOps = async (extra = {}, savedParams = null) => {
    const params = savedParams ? new URLSearchParams(savedParams) : buildParams();
    Object.entries(extra).forEach(([key, value]) => params.set(key, value));
    const response = await fetch(`${endpoint}?${params.toString()}`, {
      cache: 'no-store',
      signal: AbortSignal.timeout(15000),
      credentials: 'same-origin',
      headers: { Accept: 'application/json' }
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || payload.ok !== true) {
      throw new Error(payload.error || 'Unable to load Store Ops activity.');
    }
    return payload;
  };

  // Fulfillment board: four KPI cards, then "Fulfilled by hour" and "Throughput by person".
  const periodLabel = () => {
    const from = refs.dateFrom?.value || '';
    const to = refs.dateTo?.value || from;
    const short = (value) => {
      const match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
      return match ? `${Number(match[3])} ${['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][Number(match[2]) - 1]}` : String(value || '');
    };
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(new Date());
    if (!from || (from === today && to === today)) return 'Today';
    return from === to ? short(from) : `${short(from)} – ${short(to)}`;
  };

  // Fulfillment board KPI notes: "+12 vs yesterday" and "−38s vs 7-day average". Today's figures are
  // compared with yesterday's and the previous seven days' metrics for the same filters, read at most
  // every ten minutes so the 30-second refresh stays one request.
  let lastMetrics = {};
  let comparison = { key: '', at: 0, yesterday: null, week: null, pending: false };
  const jakartaToday = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(new Date());
  const shiftDate = (ymd, days) => {
    const date = new Date(`${ymd}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + days);
    return date.toISOString().slice(0, 10);
  };
  const formatSeconds = (seconds) => {
    const total = Math.round(Math.abs(seconds));
    return total < 60 ? `${total}s` : `${Math.floor(total / 60)}m ${String(total % 60).padStart(2, '0')}s`;
  };
  const setTone = (node, text, tone) => {
    if (!node) return;
    node.textContent = text;
    if (tone) node.dataset.tone = tone; else delete node.dataset.tone;
  };
  const renderComparisons = () => {
    const today = periodLabel() === 'Today';
    const fresh = today && comparison.key === comparisonKey();
    const periodNode = document.querySelector('[data-store-ops-period]');
    const pickNode = document.querySelector('[data-store-ops-pick-meta]');
    const fulfilledDelta = document.querySelector('[data-store-ops-delta="fulfilled"]');
    const pickDelta = document.querySelector('[data-store-ops-delta="pick"]');
    const yesterday = fresh ? comparison.yesterday : null;
    const week = fresh ? comparison.week : null;
    if (yesterday && Number.isFinite(Number(yesterday.fulfilled_today))) {
      const delta = Number(lastMetrics.fulfilled_today || 0) - Number(yesterday.fulfilled_today || 0);
      setTone(fulfilledDelta, `${delta > 0 ? '+' : delta < 0 ? '−' : '±'}${new Intl.NumberFormat('id-ID').format(Math.abs(delta))}`, delta > 0 ? 'up' : (delta < 0 ? 'down' : ''));
      if (periodNode) periodNode.textContent = 'vs yesterday';
    } else {
      setTone(fulfilledDelta, '', '');
      if (periodNode) periodNode.textContent = today ? 'Today so far' : periodLabel();
    }
    const now = Number(lastMetrics.average_fulfillment_seconds);
    const before = Number(week?.average_fulfillment_seconds);
    if (week && Number.isFinite(now) && lastMetrics.average_fulfillment_seconds !== null && Number.isFinite(before) && week.average_fulfillment_seconds !== null) {
      const delta = now - before;
      // A shorter pick time is the good direction.
      setTone(pickDelta, `${delta < 0 ? '−' : delta > 0 ? '+' : '±'}${formatSeconds(delta)}`, delta < 0 ? 'up' : (delta > 0 ? 'down' : ''));
      if (pickNode) pickNode.textContent = 'vs 7-day average';
    } else {
      setTone(pickDelta, '', '');
      if (pickNode) pickNode.textContent = 'Claim to fulfilled';
    }
  };
  const comparisonKey = () => {
    const params = new URLSearchParams(appliedFilters || buildParams());
    params.delete('date_from');
    params.delete('date_to');
    return `${jakartaToday()}|${params.toString()}`;
  };
  const loadComparisons = async () => {
    if (periodLabel() !== 'Today' || comparison.pending) return;
    const key = comparisonKey();
    if (comparison.key === key && Date.now() - comparison.at < 600000) return;
    comparison.pending = true;
    try {
      const today = jakartaToday();
      const base = new URLSearchParams(appliedFilters || buildParams());
      const read = async (from, to) => {
        const params = new URLSearchParams(base);
        params.set('date_from', from);
        params.set('date_to', to);
        return (await fetchStoreOps({}, params)).metrics || null;
      };
      const [yesterday, week] = await Promise.all([read(shiftDate(today, -1), shiftDate(today, -1)), read(shiftDate(today, -7), shiftDate(today, -1))]);
      comparison = { key, at: Date.now(), yesterday, week, pending: false };
    } catch (error) {
      comparison.pending = false;
      return;
    }
    renderComparisons();
  };

  const renderMetrics = (metrics = {}) => {
    document.querySelectorAll('[data-store-ops-metric]').forEach((node) => {
      const key = node.dataset.storeOpsMetric;
      const value = metrics[key] ?? (key === 'average_fulfillment_label' ? '0s' : 0);
      node.textContent = typeof value === 'number' ? new Intl.NumberFormat('id-ID').format(value) : String(value || '—');
    });
    const period = periodLabel();
    const fulfilledLabel = document.querySelector('[data-store-ops-fulfilled-label]');
    if (fulfilledLabel) fulfilledLabel.textContent = period === 'Today' ? 'Fulfilled today' : 'Fulfilled';
    lastMetrics = metrics;
    renderComparisons();
    document.querySelector('[data-store-ops-errors-card]')?.classList.toggle('is-warn', Number(metrics.scan_errors || 0) > 0);
    const throughput = (Array.isArray(metrics.employee_throughput) ? metrics.employee_throughput : [])
      .map((item) => ({ name: String(item.employee_name || 'Unassigned'), count: Math.max(0, Number(item.fulfilled_count || 0)) }))
      .sort((left, right) => right.count - left.count);
    const total = throughput.reduce((sum, item) => sum + item.count, 0);
    const top = Math.max(1, ...throughput.map((item) => item.count));
    if (refs.throughput) refs.throughput.textContent = String(total);
    const list = document.querySelector('[data-store-ops-throughput-list]');
    if (list) {
      list.innerHTML = throughput.length
        ? throughput.map((item, index) => `<li style="--ed-ops-delay:${(index * 0.04).toFixed(2)}s"><span title="${escapeHtml(item.name)}">${escapeHtml(item.name)}</span><i aria-hidden="true"><b class="${index === 0 ? 'is-top' : ''}" style="width:${Math.max(2, (item.count / top) * 100).toFixed(1)}%"></b></i><strong>${new Intl.NumberFormat('id-ID').format(item.count)}</strong></li>`).join('')
        : '<li class="is-empty">No one has fulfilled an order in this period yet.</li>';
    }
    const meta = document.querySelector('[data-store-ops-throughput-meta]');
    if (meta) meta.textContent = period === 'Today' ? 'Orders fulfilled today' : `Orders fulfilled · ${period}`;
    if (refs.throughputDetail) {
      refs.throughputDetail.textContent = throughput.length ? `Average pick time ${metrics.average_fulfillment_label || '—'}` : 'No fulfilled orders yet';
    }
  };

  // Orders fulfilled in each hour of the chosen dates (Jakarta time), as bars with a hover readout.
  const renderHourly = (orders = []) => {
    const host = document.querySelector('[data-store-ops-hourly]');
    if (!host) return;
    const hours = new Array(24).fill(0);
    const hourOf = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', hourCycle: 'h23', timeZone: 'Asia/Jakarta' });
    orders.forEach((order) => {
      if (!order.fulfilled_at) return;
      const date = new Date(`${String(order.fulfilled_at).replace(' ', 'T')}Z`);
      if (!Number.isNaN(date.getTime())) hours[Number(hourOf.format(date)) % 24] += 1;
    });
    const max = Math.max(...hours);
    const ceiling = max <= 4 ? 4 : Math.ceil(max / 4) * 4;
    const period = periodLabel();
    const today = period === 'Today';
    const nowHour = Number(hourOf.format(new Date())) % 24;
    const meta = document.querySelector('[data-store-ops-hourly-meta]');
    if (meta) meta.textContent = `${today ? 'Today' : period} · ${new Intl.NumberFormat('id-ID').format(hours.reduce((a, b) => a + b, 0))} fulfilled orders, Jakarta time`;
    host.innerHTML = `
      <div class="ed-ops-axis" aria-hidden="true"><span>${ceiling}</span><span>${ceiling / 2}</span><span>0</span></div>
      <div class="ed-ops-plot">
        <div class="ed-ops-bars">${hours.map((count, hour) => `<span class="ed-ops-bar${today && hour === nowHour ? ' is-now' : ''}${today && hour > nowHour ? ' is-ahead' : ''}" style="--h:${ceiling ? (count / ceiling) * 100 : 0}%;--ed-ops-delay:${(hour * 0.015).toFixed(3)}s" tabindex="0" aria-label="${String(hour).padStart(2, '0')}.00: ${count} fulfilled"><i></i><em>${String(hour).padStart(2, '0')}.00 · ${count}</em></span>`).join('')}</div>
        <div class="ed-ops-hours" aria-hidden="true">${hours.map((_, hour) => `<span>${hour % 3 === 0 || hour === 23 ? String(hour).padStart(2, '0') : ''}</span>`).join('')}</div>
      </div>`;
  };

  const renderEmployees = (employees = []) => {
    if (!(refs.employees instanceof HTMLSelectElement) || document.querySelector('.admin-store-ops-employee-picker[open]')) return;
    const selectedFromUrl = new Set(employeesRendered ? selectedEmployees() : (new URLSearchParams(window.location.search).get('employees') || '').split(',').filter(Boolean));
    refs.employees.innerHTML = employees
      .filter((employee) => employee.id && employee.display_name)
      .map((employee) => `<option value="${escapeHtml(employee.id)}" ${selectedFromUrl.has(employee.id) ? 'selected' : ''}>${escapeHtml(employee.display_name)}${employee.active ? '' : ' (inactive)'}</option>`)
      .join('');
    employeesRendered = true;
    syncEmployeeSummary();
  };

  // Fulfillment log rows (Fulfillment board): order ID, channel mark and name, a status mark,
  // who packed it, the step times and how long it took.
  const channelOf = (order) => {
    const account = String(order.source_account || '').toLowerCase();
    const platform = String(order.source_platform || '').toLowerCase();
    const brand = account.includes('zero') ? 'ZERO' : (account.includes('jenang') || account.includes('jg') ? 'JG' : '');
    if (platform === 'shopee') return { label: `${brand || 'JG'} Shopee`, color: brand === 'ZERO' ? 'var(--ed-p2)' : 'var(--ed-p1)' };
    if (platform === 'tiktok' || platform === 'tokopedia') return { label: `${brand || 'JG'} TikTok`, color: brand === 'ZERO' ? 'var(--ed-p4)' : 'var(--ed-p3)' };
    const names = { partner: 'Partner', whatsapp: 'WhatsApp', website: 'Website', walk_in: 'Walk-in', 'walk-in': 'Walk-in' };
    return { label: names[platform] || (platform ? platform.charAt(0).toUpperCase() + platform.slice(1) : 'Store Ops'), color: 'var(--ed-p0)' };
  };
  const statusOf = (status) => ({
    FULFILLED: ['Fulfilled', 'is-good'],
    LABEL_PRINTED: ['Label printed', 'is-info'],
    SCAN_COMPLETED: ['Scan done', 'is-info'],
    SCAN_IN_PROGRESS: ['Scanning', 'is-warn'],
    CLAIMED: ['Claimed', ''],
    UNCLAIMED: ['Waiting', '']
  }[String(status || 'UNCLAIMED').toUpperCase()] || [String(status || '').toLowerCase().replace(/_/g, ' ').replace(/^./, (letter) => letter.toUpperCase()), '']);
  const stepTime = (value) => {
    if (!value) return '—';
    const date = new Date(`${String(value).replace(' ', 'T')}Z`);
    if (Number.isNaN(date.getTime())) return String(value);
    const day = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(date);
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(new Date());
    const time = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: 'Asia/Jakarta' }).format(date).replace(':', '.');
    return day === today ? time : `${Number(day.slice(8))} ${['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][Number(day.slice(5, 7)) - 1]}, ${time}`;
  };

  // Fulfillment board: the log shows 8 orders a page with a pager ("8 of 48 · 1 / 6").
  const LOG_PAGE_SIZE = 8;
  let logPage = 0;
  let logOrders = [];
  const pager = {
    root: document.querySelector('[data-store-ops-pager]'),
    text: document.querySelector('[data-store-ops-page-text]'),
    buttons: document.querySelectorAll('[data-store-ops-page]')
  };
  const live = document.querySelector('[data-store-ops-live]');
  const setLive = (status, at) => {
    if (!live) return;
    live.dataset.overviewFreshness = status;
    const label = live.querySelector('[data-live-label]');
    const clock = live.querySelector('.ed-live-clock');
    if (label) label.textContent = { live: 'Live', refreshing: 'Updating', stale: 'Paused', offline: 'Offline' }[status] || 'Live';
    if (clock) clock.textContent = status === 'refreshing' || !at ? '' : new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: 'Asia/Jakarta' }).format(at).replace(':', '.');
  };
  const renderOrders = (orders = logOrders) => {
    if (!refs.tableBody) return;
    if (orders !== logOrders) renderHourly(orders);
    logOrders = orders;
    const pageCount = Math.max(1, Math.ceil(orders.length / LOG_PAGE_SIZE));
    logPage = Math.min(Math.max(0, logPage), pageCount - 1);
    const pageOrders = orders.slice(logPage * LOG_PAGE_SIZE, (logPage + 1) * LOG_PAGE_SIZE);
    const count = (value) => new Intl.NumberFormat('id-ID').format(value);
    const fulfilled = orders.filter((order) => String(order.status || '').toUpperCase() === 'FULFILLED').length;
    if (refs.tableMeta) refs.tableMeta.textContent = orders.length ? `${count(pageOrders.length)} of ${count(orders.length)} ${orders.length === 1 ? 'order' : 'orders'} · ${count(fulfilled)} fulfilled` : 'No orders';
    if (pager.root) pager.root.hidden = orders.length <= LOG_PAGE_SIZE;
    if (pager.text) pager.text.textContent = `${count(logPage + 1)} / ${count(pageCount)}`;
    pager.buttons.forEach((button) => {
      button.disabled = Number(button.dataset.storeOpsPage) < 0 ? logPage === 0 : logPage >= pageCount - 1;
    });
    if (!orders.length) {
      refs.tableBody.innerHTML = '<tr><td colspan="9" class="admin-empty">No Store Ops activity matches these filters.</td></tr>';
      return;
    }
    refs.tableBody.innerHTML = pageOrders.map((order) => {
      const channel = channelOf(order);
      const [statusText, statusTone] = statusOf(order.status);
      return `
      <tr
        class="admin-store-ops-row"
        data-order-id="${escapeHtml(order.order_id)}"
        data-source-platform="${escapeHtml(order.source_platform)}"
        data-source-account="${escapeHtml(order.source_account)}"
        tabindex="0"
        title="${escapeHtml(`${order.source_platform || ''} · ${order.source_account || ''}`)}"
      >
        <td><span class="ed-ops-order">${escapeHtml(order.order_id)}</span></td>
        <td class="ed-ops-channel"><i style="background:${channel.color}" aria-hidden="true"></i>${escapeHtml(channel.label)}</td>
        <td><span class="ed-pill ${statusTone}">${escapeHtml(statusText)}</span></td>
        <td>${escapeHtml(order.employee_name || order.claimed_by || '—')}</td>
        <td class="ed-ops-time">${escapeHtml(stepTime(order.claimed_at))}</td>
        <td class="ed-ops-time">${escapeHtml(stepTime(order.scan_completed_at))}</td>
        <td class="ed-ops-time">${escapeHtml(stepTime(order.label_printed_at))}</td>
        <td class="ed-ops-time">${escapeHtml(stepTime(order.fulfilled_at))}</td>
        <td class="ed-ops-time is-num">${escapeHtml(order.duration_label || '—')}</td>
      </tr>`;
    }).join('');
  };

  const renderEvents = (events = []) => {
    if (!refs.events) return;
    if (!events.length) {
      refs.events.innerHTML = '<p class="admin-empty">No events recorded for this order yet.</p>';
      return;
    }
    refs.events.innerHTML = events.map((event) => {
      const progress = Number(event.progress_required || 0) > 0
        ? `${event.progress_scanned}/${event.progress_required}`
        : '';
      const detail = [event.employee_name, event.sku, progress].filter(Boolean).join(' | ');
      return `
        <div class="admin-event-item admin-store-ops-event">
          <strong>${escapeHtml(event.event_type)}</strong>
          <span>${escapeHtml(formatTime(event.created_at))}${detail ? ` | ${escapeHtml(detail)}` : ''}</span>
          ${event.message ? `<small>${escapeHtml(event.message)}</small>` : ''}
        </div>
      `;
    }).join('');
  };

  const setStatusFilter = (value) => {
    statusFilter = value;
    refs.statusControls?.querySelectorAll('[data-status-value]').forEach((button) => {
      const active = button.dataset.statusValue === value;
      button.classList.toggle('is-active', active);
      button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
  };

  const load = async ({ background = false } = {}) => {
    const version = ++requestVersion;
    loading = true;
    const params = background && appliedFilters ? new URLSearchParams(appliedFilters) : buildParams();
    if (!background && refs.status) refs.status.textContent = 'Loading';
    if (!background) { logPage = 0; setLive('refreshing'); }
    try {
      const payload = await fetchStoreOps({}, params);
      if (version !== requestVersion) return;
      if (refs.dateFrom instanceof HTMLInputElement && !refs.dateFrom.value) refs.dateFrom.value = payload.filters?.date_from || '';
      if (refs.dateTo instanceof HTMLInputElement && !refs.dateTo.value) refs.dateTo.value = payload.filters?.date_to || '';
      if (!params.has('date_from') && payload.filters?.date_from) params.set('date_from', payload.filters.date_from);
      if (!params.has('date_to') && payload.filters?.date_to) params.set('date_to', payload.filters.date_to);
      appliedFilters = params;
      renderMetrics(payload.metrics || {});
      renderEmployees(payload.employees || []);
      renderOrders(payload.orders || []);
      if (payload.orders_truncated && refs.tableMeta) refs.tableMeta.textContent = 'Latest 300 orders · Narrow the filters to see more';
      if (refs.status) { refs.status.textContent = 'Live'; refs.status.title = 'Refreshes automatically every 30 seconds'; }
      setLive('live', new Date());
      root.removeAttribute('data-load-error');
      loadComparisons();
    } catch (error) {
      if (version !== requestVersion) return;
      root.setAttribute('data-load-error', 'true');
      if (refs.status) refs.status.textContent = background ? 'Update failed · Showing previous results' : 'Could not load activity';
      setLive(navigator.onLine === false ? 'offline' : 'stale', null);
      if (live) live.title = background ? 'Update failed · showing the previous results' : 'Could not load activity';
      if (!background) {
        document.querySelectorAll('[data-store-ops-metric]').forEach(node => node.textContent = '—');
        if (refs.throughput) refs.throughput.textContent = '—';
        if (refs.throughputDetail) refs.throughputDetail.textContent = 'Unavailable';
        if (refs.tableMeta) refs.tableMeta.textContent = 'Connection error';
        if (refs.tableBody) refs.tableBody.innerHTML = `<tr><td colspan="9" class="admin-empty">${escapeHtml(error.name === 'TimeoutError' ? 'Store operations timed out. Please retry.' : error.message || 'Could not load activity.')}</td></tr>`;
      }
    } finally {
      if (version === requestVersion) loading = false;
    }
  };

  const refreshVisible = () => {
    if (!loading && document.visibilityState === 'visible' && root.classList.contains('is-active') && !refs.form?.contains(document.activeElement)) load({ background: true });
  };
  setInterval(refreshVisible, 30000);
  document.addEventListener('visibilitychange', refreshVisible);
  window.addEventListener('online', refreshVisible);
  document.querySelector('[data-store-ops-refresh]')?.addEventListener('click', () => load({ background: true }));

  const openDrawer = async (row) => {
    const orderId = row.dataset.orderId || '';
    if (!orderId) return;
    if (refs.drawerTitle) refs.drawerTitle.textContent = orderId;
    if (refs.events) refs.events.innerHTML = '<p class="admin-empty">Loading timeline.</p>';
    if (refs.drawer) refs.drawer.hidden = false;
    try {
      const payload = await fetchStoreOps({
        detail_order_id: orderId,
        detail_source_platform: row.dataset.sourcePlatform || '',
        detail_source_account: row.dataset.sourceAccount || ''
      });
      renderEvents(payload.events || []);
    } catch (error) {
      if (refs.events) refs.events.innerHTML = `<p class="admin-empty">${escapeHtml(error instanceof Error ? error.message : 'Unable to load timeline.')}</p>`;
    }
  };

  const closeDrawer = () => {
    if (refs.drawer) refs.drawer.hidden = true;
  };

  refs.form?.addEventListener('submit', (event) => {
    event.preventDefault();
    document.querySelector('.admin-store-ops-employee-picker')?.removeAttribute('open');
    const params = buildParams();
    window.history.replaceState(null, '', params.toString() ? `?${params.toString()}` : window.location.pathname);
    load().catch((error) => {
      if (refs.status) refs.status.textContent = 'Error';
      if (refs.tableBody) refs.tableBody.innerHTML = `<tr><td colspan="9" class="admin-empty">${escapeHtml(error.message)}</td></tr>`;
    });
  });

  refs.reset?.addEventListener('click', () => {
    refs.form?.reset();
    setStatusFilter('');
    window.history.replaceState(null, '', `${window.location.pathname}?view=store-ops`);
    employeesRendered = false;
    load().catch(() => {});
  });

  refs.statusControls?.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target.closest('[data-status-value]') : null;
    if (!(target instanceof HTMLButtonElement)) return;
    setStatusFilter(target.dataset.statusValue || '');
    refs.form?.requestSubmit();
  });

  refs.tableBody?.addEventListener('click', (event) => {
    const row = event.target instanceof Element ? event.target.closest('[data-order-id]') : null;
    if (row instanceof HTMLElement) openDrawer(row).catch(() => {});
  });
  refs.tableBody?.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' && event.key !== ' ') return;
    const row = event.target instanceof Element ? event.target.closest('[data-order-id]') : null;
    if (!(row instanceof HTMLElement)) return;
    event.preventDefault();
    openDrawer(row).catch(() => {});
  });

  document.querySelectorAll('[data-store-ops-drawer-close]').forEach((button) => {
    button.addEventListener('click', closeDrawer);
  });

  const initializeFromUrl = () => {
    const params = new URLSearchParams(window.location.search);
    if (refs.dateFrom instanceof HTMLInputElement) refs.dateFrom.value = params.get('date_from') || '';
    if (refs.dateTo instanceof HTMLInputElement) refs.dateTo.value = params.get('date_to') || '';
    if (refs.source instanceof HTMLInputElement) refs.source.value = params.get('source') || '';
    if (refs.query instanceof HTMLInputElement) refs.query.value = params.get('q') || '';
    setStatusFilter(params.get('status') || '');
  };

  window.addEventListener('jg-store-ops-refresh', () => {
    initializeFromUrl();
    load().catch((error) => {
      if (refs.status) refs.status.textContent = 'Error';
      if (refs.tableBody) refs.tableBody.innerHTML = `<tr><td colspan="9" class="admin-empty">${escapeHtml(error.message)}</td></tr>`;
    });
  });

  applyTheme();
  initializeFromUrl();
  const dashboard = document.querySelector('[data-admin-dashboard]');
  if (!dashboard || root.classList.contains('is-active')) load().catch((error) => {
    if (refs.status) refs.status.textContent = 'Error';
    if (refs.tableBody) refs.tableBody.innerHTML = `<tr><td colspan="9" class="admin-empty">${escapeHtml(error.message)}</td></tr>`;
  });
  pager.buttons.forEach((button) => button.addEventListener('click', () => {
    logPage += Number(button.dataset.storeOpsPage) || 0;
    renderOrders();
  }));
});
