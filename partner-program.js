// Partner program overview (Executive Dashboard 4.0). Read-only: partner sales and unpaid bills come from
// ?action=program_summary on the Partner Sales API (same rows and rules as each partner's Sales page);
// partners, stock orders and the review queue come from their existing APIs.
document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-partner-program]');
  if (!root) return;
  const charts = window.GrowthCharts;
  const $ = (selector) => root.querySelector(selector);
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
  const money = (value) => `Rp ${Math.round(Number(value || 0)).toLocaleString('id-ID')}`;
  // The board's compact Rupiah: one decimal under 100 (Rp 3.0M, Rp 24.6M), none from 100 (Rp 102M).
  const compactMoney = (value) => {
    const abs = Math.abs(Number(value || 0));
    const sign = Number(value) < 0 ? '−' : '';
    const unit = (divisor, suffix) => { const x = abs / divisor; return `${sign}Rp ${x >= 100 ? Math.round(x) : x.toFixed(1)}${suffix}`; };
    if (abs >= 1e9) return unit(1e9, 'B');
    if (abs >= 1e6) return unit(1e6, 'M');
    if (abs >= 1e3) return `${sign}Rp ${Math.round(abs / 1e3)}K`;
    return `${sign}Rp ${Math.round(abs)}`;
  };
  // Chart ticks drop a trailing .0 (Rp 120M, Rp 60M, Rp 0), as the board's axis does.
  const axisMoney = (value) => (value ? compactMoney(value).replace(/\.0(?=[KMB])/, '') : 'Rp 0');
  const PAGE_SIZE = 6;
  const plural = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;
  const monthName = (key, style = 'long') => {
    const [year, month] = String(key || '').split('-').map(Number);
    if (!year || !month) return '';
    return new Intl.DateTimeFormat('en-GB', { month: style, timeZone: 'UTC' }).format(new Date(Date.UTC(year, month - 1, 1)));
  };
  const getJson = async (url) => {
    const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || payload.ok === false) throw new Error(payload.error || `HTTP ${response.status}`);
    return payload;
  };
  const state = { partners: [], summary: null, summaryError: '', search: '', page: 0, sort: '', dir: 1, rows: [] };
  const clock = (value) => {
    if (!value) return '';
    const date = new Date(String(value).includes('T') ? value : `${String(value).replace(' ', 'T')}Z`);
    if (Number.isNaN(date.getTime())) return '';
    const zone = { timeZone: 'Asia/Jakarta' };
    const day = (d) => new Intl.DateTimeFormat('en-CA', { ...zone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(d);
    if (day(date) === day(new Date())) return new Intl.DateTimeFormat('en-GB', { ...zone, hour: '2-digit', minute: '2-digit', hour12: false }).format(date).replace(':', '.');
    return new Intl.DateTimeFormat('en-GB', { ...zone, day: '2-digit', month: 'short' }).format(date).replace('Sept', 'Sep');
  };

  /* ---------- review queue ---------- */
  const needTitle = (event) => ({
    payment: 'Confirm payment',
    dispute: 'Dispute',
    balance_deposit: 'Deposit to review',
    stock_order: 'Stock order to arrange'
  }[event.type] || 'Review');
  const needDetail = (event) => ({
    payment: `Transfer proof uploaded ${clock(event.created_at)}`.trim(),
    dispute: event.summary || event.description || (event.dispute_type === 'price' ? 'Proposed new prices' : `${plural(event.items?.length || 1, 'order')} disputed`),
    balance_deposit: event.status === 'investigating' ? 'Investigation in progress' : 'Top-up proof to check',
    stock_order: `${plural(Number(event.units || event.items?.length || 0), event.units ? 'item' : 'product')}, Store Ops not started`
  }[event.type] || 'Open review');
  const needTone = (event) => (event.type === 'dispute' ? 'is-bad' : event.type === 'stock_order' ? 'is-info' : 'is-warn');
  const needHref = (event) => event.detail_url || `../partner-sales/?code=${encodeURIComponent(event.partner_code || '')}`;

  const renderNeeds = (events, error) => {
    const list = $('[data-program-needs-list]');
    if (error) {
      list.innerHTML = `<div class="g-table-empty is-error"><strong>The review queue could not be loaded</strong><span>${escapeHtml(error)}</span></div>`;
      return;
    }
    const open = events.filter((event) => event.action_required !== false);
    $('[data-program-needs-count]').textContent = open.length ? plural(open.length, 'item') : '';
    if (!open.length) {
      list.innerHTML = '<div class="g-table-empty"><strong>All clear</strong><span>No payments, disputes, deposits or stock orders are waiting.</span></div>';
      return;
    }
    list.innerHTML = open.slice(0, 8).map((event) => `
      <a class="g-need-row" href="${escapeHtml(needHref(event))}">
        <i class="g-dot ${needTone(event)}" aria-hidden="true"></i>
        <span class="g-need-copy"><strong>${escapeHtml(needTitle(event))} · ${escapeHtml(event.partner_name || 'Partner')}</strong><small>${escapeHtml(needDetail(event))}</small></span>
        <span class="g-mono">${escapeHtml(compactMoney(event.amount))}</span>
      </a>`).join('');
  };

  /* ---------- sales and unpaid bills ---------- */
  const renderSummaryKpis = () => {
    const summary = state.summary;
    const changeNode = $('[data-program-month-change]');
    const unpaidCard = $('[data-program-unpaid-card]');
    if (state.summaryError || !summary) {
      $('[data-program-month-sales]').textContent = '–';
      $('[data-program-month-meta]').textContent = state.summaryError ? 'Could not load' : ' ';
      changeNode.textContent = '';
      $('[data-program-unpaid]').textContent = '–';
      $('[data-program-unpaid-meta]').textContent = state.summaryError ? 'Could not load' : ' ';
      unpaidCard.classList.remove('is-alert');
      return;
    }
    const month = summary.this_month || {};
    $('[data-program-month-sales]').textContent = compactMoney(month.order_value);
    const change = month.change_percent;
    changeNode.textContent = change === null || change === undefined ? '' : `${change > 0 ? '+' : ''}${change}%`;
    changeNode.dataset.tone = change > 0 ? 'up' : change < 0 ? 'down' : '';
    $('[data-program-month-meta]').textContent = change === null || change === undefined
      ? `${plural(Number(month.orders || 0), 'order')} in ${monthName(month.key)}`
      : `vs ${monthName(month.previous_key)}`;
    const unpaid = summary.unpaid || {};
    $('[data-program-unpaid]').textContent = compactMoney(unpaid.amount);
    $('[data-program-unpaid-meta]').textContent = Number(unpaid.amount) > 0 ? plural(Number(unpaid.partners || 0), 'partner') : 'Every bill is paid';
    unpaidCard.classList.toggle('is-alert', Number(unpaid.amount) > 0);
  };

  const chartCanvas = $('[data-program-chart]');
  const chartState = $('[data-program-chart-state]');
  const chartLayout = { value: null };
  const shortMonths = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  const renderChart = () => {
    if (!charts || !chartCanvas) return;
    const months = state.summary?.months || [];
    chartState.hidden = Boolean(months.length) && !state.summaryError;
    if (state.summaryError) chartState.textContent = `Could not load: ${state.summaryError}`;
    else if (!state.summary) chartState.textContent = 'Loading…';
    chartLayout.value = charts.bars(chartCanvas, {
      labels: months.length ? months.map((month) => shortMonths[month.month - 1]) : shortMonths,
      stacks: [
        { label: 'Stock partners', color: charts.token('--ed-p1'), values: months.map((month) => Number(month.stock_partner_value || 0)) },
        { label: 'Dropshippers', color: charts.token('--ed-p2'), values: months.map((month) => Number(month.dropshipper_value || 0)) }
      ],
      format: axisMoney,
      ticks: 2,
      labelEvery: 1,
      fill: 0.64,
      maxBar: 40
    });
    chartHover?.reset();
  };
  const chartHover = charts && chartCanvas ? charts.hover(chartCanvas.parentElement, chartCanvas, () => chartLayout.value, (index) => {
    const month = state.summary?.months?.[index];
    if (!month) return null;
    return {
      title: `${monthName(month.key)} ${String(month.key).slice(0, 4)}`,
      rows: [
        { color: charts.token('--ed-p1'), label: 'Stock partners', value: money(month.stock_partner_value) },
        { color: charts.token('--ed-p2'), label: 'Dropshippers', value: money(month.dropshipper_value) },
        { label: `${plural(Number(month.orders || 0), 'order')}`, value: money(month.order_value), total: true }
      ]
    };
  }) : null;
  const chart = charts && chartCanvas ? charts.mount(chartCanvas, renderChart) : null;

  /* ---------- partners table: search, sortable headers, six rows a page, CSV export ---------- */
  const billingLabel = (value) => (value === 'calendar_week' ? 'Weekly' : value === 'calendar_month' ? 'Monthly' : '–');
  const sortValue = (row, key) => (['orders', 'value', 'unpaid'].includes(key) ? Number(row[key] || 0) : String(row[key] || '').toLowerCase());
  const renderPartners = (error) => {
    const body = $('[data-program-partners-table]');
    const pager = $('[data-program-pager]');
    if (error) {
      body.innerHTML = `<tr class="g-empty-row"><td colspan="6"><div class="g-table-empty is-error"><strong>Partners could not be loaded</strong><span>${escapeHtml(error)}</span></div></td></tr>`;
      pager.hidden = true;
      return;
    }
    const term = state.search.trim().toLowerCase();
    const totals = new Map((state.summary?.partners || []).map((row) => [String(row.code).toUpperCase(), row]));
    const directory = new Map(state.partners.map((partner) => [String(partner.code || '').toUpperCase(), partner]));
    const codes = [...new Set([...totals.keys(), ...directory.keys()])].filter(Boolean);
    const rows = codes.map((code) => {
      const partner = directory.get(code) || {};
      const row = totals.get(code) || {};
      return { code, name: partner.name || row.name || code, partnerClass: (partner.partner_class || row.partner_class) === 'A' ? 'A' : 'B', billing: billingLabel(partner.billing_period_type || row.billing_period_type || ''), orders: row.month_orders, value: row.month_order_value, unpaid: row.outstanding_amount };
    }).filter((row) => !term || `${row.name} ${row.code}`.toLowerCase().includes(term))
      .sort((a, b) => (Number(b.value || 0) - Number(a.value || 0)) || (Number(b.unpaid || 0) - Number(a.unpaid || 0)) || a.name.localeCompare(b.name));
    if (state.sort) {
      // First click: numbers largest first, text A to Z; a second click flips it.
      rows.sort((a, b) => {
        const x = sortValue(a, state.sort);
        const y = sortValue(b, state.sort);
        return (typeof x === 'number' ? y - x : String(x).localeCompare(String(y))) * state.dir;
      });
    }
    state.rows = rows;
    const pages = Math.max(1, Math.ceil(rows.length / PAGE_SIZE));
    state.page = Math.min(state.page, pages - 1);
    const shown = rows.slice(state.page * PAGE_SIZE, state.page * PAGE_SIZE + PAGE_SIZE);
    $('[data-program-foot]').textContent = `${shown.length} of ${codes.length} partners`;
    pager.hidden = pages < 2;
    $('[data-program-page-text]').textContent = `${state.page + 1} / ${pages}`;
    pager.querySelector('[data-program-page="-1"]').disabled = state.page === 0;
    pager.querySelector('[data-program-page="1"]').disabled = state.page >= pages - 1;
    root.querySelectorAll('[data-program-head] th').forEach((th) => {
      const key = th.querySelector('[data-sort]')?.dataset.sort;
      const text = !['orders', 'value', 'unpaid'].includes(key);
      th.setAttribute('aria-sort', key && key === state.sort ? ((state.dir > 0) === text ? 'ascending' : 'descending') : 'none');
    });
    if (!rows.length) {
      body.innerHTML = `<tr class="g-empty-row"><td colspan="6"><div class="g-table-empty"><strong>${codes.length ? `Nothing matches “${escapeHtml(state.search.trim())}”` : 'No partners yet'}</strong><span>${codes.length ? 'Try another name or code.' : 'Add the first partner to open their portal.'}</span></div></td></tr>`;
      return;
    }
    const known = Boolean(state.summary) && !state.summaryError;
    body.innerHTML = shown.map((row, index) => `<tr style="animation-delay:${index * 20}ms">
        <td class="g-cell-title"><a class="g-row-link" href="../partner-sales/?code=${encodeURIComponent(row.code)}">${escapeHtml(row.name)}</a><span class="g-cell-sub">${escapeHtml(row.code)}</span></td>
        <td class="g-cell-muted">${row.partnerClass === 'A' ? 'Dropshipper' : 'Stocks products'}</td>
        <td class="is-num" data-label="Orders">${known ? Number(row.orders || 0).toLocaleString('id-ID') : '–'}</td>
        <td class="is-num" data-label="Value">${known ? escapeHtml(compactMoney(row.value)) : '–'}</td>
        <td class="is-num ${known && Number(row.unpaid) > 0 ? 'is-warn-text' : 'g-cell-muted'}" data-label="Unpaid">${known ? escapeHtml(compactMoney(row.unpaid)) : '–'}</td>
        <td class="g-cell-muted">${escapeHtml(row.billing)}</td>
      </tr>`).join('');
  };

  root.querySelector('[data-program-head]')?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-sort]');
    if (!button) return;
    state.dir = state.sort === button.dataset.sort ? -state.dir : 1;
    state.sort = button.dataset.sort;
    state.page = 0;
    renderPartners();
  });
  $('[data-program-pager]')?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-program-page]');
    if (!button || button.disabled) return;
    state.page += Number(button.dataset.programPage);
    renderPartners();
  });
  // Export the filtered, sorted partners (every page) with full Rupiah values.
  $('[data-program-export]')?.addEventListener('click', () => {
    const cell = (value) => `"${String(value ?? '').replace(/"/g, '""')}"`;
    const lines = [['Partner', 'Code', 'Class', 'Orders', 'Order value', 'Unpaid', 'Billing']].concat(state.rows.map((row) => [row.name, row.code, row.partnerClass === 'A' ? 'Dropshipper' : 'Stocks products', Number(row.orders || 0), Math.round(Number(row.value || 0)), Math.round(Number(row.unpaid || 0)), row.billing]));
    const blob = new Blob([lines.map((line) => line.map(cell).join(',')).join('\n')], { type: 'text/csv;charset=utf-8' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `partners-${state.summary?.this_month?.key || 'this-month'}.csv`;
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(link.href), 1000);
  });

  $('[data-program-search]')?.addEventListener('input', (event) => { state.search = event.target.value; state.page = 0; renderPartners(); });

  const load = async () => {
    const year = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta', year: 'numeric' }).format(new Date());
    const [partners, stock, billing, summary] = await Promise.allSettled([
      getJson(root.dataset.partnersEndpoint || '../api/partners/'),
      getJson(root.dataset.stockEndpoint || '../api/partner-stock/'),
      getJson(`${root.dataset.billingEndpoint || '../api/partner-billing/'}?action=notifications&_ts=${Date.now()}`),
      getJson(`${root.dataset.salesEndpoint || '../api/partner-sales/'}?action=program_summary&year=${encodeURIComponent(year)}&_ts=${Date.now()}`)
    ]);
    if (partners.status === 'fulfilled') {
      state.partners = partners.value.database?.partners || [];
      const classB = state.partners.filter((partner) => partner.partner_class !== 'A').length;
      $('[data-program-partners]').textContent = String(state.partners.length);
      $('[data-program-partners-meta]').textContent = `${classB} stock · ${state.partners.length - classB} dropship`;
    } else {
      $('[data-program-partners-meta]').textContent = 'Could not load';
    }
    $('[data-program-orders]').textContent = stock.status === 'fulfilled' ? String(stock.value.data?.summary?.awaiting_orders || 0) : '–';
    if (summary.status === 'fulfilled') {
      state.summary = summary.value;
      state.summaryError = '';
      $('[data-program-chart-meta]').textContent = `Order value from partner shops, ${summary.value.year}`;
    } else {
      state.summary = null;
      state.summaryError = summary.reason.message;
    }
    renderSummaryKpis();
    chart?.draw();
    renderPartners(partners.status === 'rejected' && summary.status === 'rejected' ? partners.reason.message : '');
    renderNeeds(billing.status === 'fulfilled' ? (billing.value.notifications || []) : [], billing.status === 'rejected' ? billing.reason.message : '');
  };
  load();
});
