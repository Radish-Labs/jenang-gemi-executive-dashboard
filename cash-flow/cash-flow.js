const root = document.querySelector('[data-cash-flow-page]');

if (root) {
  const endpoint = root.dataset.cashFlowEndpoint || '../api/accounting/';
  const nowParts = new Intl.DateTimeFormat('en', { timeZone: 'Asia/Jakarta', year: 'numeric', month: 'numeric' })
    .formatToParts(new Date()).reduce((result, part) => ({ ...result, [part.type]: part.value }), {});
  const monthNames = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  const params = new URLSearchParams(window.location.search);
  const requestedMonth = /^\d{4}-\d{2}$/.test(params.get('month') || '') ? params.get('month') : '';
  const state = {
    year: requestedMonth ? Number(requestedMonth.slice(0, 4)) : Number(nowParts.year),
    month: requestedMonth ? Number(requestedMonth.slice(5, 7)) : Number(nowParts.month),
    report: null,
    filter: 'all',
    search: '',
    group: { income: 'source', cost: 'category' }
  };
  const refs = {
    year: root.querySelector('[data-cash-flow-year]'),
    month: root.querySelector('[data-cash-flow-month]'),
    refresh: root.querySelector('[data-cash-flow-refresh]'),
    period: root.querySelector('[data-cash-flow-period]'),
    status: root.querySelector('[data-cash-flow-status]'),
    totals: {
      income: root.querySelector('[data-cash-flow-total="income"]'),
      cost: root.querySelector('[data-cash-flow-total="cost"]'),
      net: root.querySelector('[data-cash-flow-total="net"]')
    },
    counts: {
      income: root.querySelector('[data-cash-flow-count="income"]'),
      cost: root.querySelector('[data-cash-flow-count="cost"]')
    },
    chart: root.querySelector('[data-cash-flow-chart]'),
    chartAxis: root.querySelector('[data-cash-flow-chart-axis]'),
    sources: root.querySelector('[data-cash-flow-sources]'),
    categories: root.querySelector('[data-cash-flow-categories]'),
    filter: root.querySelector('[data-cash-flow-filter]'),
    search: root.querySelector('[data-cash-flow-search]'),
    transactions: root.querySelector('[data-cash-flow-transactions]'),
    ledgerCount: root.querySelector('[data-cash-flow-ledger-count]'),
    methodology: root.querySelector('[data-cash-flow-methodology]'),
    netShare: root.querySelector('[data-cash-flow-net-share]'),
    exportLink: root.querySelector('[data-cash-flow-export]'),
    biggest: root.querySelector('[data-cash-flow-biggest]'),
    biggestNote: root.querySelector('[data-cash-flow-biggest-note]'),
    groupButtons: root.querySelectorAll('[data-cash-flow-group]'),
    captions: {
      income: root.querySelector('[data-cash-flow-breakdown-caption="income"]'),
      cost: root.querySelector('[data-cash-flow-breakdown-caption="cost"]')
    }
  };
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[character]);
  const money = (value) => `Rp${Math.round(Number(value) || 0).toLocaleString('id-ID')}`;
  const compactMoney = (value) => {
    const amount = Math.abs(Number(value) || 0);
    const sign = Number(value) < 0 ? '−' : '';
    if (amount >= 1e9) return `${sign}Rp ${(amount / 1e9).toLocaleString('en-US', { maximumFractionDigits: 2 })}B`;
    if (amount >= 1e6) return `${sign}Rp ${(amount / 1e6).toLocaleString('en-US', { maximumFractionDigits: 1 })}M`;
    if (amount >= 1e3) return `${sign}Rp ${Math.round(amount / 1e3)}K`;
    return `${sign}Rp ${Math.round(amount)}`;
  };
  const shortDay = (value) => {
    const [year, month, day] = String(value || '').split('-').map(Number);
    if (!year || !month || !day) return '';
    return new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short' }).format(new Date(Date.UTC(year, month - 1, day)));
  };
  const periodKey = () => `${state.year}-${String(state.month).padStart(2, '0')}`;
  const readableDate = (value) => {
    const [year, month, day] = String(value || '').split('-').map(Number);
    if (!year || !month || !day) return value || '—';
    return new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short' }).format(new Date(Date.UTC(year, month - 1, day)));
  };
  const requestJson = async (url) => {
    const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || payload.ok === false) throw new Error(payload.error || `HTTP ${response.status}`);
    return payload;
  };

  const initializeControls = () => {
    refs.month.innerHTML = monthNames.map((name, index) => `<option value="${index + 1}">${name}</option>`).join('');
    const startYear = 2024;
    const endYear = Math.max(Number(nowParts.year) + 1, state.year);
    refs.year.innerHTML = Array.from({ length: endYear - startYear + 1 }, (_, index) => startYear + index)
      .map((year) => `<option value="${year}">${year}</option>`).join('');
    refs.month.value = String(state.month);
    refs.year.value = String(state.year);
  };

  const renderChart = () => {
    const daily = Array.isArray(state.report?.daily) ? state.report.daily : [];
    refs.chart.style.gridTemplateColumns = `repeat(${Math.max(1, daily.length)}, minmax(7px, 1fr))`;
    if (!daily.length) {
      if (refs.chartAxis) refs.chartAxis.innerHTML = '';
      refs.chart.innerHTML = '<p class="admin-empty">No confirmed payments for this month.</p>';
      return;
    }
    const max = Math.max(...daily.flatMap((day) => [Number(day.income || 0), Number(day.cost || 0)]), 1);
    if (refs.chartAxis) refs.chartAxis.innerHTML = `<span>${escapeHtml(compactMoney(max))}</span><span>${escapeHtml(compactMoney(max / 2))}</span><span>Rp0</span>`;
    refs.chart.innerHTML = daily.map((day) => {
      const incomeHeight = Number(day.income || 0) ? Math.max(4, (Number(day.income) / max) * 100) : 0;
      const costHeight = Number(day.cost || 0) ? Math.max(4, (Number(day.cost) / max) * 100) : 0;
      const detail = `${readableDate(day.date)} · Income ${money(day.income)} · Cost ${money(day.cost)} · Net ${money(day.net)}`;
      return `<div class="cash-flow-day" tabindex="0" aria-label="${escapeHtml(detail)}" data-tooltip="${escapeHtml(detail)}">
        <div class="cash-flow-day-bars"><i class="is-income" style="height:${incomeHeight}%"></i><i class="is-cost" style="height:${costHeight}%"></i></div>
        <span>${day.day === 1 || day.day % 5 === 0 || day.day === daily.length ? day.day : ''}</span>
      </div>`;
    }).join('');
  };

  // Shares as a donut in the one chart palette (six largest, then Others), with each line's count.
  const palette = ['var(--ed-p1)', 'var(--ed-p2)', 'var(--ed-p3)', 'var(--ed-p4)', 'var(--ed-p5)', 'var(--ed-p6)'];
  const renderSummary = (target, rows, flow) => {
    if (!rows.length) {
      target.innerHTML = `<p class="admin-empty">${flow === 'cost' ? 'No costs were paid this month.' : 'No income was received this month.'}</p>`;
      return;
    }
    const sorted = [...rows].sort((left, right) => Number(right.amount || 0) - Number(left.amount || 0));
    const top = sorted.slice(0, 6).map((row, index) => ({ ...row, color: palette[index] }));
    const rest = sorted.slice(6);
    if (rest.length) {
      top.push({
        flow,
        label: `Others (${rest.length})`,
        amount: rest.reduce((sum, row) => sum + Number(row.amount || 0), 0),
        transaction_count: rest.reduce((sum, row) => sum + Number(row.transaction_count || 0), 0),
        color: 'var(--ed-p0)'
      });
    }
    const total = Math.max(1, top.reduce((sum, row) => sum + Number(row.amount || 0), 0));
    let offset = 0;
    const arcs = top.map((row) => {
      const length = Number(row.amount || 0) / total * 100;
      const visible = Math.max(0, length - 0.6);
      const arc = `<circle cx="60" cy="60" r="46" pathLength="100" stroke="${row.color}" stroke-dasharray="${visible} ${100 - visible}" stroke-dashoffset="${-offset}"><title>${escapeHtml(`${row.label}: ${money(row.amount)}`)}</title></circle>`;
      offset += length;
      return arc;
    }).join('');
    const lead = top[0];
    target.innerHTML = `<div class="cash-flow-donut">
        <svg viewBox="0 0 120 120" role="img" aria-label="${escapeHtml(`${flow === 'cost' ? 'Costs' : 'Income'} shares`)}"><circle class="cash-flow-donut-track" cx="60" cy="60" r="46" pathLength="100"></circle>${arcs}</svg>
        <span><strong>${escapeHtml(compactMoney(lead.amount))}</strong><small>${escapeHtml(lead.label)}</small></span>
      </div>
      <div class="cash-flow-summary-rows">${top.map((row) => `<div class="cash-flow-summary-row is-${escapeHtml(row.flow || flow)}">
        <i style="background:${row.color}" aria-hidden="true"></i>
        <div><strong>${escapeHtml(row.label || 'Uncategorized')}</strong><span>${Number(row.transaction_count || 0).toLocaleString('id-ID')} transaction${Number(row.transaction_count || 0) === 1 ? '' : 's'} · ${escapeHtml(((Number(row.amount || 0) / total) * 100).toLocaleString('en-US', { maximumFractionDigits: 1 }))}%</span></div>
        <b>${money(row.amount)}</b>
      </div>`).join('')}</div>`;
  };

  const renderBreakdowns = () => {
    const report = state.report || {};
    ['income', 'cost'].forEach((flow) => {
      const group = state.group[flow];
      const source = group === 'source' ? report.source_summary : report.category_summary;
      const rows = (Array.isArray(source) ? source : []).filter((row) => row.flow === flow);
      renderSummary(flow === 'income' ? refs.sources : refs.categories, rows, flow);
      if (refs.captions[flow]) refs.captions[flow].textContent = `${flow === 'income' ? 'Income' : 'Cost'} by ${group}`;
    });
    refs.groupButtons.forEach((button) => {
      const [flow, group] = String(button.dataset.cashFlowGroup || '').split(':');
      button.setAttribute('aria-pressed', state.group[flow] === group ? 'true' : 'false');
    });
  };

  const filteredTransactions = () => {
    const needle = state.search.trim().toLowerCase();
    return (state.report?.transactions || []).filter((row) => {
      if (state.filter !== 'all' && row.flow !== state.filter) return false;
      if (!needle) return true;
      return [row.transaction, row.category, row.source_label, row.counterparty, row.account, row.reference, row.notes]
        .some((value) => String(value || '').toLowerCase().includes(needle));
    });
  };

  // Export CSV downloads every movement of the month that matches the flow and search filters.
  const renderExportLink = (matching) => {
    if (!refs.exportLink) return;
    const url = new URL(endpoint, window.location.href);
    url.searchParams.set('action', 'export_cash_flow_csv');
    url.searchParams.set('month', periodKey());
    if (state.filter !== 'all') url.searchParams.set('flow', state.filter);
    if (state.search.trim()) url.searchParams.set('q', state.search.trim());
    refs.exportLink.href = url.pathname + url.search;
    const empty = !state.report || matching === 0;
    refs.exportLink.classList.toggle('is-disabled', empty);
    refs.exportLink.setAttribute('aria-disabled', empty ? 'true' : 'false');
    refs.exportLink.tabIndex = empty ? -1 : 0;
    refs.exportLink.title = empty ? 'Nothing to export for these filters' : `Download ${matching.toLocaleString('id-ID')} movement${matching === 1 ? '' : 's'} as CSV`;
  };

  const renderTransactions = () => {
    const rows = filteredTransactions();
    renderExportLink(rows.length);
    refs.ledgerCount.textContent = `${rows.length.toLocaleString('id-ID')} of ${Number(state.report?.totals?.transaction_count || 0).toLocaleString('id-ID')} confirmed movements`;
    if (!rows.length) {
      refs.transactions.innerHTML = '<tr><td colspan="8" class="admin-empty">No cash movements match these filters.</td></tr>';
      return;
    }
    refs.transactions.innerHTML = rows.map((row) => {
      const context = [row.counterparty, row.source_label].filter(Boolean).join(' · ');
      const source = [row.source_label, row.account].filter(Boolean).join(' · ');
      const notes = [context && context !== source ? context : '', row.notes].filter(Boolean).join(' · ');
      let receipt = '';
      if (row.receipt_url) {
        try {
          const receiptUrl = new URL(row.receipt_url, window.location.href);
          if (['http:', 'https:'].includes(receiptUrl.protocol)) receipt = ` <a href="${escapeHtml(receiptUrl.href)}" target="_blank" rel="noopener">Receipt</a>`;
        } catch (_error) {
          receipt = '';
        }
      }
      return `<tr>
        <td data-label="Date"><time datetime="${escapeHtml(row.date)}">${escapeHtml(readableDate(row.date))}</time></td>
        <td data-label="Flow"><span class="cash-flow-chip is-${escapeHtml(row.flow)}">${row.flow === 'income' ? 'Money in' : 'Money out'}</span></td>
        <td data-label="Transaction"><strong>${escapeHtml(row.transaction || 'Cash movement')}</strong><small>${escapeHtml(row.counterparty || '')}</small></td>
        <td data-label="Category">${escapeHtml(row.category || 'Uncategorized')}</td>
        <td data-label="Source / account">${escapeHtml(source || '—')}</td>
        <td data-label="Reference">${escapeHtml(row.reference || '—')}${receipt}</td>
        <td data-label="Notes">${escapeHtml(notes || '—')}</td>
        <td data-label="Amount" class="is-numeric is-${escapeHtml(row.flow)}"><strong>${row.flow === 'cost' ? '−' : '+'}${money(row.amount)}</strong></td>
      </tr>`;
    }).join('');
  };

  const render = () => {
    const report = state.report || {};
    const totals = report.totals || {};
    refs.period.textContent = `${monthNames[state.month - 1]} ${state.year}`;
    refs.totals.income.textContent = money(totals.income);
    refs.totals.cost.textContent = money(totals.cost);
    const net = Number(totals.net_cash_flow || 0);
    refs.totals.net.textContent = `${net < 0 ? '−' : '+'}${money(Math.abs(net))}`;
    refs.totals.net.closest('.cash-flow-kpi')?.classList.toggle('is-negative', net < 0);
    refs.counts.income.textContent = `${Number(totals.income_count || 0).toLocaleString('id-ID')} received transactions`;
    refs.counts.cost.textContent = `${Number(totals.cost_count || 0).toLocaleString('id-ID')} paid transactions`;
    renderChart();
    renderBreakdowns();
    const income = Number(totals.income || 0);
    if (refs.netShare) refs.netShare.textContent = income > 0 ? `${((net / income) * 100).toLocaleString('en-US', { maximumFractionDigits: 1 })}% of income` : 'Income received − costs paid';
    const biggest = (Array.isArray(report.transactions) ? report.transactions : [])
      .filter((row) => row.flow === 'cost')
      .reduce((best, row) => (!best || Number(row.amount || 0) > Number(best.amount || 0) ? row : best), null);
    if (refs.biggest) refs.biggest.textContent = biggest ? money(biggest.amount) : '—';
    if (refs.biggestNote) refs.biggestNote.textContent = biggest ? [biggest.reference || biggest.transaction, shortDay(biggest.date)].filter(Boolean).join(' · ') : 'No costs paid yet';
    renderTransactions();
    refs.methodology.innerHTML = (report.methodology || []).map((item) => `<p>${escapeHtml(item)}</p>`).join('');
    refs.status.textContent = `${Number(totals.transaction_count || 0).toLocaleString('id-ID')} actual movements · scheduled and unpaid items excluded`;
    refs.chart.setAttribute('aria-label', `${monthNames[state.month - 1]} cash flow: income ${money(totals.income)}, cost ${money(totals.cost)}, net ${money(totals.net_cash_flow)}`);
    document.title = `Cash Flow · ${monthNames[state.month - 1]} ${state.year} | Executive Dashboard`;
  };

  const load = async () => {
    refs.refresh.disabled = true;
    refs.refresh.classList.add('is-loading');
    refs.refresh.setAttribute('aria-busy', 'true');
    refs.status.textContent = 'Loading confirmed payments…';
    try {
      const url = new URL(endpoint, window.location.href);
      url.searchParams.set('action', 'cash_flow');
      url.searchParams.set('month', periodKey());
      url.searchParams.set('_', String(Date.now()));
      const payload = await requestJson(url);
      state.report = payload.data?.cash_flow || {};
      const nextUrl = new URL(window.location.href);
      nextUrl.searchParams.set('month', periodKey());
      window.history.replaceState({}, '', nextUrl);
      render();
    } catch (error) {
      const message = error?.message || 'Could not load cash flow.';
      refs.status.textContent = message;
      refs.chart.innerHTML = `<p class="admin-empty">${escapeHtml(message)}</p>`;
      refs.transactions.innerHTML = `<tr><td colspan="8" class="admin-empty">${escapeHtml(message)}</td></tr>`;
      state.report = null;
      renderExportLink(0);
    } finally {
      refs.refresh.disabled = false;
      refs.refresh.classList.remove('is-loading');
      refs.refresh.removeAttribute('aria-busy');
    }
  };

  refs.month.addEventListener('change', () => { state.month = Number(refs.month.value); load(); });
  refs.year.addEventListener('change', () => { state.year = Number(refs.year.value); load(); });
  refs.refresh.addEventListener('click', load);
  refs.filter.addEventListener('change', () => { state.filter = refs.filter.value; renderTransactions(); });
  refs.search.addEventListener('input', () => { state.search = refs.search.value; renderTransactions(); });
  refs.exportLink?.addEventListener('click', (event) => {
    if (refs.exportLink.getAttribute('aria-disabled') === 'true') event.preventDefault();
  });
  refs.groupButtons.forEach((button) => button.addEventListener('click', () => {
    const [flow, group] = String(button.dataset.cashFlowGroup || '').split(':');
    if (!flow || !group) return;
    state.group[flow] = group;
    renderBreakdowns();
  }));
  initializeControls();
  load();
}
