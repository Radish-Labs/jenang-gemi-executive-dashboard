/* Affiliate performance (Executive Dashboard 4.0). Charts come from growth-charts.js: drawn once per
   data, size or theme change; hover only moves a guide line and the tooltip. */
const METRIC_LABELS = {
  views: 'Views over time',
  order_now_clicks: 'Order Now clicks over time',
  checkout_clicks: 'Checkouts over time'
};

const METRIC_UNITS = {
  views: 'views',
  order_now_clicks: 'clicks',
  checkout_clicks: 'checkouts'
};

// One line per product line, in the palette (Bubur p1, Jamu p3), as on the board.
const AFFILIATE_TREND_SERIES = {
  bubur: { label: 'Bubur', color: '--ed-p1' },
  jamu: { label: 'Jamu', color: '--ed-p3' }
};
const MEASURE_NAMES = { views: 'Views', order_now_clicks: 'Order Now', checkout_clicks: 'Checkouts' };

const PRODUCT_CART_SERIES = {
  bubur: { label: 'Bubur' },
  jamu: { label: 'Jamu' }
};

const DASHBOARD_TIMEZONE = 'Asia/Jakarta';

const escapeHtml = (value) => String(value)
  .replace(/&/g, '&amp;')
  .replace(/</g, '&lt;')
  .replace(/>/g, '&gt;')
  .replace(/"/g, '&quot;');

const formatNumber = (value) => Number(value || 0).toLocaleString('id-ID');

document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-affiliate-dashboard]');
  const charts = window.GrowthCharts;
  if (!root || !charts) return;

  const state = {
    timeframe: '30d',
    metric: 'checkout_clicks',
    series: 'both',
    affiliateCode: '',
    affiliates: [],
    data: null,
    board: null,
    boardError: '',
    error: '',
    loading: true,
    liveSequence: -1,
    liveSource: null,
    requestId: 0
  };

  const endpoint = root.dataset.analyticsEndpoint || './analytics.php';
  const affiliatesEndpoint = root.dataset.affiliatesEndpoint || './affiliates.php';
  const liveEndpoint = root.dataset.liveEndpoint || './live/';
  const $ = (selector) => document.querySelector(selector);
  const summaryCheckoutClicks = $('[data-summary-checkout-clicks]');
  const trendCanvas = $('[data-trend-chart]');
  const hourCanvas = $('[data-hour-chart]');
  const topList = $('[data-top-affiliates]');
  const topMeta = $('[data-top-meta]');
  const topFoot = $('[data-top-foot]');
  const productCartRundown = $('[data-product-cart-rundown]');
  const productCartFoot = $('[data-product-cart-foot]');
  const lastUpdated = $('[data-last-updated]');
  const trendTitle = $('[data-trend-title]');
  const trendMeta = $('[data-trend-meta]');
  const hourLegend = $('[data-hour-legend]');
  const timeframeButtons = document.querySelectorAll('[data-timeframe]');
  const metricButtons = document.querySelectorAll('[data-metric]');
  const seriesButtons = document.querySelectorAll('[data-affiliate-series]');
  const affiliateSelect = $('[data-affiliate-select]');

  const requestJson = async (url, options = {}) => {
    const response = await fetch(url, {
      headers: { Accept: 'application/json', ...(options.body ? { 'Content-Type': 'application/json' } : {}) },
      credentials: 'same-origin',
      ...options
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(payload.error || `HTTP ${response.status}`);
    return payload;
  };

  const getSelectedAffiliate = () => state.affiliates.find((affiliate) => affiliate.code === state.affiliateCode) || null;
  const seriesVisible = (key) => state.series === 'both' || state.series === key;
  // Day labels on the trend: the day of the month ("3 Nov" -> "3"), every fifth day, as on the board.
  const dayLabel = (label) => { const m = String(label || '').match(/^(\d{1,2})\b/); return m ? m[1] : String(label || ''); };

  /* ---------- charts ---------- */
  const trendLayout = { value: null };
  const hourLayout = { value: null };

  const renderTrend = () => {
    const items = Array.isArray(state.data?.timeseries_by_product) ? state.data.timeseries_by_product : [];
    const series = Object.entries(AFFILIATE_TREND_SERIES)
      .filter(([key]) => seriesVisible(key))
      .map(([key, config]) => ({ key, label: config.label, color: charts.token(config.color), width: 2, values: items.map((item) => Number(item[key]?.[state.metric] || 0)) }));
    const daily = items.length > 24 && items.every((item) => /^\d{1,2}\s/.test(String(item.label || '')));
    trendLayout.value = charts.lines(trendCanvas, { labels: items.map((item) => (daily ? dayLabel(item.label) : item.label || '')), series, labelEvery: daily ? 5 : 0 });
    trendHover.reset();
  };

  const renderHours = () => {
    const items = Array.isArray(state.data?.hour_of_day) ? state.data.hour_of_day : [];
    const hours = Array.from({ length: 24 }, (_, hour) => items.find((item) => Number(item.hour) === hour) || { hour });
    hourLayout.value = charts.bars(hourCanvas, {
      labels: hours.map((item) => String(item.hour).padStart(2, '0')),
      stacks: [{ label: METRIC_UNITS[state.metric], color: charts.token('--ed-p1'), values: hours.map((item) => Number(item[state.metric] || 0)) }],
      labelEvery: 6,
      labelLast: true,
      ticks: 2,
      fill: 0.8,
      maxBar: 40
    });
    hourHover.reset();
  };

  const trendHover = charts.hover(trendCanvas.parentElement, trendCanvas, () => trendLayout.value, (index) => {
    const item = state.data?.timeseries_by_product?.[index];
    if (!item) return null;
    return {
      title: item.label || '',
      rows: Object.entries(AFFILIATE_TREND_SERIES).filter(([key]) => seriesVisible(key)).map(([key, config]) => ({
        color: charts.token(config.color), label: config.label, value: formatNumber(item[key]?.[state.metric])
      }))
    };
  });
  const hourHover = charts.hover(hourCanvas.parentElement, hourCanvas, () => hourLayout.value, (index) => {
    const item = (state.data?.hour_of_day || []).find((entry) => Number(entry.hour) === index) || {};
    return { title: `${String(index).padStart(2, '0')}.00 – ${String(index).padStart(2, '0')}.59`, rows: [{ color: charts.token('--ed-p1'), label: MEASURE_NAMES[state.metric], value: formatNumber(item[state.metric]) }] };
  });
  const trendChart = charts.mount(trendCanvas, renderTrend);
  const hourChart = charts.mount(hourCanvas, renderHours);

  /* ---------- the rest of the page ---------- */
  const normalizeProductCartItems = (productCart) => {
    const rawItems = Array.isArray(productCart?.items) ? productCart.items : [];
    const keyedItems = new Map(rawItems.map((item) => [String(item.product_key || '').toLowerCase(), item]));
    const items = ['bubur', 'jamu'].map((key) => {
      const source = keyedItems.get(key) || {};
      const count = Number(source.cart_events ?? source.add_to_cart_events ?? source.order_now_clicks ?? 0);
      return { key, label: source.label || PRODUCT_CART_SERIES[key].label, count: Number.isFinite(count) ? Math.max(0, count) : 0 };
    });
    const total = Number(productCart?.total_cart_events) || items.reduce((sum, item) => sum + item.count, 0);
    return items.map((item) => ({ ...item, share: total > 0 ? Math.round(((item.count / total) * 100) * 10) / 10 : 0 }));
  };

  const productCheckouts = () => {
    const totals = { bubur: 0, jamu: 0 };
    (state.data?.timeseries_by_product || []).forEach((bucket) => {
      Object.keys(totals).forEach((key) => { totals[key] += Number(bucket[key]?.checkout_clicks || 0); });
    });
    return totals;
  };

  const renderProductCartRundown = (productCart, emptyMessage = 'No cart adds in this period.') => {
    if (!productCartRundown) return;
    const items = normalizeProductCartItems(productCart);
    const checkouts = productCheckouts();
    const total = Number(productCart?.total_cart_events) || items.reduce((sum, item) => sum + item.count, 0);
    if (productCartFoot) productCartFoot.textContent = total > 0 ? `${items.length} products` : '';
    if (total <= 0) {
      productCartRundown.innerHTML = `<tr class="g-empty-row"><td colspan="4"><div class="g-table-empty"><strong>No cart adds</strong><span>${escapeHtml(emptyMessage)}</span></div></td></tr>`;
      return;
    }
    // The board's sortable headers: a click sorts by that column, a second click flips it.
    const rows = items.map((item) => {
      const checkedOut = checkouts[item.key] || 0;
      return { ...item, checkedOut, rate: item.count > 0 ? Math.round((checkedOut / item.count) * 100) : null };
    });
    const sortKey = state.cartSort?.key || '';
    const dir = state.cartSort?.dir || 1;
    const value = (row) => ({ label: String(row.label || '').toLowerCase(), added: row.count, checked: row.checkedOut, rate: row.rate ?? -1 }[sortKey]);
    if (sortKey) rows.sort((a, b) => (value(a) > value(b) ? 1 : value(a) < value(b) ? -1 : 0) * (sortKey === 'label' ? dir : -dir));
    document.querySelectorAll('[data-cart-head] th').forEach((th) => {
      const key = th.querySelector('[data-sort]')?.dataset.sort;
      th.setAttribute('aria-sort', key && key === sortKey ? ((dir > 0) === (key === 'label') ? 'ascending' : 'descending') : 'none');
    });
    productCartRundown.innerHTML = rows.map((item) => {
      const checkedOut = item.checkedOut;
      const rate = item.rate;
      return `
      <tr data-product-key="${escapeHtml(item.key)}">
        <td><strong>${escapeHtml(item.label)}</strong></td>
        <td class="is-num">${formatNumber(item.count)}</td>
        <td class="is-num">${formatNumber(checkedOut)}</td>
        <td class="is-num ${rate === null ? '' : rate >= 30 ? 'is-good-text' : rate < 15 ? 'is-warn-text' : ''}">${rate === null ? '–' : `${rate}%`}</td>
      </tr>`;
    }).join('');
  };

  document.querySelector('[data-cart-head]')?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-sort]');
    if (!button) return;
    const key = button.dataset.sort;
    state.cartSort = { key, dir: state.cartSort?.key === key ? -(state.cartSort.dir || 1) : 1 };
    renderProductCartRundown(state.data?.product_cart, state.error ? `Could not load: ${state.error}` : undefined);
  });

  const syncAffiliateSelect = () => {
    if (!affiliateSelect) return;
    affiliateSelect.innerHTML = '<option value="">All affiliates</option>' + state.affiliates.map((affiliate) => `<option value="${escapeHtml(affiliate.code || '')}">${escapeHtml(affiliate.name || affiliate.code || '')} · ${escapeHtml(affiliate.code || '')}</option>`).join('');
    if (state.affiliateCode && !state.affiliates.some((affiliate) => affiliate.code === state.affiliateCode)) state.affiliateCode = '';
    affiliateSelect.value = state.affiliateCode || '';
    affiliateSelect.disabled = state.affiliates.length === 0;
  };

  const syncControls = () => {
    timeframeButtons.forEach((button) => button.classList.toggle('is-active', button.dataset.timeframe === state.timeframe));
    metricButtons.forEach((button) => button.classList.toggle('is-active', button.dataset.metric === state.metric));
    seriesButtons.forEach((button) => button.classList.toggle('is-active', button.dataset.affiliateSeries === state.series));
    [...timeframeButtons, ...metricButtons, ...seriesButtons].forEach((button) => button.setAttribute('aria-pressed', String(button.classList.contains('is-active'))));
    document.querySelectorAll('[data-legend-series]').forEach((item) => { item.hidden = !seriesVisible(item.dataset.legendSeries); });
  };

  const setLastUpdated = (isoString) => {
    if (!lastUpdated) return;
    const date = isoString ? new Date(isoString) : new Date();
    lastUpdated.textContent = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: DASHBOARD_TIMEZONE }).format(date).replace(':', '.');
  };

  const timeframeLabel = () => ({ '1h': 'last hour', '24h': 'last 24 hours', '7d': 'last 7 days', '30d': 'last 30 days', '90d': 'last 90 days', all: 'all time' }[state.timeframe] || state.timeframe);
  const previousLabel = () => ({ '1h': 'previous hour', '24h': 'previous 24 hours', '7d': 'previous 7 days', '30d': 'previous 30 days', '90d': 'previous 90 days' }[state.timeframe] || '');
  const money = (value) => {
    const amount = Number(value || 0);
    if (amount >= 1e9) return `Rp ${(amount / 1e9).toFixed(1)}B`;
    if (amount >= 1e6) return `Rp ${(amount / 1e6).toFixed(1)}M`;
    if (amount >= 1e3) return `Rp ${Math.round(amount / 1e3)}K`;
    return `Rp ${Math.round(amount)}`;
  };
  const setText = (selector, text) => { const node = $(selector); if (node) node.textContent = text; };
  const boardRow = () => (state.board?.affiliates || []).find((row) => row.code === state.affiliateCode) || null;

  const setSummary = (summary) => {
    summaryCheckoutClicks.textContent = summary ? formatNumber(summary.checkout_clicks) : (state.loading ? '–' : '0');
  };

  // Board-level KPIs: comparison, revenue, activity and conversion from ?action=affiliate_leaderboard.
  const renderBoardKpis = () => {
    const board = state.board;
    const row = boardRow();
    const deltaNode = $('[data-kpi-checkout-delta]');
    const previous = board?.previous_totals;
    const current = state.affiliateCode ? row?.checkout_clicks : board?.totals?.checkout_clicks;
    if (deltaNode) {
      const showDelta = !state.affiliateCode && previous && Number(previous.checkout_clicks) > 0 && Number.isFinite(Number(current));
      const change = showDelta ? Math.round(((Number(current) - Number(previous.checkout_clicks)) / Number(previous.checkout_clicks)) * 100) : null;
      deltaNode.textContent = change === null ? '' : `${change > 0 ? '+' : ''}${change}%`;
      deltaNode.dataset.tone = change === null ? '' : change > 0 ? 'up' : change < 0 ? 'down' : '';
      setText('[data-kpi-checkout-meta]', change === null ? 'WhatsApp chats started' : `vs ${previousLabel()}`);
    }

    if (state.boardError) {
      setText('[data-kpi-revenue]', '–');
      setText('[data-kpi-revenue-meta]', 'Could not load');
    } else if (!board) {
      setText('[data-kpi-revenue]', '–');
      setText('[data-kpi-revenue-meta]', '\u00a0');
    } else if (!board.revenue) {
      setText('[data-kpi-revenue]', '–');
      setText('[data-kpi-revenue-meta]', 'Website orders unavailable');
    } else if (state.affiliateCode) {
      setText('[data-kpi-revenue]', money(row?.net_revenue || 0));
      setText('[data-kpi-revenue-meta]', `${formatNumber(row?.paid_orders || 0)} paid website order${Number(row?.paid_orders) === 1 ? '' : 's'}`);
    } else {
      setText('[data-kpi-revenue]', money(board.revenue.net_revenue));
      setText('[data-kpi-revenue-meta]', board.revenue.share_of_website_percent === null ? `${formatNumber(board.revenue.paid_orders)} paid website orders` : `${board.revenue.share_of_website_percent}% of website sales`);
    }

    if (state.affiliateCode) {
      const rank = (board?.affiliates || []).findIndex((item) => item.code === state.affiliateCode);
      setText('[data-kpi4-label]', 'View to checkout');
      setText('[data-kpi4-value]', row?.view_to_checkout_percent === null || row?.view_to_checkout_percent === undefined ? '–' : `${row.view_to_checkout_percent}%`);
      setText('[data-kpi4-meta]', row ? `${formatNumber(row.checkout_clicks)} checkouts from ${formatNumber(row.views)} views` : '\u00a0');
      setText('[data-kpi5-label]', 'Rank');
      setText('[data-kpi5-value]', rank >= 0 ? `${rank + 1} of ${board.affiliates.length}` : '–');
      setText('[data-kpi5-meta]', 'By checkouts');
    } else {
      const totals = board?.totals;
      const monthKey = (value) => new Intl.DateTimeFormat('en-CA', { timeZone: DASHBOARD_TIMEZONE, year: 'numeric', month: '2-digit' }).format(value);
      const withDates = (board?.affiliates || []).filter((affiliate) => !Number.isNaN(new Date(affiliate.created_at || '').getTime()));
      const joined = withDates.filter((affiliate) => monthKey(new Date(affiliate.created_at)) === monthKey(new Date())).length;
      setText('[data-kpi4-label]', 'Active affiliates');
      setText('[data-kpi4-value]', totals ? formatNumber(totals.active_affiliates) : '–');
      setText('[data-kpi4-meta]', totals ? (withDates.length ? `${formatNumber(joined)} joined this month` : `of ${formatNumber(totals.affiliates)} affiliates`) : '\u00a0');
      const best = board?.best_converting;
      setText('[data-kpi5-label]', 'Best converting');
      setText('[data-kpi5-value]', best ? (best.name || best.code) : '–');
      $('[data-kpi5-value]')?.classList.toggle('is-long', String(best?.name || best?.code || '').length > 12);
      setText('[data-kpi5-meta]', best ? `${best.view_to_checkout_percent}% view to checkout` : (board ? `Needs ${board.meta?.best_converting_min_views || 20}+ views` : '\u00a0'));
    }
  };

  const renderTop = () => {
    if (!topList) return;
    if (topMeta) topMeta.textContent = `Checkouts, ${timeframeLabel()}`;
    if (state.boardError) {
      topList.innerHTML = `<li class="g-top-empty is-error">Could not load: ${escapeHtml(state.boardError)}</li>`;
      if (topFoot) topFoot.textContent = '';
      return;
    }
    const rows = state.board?.affiliates || [];
    if (!state.board) return;
    if (!rows.length || !rows.some((row) => row.checkout_clicks > 0 || row.views > 0)) {
      topList.innerHTML = '<li class="g-top-empty">No affiliate visits in this period.</li>';
      if (topFoot) topFoot.textContent = '';
      return;
    }
    const top = rows.slice(0, 5);
    const max = Math.max(1, ...top.map((row) => Number(row.checkout_clicks || 0)));
    topList.innerHTML = top.map((row) => `
      <li class="${row.code === state.affiliateCode ? 'is-selected' : ''}">
        <button type="button" class="g-top-row" data-top-select="${escapeHtml(row.code)}" aria-pressed="${row.code === state.affiliateCode}" title="${escapeHtml(row.name || row.code)} · ${formatNumber(row.checkout_clicks)} checkouts">
          <span class="g-top-name">${escapeHtml(row.name || row.code)}</span>
          <span class="g-top-bar" aria-hidden="true"><i style="width:${Math.max(row.checkout_clicks ? 3 : 0, (Number(row.checkout_clicks || 0) / max) * 100)}%"></i></span>
          <b>${formatNumber(row.checkout_clicks)}</b>
        </button>
      </li>`).join('');
    const rest = rows.slice(5);
    const totalCheckouts = Number(state.board.totals?.checkout_clicks || 0);
    const restCheckouts = rest.reduce((sum, row) => sum + Number(row.checkout_clicks || 0), 0);
    if (topFoot) topFoot.textContent = rest.length ? `${formatNumber(rest.length)} more affiliate${rest.length === 1 ? '' : 's'} · ${totalCheckouts ? Math.round((restCheckouts / totalCheckouts) * 100) : 0}%` : '';
  };

  const renderAll = () => {
    const selected = getSelectedAffiliate();
    const scope = selected ? (selected.name || selected.code) : 'All affiliates';
    const timeframe = timeframeLabel();
    setSummary(state.data?.summary || null);
    renderBoardKpis();
    renderTop();
    if (trendTitle) trendTitle.textContent = METRIC_LABELS[state.metric] || 'Trend over time';
    if (trendMeta) trendMeta.textContent = state.error ? `Could not load: ${state.error}` : (state.affiliates.length ? `${scope}, ${timeframe}` : 'Add an affiliate to see performance');
    trendMeta?.classList.toggle('is-error', Boolean(state.error));
    if (hourLegend) hourLegend.textContent = MEASURE_NAMES[state.metric];
    renderProductCartRundown(state.data?.product_cart, state.error ? `Could not load: ${state.error}` : undefined);
    syncControls();
    trendChart.draw();
    hourChart.draw();
  };

  const boardKey = () => state.timeframe;
  const loadBoard = async () => {
    const key = boardKey();
    try {
      const params = new URLSearchParams({ action: 'affiliate_leaderboard', timeframe: state.timeframe, timezone: DASHBOARD_TIMEZONE, compare: '1' });
      const board = await requestJson(`${endpoint}?${params.toString()}`);
      if (key !== boardKey()) return;
      state.board = board;
      state.boardError = '';
    } catch (error) {
      if (key !== boardKey()) return;
      state.board = null;
      state.boardError = error.message;
    }
    renderBoardKpis();
    renderTop();
  };

  const loadAffiliates = async () => {
    const payload = await requestJson(affiliatesEndpoint);
    state.affiliates = Array.isArray(payload.affiliates) ? payload.affiliates : [];
    syncAffiliateSelect();
  };

  const buildAnalyticsUrl = () => {
    const params = new URLSearchParams({ timeframe: state.timeframe, timezone: DASHBOARD_TIMEZONE, recent_limit: '180', dataset: 'affiliate' });
    if (state.affiliateCode) params.set('affiliate_code', state.affiliateCode);
    return `${endpoint}?${params.toString()}`;
  };

  const loadDashboard = async () => {
    const requestId = ++state.requestId;
    if (!state.affiliates.length) {
      state.loading = false;
      state.data = null;
      renderAll();
      return;
    }
    root.classList.add('is-refreshing');
    try {
      const data = await requestJson(buildAnalyticsUrl());
      if (requestId !== state.requestId) return;
      state.data = data;
      state.error = '';
      setLastUpdated(data.meta?.generated_at);
    } catch (error) {
      if (requestId !== state.requestId) return;
      state.error = error.message;
    } finally {
      if (requestId === state.requestId) {
        state.loading = false;
        root.classList.remove('is-refreshing');
        renderAll();
      }
    }
  };

  const closeLiveStream = () => {
    if (state.liveSource) {
      state.liveSource.close();
      state.liveSource = null;
    }
  };

  const connectLiveStream = () => {
    if (!window.EventSource || !liveEndpoint) return;
    closeLiveStream();
    const source = new window.EventSource(`${liveEndpoint}?last_sequence=${encodeURIComponent(String(state.liveSequence))}`, { withCredentials: true });
    state.liveSource = source;
    source.addEventListener('change', async (event) => {
      try {
        const payload = JSON.parse(event.data || '{}');
        const nextSequence = Number(payload.sequence || 0);
        if (!Number.isFinite(nextSequence) || nextSequence <= state.liveSequence) return;
        const first = state.liveSequence < 0;
        state.liveSequence = nextSequence;
        if (first) return; // the first event only reports where the sequence is
        await loadAffiliates();
        await Promise.all([loadDashboard(), loadBoard()]);
      } catch (_) {
        // Ignore malformed live payloads and wait for the next signal.
      }
    });
    source.addEventListener('error', () => {
      closeLiveStream();
      window.setTimeout(() => { if (!document.hidden) connectLiveStream(); }, 2000);
    });
  };

  timeframeButtons.forEach((button) => button.addEventListener('click', () => {
    state.timeframe = button.dataset.timeframe || '30d';
    syncControls();
    state.board = null;
    loadDashboard();
    loadBoard();
  }));
  metricButtons.forEach((button) => button.addEventListener('click', () => {
    state.metric = button.dataset.metric || 'checkout_clicks';
    renderAll();
  }));
  seriesButtons.forEach((button) => button.addEventListener('click', () => {
    state.series = button.dataset.affiliateSeries || 'both';
    renderAll();
  }));
  affiliateSelect?.addEventListener('change', () => {
    state.affiliateCode = affiliateSelect.value;
    loadDashboard();
  });
  topList?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-top-select]');
    if (!button || !affiliateSelect) return;
    state.affiliateCode = state.affiliateCode === button.dataset.topSelect ? '' : button.dataset.topSelect;
    affiliateSelect.value = state.affiliateCode;
    loadDashboard();
  });

  document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
      closeLiveStream();
      return;
    }
    connectLiveStream();
  });
  window.addEventListener('beforeunload', closeLiveStream);

  const initialize = async () => {
    syncControls();
    renderAll();
    try {
      await loadAffiliates();
    } catch (error) {
      state.error = error.message;
      state.loading = false;
      renderAll();
      return;
    }
    await Promise.all([loadDashboard(), loadBoard()]);
    connectLiveStream();
  };

  initialize();
});
