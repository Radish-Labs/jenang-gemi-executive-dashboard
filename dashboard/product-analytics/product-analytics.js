(() => {
  'use strict';

  const root = document.querySelector('[data-product-analytics]');
  if (!root) return;

  const refs = {
    back: root.querySelector('[data-back]'),
    title: root.querySelector('[data-page-title]'),
    subtitle: root.querySelector('[data-page-subtitle]'),
    dimensionLabel: root.querySelector('[data-dimension-label]'),
    status: root.querySelector('[data-load-status]'),
    statusText: root.querySelector('[data-load-status] span'),
    export: root.querySelector('[data-export]'),
    scopeButtons: Array.from(root.querySelectorAll('[data-scope]')),
    metricButtons: Array.from(root.querySelectorAll('[data-metric]')),
    dateForm: root.querySelector('[data-date-form]'),
    startDate: root.querySelector('[data-start-date]'),
    endDate: root.querySelector('[data-end-date]'),
    content: root.querySelector('[data-content]'),
    empty: root.querySelector('[data-empty]'),
    kpis: root.querySelector('[data-kpis]'),
    canvas: root.querySelector('[data-history-chart]'),
    tooltip: root.querySelector('[data-chart-tooltip]'),
    forecastMethod: root.querySelector('[data-forecast-method]'),
    flavors: root.querySelector('[data-flavor-breakdown]'),
    volumes: root.querySelector('[data-volume-breakdown]'),
    platforms: root.querySelector('[data-platform-breakdown]'),
    partners: root.querySelector('[data-partner-breakdown]'),
    accounts: root.querySelector('[data-account-breakdown]'),
    history: root.querySelector('[data-history-body]'),
    historyHead: root.querySelector('[data-history-head]'),
    historyTitle: root.querySelector('#monthly-change-title'),
    historyNote: root.querySelector('[data-history-note]'),
    chartTitle: root.querySelector('#sales-history-title'),
    chartEyebrow: root.querySelector('[data-chart-eyebrow]'),
    legend: root.querySelector('[data-chart-legend]'),
    compareProduct: root.querySelector('[data-compare-product]'),
    compareFlavor: root.querySelector('[data-compare-flavor]'),
    compareVolume: root.querySelector('[data-compare-volume]'),
    comparePrimary: root.querySelector('[data-compare-primary]'),
    compareClear: root.querySelector('[data-compare-clear]'),
    compareMessage: root.querySelector('[data-compare-message]'),
    compareRetry: root.querySelector('[data-compare-retry]'),
    comparison: root.querySelector('[data-comparison]'),
    comparePill: root.querySelector('[data-compare-pill]'),
    exportBoth: root.querySelector('[data-export-both]'),
    historyFoot: root.querySelector('[data-history-foot]')
  };

  const jakartaDate = () => new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit'
  }).format(new Date());
  const today = jakartaDate();
  const year = today.slice(0, 4);
  const params = new URLSearchParams(window.location.search);
  const initialScope = params.get('scope');
  const validDate = (value) => /^\d{4}-\d{2}-\d{2}$/.test(value || '') && !Number.isNaN(Date.parse(`${value}T00:00:00Z`));
  const state = {
    product: root.dataset.product || 'syrup',
    dimension: root.dataset.dimension || 'product',
    flavor: root.dataset.flavor || '',
    volume: root.dataset.volume || '',
    scope: ['today', 'month', 'year', 'custom'].includes(initialScope) ? initialScope : 'all',
    metric: params.get('metric') === 'revenue' ? 'revenue' : 'quantity',
    startDate: `${year}-01-01`,
    endDate: today,
    data: null,
    compare: params.get('compare') || '',
    compareFlavor: params.get('compare_flavor') || '',
    compareVolume: params.get('compare_volume') || '',
    comparison: null,
    catalog: null,
    loading: false,
    requestId: 0,
    chartPoints: []
  };
  if (state.scope === 'custom') {
    const start = params.get('start_date');
    const end = params.get('end_date');
    if (validDate(start) && validDate(end) && start <= end) {
      state.startDate = start; state.endDate = end;
    } else state.scope = 'all';
  }
  const applyPreset = () => {
    const current = jakartaDate();
    if (state.scope === 'today') state.startDate = current;
    if (state.scope === 'month') state.startDate = `${current.slice(0, 7)}-01`;
    if (state.scope === 'year') state.startDate = `${current.slice(0, 4)}-01-01`;
    if (['today', 'month', 'year'].includes(state.scope)) state.endDate = current;
  };
  const grain = () => state.scope === 'today' ? 'hour' : state.scope === 'month' ? 'day' : 'month';
  const comparisonSelection = () => ({
    product: state.compare, flavor: state.compareFlavor, volume: state.compareVolume,
    dimension: state.compareFlavor && state.compareVolume ? 'sku' : state.compareFlavor ? 'flavor' : state.compareVolume ? 'volume' : 'product'
  });
  const sameSelection = () => {
    const compare = comparisonSelection();
    return compare.product === state.product && compare.dimension === state.dimension
      && compare.flavor === (['flavor', 'sku'].includes(state.dimension) ? state.flavor : '')
      && compare.volume === (['volume', 'sku'].includes(state.dimension) ? state.volume : '');
  };
  const writeUrl = () => {
    const url = new URL(window.location.href);
    const values = { scope: state.scope, metric: state.metric, start_date: state.startDate, end_date: state.endDate,
      compare: state.compare, compare_flavor: state.compareFlavor, compare_volume: state.compareVolume };
    Object.entries(values).forEach(([key, value]) => value ? url.searchParams.set(key, value) : url.searchParams.delete(key));
    window.history.replaceState(null, '', url);
  };

  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
  }[character]));
  const integer = (value) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value || 0));
  const currency = (value) => `Rp ${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value || 0))}`;
  const compact = (value, metric = state.metric) => {
    const number = Number(value || 0);
    if (metric === 'revenue') {
      if (Math.abs(number) < 1000000) return currency(number);
      return `Rp ${new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 }).format(number)}`;
    }
    return new Intl.NumberFormat('en-US', { notation: Math.abs(number) >= 10000 ? 'compact' : 'standard', maximumFractionDigits: 1 }).format(number);
  };
  const metricValue = (value, metric = state.metric) => metric === 'revenue' ? currency(value) : `${integer(value)} units`;
  const percent = (value) => {
    const number = Number(value || 0);
    return `${number > 0 ? '+' : number < 0 ? '−' : ''}${new Intl.NumberFormat('en-US', { maximumFractionDigits: 1 }).format(Math.abs(number))}%`;
  };
  // The board's period words: "this year", "this month", "today", "all time" or the custom range.
  const periodPhrase = () => ({ today: 'today', month: 'this month', year: 'this year', all: 'all time' })[state.scope]
    || `${longDate(state.data?.start_date || state.startDate)} – ${longDate(state.data?.end_date || state.endDate)}`;
  const periodName = () => ({ today: 'Today', month: 'This month', year: 'This year', all: 'All time' })[state.scope] || 'Custom dates';
  const shortRange = (start, end) => {
    const a = new Date(`${String(start).slice(0, 10)}T00:00:00Z`);
    const b = new Date(`${String(end).slice(0, 10)}T00:00:00Z`);
    if (Number.isNaN(a.getTime()) || Number.isNaN(b.getTime())) return '';
    const day = (date, withYear) => date.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', ...(withYear ? { year: 'numeric' } : {}), timeZone: 'UTC' });
    if (start === end) return day(b, true);
    return `${day(a, a.getUTCFullYear() !== b.getUTCFullYear())} to ${day(b, true)}`;
  };
  const dateLabel = (value) => {
    const date = new Date(`${String(value).slice(0, 10)}T00:00:00+07:00`);
    return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat('en-US', { month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' }).format(date);
  };
  const longDate = (value) => {
    const date = new Date(`${String(value).slice(0, 10)}T00:00:00+07:00`);
    return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat('en-US', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' }).format(date);
  };
  const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
  const selectedUrl = (dimension, flavor = '', volume = '') => {
    const params = new URLSearchParams({ product: state.product, dimension, scope: state.scope, metric: state.metric,
      start_date: state.startDate, end_date: state.endDate });
    if (flavor) params.set('flavor', flavor);
    if (volume) params.set('volume', volume);
    return `./?${params.toString()}`;
  };

  const setStatus = (message, mode = '') => {
    refs.statusText.textContent = message;
    refs.status.classList.toggle('is-loading', mode === 'loading');
    refs.status.classList.toggle('is-error', mode === 'error');
  };
  const activeButton = (buttons, key, value) => buttons.forEach((button) => {
    const active = button.dataset[key] === value;
    button.classList.toggle('is-active', active);
    button.setAttribute('aria-pressed', active ? 'true' : 'false');
  });

  const compareMessage = (message = '', retry = false) => {
    refs.compareMessage.textContent = message;
    refs.compareRetry.hidden = !retry;
  };
  const populateCompareOptions = () => {
    const product = state.catalog?.find((item) => item.key === state.compare);
    const options = (rows, label) => `<option value="">${label}</option>${(rows || []).map((row) => `<option value="${escapeHtml(row.key)}">${escapeHtml(row.label)}</option>`).join('')}`;
    refs.compareProduct.innerHTML = options(state.catalog, 'Choose a product…');
    refs.compareProduct.value = state.compare;
    refs.compareProduct.disabled = false;
    refs.compareFlavor.innerHTML = options(product?.flavors, 'All flavours');
    refs.compareFlavor.value = state.compareFlavor;
    refs.compareFlavor.disabled = !product;
    const volumes = (product?.volumes || []).filter((volume) => !state.compareFlavor || (product.variants || []).some((variant) => variant.flavor_key === state.compareFlavor && variant.volume_key === volume.key));
    if (!volumes.some((volume) => volume.key === state.compareVolume)) state.compareVolume = '';
    refs.compareVolume.innerHTML = options(volumes, 'All sizes');
    refs.compareVolume.value = state.compareVolume;
    refs.compareVolume.disabled = !product;
    refs.compareClear.hidden = !state.compare;
  };
  const loadCatalog = async () => {
    try {
      const url = new URL(root.dataset.endpoint, window.location.href);
      url.searchParams.set('action', 'product_breakdown_catalog');
      const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const payload = await response.json();
      if (!response.ok || !payload?.ok) throw new Error('Could not load products.');
      state.catalog = payload.products || [];
      if (state.compare && !state.catalog.some((product) => product.key === state.compare)) {
        state.compare = ''; state.compareFlavor = ''; state.compareVolume = '';
        compareMessage('That comparison product is no longer available. Choose another product.');
      }
      const product = state.catalog.find((item) => item.key === state.compare);
      if (!(product?.flavors || []).some((flavor) => flavor.key === state.compareFlavor)) state.compareFlavor = '';
      populateCompareOptions();
      if (!state.catalog.length) compareMessage('No products are available to compare yet.');
    } catch (_error) {
      refs.compareProduct.innerHTML = '<option value="">Products unavailable</option>';
      compareMessage('Could not load the product list. Your analytics are still available.', true);
    }
  };

  const readAllTimeRange = async () => {
    const url = new URL(root.dataset.endpoint, window.location.href);
    url.searchParams.set('action', 'status');
    const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || !payload?.ok) throw new Error(payload?.message || 'Could not discover the sales history.');
    return {
      startDate: String(payload?.mirror?.oldest_order_at || `${year}-01-01`).slice(0, 10),
      endDate: String(payload?.mirror?.newest_order_at || today).slice(0, 10)
    };
  };

  const selectionDescription = (selection) => {
    const range = `${longDate(state.data.start_date)} – ${longDate(state.data.end_date)}`;
    const base = {
      flavor: `Every sold volume of ${selection.flavor_label || 'this flavor'}, across all recorded channels and partners.`,
      volume: `Every flavor sold in ${selection.volume_label || 'this volume'}, across all recorded channels and partners.`,
      sku: `The exact ${selection.flavor_label || 'flavor'} and ${selection.volume_label || 'volume'} combination, across all recorded channels and partners.`,
      product: `Every flavor and volume in this product family, across all recorded channels and partners.`
    }[selection.dimension] || '';
    return `${base} Showing ${range}.`;
  };

  const lastPair = () => {
    const rows = state.data?.history || [];
    return [rows.at(-1) || null, rows.at(-2) || null];
  };

  const rankedByMetric = (rows) => [...(rows || [])].sort((left, right) => (
    Number(right?.[state.metric] || 0) - Number(left?.[state.metric] || 0)
    || String(left?.label || '').localeCompare(String(right?.label || ''))
  ));

  const renderKpis = () => {
    const totals = state.data.totals || {};
    const [latest, previous] = lastPair();
    const projection = state.data.forecast?.[0] || null;
    const comparison = projection || latest;
    const quantityChange = comparison && previous && Number(previous.quantity) > 0
      ? ((Number(comparison.quantity) - Number(previous.quantity)) / Number(previous.quantity)) * 100 : null;
    const revenueChange = comparison && previous && Number(previous.revenue) > 0
      ? ((Number(comparison.revenue) - Number(previous.revenue)) / Number(previous.revenue)) * 100 : null;
    const periodLabel = ({ hour: 'hour', day: 'day', month: 'month' })[state.data.grain] || 'month';
    const comparisonLabel = projection ? 'projected month-end' : `latest ${periodLabel}`;
    const accountRows = rankedByMetric(state.data.breakdowns?.accounts).slice(0, 4);
    const tone = (value) => (value === null ? '' : value > 0 ? 'is-up' : value < 0 ? 'is-down' : '');
    const changeMeta = (value, label) => (value === null
      ? `<span class="ed-kpi-meta">No earlier ${escapeHtml(periodLabel)} to compare</span>`
      : `<span class="ed-kpi-meta"><span class="${tone(value)}">${escapeHtml(percent(value))}</span> ${escapeHtml(label)}</span>`);
    const accountRanking = accountRows.length
      ? `<ol class="pp-kpi-ranking product-analytics-kpi-ranking">${accountRows.slice(0, 3).map((row, index) => `<li><i>${index + 1}</i><span title="${escapeHtml(row.label)}">${escapeHtml(row.label)}</span><b>${escapeHtml(compact(row[state.metric]))}</b></li>`).join('')}</ol>`
      : '<span class="ed-kpi-meta product-analytics-kpi-ranking-empty">No Shopee or TikTok account sales</span>';
    const selectionTitle = state.data.selection?.title || state.product;
    refs.kpis.innerHTML = `
      <article class="ed-kpi product-analytics-kpi"><span class="ed-kpi-label">${escapeHtml(selectionTitle)} units</span><strong class="ed-kpi-value">${escapeHtml(integer(totals.quantity))}</strong>${changeMeta(quantityChange, comparisonLabel)}</article>
      <article class="ed-kpi product-analytics-kpi"><span class="ed-kpi-label">Seller revenue</span><strong class="ed-kpi-value">${escapeHtml(compact(totals.revenue, 'revenue'))}</strong>${changeMeta(revenueChange, comparisonLabel)}</article>
      <article class="ed-kpi product-analytics-kpi"><span class="ed-kpi-label">Revenue per unit</span><strong class="ed-kpi-value">${escapeHtml(currency(Number(totals.quantity) > 0 ? Number(totals.revenue) / Number(totals.quantity) : 0))}</strong><span class="ed-kpi-meta">Average across the selected dates</span></article>
      <article class="ed-kpi product-analytics-kpi is-ranking"><span class="ed-kpi-label">Account ranking · ${state.metric === 'revenue' ? 'revenue' : 'units'}</span>${accountRanking}</article>
    `;
  };

  const comparisonHistory = () => {
    const first = new Map((state.data?.history || []).map((row) => [row.key, row]));
    const second = new Map((state.comparison?.history || []).map((row) => [row.key, row]));
    return [...new Set([...first.keys(), ...second.keys()])].sort().map((key) => {
      const row = first.get(key) || second.get(key);
      const empty = { ...row, quantity: 0, revenue: 0 };
      return { first: first.get(key) || empty, second: second.get(key) || empty };
    });
  };

  // Change of the latest period (or the projected month-end) against the one before, as on the KPI strip.
  const latestChange = (data, metric) => {
    const rows = data?.history || [];
    const latest = data?.forecast?.[0] || rows.at(-1) || null;
    const previous = rows.at(-2) || null;
    return latest && previous && Number(previous[metric]) > 0 ? ((Number(latest[metric]) - Number(previous[metric])) / Number(previous[metric])) * 100 : null;
  };
  const changeLabel = (data) => (data?.forecast?.[0] ? 'projected month-end' : `latest ${({ hour: 'hour', day: 'day', month: 'month' })[data?.grain] || 'month'}`);

  // Compare state (board): A units, A revenue, revenue per unit (B's beside it) and A vs B.
  const renderComparison = () => {
    const a = state.data;
    const b = state.comparison;
    const titleA = a.selection.title;
    const titleB = b.selection.title;
    const qa = Number(a.totals?.quantity || 0);
    const qb = Number(b.totals?.quantity || 0);
    const ra = Number(a.totals?.revenue || 0);
    const rb = Number(b.totals?.revenue || 0);
    const tone = (value) => (value === null ? '' : value > 0 ? 'is-up' : value < 0 ? 'is-down' : '');
    const changeMeta = (value) => (value === null
      ? `<span class="ed-kpi-meta">No earlier ${escapeHtml(({ hour: 'hour', day: 'day', month: 'month' })[a.grain] || 'month')} to compare</span>`
      : `<span class="ed-kpi-meta"><span class="${tone(value)}">${escapeHtml(percent(value))}</span> ${escapeHtml(changeLabel(a))}</span>`);
    const first = state.metric === 'revenue' ? ra : qa;
    const second = state.metric === 'revenue' ? rb : qb;
    const ratio = first > 0 && second > 0 ? `${(first / second).toFixed(2)}×` : '—';
    const ratioMeta = !qa && !ra && !qb && !rb ? 'No sales in this period'
      : !first || !second ? `${!first ? titleA : titleB} has no sales in this period`
        : `${state.metric === 'revenue' ? 'revenue' : 'units sold'} ${periodPhrase()}`;
    const perUnit = (quantity, revenue) => (quantity > 0 ? currency(revenue / quantity) : '—');
    refs.comparison.innerHTML = `
      <article class="ed-kpi product-analytics-comparison-card is-primary"><span class="ed-kpi-label">${escapeHtml(titleA)} units</span><strong class="ed-kpi-value">${escapeHtml(integer(qa))}</strong>${changeMeta(latestChange(a, 'quantity'))}</article>
      <article class="ed-kpi product-analytics-comparison-card"><span class="ed-kpi-label">${escapeHtml(titleA)} revenue</span><strong class="ed-kpi-value">${escapeHtml(compact(ra, 'revenue'))}</strong>${changeMeta(latestChange(a, 'revenue'))}</article>
      <article class="ed-kpi product-analytics-comparison-card"><span class="ed-kpi-label">Revenue per unit</span><strong class="ed-kpi-value">${escapeHtml(perUnit(qa, ra))}</strong><span class="ed-kpi-meta">${escapeHtml(titleB)}: ${escapeHtml(perUnit(qb, rb))}</span></article>
      <article class="ed-kpi product-analytics-comparison-difference"><span class="ed-kpi-label">${escapeHtml(titleA)} vs ${escapeHtml(titleB)}</span><strong class="ed-kpi-value">${escapeHtml(ratio)}</strong><span class="ed-kpi-meta">${escapeHtml(ratioMeta)}</span></article>`;
  };

  // Shares are donuts like the Chart board: a 136px ring, the top five in the deep palette by order, then
  // Others in grey. Hovering a slice or its legend row thickens that slice (14 → 18), fades the rest to
  // .35, lights the row and names it in the middle.
  const donutPalette = ['var(--ed-p1)', 'var(--ed-p2)', 'var(--ed-p3)', 'var(--ed-p4)', 'var(--ed-p5)'];
  const renderRanking = (target, rows, type) => {
    if (!target) return;
    if (!rows?.length) {
      target.innerHTML = `<div class="pp-donut-empty product-analytics-ranking-empty">${type === 'partner' ? 'No partner sales match this selection yet.' : 'No breakdown data is available.'}</div>`;
      return;
    }
    const rankedRows = rankedByMetric(rows).filter((row) => Number(row[state.metric] || 0) > 0);
    const total = rankedRows.reduce((sum, row) => sum + Number(row[state.metric] || 0), 0);
    if (!rankedRows.length || total <= 0) {
      target.innerHTML = '<div class="pp-donut-empty product-analytics-ranking-empty">No sales in this period.</div>';
      return;
    }
    const top = rankedRows.slice(0, 5).map((row, index) => ({ row, value: Number(row[state.metric] || 0), color: donutPalette[index] }));
    const rest = rankedRows.slice(5);
    if (rest.length) top.push({ row: { label: 'Others', key: '' }, value: rest.reduce((sum, row) => sum + Number(row[state.metric] || 0), 0), color: 'var(--ed-p0)', other: true, count: rest.length });
    const radius = 46;
    const circumference = 2 * Math.PI * radius;
    let offset = 0;
    const share = (slice) => `${Math.round((slice.value / total) * 100)}%`;
    const visibleLabel = (row) => (type === 'account' ? (row.account_label || row.label) : row.label);
    const arcs = top.map((slice, index) => {
      const length = (slice.value / total) * circumference;
      const gap = top.length > 1 ? Math.min(2, length / 3) : 0;
      const arc = `<circle class="pp-arc" data-slice="${index}" r="${radius}" cx="60" cy="60" fill="none" stroke="${slice.color}" stroke-width="14" stroke-dasharray="${Math.max(0.5, length - gap).toFixed(2)} ${(circumference - Math.max(0.5, length - gap)).toFixed(2)}" stroke-dashoffset="${(-offset).toFixed(2)}"><title>${escapeHtml(visibleLabel(slice.row))}: ${escapeHtml(compact(slice.value))}</title></circle>`;
      offset += length;
      return arc;
    }).join('');
    const lead = top[0];
    target.innerHTML = `
      <div class="pp-donut" role="img" aria-label="${escapeHtml(`${visibleLabel(lead.row)} leads with ${share(lead)}`)}" data-lead-value="${escapeHtml(share(lead))}" data-lead-label="${escapeHtml(visibleLabel(lead.row))}">
        <svg viewBox="0 0 120 120" aria-hidden="true"><circle r="${radius}" cx="60" cy="60" fill="none" stroke="var(--ed-card2)" stroke-width="14"/><g transform="rotate(-90 60 60)">${arcs}</g></svg>
        <span><b data-donut-value>${escapeHtml(share(lead))}</b><small data-donut-label>${escapeHtml(visibleLabel(lead.row))}</small></span>
      </div>
      <ul class="pp-donut-legend">${top.map((slice, index) => {
        const row = slice.row;
        const href = !slice.other && type === 'flavor' ? selectedUrl('flavor', row.key) : !slice.other && type === 'volume' ? selectedUrl('volume', '', row.key) : '';
        const tip = `${visibleLabel(row)}${slice.other ? ` (${slice.count})` : ''}: ${compact(slice.value)}${type === 'account' && row.platform_label ? ` · ${row.platform_label}` : ''}`;
        const label = href
          ? `<a href="${escapeHtml(href)}" title="${escapeHtml(tip)}">${escapeHtml(visibleLabel(row))}</a>`
          : `<span title="${escapeHtml(tip)}">${escapeHtml(visibleLabel(row))}</span>`;
        return `<li data-slice="${index}" data-slice-label="${escapeHtml(visibleLabel(row))}" data-slice-value="${escapeHtml(share(slice))}"${slice.other ? ' class="is-other"' : ''}><i style="background:${slice.color}" aria-hidden="true"></i>${label}<b>${share(slice)}</b></li>`;
      }).join('')}</ul>`;
  };
  // One delegated hover for every donut card (slice or legend row).
  const setDonutFocus = (body, index) => {
    const donut = body?.querySelector('.pp-donut');
    if (!donut) return;
    const focused = index === null ? null : String(index);
    body.classList.toggle('is-focused', focused !== null);
    body.querySelectorAll('[data-slice]').forEach((node) => node.classList.toggle('is-on', node.dataset.slice === focused));
    const row = focused === null ? null : body.querySelector(`li[data-slice="${focused}"]`);
    donut.querySelector('[data-donut-value]').textContent = row ? row.dataset.sliceValue : donut.dataset.leadValue;
    donut.querySelector('[data-donut-label]').textContent = row ? row.dataset.sliceLabel : donut.dataset.leadLabel;
  };
  root.addEventListener('pointerover', (event) => {
    const target = event.target instanceof Element ? event.target.closest('.pp-donut-body [data-slice]') : null;
    if (target) setDonutFocus(target.closest('.pp-donut-body'), target.dataset.slice);
  });
  root.addEventListener('pointerout', (event) => {
    const from = event.target instanceof Element ? event.target.closest('.pp-donut-body [data-slice]') : null;
    const to = event.relatedTarget instanceof Element ? event.relatedTarget.closest('.pp-donut-body [data-slice]') : null;
    if (from && !to) setDonutFocus(from.closest('.pp-donut-body'), null);
  });
  root.addEventListener('focusin', (event) => {
    const row = event.target instanceof Element ? event.target.closest('.pp-donut-legend li') : null;
    if (row) setDonutFocus(row.closest('.pp-donut-body'), row.dataset.slice);
  });
  root.addEventListener('focusout', (event) => {
    const row = event.target instanceof Element ? event.target.closest('.pp-donut-legend li') : null;
    if (row) setDonutFocus(row.closest('.pp-donut-body'), null);
  });
  // Accounts (board): each Shopee and TikTok account, then the other channels from the platform list.
  const accountRows = (data) => {
    const accounts = data.breakdowns?.accounts || [];
    const others = (data.breakdowns?.platforms || []).filter((row) => !['shopee', 'tiktok'].includes(String(row.key || '').toLowerCase()));
    return [...accounts, ...others.map((row) => ({ ...row, key: `platform:${row.key}` }))];
  };

  const changeCell = (value, percentageValue) => {
    if (value === null || value === undefined) return '<span class="product-analytics-change is-flat">—</span>';
    const numeric = Number(value || 0);
    const tone = numeric > 0 ? 'is-up' : numeric < 0 ? 'is-down' : 'is-flat';
    const arrow = numeric > 0 ? '↑' : numeric < 0 ? '↓' : '→';
    const detail = percentageValue === null || percentageValue === undefined ? compact(Math.abs(numeric)) : percent(percentageValue);
    return `<span class="pp-change product-analytics-change ${tone}">${arrow} ${escapeHtml(detail)}</span>`;
  };

  const comparisonCell = (value, otherValue, metric) => {
    const higher = Number(value || 0) > Number(otherValue || 0);
    const formatted = metric === 'revenue' ? currency(value) : integer(value);
    const label = metric === 'revenue' ? 'Higher revenue' : 'Higher unit sales';
    const marker = higher ? `<span class="product-analytics-winner-mark" role="img" aria-label="${label}" title="${label}">✓</span>` : '';
    return `<td class="is-num${higher ? ' is-comparison-winner' : ''}">${marker}${escapeHtml(formatted)}</td>`;
  };

  const renderHistory = () => {
    const period = ({ hour: 'Hour (WIB)', day: 'Day', month: 'Month' })[state.data.grain] || 'Month';
    if (state.comparison) {
      // Side by side (board): one row per measure, the difference in mint when the first is higher.
      const a = state.data;
      const b = state.comparison;
      const qa = Number(a.totals?.quantity || 0); const qb = Number(b.totals?.quantity || 0);
      const ra = Number(a.totals?.revenue || 0); const rb = Number(b.totals?.revenue || 0);
      const pa = qa > 0 ? ra / qa : null; const pb = qb > 0 ? rb / qb : null;
      const signed = (value, format) => (value === 0 ? format(0) : `${value > 0 ? '+' : '−'}${format(Math.abs(value))}`);
      const diff = (value, format) => (value === null ? '<td class="is-num pp-muted">—</td>' : `<td class="is-num ${value > 0 ? 'is-up' : value < 0 ? 'is-down' : ''}">${escapeHtml(signed(value, format))}</td>`);
      const best = (data) => {
        const top = [...(data.history || [])].sort((left, right) => Number(right.quantity || 0) - Number(left.quantity || 0))[0];
        if (!top || !Number(top.quantity)) return '—';
        const label = data.grain === 'hour' ? String(top.label || '').slice(0, 5) : data.grain === 'day' ? new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', timeZone: 'Asia/Jakarta' }).format(new Date(`${top.start_date}T00:00:00+07:00`)) : new Intl.DateTimeFormat('en-US', { month: 'short', timeZone: 'Asia/Jakarta' }).format(new Date(`${top.start_date}T00:00:00+07:00`));
        return `${label} · ${integer(top.quantity)}`;
      };
      const bestLabel = ({ hour: 'Best hour', day: 'Best day', month: 'Best month' })[a.grain] || 'Best month';
      refs.historyHead.innerHTML = `<tr><th scope="col">Measure</th><th scope="col" class="is-num">${escapeHtml(a.selection.title)}</th><th scope="col" class="is-num">${escapeHtml(b.selection.title)}</th><th scope="col" class="is-num">Difference</th></tr>`;
      refs.history.innerHTML = [
        `<tr><th scope="row">Units sold</th><td class="is-num">${escapeHtml(integer(qa))}</td><td class="is-num">${escapeHtml(integer(qb))}</td>${diff(qa - qb, integer)}</tr>`,
        `<tr><th scope="row">Seller revenue</th><td class="is-num">${escapeHtml(compact(ra, 'revenue'))}</td><td class="is-num">${escapeHtml(compact(rb, 'revenue'))}</td>${diff(ra - rb, (value) => compact(value, 'revenue').replace(/^Rp /, 'Rp '))}</tr>`,
        `<tr><th scope="row">Revenue per unit</th><td class="is-num">${pa === null ? '—' : escapeHtml(currency(pa))}</td><td class="is-num">${pb === null ? '—' : escapeHtml(currency(pb))}</td>${diff(pa === null || pb === null ? null : Math.round(pa - pb), currency)}</tr>`,
        `<tr><th scope="row">${bestLabel}</th><td class="is-num">${escapeHtml(best(a))}</td><td class="is-num">${escapeHtml(best(b))}</td><td class="is-num pp-muted">—</td></tr>`
      ].join('');
      return;
    }
    refs.historyHead.innerHTML = `<tr><th scope="col">${period}</th><th scope="col" class="is-num">Units</th><th scope="col" class="is-num">Unit change</th><th scope="col" class="is-num">Revenue</th><th scope="col" class="is-num">Revenue change</th><th scope="col">Status</th></tr>`;
    const actual = state.data.history || [];
    const combined = actual.map((row) => ({ ...row, predicted: false }));
    let prior = actual.length > 1 ? actual.at(-2) : null;
    (state.data.forecast || []).forEach((row) => {
      const quantityPrevious = Number(prior?.quantity || 0);
      const revenuePrevious = Number(prior?.revenue || 0);
      combined.push({
        ...row,
        quantity_change: prior ? Number(row.quantity || 0) - quantityPrevious : null,
        quantity_change_percent: quantityPrevious > 0 ? ((Number(row.quantity || 0) - quantityPrevious) / quantityPrevious) * 100 : null,
        revenue_change: prior ? Number(row.revenue || 0) - revenuePrevious : null,
        revenue_change_percent: revenuePrevious > 0 ? ((Number(row.revenue || 0) - revenuePrevious) / revenuePrevious) * 100 : null,
        predicted: true
      });
      prior = row;
    });
    refs.history.innerHTML = combined.reverse().map((row) => `<tr class="${row.predicted ? 'is-predicted' : ''}">
      <td class="pp-nowrap">${escapeHtml(row.label || dateLabel(row.start_date))}</td>
      <td class="is-num">${escapeHtml(integer(row.quantity))}</td>
      <td class="is-num">${changeCell(row.quantity_change, row.quantity_change_percent)}</td>
      <td class="is-num">${escapeHtml(currency(row.revenue))}</td>
      <td class="is-num">${changeCell(row.revenue_change, row.revenue_change_percent)}</td>
      <td><span class="ed-pill product-analytics-status-pill ${row.predicted ? 'is-predicted' : 'is-actual'}">${row.predicted ? 'Projected month-end' : 'Actual'}</span></td>
    </tr>`).join('');
  };

  // 4.0 chart look: one ink line for a single selection, the deep palette by order when two are
  // compared, Geist Mono ticks in --ed-ink3 and grid lines in --ed-grid. Hover only moves the
  // tooltip; the canvas is redrawn on data, metric, theme and size changes.
  const drawChart = () => {
    const canvas = refs.canvas;
    const staleGuide = canvas.parentElement.querySelector('.pp-chart-guide');
    if (staleGuide) staleGuide.hidden = true;
    const bounds = canvas.getBoundingClientRect();
    if (!bounds.width || !bounds.height || !state.data) return;
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = Math.round(bounds.width * dpr);
    canvas.height = Math.round(bounds.height * dpr);
    const context = canvas.getContext('2d');
    context.setTransform(dpr, 0, 0, dpr, 0, 0);
    const width = bounds.width;
    const height = bounds.height;
    const ink = css('--ed-ink');
    const tickInk = css('--ed-ink3');
    const gridInk = css('--ed-grid');
    const surface = css('--ed-card');
    const primaryInk = state.comparison ? css('--ed-p1') : ink;
    const compareInk = css('--ed-p2');
    const forecastInk = state.comparison ? primaryInk : css('--ed-ink2');
    context.font = '10.5px "Geist Mono", ui-monospace, monospace';
    const pairs = state.comparison ? comparisonHistory() : [];
    const rows = (state.comparison ? pairs.map((pair) => pair.first) : state.data.history || []).map((row) => ({ ...row, predicted: false }));
    const comparisonValues = pairs.map((pair) => Number(pair.second[state.metric] || 0));
    const projection = state.data.forecast?.[0] ? { ...state.data.forecast[0], predicted: true } : null;
    const compareProjection = state.comparison?.forecast?.[0] ? { ...state.comparison.forecast[0], predicted: true } : null;
    const values = rows.map((row) => Number(row[state.metric] || 0));
    const projectionValue = Number(projection?.[state.metric] || 0);
    const compareProjectionValue = Number(compareProjection?.[state.metric] || 0);
    const peak = Math.max(1, ...values, ...comparisonValues, projectionValue, compareProjectionValue) * 1.06;
    const rawStep = peak / 4;
    const magnitude = 10 ** Math.floor(Math.log10(rawStep));
    const step = [1, 2, 2.5, 5, 10].map((factor) => factor * magnitude).find((candidate) => candidate >= rawStep) || rawStep;
    const maximum = step * 4;
    const tickLabel = (value) => (state.metric === 'revenue'
      ? `Rp ${new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 }).format(value)}`
      : new Intl.NumberFormat('en-US', { notation: value >= 10000 ? 'compact' : 'standard', maximumFractionDigits: value >= 10000 ? 1 : 0 }).format(value));
    const widest = Math.max(...[0, 1, 2, 3, 4].map((tick) => context.measureText(tickLabel((maximum / 4) * tick)).width));
    const padding = { top: 14, right: 14, bottom: 28, left: Math.ceil(widest) + 12 };
    const plotWidth = width - padding.left - padding.right;
    const plotHeight = height - padding.top - padding.bottom;
    const x = (index) => padding.left + (rows.length <= 1 ? plotWidth / 2 : (index / (rows.length - 1)) * plotWidth);
    const y = (value) => padding.top + plotHeight - (Number(value || 0) / maximum) * plotHeight;
    context.clearRect(0, 0, width, height);
    context.textBaseline = 'middle';
    context.fillStyle = tickInk;
    context.strokeStyle = gridInk;
    context.lineWidth = 1;
    for (let tick = 0; tick <= 4; tick++) {
      const tickValue = (maximum / 4) * tick;
      const tickY = Math.round(y(tickValue)) + 0.5;
      context.beginPath(); context.moveTo(padding.left, tickY); context.lineTo(width - padding.right, tickY); context.stroke();
      context.textAlign = 'right'; context.fillText(tickLabel(tickValue), padding.left - 8, tickY);
    }
    // One calendar year reads Jan … Dec like the board; longer ranges keep the year.
    const oneYear = rows.length > 0 && String(rows[0].start_date || '').slice(0, 4) === String(rows.at(-1).start_date || '').slice(0, 4);
    const labelEvery = Math.max(1, Math.ceil(rows.length / (width < 600 ? 5 : 12)));
    const axisLabel = (row) => (state.data.grain === 'hour' ? new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: 'Asia/Jakarta' }).format(new Date(row.start_at))
      : state.data.grain === 'day' ? new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', timeZone: 'Asia/Jakarta' }).format(new Date(`${row.start_date}T00:00:00+07:00`))
        : oneYear ? new Intl.DateTimeFormat('en-US', { month: 'short', timeZone: 'Asia/Jakarta' }).format(new Date(`${String(row.start_date).slice(0, 10)}T00:00:00+07:00`)) : dateLabel(row.start_date));
    // Labels never touch: the last one is always drawn, and any label that would run into the one
    // before it (or into the last) is skipped, so narrow phones do not print "NovDec 2026".
    const boxes = rows.map((row, index) => {
      const text = axisLabel(row);
      const w = context.measureText(text).width;
      const align = rows.length === 1 ? 'center' : index === 0 ? 'left' : index === rows.length - 1 ? 'right' : 'center';
      const left = align === 'left' ? x(index) : align === 'right' ? x(index) - w : x(index) - w / 2;
      return { text, align, left, right: left + w };
    });
    const last = boxes.length - 1;
    let previousRight = -Infinity;
    boxes.forEach((box, index) => {
      if (index !== last && index % labelEvery !== 0) return;
      if (index !== last && (box.left < previousRight + 10 || box.right > boxes[last].left - 10)) return;
      if (index === last && box.left < previousRight + 10 && last > 0) return;
      context.textAlign = box.align;
      context.fillText(box.text, x(index), height - 12);
      previousRight = box.right;
    });

    const actualCount = rows.length;
    const drawLine = (start, end, color, dashed = false, series = values) => {
      if (end <= start) return;
      context.beginPath();
      for (let index = start; index <= end; index++) {
        const method = index === start ? 'moveTo' : 'lineTo';
        context[method](x(index), y(series[index]));
      }
      context.strokeStyle = color; context.lineWidth = 2; context.lineJoin = 'round'; context.lineCap = 'round';
      context.setLineDash(dashed ? [4, 5] : []); context.stroke(); context.setLineDash([]);
    };
    if (state.comparison) drawLine(0, Math.max(0, actualCount - 1), compareInk, false, comparisonValues);
    drawLine(0, Math.max(0, actualCount - 1), primaryInk);
    state.chartPoints = rows.map((row, index) => ({ row, title: state.data.selection.title, x: x(index), y: y(values[index]) }));
    if (state.comparison) {
      pairs.forEach((pair, index) => state.chartPoints.push({ row: pair.second, title: state.comparison.selection.title, comparison: true, x: x(index), y: y(comparisonValues[index]) }));
    }
    if (projection && actualCount > 0) {
      const forecastX = x(actualCount - 1);
      const forecastY = y(projectionValue);
      if (actualCount > 1) {
        const previousMonthIndex = actualCount - 2;
        context.beginPath();
        context.moveTo(x(previousMonthIndex), y(values[previousMonthIndex]));
        context.lineTo(forecastX, forecastY);
        context.strokeStyle = forecastInk; context.lineWidth = 2; context.lineCap = 'round';
        context.setLineDash([4, 5]); context.stroke(); context.setLineDash([]);
      }
      state.chartPoints.push({ row: projection, title: state.data.selection.title, x: forecastX, y: forecastY });
    }
    // Compare state (board): the second series is dotted to its own month-end pace too.
    if (compareProjection && state.comparison && actualCount > 0) {
      const forecastX = x(actualCount - 1);
      const forecastY = y(compareProjectionValue);
      if (actualCount > 1) {
        context.beginPath();
        context.moveTo(x(actualCount - 2), y(comparisonValues[actualCount - 2]));
        context.lineTo(forecastX, forecastY);
        context.strokeStyle = compareInk; context.lineWidth = 2; context.lineCap = 'round';
        context.setLineDash([4, 5]); context.stroke(); context.setLineDash([]);
      }
      state.chartPoints.push({ row: compareProjection, title: state.comparison.selection.title, comparison: true, x: forecastX, y: forecastY });
    }
    // Board: plain lines with a ring at each month-end pace point; a lone point still gets a dot.
    const showDots = actualCount === 1;
    state.chartPoints.forEach((point) => {
      if (!showDots && !point.row.predicted) return;
      context.beginPath();
      if (point.comparison) context.rect(point.x - 2.5, point.y - 2.5, 5, 5);
      else context.arc(point.x, point.y, point.row.predicted ? 4 : 2.5, 0, Math.PI * 2);
      if (point.row.predicted) {
        if (point.comparison) { context.beginPath(); context.arc(point.x, point.y, 4, 0, Math.PI * 2); }
        context.fillStyle = surface; context.fill();
        context.strokeStyle = point.comparison ? compareInk : forecastInk; context.lineWidth = 2; context.stroke();
      } else {
        context.fillStyle = point.comparison ? compareInk : primaryInk; context.fill();
      }
    });
  };

  const render = () => {
    const data = state.data;
    const selection = data.selection || {};
    refs.title.textContent = selection.title || `${selection.product_label || state.product} analytics`;
    document.title = `${refs.title.textContent} sales analytics`;
    refs.dimensionLabel.textContent = ({ product: 'Product overview', flavor: 'Flavor analytics', volume: 'Volume analytics', sku: 'Product analytics' }[selection.dimension] || 'Sales intelligence');
    refs.subtitle.textContent = selectionDescription(selection);
    refs.comparePrimary.textContent = selection.title;
    const daily = data.grain === 'day';
    const hourly = data.grain === 'hour';
    const periodLabel = hourly ? 'Hourly' : daily ? 'Daily' : 'Monthly';
    const comparing = Boolean(state.comparison);
    const unitWord = hourly ? 'hour' : daily ? 'day' : 'month';
    // Board: "Units by month" / "Revenue by month", the dotted line is this month on pace.
    refs.chartTitle.textContent = `${state.metric === 'revenue' ? 'Revenue' : 'Units'} by ${unitWord}`;
    const projectedMonth = (data.forecast?.[0] || state.comparison?.forecast?.[0]) ? new Intl.DateTimeFormat('en-US', { month: 'long', timeZone: 'Asia/Jakarta' }).format(new Date(`${String((data.forecast?.[0] || state.comparison.forecast[0]).start_date || data.end_date).slice(0, 10)}T00:00:00+07:00`)) : '';
    refs.chartEyebrow.textContent = comparing
      ? `Same dates for both${projectedMonth ? ` · dotted is ${projectedMonth} on pace` : ''}`
      : hourly ? 'Recorded sales per hour, Jakarta time' : daily ? 'Recorded sales' : projectedMonth ? `Actual to date · dotted is ${projectedMonth} on pace` : 'Recorded sales';
    refs.historyTitle.textContent = comparing ? 'Side by side' : `${periodLabel} increase & decrease`;
    refs.historyNote.textContent = comparing ? '' : hourly ? 'Sales per hour in Jakarta time (WIB). The current hour is still in progress.' : daily ? 'Recorded sales for each day in the selected range.' : 'The current month projection is separated from recorded sales.';
    refs.historyNote.hidden = comparing;
    refs.history.closest('table')?.classList.toggle('is-compare', comparing);
    if (refs.exportBoth) refs.exportBoth.hidden = !comparing;
    if (refs.historyFoot) {
      refs.historyFoot.hidden = !comparing;
      refs.historyFoot.textContent = `${periodName()} · ${shortRange(data.start_date, data.end_date)}`;
    }
    refs.legend.innerHTML = comparing
      ? `<span class="is-actual is-p1"><i></i>${escapeHtml(selection.title)}</span><span class="is-comparison is-p2"><i></i>${escapeHtml(state.comparison.selection.title)}</span>`
      : `<span class="is-actual"><i></i>Actual to date</span>${data.forecast?.length ? '<span class="is-forecast"><i></i>Projected month-end</span>' : ''}`;
    refs.legend.classList.toggle('is-comparing', comparing);
    const measure = state.metric === 'revenue' ? 'revenue' : 'units';
    root.querySelectorAll('[data-mix-sub]').forEach((node) => {
      node.textContent = node.dataset.mixSub === 'account' ? `Where ${selection.title} sells` : `${selection.title} ${measure} ${periodPhrase()}`;
    });
    if (refs.comparePill) {
      refs.comparePill.hidden = !comparing;
      if (comparing) {
        const other = state.comparison.selection;
        const flavour = other.flavor_label || (state.compareFlavor ? state.compareFlavor : '');
        const size = other.volume_label || (state.compareVolume ? state.compareVolume : '');
        const narrowed = [flavour ? flavour : 'all flavours', size ? size : 'all sizes'].join(', ');
        refs.comparePill.innerHTML = `<i class="is-p1" aria-hidden="true"></i>${escapeHtml(selection.title)}<span>vs</span><i class="is-p2" aria-hidden="true"></i>${escapeHtml(state.comparison.selection.title)} · ${escapeHtml(narrowed)}`;
      }
    }
    refs.canvas.setAttribute('aria-label', `${refs.chartTitle.textContent}: ${selection.title}${comparing ? ` and ${state.comparison.selection.title}` : ''}, ${state.metric === 'revenue' ? 'revenue' : 'units'}. Values are in the table below.`);
    refs.forecastMethod.textContent = hourly ? `Hourly sales · ${longDate(data.start_date)} · Jakarta time (WIB). The current hour is still in progress.` : comparing || daily ? '' : `Forecast note: ${data.forecast_method || 'Directional estimate based on recent history.'}`;
    // The board's chart card ends at the month labels; the dates already show in the table's foot.
    refs.forecastMethod.hidden = !hourly && (comparing || daily);
    const hasSales = Number(data.totals?.quantity || 0) > 0 || Number(data.totals?.revenue || 0) > 0;
    refs.content.hidden = !hasSales && !comparing;
    refs.empty.hidden = hasSales || comparing;
    refs.empty.querySelector('strong').textContent = 'No sales found for this selection';
    refs.empty.querySelector('p').textContent = 'Try All time, choose another flavor or volume, or compare another product.';
    if (!hasSales && !comparing) return;
    refs.kpis.hidden = comparing;
    refs.comparison.hidden = !comparing;
    if (comparing) renderComparison(); else renderKpis();
    renderRanking(refs.flavors, data.breakdowns?.flavors, 'flavor');
    renderRanking(refs.volumes, data.breakdowns?.volumes, 'volume');
    renderRanking(refs.accounts, accountRows(data), 'account');
    renderHistory();
    window.requestAnimationFrame(drawChart);
  };

  const load = async () => {
    const requestId = ++state.requestId;
    applyPreset();
    state.loading = true;
    state.data = null;
    state.comparison = null;
    state.chartPoints = [];
    refs.tooltip.hidden = true;
    refs.export.disabled = true;
    setStatus('Updating…', 'loading');
    refs.content.hidden = true;
    refs.empty.hidden = true;
    try {
      if (state.scope === 'all') {
        const range = await readAllTimeRange();
        if (requestId !== state.requestId) return;
        state.startDate = range.startDate;
        state.endDate = range.endDate;
      }
      writeUrl();
      const fetchSelection = async (selection) => {
        const url = new URL(root.dataset.endpoint, window.location.href);
        url.searchParams.set('action', 'product_analytics');
        url.searchParams.set('grain', grain());
        url.searchParams.set('start_date', state.startDate);
        url.searchParams.set('end_date', state.endDate);
        ['product', 'dimension', 'flavor', 'volume'].forEach((key) => {
          if (selection[key]) url.searchParams.set(key, selection[key]);
        });
        const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok || !payload?.ok) throw new Error(payload?.message || 'The product analytics could not be loaded.');
        return payload;
      };
      const shouldCompare = state.compare && !sameSelection();
      if (state.catalog) compareMessage(state.compare && !shouldCompare ? 'Choose a different product, flavor, or size to compare.' : shouldCompare ? 'Loading comparison…' : '');
      const [primary, secondary] = await Promise.allSettled([
        fetchSelection(state),
        shouldCompare ? fetchSelection(comparisonSelection()) : Promise.resolve(null)
      ]);
      if (requestId !== state.requestId) return;
      if (primary.status === 'rejected') throw primary.reason;
      state.data = primary.value;
      state.comparison = secondary.status === 'fulfilled' ? secondary.value : null;
      if (shouldCompare) compareMessage(secondary.status === 'rejected' ? 'Could not load the comparison. Your selected product is still shown.' : '', secondary.status === 'rejected');
      state.loading = false;
      refs.export.disabled = false;
      refs.startDate.value = state.startDate;
      refs.endDate.value = state.endDate;
      render();
      setStatus(`Updated ${new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`);
    } catch (error) {
      if (requestId !== state.requestId) return;
      state.loading = false;
      refs.empty.hidden = false;
      refs.empty.querySelector('strong').textContent = 'Could not load product analytics';
      refs.empty.querySelector('p').textContent = error?.message || 'Please try again.';
      setStatus('Unavailable', 'error');
    }
  };

  const exportCsv = () => {
    if (!state.data) return;
    const rows = [['Product', 'Period', 'Start date', 'End date', 'Units', 'Unit change', 'Revenue', 'Revenue change', 'Status']];
    [state.data, state.comparison].filter(Boolean).forEach((data) => {
      (data.history || []).forEach((row) => rows.push([data.selection.title, row.label, data.start_date, data.end_date, row.quantity, row.quantity_change ?? '', row.revenue, row.revenue_change ?? '', 'Actual']));
      if (!state.comparison) (data.forecast || []).forEach((row) => rows.push([data.selection.title, row.label, data.start_date, data.end_date, row.quantity, '', row.revenue, '', 'Projected month-end']));
    });
    const encode = (value) => `"${String(value ?? '').replace(/"/g, '""')}"`;
    const blob = new Blob([rows.map((row) => row.map(encode).join(',')).join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `${state.product}-${state.comparison ? `vs-${state.compare}` : state.dimension}-analytics-${state.startDate}-to-${state.endDate}.csv`;
    document.body.appendChild(link); link.click();
    window.setTimeout(() => { URL.revokeObjectURL(link.href); link.remove(); }, 0);
  };

  refs.scopeButtons.forEach((button) => button.addEventListener('click', async () => {
    state.scope = button.dataset.scope || 'all';
    activeButton(refs.scopeButtons, 'scope', state.scope);
    refs.dateForm.hidden = state.scope !== 'custom';
    if (state.scope === 'custom') {
      refs.startDate.value = state.startDate; refs.endDate.value = state.endDate; refs.startDate.focus(); return;
    }
    await load();
  }));
  refs.metricButtons.forEach((button) => button.addEventListener('click', () => {
    state.metric = button.dataset.metric || 'quantity';
    activeButton(refs.metricButtons, 'metric', state.metric);
    writeUrl();
    if (state.data && !state.loading) render();
  }));
  refs.dateForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!refs.startDate.value || !refs.endDate.value || refs.startDate.value > refs.endDate.value) {
      refs.startDate.setCustomValidity(refs.startDate.value > refs.endDate.value ? 'Start date must be before end date.' : 'Choose a start date.');
      refs.startDate.reportValidity(); return;
    }
    refs.startDate.setCustomValidity(''); state.startDate = refs.startDate.value; state.endDate = refs.endDate.value; await load();
  });
  refs.startDate.addEventListener('input', () => refs.startDate.setCustomValidity(''));
  refs.endDate.addEventListener('input', () => refs.startDate.setCustomValidity(''));
  refs.compareProduct.addEventListener('change', () => {
    state.compare = refs.compareProduct.value;
    state.compareFlavor = ''; state.compareVolume = '';
    populateCompareOptions(); load();
  });
  refs.compareFlavor.addEventListener('change', () => {
    state.compareFlavor = refs.compareFlavor.value;
    populateCompareOptions(); load();
  });
  refs.compareVolume.addEventListener('change', () => {
    state.compareVolume = refs.compareVolume.value;
    load();
  });
  refs.compareClear.addEventListener('click', () => {
    state.compare = ''; state.compareFlavor = ''; state.compareVolume = '';
    populateCompareOptions(); load();
  });
  refs.compareRetry.addEventListener('click', async () => {
    setStatus('Updating…', 'loading');
    compareMessage('Retrying…');
    if (!state.catalog) await loadCatalog();
    await load();
  });
  refs.export.addEventListener('click', exportCsv);
  refs.exportBoth?.addEventListener('click', exportCsv);
  // The shared top-bar button switches the theme; the chart repaints in the new colours.
  new MutationObserver(() => window.requestAnimationFrame(drawChart)).observe(document.documentElement, { attributes: true, attributeFilter: ['data-admin-theme'] });
  refs.back.addEventListener('click', (event) => {
    if (window.history.length <= 1 || !document.referrer.startsWith(window.location.origin)) return;
    event.preventDefault(); window.history.back();
  });
  // Hover marks (board): a thin guide at the hovered point and a ringed dot on each series.
  const guide = document.createElement('div');
  guide.className = 'pp-chart-guide';
  guide.hidden = true;
  guide.setAttribute('aria-hidden', 'true');
  refs.canvas.parentElement.append(guide);
  const drawHoverMarks = (points) => {
    if (!points?.length) { guide.hidden = true; return; }
    guide.hidden = false;
    guide.style.left = `${points[0].x}px`;
    guide.innerHTML = points.map((point) => `<i style="top:${point.y.toFixed(1)}px;background:${point.comparison ? 'var(--ed-p2)' : state.comparison ? 'var(--ed-p1)' : point.row.predicted ? 'var(--ed-ink2)' : 'var(--ed-ink)'}"></i>`).join('');
  };
  const showChartTooltip = (event) => {
    const bounds = refs.canvas.getBoundingClientRect();
    const mouseX = event.clientX - bounds.left;
    const mouseY = event.clientY - bounds.top;
    const distance = (point) => event.pointerType === 'touch' ? Math.abs(point.x - mouseX) : Math.hypot(point.x - mouseX, point.y - mouseY);
    const nearest = state.chartPoints.reduce((best, point) => !best || distance(point) < distance(best) ? point : best, null);
    if (!nearest || distance(nearest) > 32) { refs.tooltip.hidden = true; guide.hidden = true; return; }
    const points = state.comparison ? state.chartPoints.filter((point) => point.row.key === nearest.row.key) : [nearest];
    drawHoverMarks(points);
    refs.tooltip.innerHTML = `<strong>${escapeHtml(nearest.row.label || dateLabel(nearest.row.start_date))}</strong>${points.map((point) => `<span class="pp-tip-row"><i style="background:${point.comparison ? 'var(--ed-p2)' : state.comparison ? 'var(--ed-p1)' : point.row.predicted ? 'var(--ed-ink2)' : 'var(--ed-ink)'}"></i>${state.comparison ? `${escapeHtml(point.title)}` : point.row.predicted ? 'Projected month-end' : 'Actual to date'}<b>${escapeHtml(metricValue(point.row[state.metric]))}</b></span>`).join('')}`;
    refs.tooltip.hidden = false;
    const left = Math.max(8, Math.min(bounds.width - refs.tooltip.offsetWidth - 8, nearest.x + 12));
    const top = Math.max(8, nearest.y - refs.tooltip.offsetHeight - 12);
    refs.tooltip.style.left = `${left}px`; refs.tooltip.style.top = `${top}px`;
  };
  refs.canvas.addEventListener('pointermove', showChartTooltip);
  refs.canvas.addEventListener('pointerdown', showChartTooltip);
  refs.canvas.addEventListener('pointerleave', (event) => { if (event.pointerType !== 'touch') { refs.tooltip.hidden = true; guide.hidden = true; } });
  refs.canvas.addEventListener('pointercancel', () => { refs.tooltip.hidden = true; guide.hidden = true; });
  document.addEventListener('pointerdown', (event) => { if (event.target !== refs.canvas) { refs.tooltip.hidden = true; guide.hidden = true; } });
  // Redraw when the colour mode changes (the shared top bar button switches it).
  new MutationObserver(() => window.requestAnimationFrame(drawChart)).observe(document.documentElement, { attributes: true, attributeFilter: ['data-admin-theme'] });
  let resizeFrame = 0;
  window.addEventListener('resize', () => { window.cancelAnimationFrame(resizeFrame); resizeFrame = window.requestAnimationFrame(drawChart); });

  activeButton(refs.scopeButtons, 'scope', state.scope);
  activeButton(refs.metricButtons, 'metric', state.metric);
  refs.dateForm.hidden = state.scope !== 'custom';
  if (state.compare) loadCatalog().then(load);
  else { loadCatalog(); load(); }
})();
