document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-partner-sales]');
  if (!root) return;

  const endpoint = root.dataset.salesEndpoint || '../api/partner-sales/';
  const disputesEndpoint = root.dataset.disputesEndpoint || '../api/partner-billing/';
  const partnerCode = String(root.dataset.partnerCode || '').trim();
  const $ = (selector) => document.querySelector(selector);
  const refs = {
    loading: $('[data-sales-loading]'), content: $('[data-sales-content]'), error: $('[data-sales-error]'),
    name: $('[data-sales-partner-name]'), code: $('[data-sales-partner-code]'), range: $('[data-sales-range]'),
    total: $('[data-sales-total]'), totalMeta: $('[data-sales-total-meta]'), change: $('[data-sales-change]'), paid: $('[data-sales-paid]'), paidCard: $('[data-sales-paid-card]'), outstanding: $('[data-sales-outstanding]'), units: $('[data-sales-units]'), average: $('[data-sales-average]'),
    orderCount: $('[data-sales-order-count]'), cancelledCount: $('[data-sales-cancelled-count]'),
    chart: $('[data-sales-chart]'), chartState: $('[data-sales-chart-state]'), trendCaption: $('[data-sales-trend-caption]'),
    channels: $('[data-sales-channels]'), channelsTitle: $('[data-sales-channels-title]'), products: $('[data-sales-products]'), productsMeta: $('[data-sales-products-meta]'), payments: $('[data-sales-payments]'), paymentsFoot: $('[data-sales-payments-foot]'), orders: $('[data-sales-orders]'),
    pager: $('[data-sales-pager]'), pageText: $('[data-sales-page-text]'), head: $('[data-sales-head]'),
    search: $('[data-sales-search]'), statusFilter: $('[data-sales-status-filter]'), ledgerCount: $('[data-sales-ledger-count]'), limitNote: $('[data-sales-limit-note]'),
    paymentModal: $('[data-payment-modal]'), paymentForm: $('[data-payment-form]'), paymentError: $('[data-payment-error]'), paymentBalance: $('[data-payment-balance]'), paymentTitle: $('[data-payment-order-title]'), paymentHeading: $('[data-payment-title]'),
    settlementModal: $('[data-settlement-detail-modal]'), settlementBody: $('[data-settlement-detail-body]'),
    disputesButton: $('[data-open-disputes]'), disputesModal: $('[data-disputes-modal]'), disputesTitle: $('[data-disputes-title]'), disputesForm: $('[data-disputes-window-form]'), disputesWeek: $('[data-disputes-week]'), disputesError: $('[data-disputes-error]'), disputesSummary: $('[data-disputes-summary]'), disputesList: $('[data-disputes-list]')
  };

  const state = { payload: null, previous: null, period: '30', from: '', to: '', search: '', status: 'all', page: 0, sort: '', dir: 1, expanded: new Set(), activeOrder: null, editingOrderId: '', disputePayload: null, disputeLoading: false, channelHover: -1 };
  const PAGE_SIZE = 5;
  const charts = window.GrowthCharts;
  const escapeHtml = (value) => String(value ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const currency = (value) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value || 0));
  const number = (value) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 }).format(Number(value || 0));
  const isoDate = (date) => date.toISOString().slice(0, 10);
  const parseDate = (value) => {
    const raw = String(value || '').trim();
    const normalized = raw.replace(' ', 'T');
    const hasTime = /T\d{2}:\d{2}/.test(normalized);
    const hasZone = /(?:Z|[+-]\d{2}:?\d{2})$/i.test(normalized);
    const date = new Date(hasTime && !hasZone ? `${normalized}Z` : normalized);
    return Number.isNaN(date.getTime()) ? null : date;
  };
  const dateLabel = (value, withTime = false) => {
    const date = parseDate(value);
    if (!date) return '—';
    return new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Jakarta', day: '2-digit', month: 'short', year: 'numeric', ...(withTime ? { hour: '2-digit', minute: '2-digit' } : {}) }).format(date).replace('Sept', 'Sep');
  };
  const statusLabel = (status) => ({ paid: 'Paid', partial: 'Partially paid', unpaid: 'Unpaid', cancelled: 'Cancelled' }[status] || status || 'Unknown');
  const orderStatusLabel = (status) => String(status || 'Unknown').toLowerCase().replace(/^is_/, '').replace(/_/g, ' ').replace(/\b\w/g, (character) => character.toUpperCase());
  const orderCountLabel = (value) => `${number(value)} ${Number(value) === 1 ? 'order' : 'orders'}`;
  const fileSize = (value) => {
    const bytes = Math.max(0, Number(value || 0));
    if (bytes < 1024) return `${number(bytes)} B`;
    if (bytes < 1024 * 1024) return `${number(bytes / 1024)} KB`;
    return `${number(bytes / (1024 * 1024))} MB`;
  };

  const requestJson = async (url, options = {}) => {
    const response = await fetch(url, {
      method: options.method || 'GET', credentials: 'same-origin',
      headers: { Accept: 'application/json', ...(options.body ? { 'Content-Type': 'application/json' } : {}) },
      body: options.body ? JSON.stringify(options.body) : undefined
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(payload.error || `HTTP ${response.status}`);
    return payload;
  };

  const setError = (message) => {
    if (!refs.error) return;
    refs.error.hidden = !message;
    refs.error.textContent = message || '';
  };

  const buildUrl = (from = state.from, to = state.to) => {
    const url = new URL(endpoint, window.location.href);
    url.searchParams.set('code', partnerCode);
    if (from) url.searchParams.set('from', from);
    if (to) url.searchParams.set('to', to);
    url.searchParams.set('_ts', String(Date.now()));
    return url.toString();
  };
  // The board's compact Rupiah: one decimal under 100 (Rp 1.5M, Rp 24.6M), none from 100.
  const compactMoney = (value) => {
    const abs = Math.abs(Number(value || 0));
    const unit = (divisor, suffix) => { const x = abs / divisor; return `Rp ${x >= 100 ? Math.round(x) : x.toFixed(1)}${suffix}`; };
    if (abs >= 1e9) return unit(1e9, 'B');
    if (abs >= 1e6) return unit(1e6, 'M');
    if (abs >= 1e3) return `Rp ${Math.round(abs / 1e3)}K`;
    return `Rp ${Math.round(abs)}`;
  };
  const dayMonth = (value) => {
    const date = parseDate(value);
    return date ? new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Jakarta', day: '2-digit', month: 'short' }).format(date).replace('Sept', 'Sep') : '—';
  };
  // The board's timeline stamps: "1 Dec 09.12", Jakarta time.
  const stamp = (value) => {
    const date = parseDate(value);
    if (!date) return '—';
    const part = (options) => new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Jakarta', ...options }).format(date);
    return `${part({ day: 'numeric', month: 'short' }).replace('Sept', 'Sep')} ${part({ hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).replace(':', '.')}`;
  };
  const partnerName = () => state.payload?.partner?.name || partnerCode || 'Partner';
  const closeIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>';
  // Rupiah typed into a text field: digits only, grouped the id-ID way (1.495.200).
  const groupDigits = (value) => { const digits = String(value ?? '').replace(/\D/g, '').replace(/^0+(?=\d)/, ''); return digits ? Number(digits).toLocaleString('id-ID') : ''; };
  const plural = (count, word) => `${number(count)} ${word}${Number(count) === 1 ? '' : 's'}`;
  const periodWords = () => ({ 30: 'last 30 days', 90: 'last 90 days', ytd: 'this year', all: 'all time' }[state.period] || 'this period');

  const visibleOrders = () => (state.payload?.orders || []).filter((order) => {
    if (state.status !== 'all' && order.payment_status !== state.status) return false;
    const term = state.search.trim().toLowerCase();
    if (!term) return true;
    const items = Array.isArray(order.items) ? order.items : [];
    return [order.id, order.customer_name, order.marketplace_platform, order.status, order.payment_status, ...items.flatMap((item) => [item.sku_code, item.sku_label, item.brand, item.product, item.flavor, item.size])]
      .join(' ').toLowerCase().includes(term);
  });

  const liveOrders = () => (state.payload?.orders || []).filter((order) => order.payment_status !== 'cancelled');

  const renderStats = () => {
    const summary = state.payload?.summary || {};
    const statuses = summary.payment_statuses || {};
    const open = Number(statuses.unpaid || 0) + Number(statuses.partial || 0);
    if (refs.total) refs.total.textContent = compactMoney(summary.order_value);
    const previous = Number(state.previous?.summary?.order_value || 0);
    const change = state.previous && previous > 0 ? Math.round(((Number(summary.order_value || 0) - previous) / previous) * 100) : null;
    if (refs.change) { refs.change.textContent = change === null ? '' : `${change > 0 ? '+' : ''}${change}%`; refs.change.dataset.tone = change > 0 ? 'up' : change < 0 ? 'down' : ''; }
    if (refs.totalMeta) refs.totalMeta.textContent = change === null ? plural(summary.order_count || 0, 'order') : `vs previous ${state.period} days`;
    if (refs.units) refs.units.textContent = number(summary.units);
    if (refs.orderCount) refs.orderCount.textContent = plural(summary.order_count || 0, 'order');
    if (refs.paid) refs.paid.textContent = compactMoney(summary.paid_amount);
    if (refs.outstanding) refs.outstanding.textContent = Number(summary.outstanding_amount) > 0.005 ? `${compactMoney(summary.outstanding_amount)} unpaid · ${plural(open, 'order')}` : 'Every order is paid';
    refs.paidCard?.classList.toggle('is-alert', Number(summary.outstanding_amount) > 0.005);
    if (refs.average) refs.average.textContent = compactMoney(summary.average_order_value);
    if (refs.cancelledCount) refs.cancelledCount.textContent = Number(summary.cancelled_count) ? `${plural(summary.cancelled_count, 'order')} cancelled` : 'None cancelled';
  };

  /* ---------- order value over time: weekly (monthly past four months), paid and unpaid side by side ---------- */
  const weekStart = (date) => {
    const local = new Date(new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit' }).format(date) + 'T00:00:00Z');
    local.setUTCDate(local.getUTCDate() - ((local.getUTCDay() + 6) % 7));
    return local;
  };
  const chartBuckets = () => {
    const orders = liveOrders().filter((order) => parseDate(order.order_timestamp));
    const dates = orders.map((order) => parseDate(order.order_timestamp));
    const first = state.from ? new Date(`${state.from}T00:00:00Z`) : (dates.length ? new Date(Math.min(...dates)) : new Date());
    const last = state.to ? new Date(`${state.to}T00:00:00Z`) : new Date();
    const monthly = (last - first) / 864e5 > 120;
    const keyOf = (date) => (monthly ? new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit' }).format(date) : weekStart(date).toISOString().slice(0, 10));
    const buckets = new Map();
    // Every week (or month) in the range gets a column, even an empty one.
    for (let cursor = monthly ? new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth(), 1)) : weekStart(first); cursor <= last; monthly ? cursor.setUTCMonth(cursor.getUTCMonth() + 1) : cursor.setUTCDate(cursor.getUTCDate() + 7)) {
      const key = monthly ? cursor.toISOString().slice(0, 7) : cursor.toISOString().slice(0, 10);
      buckets.set(key, { key, label: new Intl.DateTimeFormat('en-GB', monthly ? { month: 'short', timeZone: 'UTC' } : { day: 'numeric', month: 'short', timeZone: 'UTC' }).format(cursor).replace('Sept', 'Sep'), paid: 0, unpaid: 0, orders: 0 });
      if (buckets.size > 60) break;
    }
    orders.forEach((order) => {
      const bucket = buckets.get(keyOf(parseDate(order.order_timestamp)));
      if (!bucket) return;
      bucket.paid += Number(order.paid_amount || 0);
      bucket.unpaid += Number(order.outstanding_amount || 0);
      bucket.orders += 1;
    });
    return { monthly, data: [...buckets.values()] };
  };
  const chartLayout = { value: null };
  const drawChart = () => {
    if (!charts || !refs.chart) return;
    const { monthly, data } = chartBuckets();
    if (refs.trendCaption) refs.trendCaption.textContent = `By ${monthly ? 'month' : 'week'}, paid in colour and unpaid in grey`;
    if (refs.chartState) refs.chartState.hidden = data.some((bucket) => bucket.paid || bucket.unpaid);
    chartLayout.value = charts.bars(refs.chart, {
      labels: data.map((bucket) => bucket.label),
      stacks: [
        { label: 'Paid', color: charts.token('--ed-p1'), values: data.map((bucket) => bucket.paid) },
        { label: 'Unpaid', color: charts.token('--ed-p0'), values: data.map((bucket) => bucket.unpaid) }
      ],
      grouped: true,
      ticks: 2,
      format: (value) => (value ? compactMoney(value).replace(/\.0(?=[KMB])/, '') : 'Rp 0'),
      fill: 0.64,
      maxBar: 84
    });
    chartLayout.data = data;
    chartHover?.reset();
  };
  const chartHover = charts && refs.chart ? charts.hover(refs.chart.parentElement, refs.chart, () => chartLayout.value, (index) => {
    const bucket = chartLayout.data?.[index];
    if (!bucket) return null;
    return { title: chartLayout.value && chartLayout.data.length && /^\d{4}-\d{2}$/.test(bucket.key) ? bucket.label : `Week of ${bucket.label}`, rows: [
      { color: charts.token('--ed-p1'), label: 'Paid', value: currency(bucket.paid) },
      { color: charts.token('--ed-p0'), label: 'Unpaid', value: currency(bucket.unpaid) },
      { label: plural(bucket.orders, 'order'), value: currency(bucket.paid + bucket.unpaid), total: true }
    ] };
  }) : null;
  const chart = charts && refs.chart ? charts.mount(refs.chart, drawChart) : null;
  const renderChart = () => chart?.draw();

  /* ---------- where they sell (donut with hover) and top products ---------- */
  const DONUT_C = 2 * Math.PI * 46;
  const channelRows = () => {
    const totals = new Map();
    liveOrders().forEach((order) => {
      const name = String(order.marketplace_platform || 'Unassigned').trim() || 'Unassigned';
      totals.set(name, (totals.get(name) || 0) + Number(order.order_total || 0));
    });
    const sorted = [...totals.entries()].sort((a, b) => b[1] - a[1]);
    const total = sorted.reduce((sum, [, value]) => sum + value, 0);
    const top = sorted.slice(0, 3);
    const rest = sorted.slice(3).reduce((sum, [, value]) => sum + value, 0);
    const rows = top.map(([label, value], i) => ({ label, value, color: `var(--ed-p${i + 1})` }));
    if (rest > 0) rows.push({ label: 'Others', value: rest, color: 'var(--ed-p0)' });
    return rows.map((row) => ({ ...row, share: total ? Math.round((row.value / total) * 100) : 0 }));
  };
  const renderChannels = () => {
    if (!refs.channels) return;
    const rows = channelRows();
    if (!rows.length) { refs.channels.innerHTML = '<p class="partner-sales-empty">No orders in this period.</p>'; return; }
    const hover = state.channelHover;
    let offset = 0;
    const gap = rows.length > 1 ? 1.6 : 0;
    const arcs = rows.map((row, i) => {
      const total = rows.reduce((sum, r) => sum + r.value, 0);
      const length = total ? (row.value / total) * DONUT_C : 0;
      const dash = Math.max(0, length - gap);
      const arc = `<circle cx="60" cy="60" r="46" data-channel="${i}" style="stroke:${row.color};stroke-width:${hover === i ? 18 : 14};stroke-dasharray:${dash.toFixed(2)} ${(DONUT_C - dash).toFixed(2)};stroke-dashoffset:${(-offset).toFixed(2)};opacity:${hover === -1 || hover === i ? 1 : 0.35}"></circle>`;
      offset += length;
      return arc;
    }).join('');
    const center = rows[hover >= 0 ? hover : 0];
    refs.channels.innerHTML = `
      <div class="g-donut-box" data-channel-ring>
        <svg class="g-donut-svg" viewBox="0 0 120 120" role="img" aria-label="Order value by channel"><circle cx="60" cy="60" r="46" class="g-donut-track"></circle>${arcs}</svg>
        <div class="g-donut-center" aria-hidden="true"><strong>${center.share}%</strong><small>${escapeHtml(center.label)}</small></div>
      </div>
      <ul class="g-donut-legend">${rows.map((row, i) => `<li class="g-donut-row${hover === i ? ' is-active' : ''}" data-channel="${i}"><i style="background:${row.color}"></i><span>${escapeHtml(row.label)}</span><strong>${row.share}%</strong></li>`).join('')}</ul>`;
  };
  refs.channels?.addEventListener('pointerover', (event) => {
    const node = event.target.closest('[data-channel]');
    const index = node ? Number(node.dataset.channel) : -1;
    if (node && index !== state.channelHover) { state.channelHover = index; renderChannels(); }
  });
  refs.channels?.addEventListener('pointerleave', () => { if (state.channelHover !== -1) { state.channelHover = -1; renderChannels(); } });

  const renderBreakdowns = () => {
    const partner = state.payload?.partner || {};
    if (refs.channelsTitle) refs.channelsTitle.textContent = `Where ${partner.code || partner.name || 'they'} sell${partner.code || partner.name ? 's' : ''}`;
    renderChannels();
    const products = new Map();
    liveOrders().forEach((order) => (order.items || []).forEach((item) => {
      const key = String(item.sku_code || item.product || item.sku_label || 'Product');
      const product = products.get(key) || { name: item.sku_label || item.product || key, units: 0 };
      product.units += Number(item.quantity || 0);
      products.set(key, product);
    }));
    const rows = [...products.values()].sort((a, b) => b.units - a.units).slice(0, 5);
    const max = Math.max(1, ...rows.map((row) => row.units));
    if (refs.productsMeta) refs.productsMeta.textContent = `Units, ${periodWords()}`;
    if (refs.products) refs.products.innerHTML = rows.length ? rows.map((row, i) => `<li><span class="g-top-row" title="${escapeHtml(row.name)} · ${number(row.units)} units"><span class="g-top-name">${escapeHtml(row.name)}</span><span class="g-top-bar" aria-hidden="true"><i style="width:${Math.max(3, (row.units / max) * 100)}%"></i></span><b>${number(row.units)}</b></span></li>`).join('') : '<li class="g-top-empty">No products sold in this period.</li>';
  };

  const paymentGroupKey = (payment) => payment.source_type === 'partner_weekly_bill' && payment.source_reference
    ? `partner_weekly_bill:${payment.source_reference}` : `manual:${Number(payment.id || 0)}`;

  const settlementGroups = () => {
    const groups = new Map();
    (state.payload?.payments || []).forEach((payment) => {
      const key = paymentGroupKey(payment);
      if (!groups.has(key)) groups.set(key, {
        key,
        source_type: payment.source_type || 'manual',
        reference: payment.source_reference || payment.reference_no || '',
        payment_date: payment.payment_date || '',
        submitted_at: payment.submitted_at || '',
        confirmed_at: payment.confirmed_at || payment.created_at || '',
        payment_method: payment.payment_method || 'Payment',
        proof: payment.proof || null,
        accounting_transaction_id: Number(payment.accounting_transaction_id || 0),
        amount: 0,
        payments: [],
      });
      const group = groups.get(key);
      group.amount += Number(payment.amount || 0);
      group.payments.push(payment);
      if (!group.proof && payment.proof) group.proof = payment.proof;
    });
    return [...groups.values()].sort((left, right) => String(right.confirmed_at || right.payment_date).localeCompare(String(left.confirmed_at || left.payment_date)));
  };

  // Recent settlements: one row per settlement (a confirmed bill or a recorded payment), newest first.
  // A confirmed bill is named by its billing period (the month, or the week of its first order);
  // a payment recorded by hand is named by its order.
  const settlementPeriod = (settlement) => {
    if (settlement.source_type !== 'partner_weekly_bill') return settlement.payments[0]?.order_id || 'Order payment';
    const orders = new Map((state.payload?.orders || []).map((order) => [order.id, order]));
    const dates = settlement.payments.map((payment) => parseDate(orders.get(payment.order_id)?.order_timestamp)).filter(Boolean);
    if (!dates.length) return settlement.reference ? `Bill ${settlement.reference}` : 'Partner bill';
    const first = new Date(Math.min(...dates));
    if (state.payload?.partner?.billing_period_type === 'calendar_month') return new Intl.DateTimeFormat('en-GB', { month: 'long', year: 'numeric', timeZone: 'Asia/Jakarta' }).format(first);
    return `Week of ${new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC' }).format(weekStart(first)).replace('Sept', 'Sep')}`;
  };
  const renderPayments = () => {
    if (!refs.payments) return;
    const settlements = settlementGroups();
    refs.payments.innerHTML = settlements.length ? settlements.slice(0, 3).map((settlement, index) => `<tr class="is-clickable" data-settlement-open="${escapeHtml(settlement.key)}" tabindex="0" role="button" aria-label="Open settlement ${escapeHtml(settlementPeriod(settlement))}" style="animation-delay:${index * 20}ms">
        <td><span class="g-cell-wrap">${escapeHtml(settlementPeriod(settlement))}</span></td>
        <td class="is-num">${currency(settlement.amount)}</td>
        <td class="g-cell-mono">${escapeHtml(dayMonth(settlement.confirmed_at || settlement.payment_date))}</td>
      </tr>`).join('') : '<tr class="g-empty-row"><td colspan="3"><div class="g-table-empty"><strong>No payments yet</strong><span>Settlements show here once a bill is paid.</span></div></td></tr>';
    // "Paid within N days on average": order date to payment date, over every settled order.
    const orders = new Map((state.payload?.orders || []).map((order) => [order.id, order]));
    const gaps = (state.payload?.payments || []).map((payment) => {
      const order = orders.get(payment.order_id);
      const placed = parseDate(order?.order_timestamp);
      const paid = parseDate(payment.confirmed_at || payment.payment_date);
      return placed && paid ? Math.max(0, (paid - placed) / 864e5) : null;
    }).filter((value) => value !== null);
    if (refs.paymentsFoot) refs.paymentsFoot.textContent = gaps.length ? `Paid within ${plural(Math.round(gaps.reduce((sum, value) => sum + value, 0) / gaps.length), 'day')} on average` : '';
  };

  const itemUnitPrice = (order, item) => {
    const quantity = Math.max(1, Number(item.quantity || 1));
    const direct = item.unit_revenue ?? item.partner_price ?? item.partner_unit_price;
    if (direct !== undefined && direct !== null && Number.isFinite(Number(direct))) return Math.max(0, Number(direct));
    if (Number.isFinite(Number(item.line_revenue))) return Math.max(0, Number(item.line_revenue) / quantity);
    return Math.max(0, Number(order.order_total || 0) / Math.max(1, Number(order.units || quantity)));
  };

  const itemRows = (order, editing = false) => (order.items || []).map((item, lineIndex) => {
    const quantity = Number(item.quantity || 0);
    const unitPrice = itemUnitPrice(order, item);
    const line = Number(item.line_revenue ?? (unitPrice * quantity));
    return `<div class="partner-sales-item-row ${editing ? 'is-editing' : ''}"><div><strong>${escapeHtml(item.product || item.sku_label || item.sku_code || 'Product')}</strong><small>${escapeHtml([item.sku_code, item.flavor, item.size].filter(Boolean).join(' · '))}</small></div><span>${number(quantity)} units</span>${editing
      ? `<label class="partner-sales-price-editor"><small>Unit price</small><span><i>Rp</i><input type="number" min="0" max="1000000000000" step="1" value="${Math.round(unitPrice)}" data-order-price-input data-line-index="${lineIndex}" required></span></label>`
      : `<span>${currency(line)}</span>`}</div>`;
  }).join('');

  const paymentRows = (order) => order.payments?.length ? order.payments.map((payment) => `<button type="button" class="partner-sales-order-payment" data-settlement-open="${escapeHtml(paymentGroupKey(payment))}"><span>${escapeHtml(dateLabel(payment.confirmed_at || payment.payment_date, payment.source_type === 'partner_weekly_bill'))}</span><strong>${currency(payment.amount)}</strong><small>${escapeHtml([payment.payment_method, payment.reference_no].filter(Boolean).join(' · ') || 'Payment')}${payment.proof?.url ? ' · View proof' : ''}</small></button>`).join('') : '<p class="partner-sales-empty">No settlements recorded for this order.</p>';

  const PAY_PILL = { paid: ['Paid', 'is-good'], partial: ['Part paid', 'is-info'], unpaid: ['Unpaid', 'is-warn'], cancelled: ['Cancelled', ''] };
  const itemsText = (order) => {
    const items = order.items || [];
    if (items.length === 1) return `${number(items[0].quantity || 0)} × ${items[0].sku_label || items[0].product || items[0].sku_code || 'Product'}`;
    return `${plural(order.units || 0, 'item')}, ${number(items.length)} SKUs`;
  };
  const sortedOrders = () => {
    const orders = visibleOrders();
    if (!state.sort) return orders;
    const key = (order) => ({ id: order.id, date: String(order.order_timestamp || ''), items: Number(order.units || 0), value: Number(order.order_total || 0), payment: ['unpaid', 'partial', 'paid', 'cancelled'].indexOf(order.payment_status) }[state.sort]);
    const text = state.sort === 'id';
    return [...orders].sort((a, b) => {
      const x = key(a); const y = key(b);
      return (text ? String(x).localeCompare(String(y)) : (y > x ? 1 : y < x ? -1 : 0)) * (state.sort === 'payment' ? -state.dir : state.dir);
    });
  };
  const orderDetail = (order) => {
    const editing = state.editingOrderId === order.id;
    const canPay = !['paid', 'cancelled'].includes(order.payment_status) && Number(order.outstanding_amount || 0) > 0;
    const cancelled = order.payment_status === 'cancelled';
    return `<tr class="g-detail-row"><td colspan="5"><div class="partner-sales-order-detail" data-order-id="${escapeHtml(order.id)}">
      <section class="partner-sales-line-items"><header><span>Line items</span><div class="partner-sales-price-actions"><strong>${currency(order.order_total)}</strong>${!cancelled ? (editing ? `<button type="button" data-cancel-order-prices="${escapeHtml(order.id)}">Cancel</button><button type="button" class="is-save" data-save-order-prices="${escapeHtml(order.id)}">Save prices</button>` : `<button type="button" data-edit-order-prices="${escapeHtml(order.id)}">Edit prices</button>`) : ''}</div></header>${itemRows(order, editing)}${editing ? '<p class="admin-form-error partner-sales-price-error" data-order-price-error hidden></p>' : ''}</section>
      <section><header><span>Payment activity</span><strong>${currency(order.paid_amount)} paid</strong></header>${paymentRows(order)}</section>
      <aside><dl><div><dt>Channel</dt><dd>${escapeHtml(order.marketplace_platform || 'Unassigned')}${order.customer_name ? ` · ${escapeHtml(order.customer_name)}` : ''}</dd></div><div><dt>Order status</dt><dd>${escapeHtml(orderStatusLabel(order.status))}</dd></div><div><dt>Outstanding</dt><dd>${currency(order.outstanding_amount)}</dd></div><div><dt>Last updated</dt><dd>${escapeHtml(dateLabel(order.updated_at, true))}</dd></div></dl>${order.notes ? `<p>${escapeHtml(order.notes)}</p>` : ''}${canPay ? `<button type="button" class="ed-btn is-primary" data-record-payment="${escapeHtml(order.id)}">Record payment</button>` : '<small>No payment action needed.</small>'}</aside>
    </div></td></tr>`;
  };
  const renderOrders = () => {
    if (!refs.orders) return;
    const orders = sortedOrders();
    const pages = Math.max(1, Math.ceil(orders.length / PAGE_SIZE));
    state.page = Math.min(state.page, pages - 1);
    const shown = orders.slice(state.page * PAGE_SIZE, state.page * PAGE_SIZE + PAGE_SIZE);
    if (refs.ledgerCount) refs.ledgerCount.textContent = `${number(shown.length)} of ${plural(state.payload?.orders?.length || 0, 'order')}`;
    if (refs.pager) {
      refs.pager.hidden = pages < 2;
      if (refs.pageText) refs.pageText.textContent = `${state.page + 1} / ${pages}`;
      refs.pager.querySelector('[data-sales-page="-1"]').disabled = state.page === 0;
      refs.pager.querySelector('[data-sales-page="1"]').disabled = state.page >= pages - 1;
    }
    refs.head?.querySelectorAll('th').forEach((th) => {
      const key = th.querySelector('[data-sort]')?.dataset.sort;
      th.setAttribute('aria-sort', key && key === state.sort ? ((state.dir > 0) === (key === 'id') ? 'ascending' : 'descending') : 'none');
    });
    if (!shown.length) {
      const term = state.search.trim();
      refs.orders.innerHTML = `<tr class="g-empty-row"><td colspan="5"><div class="g-table-empty"><strong>${term ? `Nothing matches “${escapeHtml(term)}”` : 'No orders in this period'}</strong><span>${term ? 'Try an order ID, customer name or SKU.' : 'Pick a longer period to see older orders.'}</span></div></td></tr>`;
      return;
    }
    refs.orders.innerHTML = shown.map((order, index) => {
      const expanded = state.expanded.has(order.id);
      const [label, tone] = PAY_PILL[order.payment_status] || [statusLabel(order.payment_status), ''];
      return `<tr class="partner-sales-order ${expanded ? 'is-expanded' : ''} ${order.payment_status === 'cancelled' ? 'is-cancelled' : ''}" style="animation-delay:${index * 20}ms">
        <td><button type="button" class="g-row-link g-mono-link" data-toggle-order="${escapeHtml(order.id)}" aria-expanded="${expanded}">${escapeHtml(order.id)}</button></td>
        <td class="g-cell-mono" data-label="Date">${escapeHtml(dayMonth(order.order_timestamp))}</td>
        <td data-label="Items"><span class="g-cell-wrap">${escapeHtml(itemsText(order))}</span></td>
        <td class="is-num" data-label="Value">${currency(order.order_total)}</td>
        <td><span class="ed-pill ${tone}">${escapeHtml(label)}</span></td>
      </tr>${expanded ? orderDetail(order) : ''}`;
    }).join('');
  };

  const disputeUrl = (periodStart = '') => {
    const url = new URL(disputesEndpoint, window.location.href);
    url.searchParams.set('action', 'dispute_history');
    url.searchParams.set('partner_code', partnerCode);
    if (periodStart) url.searchParams.set('period_start', periodStart);
    url.searchParams.set('_ts', String(Date.now()));
    return url.toString();
  };

  const disputeStatusLabel = (status) => ({ pending: 'Under review', accepted: 'Accepted', rejected: 'Rejected' }[status] || 'Resolved');

  const renderDisputeWindows = (history) => {
    const windows = Array.isArray(history?.windows) ? history.windows : [];
    const selectedStart = history?.window?.period_start || windows[0]?.period_start || '';
    if (refs.disputesWeek) {
      refs.disputesWeek.innerHTML = windows.length ? windows.map((window) => {
        const count = Number(window.dispute_count || 0);
        const detail = `${count} ${count === 1 ? 'dispute' : 'disputes'}${Number(window.pending_count || 0) ? ` · ${number(window.pending_count)} open` : ''}`;
        return `<option value="${escapeHtml(window.period_start)}" title="${escapeHtml(detail)}" ${window.period_start === selectedStart ? 'selected' : ''}>${escapeHtml(window.period_label)}${Number(window.pending_count || 0) ? ' · open' : ''}</option>`;
      }).join('') : '<option value="">No billing weeks yet</option>';
      refs.disputesWeek.disabled = !windows.length;
    }
  };

  // One dispute, as the board draws it: what it is, its status, the orders, the conversation and the evidence.
  const disputeTone = (status) => ({ accepted: 'is-good-text', rejected: 'is-bad-text' }[status] || 'is-warn-text');
  const disputeMessageMarkup = (message) => {
    const side = message.side === 'partner' ? 'partner' : 'finance';
    return `<div class="psd-msg is-${side}">${escapeHtml(message.body || 'No message supplied.')}<small>${escapeHtml(message.author || (side === 'finance' ? 'Jenang Gemi Finance' : 'Partner'))} · ${escapeHtml(dayMonth(message.created_at).replace(/^0/, ''))}</small></div>`;
  };
  // Every attached screenshot or document opens full size in a new tab.
  const disputeAttachmentMarkup = (attachment, dispute) => {
    const isImage = String(attachment.mime_type || '').startsWith('image/');
    const label = `${attachment.label || 'Attachment'} · ${attachment.name || 'file'}`;
    return `<a href="${escapeHtml(attachment.url)}" target="_blank" rel="noopener" class="psd-thumb${isImage ? '' : ' is-doc'}" title="${escapeHtml(label)}" aria-label="Open ${escapeHtml(label)} for ${escapeHtml(dispute.dispute_key || 'dispute')}">${isImage ? `<img src="${escapeHtml(attachment.url)}" alt="" loading="lazy">` : '<b>PDF</b>'}</a>`;
  };
  const disputeCardMarkup = (dispute) => {
    const status = ['pending', 'accepted', 'rejected'].includes(dispute.status) ? dispute.status : 'pending';
    const items = Array.isArray(dispute.items) ? dispute.items : [];
    const messages = Array.isArray(dispute.messages) ? dispute.messages : [];
    const evidence = dispute.evidence && typeof dispute.evidence === 'object' && dispute.evidence.url ? dispute.evidence : null;
    const attachments = Array.isArray(dispute.attachments) && dispute.attachments.length
      ? dispute.attachments
      : (evidence ? [{ ...evidence, label: 'Finance evidence', created_at: dispute.resolved_at }] : []);
    const meta = [items.map((item) => item.order_id).filter(Boolean).join(', '), items.map((item) => item.description).filter(Boolean).join(', '), currency(dispute.amount)].filter(Boolean).join(' · ');
    return `<article class="psd-dispute">
      <span class="psd-dispute-head"><strong>${escapeHtml(dispute.dispute_key || `Dispute #${dispute.id || ''}`)}</strong><span class="${disputeTone(status)}">${escapeHtml(disputeStatusLabel(status))}</span></span>
      <span class="psd-dispute-meta">${escapeHtml(meta)}</span>
      ${messages.length ? `<div class="psd-thread">${messages.map(disputeMessageMarkup).join('')}</div>` : ''}
      ${attachments.length ? `<div class="psd-evidence" aria-label="Attachments">${attachments.map((attachment) => disputeAttachmentMarkup(attachment, dispute)).join('')}</div>` : ''}
    </article>`;
  };

  const renderDisputeHistory = (history) => {
    const statuses = history?.summary?.statuses || {};
    const disputes = Array.isArray(history?.disputes) ? history.disputes : [];
    const windows = Array.isArray(history?.windows) ? history.windows : [];
    if (refs.disputesSummary) refs.disputesSummary.innerHTML = windows.length ? [['Accepted', statuses.accepted, 'is-good-text'], ['Rejected', statuses.rejected, ''], ['Open', Number(statuses.pending || 0) + Number(statuses.open || 0), 'is-warn-text']]
      .map(([label, count, tone]) => `<span>${label}<b class="${tone}">${number(count || 0)}</b></span>`).join('') : '';
    if (refs.disputesList) refs.disputesList.innerHTML = !windows.length
      ? '<div class="g-table-empty"><strong>No billing weeks yet</strong><span>Disputes show here once this partner has a weekly bill.</span></div>'
      : (disputes.length ? disputes.map(disputeCardMarkup).join('') : '<div class="g-table-empty"><strong>No disputes this week</strong><span>Choose another week to keep reviewing.</span></div>');
  };

  const loadDisputes = async (periodStart = '') => {
    if (state.disputeLoading) return null;
    state.disputeLoading = true;
    if (refs.disputesError) refs.disputesError.hidden = true;
    try {
      const payload = await requestJson(disputeUrl(periodStart));
      state.disputePayload = payload.history || { windows: payload.windows || [] };
      renderDisputeWindows(state.disputePayload);
      return state.disputePayload;
    } catch (error) {
      if (refs.disputesError) {
        refs.disputesError.textContent = error.message || 'Unable to load dispute history.';
        refs.disputesError.hidden = false;
      }
      return null;
    } finally {
      state.disputeLoading = false;
    }
  };

  // The board opens straight on the latest week with disputes; the week picker in the head switches weeks.
  const openDisputes = async () => {
    if (!refs.disputesModal) return;
    refs.disputesModal.hidden = false;
    document.body.classList.add('partner-disputes-open');
    if (refs.disputesTitle) refs.disputesTitle.textContent = `Disputes · ${partnerName()}`;
    if (refs.disputesError) refs.disputesError.hidden = true;
    if (refs.disputesWeek) {
      refs.disputesWeek.disabled = true;
      refs.disputesWeek.innerHTML = '<option value="">Loading weeks…</option>';
    }
    if (refs.disputesSummary) refs.disputesSummary.innerHTML = '';
    if (refs.disputesList) refs.disputesList.innerHTML = '<span class="ed-skel g-skel-line"></span><span class="ed-skel g-skel-line"></span>';
    state.disputePayload = null;
    const history = await loadDisputes();
    if (history) renderDisputeHistory(history);
    refs.disputesWeek?.focus();
  };

  const closeDisputes = () => {
    if (refs.disputesModal) refs.disputesModal.hidden = true;
    document.body.classList.remove('partner-disputes-open');
    refs.disputesButton?.focus();
  };

  const rangeText = () => {
    const fmt = (date, year) => new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', ...(year ? { year: 'numeric' } : {}), timeZone: 'UTC' }).format(date).replace('Sept', 'Sep');
    const to = state.to ? new Date(`${state.to}T00:00:00Z`) : new Date();
    if (state.from) return `${fmt(new Date(`${state.from}T00:00:00Z`), false)} to ${fmt(to, true)}`;
    const dates = (state.payload?.orders || []).map((order) => parseDate(order.order_timestamp)).filter(Boolean);
    return dates.length ? `${fmt(new Date(Math.min(...dates)), true)} to ${fmt(to, true)}` : 'No orders yet';
  };
  const render = () => {
    const payload = state.payload || {};
    const partner = payload.partner || {};
    if (refs.name) refs.name.textContent = partner.name || 'Partner';
    if (refs.code) refs.code.textContent = partner.name || partner.code || partnerCode;
    document.querySelectorAll('[data-sales-settings-link]').forEach((link) => { link.href = `../partner-profile/?code=${encodeURIComponent(partner.code || partnerCode)}`; });
    if (refs.range) refs.range.textContent = rangeText();
    if (refs.limitNote) refs.limitNote.hidden = !payload.source?.orders_limited;
    renderStats(); renderChart(); renderBreakdowns(); renderPayments(); renderOrders();
  };

  const jakartaDay = (date) => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit' }).format(date);
  const load = async () => {
    setError('');
    if (refs.loading && !state.payload) refs.loading.hidden = false;
    try {
      // 30 and 90 days also load the window before, for the change on Order value.
      const days = Number(state.period);
      let previousRequest = Promise.resolve(null);
      if (days && state.from) {
        const start = new Date(`${state.from}T00:00:00Z`);
        const prevTo = new Date(start.getTime() - 864e5);
        const prevFrom = new Date(start.getTime() - days * 864e5);
        previousRequest = requestJson(buildUrl(isoDate(prevFrom), isoDate(prevTo))).catch(() => null);
      }
      const [payload, previous] = await Promise.all([requestJson(buildUrl()), previousRequest]);
      state.payload = payload;
      state.previous = previous;
      state.page = 0;
      render();
      if (refs.content) refs.content.hidden = false;
      chart?.draw();
    } catch (error) {
      setError(error.message || 'Unable to load partner sales.');
    } finally {
      if (refs.loading) refs.loading.hidden = true;
    }
  };

  const setPeriod = (period) => {
    const today = new Date(`${jakartaDay(new Date())}T00:00:00Z`);
    state.period = period;
    state.to = period === 'all' ? '' : isoDate(today);
    if (period === 'all') state.from = '';
    else if (period === 'ytd') state.from = `${today.getUTCFullYear()}-01-01`;
    else state.from = isoDate(new Date(today.getTime() - (Number(period) - 1) * 864e5));
    document.querySelectorAll('[data-sales-period]').forEach((button) => {
      button.classList.toggle('is-active', button.dataset.salesPeriod === period);
      button.setAttribute('aria-pressed', String(button.dataset.salesPeriod === period));
    });
    load();
  };

  const openPaymentModal = (orderId) => {
    const order = state.payload?.orders?.find((candidate) => candidate.id === orderId);
    if (!order || !refs.paymentModal || !(refs.paymentForm instanceof HTMLFormElement)) return;
    state.activeOrder = order;
    refs.paymentForm.reset();
    refs.paymentForm.elements.order_id.value = order.id;
    refs.paymentForm.elements.amount.value = groupDigits(Math.round(Number(order.outstanding_amount || 0)));
    refs.paymentForm.elements.payment_date.value = isoDate(new Date());
    if (refs.paymentHeading) refs.paymentHeading.textContent = `Record payment · ${partnerName()}`;
    if (refs.paymentBalance) refs.paymentBalance.textContent = currency(order.outstanding_amount);
    if (refs.paymentTitle) refs.paymentTitle.textContent = order.id;
    if (refs.paymentError) refs.paymentError.hidden = true;
    refs.paymentModal.hidden = false;
    refs.paymentForm.elements.amount.focus();
  };

  const closePaymentModal = () => { if (refs.paymentModal) refs.paymentModal.hidden = true; state.activeOrder = null; };
  const closeSettlementDetail = () => {
    if (refs.settlementModal) refs.settlementModal.hidden = true;
    document.body.classList.remove('partner-settlement-open');
  };
  // The board's settlement: amount and status, the proof beside its timeline, the orders it paid, and the
  // accounting record. A payment typed in by hand can still be removed here.
  const openSettlementDetail = (key) => {
    const settlement = settlementGroups().find((candidate) => candidate.key === key);
    if (!settlement || !refs.settlementModal || !refs.settlementBody) return;
    const automatic = settlement.source_type === 'partner_weekly_bill';
    const proof = settlement.proof || null;
    const isPdf = proof?.mime_type === 'application/pdf';
    const proofMarkup = proof?.url
      ? `<a class="psd-proof${isPdf ? ' is-doc' : ''}" href="${escapeHtml(proof.url)}" target="_blank" rel="noopener" title="Open original · ${escapeHtml(proof.name || 'Payment proof')}${proof.size_bytes ? ` · ${escapeHtml(fileSize(proof.size_bytes))}` : ''}" aria-label="Open the original payment proof">${isPdf ? '<b>PDF</b>' : `<img src="${escapeHtml(proof.url)}" alt="">`}</a>`
      : '<span class="psd-proof is-empty" role="img" aria-label="No proof attached" title="No proof attached"><svg viewBox="0 0 56 80" aria-hidden="true"><rect x="1" y="1" width="54" height="78" rx="6"/><rect x="8" y="10" width="26" height="5" rx="2.5"/><rect x="8" y="22" width="40" height="12" rx="3"/><rect x="8" y="42" width="30" height="4" rx="2"/><rect x="8" y="51" width="36" height="4" rx="2"/></svg></span>';
    const steps = automatic
      ? [[`Proof submitted by ${partnerName()}`, settlement.submitted_at], ['Confirmed by finance', settlement.confirmed_at], ['Orders marked paid', settlement.confirmed_at]].concat(settlement.accounting_transaction_id ? [['Posted to Accounting', settlement.confirmed_at]] : [])
      : [['Payment recorded', settlement.payment_date], ['Entered in Partner Sales', settlement.confirmed_at], [settlement.payments.length === 1 ? 'Order marked paid' : 'Orders marked paid', settlement.confirmed_at]];
    const shown = settlement.payments.slice(0, settlement.payments.length > 4 ? 3 : 4);
    const rest = settlement.payments.slice(shown.length);
    const rows = shown.map((payment) => `<div class="psd-row"><span>${escapeHtml(payment.order_id || 'Order')}</span><span>${currency(payment.amount)}</span></div>`).join('')
      + (rest.length ? `<div class="psd-row"><span>+ ${number(rest.length)} earlier ${rest.length === 1 ? 'order' : 'orders'}</span><span>${currency(rest.reduce((sum, payment) => sum + Number(payment.amount || 0), 0))}</span></div>` : '');
    refs.settlementBody.innerHTML = `
      <div class="ps-dialog-head">
        <div><h2 id="settlement-detail-title">Settlement · ${currency(settlement.amount)}</h2><p>${escapeHtml([partnerName(), settlementPeriod(settlement), String(settlement.payment_method || '').toLowerCase()].filter(Boolean).join(' · '))}</p></div>
        <span class="ed-pill ${automatic ? 'is-good' : 'is-muted'}">${automatic ? 'Confirmed' : 'Recorded'}</span>
        <button type="button" class="g-icon-close" data-close-settlement-detail aria-label="Close settlement breakdown">${closeIcon}</button>
      </div>
      <div class="psd-proof-grid">${proofMarkup}<ol class="ps-timeline">${steps.map(([label, when], index) => `<li><i${index === steps.length - 1 ? ' class="is-done"' : ''}></i><span>${escapeHtml(label)}<small class="g-mono">${escapeHtml(stamp(when))}</small></span></li>`).join('')}</ol></div>
      <div class="psd-rows"><span class="ps-lab">What was updated · ${escapeHtml(orderCountLabel(settlement.payments.length))} marked paid</span>${rows}</div>
      <div class="psd-bar">${automatic && settlement.accounting_transaction_id ? `Accounting transaction<b class="g-mono">#${escapeHtml(settlement.accounting_transaction_id)}</b>` : `Accounting<b>${automatic ? 'Cash received, orders marked paid' : 'Order balance updated by hand'}</b>`}</div>
      ${automatic ? '' : `<div class="g-dialog-foot"><button type="button" class="ed-btn is-danger" data-void-payment="${Number(settlement.payments[0]?.id || 0)}">Remove payment</button></div>`}`;
    refs.settlementModal.hidden = false;
    document.body.classList.add('partner-settlement-open');
    refs.settlementModal.querySelector('[data-close-settlement-detail]')?.focus();
  };
  // The shared toast (admin-chrome.js, Dialogs board).
  const showToast = (title = 'Payment recorded', message = 'The order balance is up to date.') => {
    window.edToast?.({ title, message });
  };

  document.querySelectorAll('[data-sales-period]').forEach((button) => button.addEventListener('click', () => setPeriod(button.dataset.salesPeriod || 'all')));
  refs.search?.addEventListener('input', () => { state.search = refs.search.value || ''; state.page = 0; renderOrders(); });
  refs.statusFilter?.addEventListener('change', () => { state.status = refs.statusFilter.value || 'all'; state.page = 0; renderOrders(); });
  refs.pager?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-sales-page]');
    if (!button || button.disabled) return;
    state.page += Number(button.dataset.salesPage);
    renderOrders();
  });
  refs.head?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-sort]');
    if (!button) return;
    state.dir = state.sort === button.dataset.sort ? -state.dir : 1;
    state.sort = button.dataset.sort;
    state.page = 0;
    renderOrders();
  });
  // Export every order that matches the search and payment filter, with full Rupiah values.
  $('[data-sales-export]')?.addEventListener('click', () => {
    const cell = (value) => `"${String(value ?? '').replace(/"/g, '""')}"`;
    const rows = [['Order', 'Date', 'Channel', 'Customer', 'Items', 'Units', 'Value', 'Paid', 'Outstanding', 'Payment']].concat(sortedOrders().map((order) => [order.id, String(order.order_timestamp || '').slice(0, 10), order.marketplace_platform || '', order.customer_name || '', itemsText(order), Number(order.units || 0), Math.round(Number(order.order_total || 0)), Math.round(Number(order.paid_amount || 0)), Math.round(Number(order.outstanding_amount || 0)), statusLabel(order.payment_status)]));
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob([rows.map((row) => row.map(cell).join(',')).join('\n')], { type: 'text/csv;charset=utf-8' }));
    link.download = `${partnerCode || 'partner'}-sales-${state.from || 'all'}-${state.to || 'today'}.csv`;
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(link.href), 1000);
  });

  refs.orders?.addEventListener('click', (event) => {
    const settlementButton = event.target.closest('[data-settlement-open]');
    if (settlementButton) { openSettlementDetail(settlementButton.dataset.settlementOpen || ''); return; }
    const paymentButton = event.target.closest('[data-record-payment]');
    if (paymentButton) { openPaymentModal(paymentButton.dataset.recordPayment); return; }
    const editPrices = event.target.closest('[data-edit-order-prices]');
    if (editPrices) { state.editingOrderId = editPrices.dataset.editOrderPrices || ''; renderOrders(); return; }
    const cancelPrices = event.target.closest('[data-cancel-order-prices]');
    if (cancelPrices) { state.editingOrderId = ''; renderOrders(); return; }
    const savePrices = event.target.closest('[data-save-order-prices]');
    if (savePrices) {
      const orderId = savePrices.dataset.saveOrderPrices || '';
      const orderNode = savePrices.closest('[data-order-id]');
      const errorNode = orderNode?.querySelector('[data-order-price-error]');
      const priceInputs = Array.from(orderNode?.querySelectorAll('[data-order-price-input]') || []);
      const invalidInput = priceInputs.find((input) => !(input instanceof HTMLInputElement) || !input.checkValidity() || input.value.trim() === '');
      if (invalidInput instanceof HTMLInputElement) { invalidInput.reportValidity(); invalidInput.focus(); return; }
      const prices = priceInputs.map((input) => ({
        line_index: Number(input.dataset.lineIndex || 0), unit_price: Number(input.value)
      }));
      savePrices.disabled = true;
      if (errorNode) errorNode.hidden = true;
      requestJson(endpoint, { method: 'POST', body: { action: 'update_order_prices', partner_code: partnerCode, order_id: orderId, prices } })
        .then(async () => { state.editingOrderId = ''; await load(); showToast('Prices updated', 'The order value and weekly bill now use the saved product prices.'); })
        .catch((error) => {
          savePrices.disabled = false;
          if (errorNode) { errorNode.textContent = error.message || 'Unable to update prices.'; errorNode.hidden = false; }
        });
      return;
    }
    const toggle = event.target.closest('[data-toggle-order]');
    if (!toggle) return;
    const id = toggle.dataset.toggleOrder;
    state.expanded.has(id) ? state.expanded.delete(id) : state.expanded.add(id);
    renderOrders();
  });

  document.querySelectorAll('[data-close-payment-modal]').forEach((button) => button.addEventListener('click', closePaymentModal));
  refs.settlementModal?.addEventListener('click', (event) => { if (event.target.closest('[data-close-settlement-detail]')) closeSettlementDetail(); });
  refs.disputesButton?.addEventListener('click', openDisputes);
  document.querySelectorAll('[data-close-disputes]').forEach((button) => button.addEventListener('click', closeDisputes));
  refs.disputesForm?.addEventListener('submit', (event) => event.preventDefault());
  refs.disputesWeek?.addEventListener('change', async () => {
    const periodStart = refs.disputesWeek?.value || '';
    if (!periodStart) return;
    if (refs.disputesList) refs.disputesList.innerHTML = '<span class="ed-skel g-skel-line"></span>';
    const history = await loadDisputes(periodStart);
    if (history) renderDisputeHistory(history);
  });
  refs.paymentForm?.elements.amount?.addEventListener('input', (event) => {
    const input = event.target;
    const fromEnd = input.value.length - (input.selectionStart ?? input.value.length);
    input.value = groupDigits(input.value);
    const at = Math.max(0, input.value.length - fromEnd);
    input.setSelectionRange?.(at, at);
  });
  refs.paymentForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const formData = new FormData(refs.paymentForm);
    const submit = refs.paymentForm.querySelector('[type="submit"]');
    if (submit) submit.disabled = true;
    if (refs.paymentError) refs.paymentError.hidden = true;
    try {
      await requestJson(endpoint, { method: 'POST', body: { action: 'record_payment', partner_code: partnerCode, order_id: formData.get('order_id'), amount: Number(String(formData.get('amount') || '').replace(/\D/g, '')), payment_date: formData.get('payment_date'), payment_method: formData.get('payment_method'), reference_no: formData.get('reference_no'), notes: formData.get('notes') } });
      closePaymentModal(); await load(); showToast();
    } catch (error) {
      if (refs.paymentError) { refs.paymentError.textContent = error.message || 'Unable to record payment.'; refs.paymentError.hidden = false; }
    } finally { if (submit) submit.disabled = false; }
  });

  refs.payments?.addEventListener('click', (event) => {
    const settlement = event.target.closest('[data-settlement-open]');
    if (settlement) openSettlementDetail(settlement.dataset.settlementOpen || '');
  });
  // A manually recorded payment can be removed from its settlement breakdown (the audit record stays).
  refs.settlementBody?.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-void-payment]');
    if (!button || !window.confirm('Remove this payment from the active settlement history? The audit record will be retained.')) return;
    button.disabled = true;
    try {
      await requestJson(endpoint, { method: 'POST', body: { action: 'void_payment', partner_code: partnerCode, payment_id: Number(button.dataset.voidPayment) } });
      closeSettlementDetail();
      await load();
    } catch (error) { setError(error.message || 'Unable to remove payment.'); button.disabled = false; }
  });
  refs.payments?.addEventListener('keydown', (event) => {
    if (!['Enter', ' '].includes(event.key)) return;
    const settlement = event.target.closest('[data-settlement-open]');
    if (!settlement) return;
    event.preventDefault();
    openSettlementDetail(settlement.dataset.settlementOpen || '');
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && refs.settlementModal && !refs.settlementModal.hidden) { closeSettlementDetail(); return; }
    if (event.key === 'Escape' && refs.disputesModal && !refs.disputesModal.hidden) closeDisputes();
  });

  if (!partnerCode) {
    if (refs.loading) refs.loading.hidden = true;
    setError('Choose a partner profile to view its sales breakdown.');
    return;
  }
  setPeriod('30');
});
