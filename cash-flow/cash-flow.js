const root = document.querySelector('[data-cash-flow-page]');

if (root) {
  const endpoint = root.dataset.cashFlowEndpoint || '../api/accounting/';
  const nowParts = new Intl.DateTimeFormat('en', { timeZone: 'Asia/Jakarta', year: 'numeric', month: 'numeric', day: 'numeric' })
    .formatToParts(new Date()).reduce((result, part) => ({ ...result, [part.type]: part.value }), {});
  const today = { year: Number(nowParts.year), month: Number(nowParts.month), day: Number(nowParts.day) };
  const monthNames = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  const params = new URLSearchParams(window.location.search);
  const requestedMonth = /^\d{4}-\d{2}$/.test(params.get('month') || '') ? params.get('month') : '';
  const PAGE_SIZE = 7;
  const state = {
    year: requestedMonth ? Number(requestedMonth.slice(0, 4)) : today.year,
    month: requestedMonth ? Number(requestedMonth.slice(5, 7)) : today.month,
    report: null,
    previous: null,
    filter: 'all',
    search: '',
    sort: { key: 'date', dir: -1, chosen: false },
    page: 0,
    group: { income: 'source', cost: 'category' },
    loadId: 0
  };
  const refs = {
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
    changes: {
      income: root.querySelector('[data-cash-flow-change="income"]'),
      cost: root.querySelector('[data-cash-flow-change="cost"]')
    },
    sparks: {
      income: root.querySelector('[data-cash-flow-spark="income"]'),
      cost: root.querySelector('[data-cash-flow-spark="cost"]')
    },
    chart: root.querySelector('[data-cash-flow-chart]'),
    chartAxis: root.querySelector('[data-cash-flow-chart-axis]'),
    bars: root.querySelector('[data-cash-flow-bars]'),
    hover: root.querySelector('[data-cash-flow-hover]'),
    xlabels: root.querySelector('[data-cash-flow-xlabels]'),
    chartEmpty: root.querySelector('[data-cash-flow-chart-empty]'),
    sources: root.querySelector('[data-cash-flow-sources]'),
    categories: root.querySelector('[data-cash-flow-categories]'),
    filter: root.querySelector('[data-cash-flow-filter]'),
    search: root.querySelector('[data-cash-flow-search]'),
    transactions: root.querySelector('[data-cash-flow-transactions]'),
    ledgerCount: root.querySelector('[data-cash-flow-ledger-count]'),
    pageText: root.querySelector('[data-cash-flow-page-text]'),
    pageButtons: root.querySelectorAll('[data-cash-flow-page]'),
    sortButtons: root.querySelectorAll('[data-cash-flow-sort]'),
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
  // Full Rupiah in Indonesian format ("Rp 21.600.000"); compact values in English style ("Rp 412.6M").
  const money = (value) => `Rp ${Math.round(Math.abs(Number(value) || 0)).toLocaleString('id-ID')}`;
  const signedMoney = (value, flow) => `${flow === 'cost' ? '−' : '+'} ${money(value)}`;
  const compactMoney = (value, { trim = false } = {}) => {
    const amount = Math.abs(Number(value) || 0);
    const sign = Number(value) < 0 ? '−' : '';
    const fixed = (number, digits) => {
      const text = number.toFixed(digits);
      return trim ? text.replace(/\.0+$/, '') : text;
    };
    if (amount >= 1e9) return `${sign}Rp ${fixed(amount / 1e9, amount >= 1e10 ? 1 : 2)}B`;
    if (amount >= 1e6) return `${sign}Rp ${fixed(amount / 1e6, 1)}M`;
    if (amount >= 1e3) return `${sign}Rp ${Math.round(amount / 1e3)}K`;
    return `${sign}Rp ${Math.round(amount)}`;
  };
  const percent = (value) => `${value > 0 ? '+' : (value < 0 ? '−' : '')}${Math.abs(value).toFixed(1)}%`;
  const count = (value) => Number(value || 0).toLocaleString('id-ID');
  const dayLabel = (value) => {
    const [year, month, day] = String(value || '').split('-').map(Number);
    if (!year || !month || !day) return value || '—';
    return new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(year, month - 1, day)));
  };
  const periodKey = (year = state.year, month = state.month) => `${year}-${String(month).padStart(2, '0')}`;
  const previousPeriod = () => (state.month === 1 ? { year: state.year - 1, month: 12 } : { year: state.year, month: state.month - 1 });
  const isRunningMonth = () => state.year === today.year && state.month === today.month;
  const requestJson = async (url) => {
    const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || payload.ok === false) throw new Error(payload.error || `HTTP ${response.status}`);
    return payload;
  };
  const reportUrl = (key) => {
    const url = new URL(endpoint, window.location.href);
    url.searchParams.set('action', 'cash_flow');
    url.searchParams.set('month', key);
    url.searchParams.set('_', String(Date.now()));
    return url;
  };

  // One month picker on the frame, newest first, like "November 2026".
  const initializeControls = () => {
    const options = [];
    const last = (state.year * 12 + state.month) > (today.year * 12 + today.month) ? { year: state.year, month: state.month } : today;
    for (let index = last.year * 12 + last.month - 1; index >= 2024 * 12; index -= 1) {
      const year = Math.floor(index / 12);
      const month = (index % 12) + 1;
      options.push(`<option value="${periodKey(year, month)}">${monthNames[month - 1]} ${year}</option>`);
    }
    refs.month.innerHTML = options.join('');
    refs.month.value = periodKey();
  };

  const sumThrough = (daily, flow, lastDay) => (Array.isArray(daily) ? daily : [])
    .filter((day) => Number(day.day || String(day.date || '').slice(8, 10)) <= lastDay)
    .reduce((sum, day) => sum + Number(day[flow] || 0), 0);

  const sparkline = (svg, values) => {
    if (!svg) return;
    const points = values.length > 1 ? values : [];
    svg.toggleAttribute('hidden', !points.length);
    if (!points.length) { svg.innerHTML = ''; return; }
    const max = Math.max(...points);
    const min = Math.min(...points);
    const line = points.map((value, index) => `${(index / (points.length - 1) * 86).toFixed(1)},${(27 - ((value - min) / ((max - min) || 1)) * 24).toFixed(1)}`).join(' ');
    svg.innerHTML = `<polyline points="${line}" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" stroke-linecap="round"/>`;
  };

  const renderKpis = () => {
    const report = state.report || {};
    const totals = report.totals || {};
    const daily = Array.isArray(report.daily) ? report.daily : [];
    const running = isRunningMonth();
    const lastDay = running ? today.day : daily.length;
    const previous = previousPeriod();
    const previousName = monthNames[previous.month - 1];
    const previousDaily = Array.isArray(state.previous?.daily) ? state.previous.daily : [];
    ['income', 'cost'].forEach((flow) => {
      const amount = Number(totals[flow] || 0);
      refs.totals[flow].textContent = compactMoney(amount);
      refs.totals[flow].title = money(amount);
      const flowCount = Number(totals[`${flow}_count`] || 0);
      refs.totals[flow].closest('.ed-kpi')?.setAttribute('title', `${money(amount)} · ${count(flowCount)} ${flow === 'income' ? 'received' : 'paid'} transaction${flowCount === 1 ? '' : 's'}`);
      const tone = refs.changes[flow];
      let meta = '';
      tone.textContent = '';
      tone.removeAttribute('data-tone');
      if (state.previous) {
        const compareDay = running ? Math.min(lastDay, previousDaily.length || lastDay) : Number.POSITIVE_INFINITY;
        const before = running ? sumThrough(previousDaily, flow, compareDay) : Number(state.previous?.totals?.[flow] || 0);
        const range = running ? `${previousName.slice(0, 3)} 1–${compareDay}` : previousName;
        if (before > 0) {
          const change = ((amount - before) / before) * 100;
          tone.textContent = percent(change);
          const better = flow === 'income' ? change >= 0 : change <= 0;
          if (Math.abs(change) >= 0.05) tone.dataset.tone = better ? 'up' : 'down';
          meta = `vs ${range}`;
        } else {
          meta = amount > 0 ? `Nothing in ${range}` : `${count(flowCount)} ${flow === 'income' ? 'received' : 'paid'}`;
        }
      } else {
        meta = `${count(flowCount)} ${flow === 'income' ? 'received' : 'paid'} transaction${flowCount === 1 ? '' : 's'}`;
      }
      refs.counts[flow].textContent = meta;
      sparkline(refs.sparks[flow], daily.slice(0, Math.max(0, lastDay)).map((day) => Number(day[flow] || 0)));
    });
    const income = Number(totals.income || 0);
    const net = Number(totals.net_cash_flow ?? (income - Number(totals.cost || 0)));
    refs.totals.net.textContent = compactMoney(net);
    refs.totals.net.title = `${net < 0 ? '−' : ''}${money(net)}`;
    if (refs.netShare) refs.netShare.textContent = income > 0 ? `${(net / income * 100).toFixed(1)}% of income` : (net ? 'No income received' : 'Income minus cost');
    const biggest = (Array.isArray(report.transactions) ? report.transactions : [])
      .filter((row) => row.flow === 'cost')
      .reduce((best, row) => (!best || Number(row.amount || 0) > Number(best.amount || 0) ? row : best), null);
    refs.biggest.textContent = biggest ? compactMoney(biggest.amount) : '—';
    refs.biggest.title = biggest ? money(biggest.amount) : '';
    refs.biggestNote.textContent = biggest ? [biggest.reference || biggest.transaction, dayLabel(biggest.date).replace(/^0/, '')].filter(Boolean).join(' · ') : 'No costs paid yet';
    refs.biggestNote.title = biggest ? [biggest.transaction, biggest.reference].filter(Boolean).join(' · ') : '';
  };

  // Daily bars, as the board draws them: income in colour, cost in grey behind, hover shows both.
  const niceMax = (value, steps) => {
    if (value <= 0) return steps * 1e6;
    const raw = value / steps;
    const exponent = Math.pow(10, Math.floor(Math.log10(raw)));
    const fraction = raw / exponent;
    const pick = [1, 1.2, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10].find((step) => step >= fraction - 1e-9) || 10;
    return pick * exponent * steps;
  };
  let chartDays = [];
  let chartMax = 1;
  let hoverIndex = -1;
  const showHover = (index) => {
    if (!chartDays.length || index < 0 || index >= chartDays.length) {
      hoverIndex = -1;
      refs.hover.hidden = true;
      refs.bars.classList.remove('is-hovering');
      refs.bars.querySelectorAll('.is-active').forEach((column) => column.classList.remove('is-active'));
      return;
    }
    if (index === hoverIndex && !refs.hover.hidden) return;
    hoverIndex = index;
    const day = chartDays[index];
    const left = ((index + 0.5) / chartDays.length) * 100;
    refs.bars.classList.add('is-hovering');
    refs.bars.querySelectorAll('.cash-flow-col').forEach((column, columnIndex) => column.classList.toggle('is-active', columnIndex === index));
    refs.hover.hidden = false;
    refs.hover.style.setProperty('--cash-flow-x', `${left.toFixed(2)}%`);
    refs.hover.classList.toggle('is-flipped', left > 62);
    const tip = refs.hover.querySelector('.cash-flow-tip');
    tip.innerHTML = `<strong>${escapeHtml(dayLabel(day.date).replace(/^0/, ''))}</strong>
      <span><i class="is-income"></i>Income<b>${escapeHtml(compactMoney(day.income))}</b></span>
      <span><i class="is-cost"></i>Cost<b>${escapeHtml(compactMoney(day.cost))}</b></span>`;
  };
  const renderChart = () => {
    const daily = Array.isArray(state.report?.daily) ? state.report.daily : [];
    const hasMovement = daily.some((day) => Number(day.income || 0) || Number(day.cost || 0));
    chartDays = daily;
    showHover(-1);
    refs.chart.classList.toggle('is-empty', !hasMovement);
    refs.chartEmpty.hidden = hasMovement;
    if (!hasMovement) {
      refs.chartEmpty.textContent = state.report ? `No confirmed payments in ${monthNames[state.month - 1]} ${state.year}.` : refs.chartEmpty.textContent;
    }
    const max = niceMax(Math.max(0, ...daily.flatMap((day) => [Number(day.income || 0), Number(day.cost || 0)])) * 1.04, 4);
    chartMax = max;
    refs.chartAxis.innerHTML = !hasMovement ? '' : [0, 0.25, 0.5, 0.75, 1].map((fraction) => `<span style="top:${((1 - fraction) * 100).toFixed(1)}%"><b>${fraction === 0 ? 'Rp 0' : escapeHtml(compactMoney(max * fraction, { trim: true }))}</b></span>`).join('');
    refs.bars.innerHTML = hasMovement ? daily.map((day, index) => {
      const income = Number(day.income || 0);
      const cost = Number(day.cost || 0);
      return `<span class="cash-flow-col" style="--d:${(index * 0.025).toFixed(3)}s"><i class="is-cost" style="height:${(cost / chartMax * 100).toFixed(2)}%"></i><i class="is-income" style="height:${(income / chartMax * 100).toFixed(2)}%"></i></span>`;
    }).join('') : '';
    const every = 5;
    refs.xlabels.innerHTML = hasMovement ? daily.map((day, index) => (index % every === 0 || index === daily.length - 1
      ? `<span style="left:${(((index + 0.5) / daily.length) * 100).toFixed(2)}%">${Number(day.day || index + 1)}</span>`
      : '')).join('') : '';
  };
  refs.chart.addEventListener('mousemove', (event) => {
    if (!chartDays.length || refs.chart.classList.contains('is-empty')) return;
    const box = refs.bars.getBoundingClientRect();
    if (event.clientX < box.left || event.clientX > box.right) { showHover(-1); return; }
    const fraction = (event.clientX - box.left) / Math.max(1, box.width);
    showHover(Math.max(0, Math.min(chartDays.length - 1, Math.floor(fraction * chartDays.length))));
  });
  refs.chart.addEventListener('mouseleave', () => showHover(-1));
  refs.chart.tabIndex = 0;
  refs.chart.addEventListener('keydown', (event) => {
    if (!chartDays.length || refs.chart.classList.contains('is-empty')) return;
    if (!['ArrowLeft', 'ArrowRight', 'Home', 'End', 'Escape'].includes(event.key)) return;
    event.preventDefault();
    if (event.key === 'Escape') { showHover(-1); return; }
    const start = hoverIndex < 0 ? (event.key === 'ArrowLeft' ? chartDays.length : -1) : hoverIndex;
    const next = event.key === 'Home' ? 0 : (event.key === 'End' ? chartDays.length - 1 : start + (event.key === 'ArrowRight' ? 1 : -1));
    showHover(Math.max(0, Math.min(chartDays.length - 1, next)));
  });
  refs.chart.addEventListener('blur', () => showHover(-1));

  // Donuts: the five largest lines in the chart palette, the rest as Others. Hovering a slice or a line
  // thickens that slice, fades the rest, highlights the line and names it in the middle.
  const palette = ['var(--ed-p1)', 'var(--ed-p2)', 'var(--ed-p3)', 'var(--ed-p4)', 'var(--ed-p5)'];
  const CIRCUMFERENCE = 2 * Math.PI * 46;
  const renderSummary = (target, rows, flow) => {
    const visible = rows.filter((row) => Number(row.amount || 0) > 0);
    if (!visible.length) {
      target.innerHTML = `<p class="cash-flow-chart-empty">${state.report ? (flow === 'cost' ? 'No costs were paid this month.' : 'No income was received this month.') : 'Loading…'}</p>`;
      return;
    }
    const sorted = [...visible].sort((left, right) => Number(right.amount || 0) - Number(left.amount || 0));
    const top = sorted.length > 6 ? sorted.slice(0, 5) : sorted.slice(0, 6);
    const lines = top.map((row, index) => ({ ...row, color: /^others?$/i.test(String(row.label || '')) ? 'var(--ed-p0)' : (palette[index] || 'var(--ed-p6)') }));
    const rest = sorted.slice(top.length);
    if (rest.length) {
      lines.push({
        flow,
        label: 'Others',
        amount: rest.reduce((sum, row) => sum + Number(row.amount || 0), 0),
        transaction_count: rest.reduce((sum, row) => sum + Number(row.transaction_count || 0), 0),
        others: rest.map((row) => row.label).join(', '),
        color: 'var(--ed-p0)'
      });
    }
    const total = Math.max(1, lines.reduce((sum, row) => sum + Number(row.amount || 0), 0));
    let offset = 0;
    const gap = lines.length > 1 ? 1.6 : 0;
    const arcs = lines.map((row, index) => {
      const length = Number(row.amount || 0) / total * CIRCUMFERENCE;
      const dash = Math.max(0, length - gap);
      const arc = `<circle cx="60" cy="60" r="46" data-cash-flow-slice="${index}" style="stroke:${row.color};stroke-dasharray:${dash.toFixed(2)} ${(CIRCUMFERENCE - dash).toFixed(2)};stroke-dashoffset:${(-offset).toFixed(2)}"></circle>`;
      offset += length;
      return arc;
    }).join('');
    const lead = lines[0];
    const share = (row) => `${(Number(row.amount || 0) / total * 100).toFixed(1)}%`;
    const detail = (row) => `${row.label}: ${money(row.amount)} · ${count(row.transaction_count)} transaction${Number(row.transaction_count) === 1 ? '' : 's'} · ${share(row)}${row.others ? ` (${row.others})` : ''}`;
    target.innerHTML = `<div class="cash-flow-donut">
        <svg viewBox="0 0 120 120" role="img" aria-label="${escapeHtml(`${flow === 'cost' ? 'Costs' : 'Income'} shares`)}"><circle class="cash-flow-donut-track" cx="60" cy="60" r="46"></circle>${arcs}</svg>
        <span aria-hidden="true"><strong data-cash-flow-center-value>${escapeHtml(compactMoney(lead.amount))}</strong><small data-cash-flow-center-label>${escapeHtml(lead.label)}</small></span>
      </div>
      <ul class="cash-flow-donut-legend">${lines.map((row, index) => `<li class="cash-flow-donut-row" tabindex="0" data-cash-flow-line="${index}" data-value="${escapeHtml(compactMoney(row.amount))}" data-label="${escapeHtml(row.label || 'Uncategorized')}" title="${escapeHtml(detail(row))}" aria-label="${escapeHtml(detail(row))}">
        <i style="background:${row.color}" aria-hidden="true"></i><span>${escapeHtml(row.label || 'Uncategorized')}</span><b>${escapeHtml(compactMoney(row.amount))}</b>
      </li>`).join('')}</ul>`;
    target.dataset.leadValue = compactMoney(lead.amount);
    target.dataset.leadLabel = lead.label || '';
  };
  const setDonutFocus = (target, index) => {
    const donut = target.querySelector('.cash-flow-donut');
    if (!donut) return;
    const value = target.querySelector('[data-cash-flow-center-value]');
    const label = target.querySelector('[data-cash-flow-center-label]');
    target.classList.toggle('is-focusing', index >= 0);
    target.querySelectorAll('[data-cash-flow-slice]').forEach((slice) => slice.classList.toggle('is-active', Number(slice.dataset.cashFlowSlice) === index));
    target.querySelectorAll('[data-cash-flow-line]').forEach((line) => line.classList.toggle('is-active', Number(line.dataset.cashFlowLine) === index));
    const line = index >= 0 ? target.querySelector(`[data-cash-flow-line="${index}"]`) : null;
    value.textContent = line ? line.dataset.value : target.dataset.leadValue || '';
    label.textContent = line ? line.dataset.label : target.dataset.leadLabel || '';
  };
  [refs.sources, refs.categories].forEach((target) => {
    target.addEventListener('mouseover', (event) => {
      const hit = event.target instanceof Element ? event.target.closest('[data-cash-flow-slice], [data-cash-flow-line]') : null;
      if (hit) setDonutFocus(target, Number(hit.dataset.cashFlowSlice ?? hit.dataset.cashFlowLine));
    });
    target.addEventListener('mouseleave', () => setDonutFocus(target, -1));
    target.addEventListener('mouseout', (event) => {
      if (!(event.relatedTarget instanceof Element) || !event.relatedTarget.closest('[data-cash-flow-slice], [data-cash-flow-line]')) setDonutFocus(target, -1);
    });
    target.addEventListener('focusin', (event) => {
      const line = event.target instanceof Element ? event.target.closest('[data-cash-flow-line]') : null;
      if (line) setDonutFocus(target, Number(line.dataset.cashFlowLine));
    });
    target.addEventListener('focusout', () => setDonutFocus(target, -1));
  });

  const placeSegIndicator = (group) => {
    const pressed = group.querySelector('[aria-selected="true"]');
    const indicator = group.querySelector(':scope > i');
    if (!pressed || !indicator) return;
    indicator.style.width = `${pressed.offsetWidth}px`;
    indicator.style.transform = `translateX(${pressed.offsetLeft - 3}px)`;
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
      button.setAttribute('aria-selected', state.group[flow] === group ? 'true' : 'false');
    });
    root.querySelectorAll('.fin-chart-seg').forEach(placeSegIndicator);
  };

  const filteredTransactions = () => {
    const needle = state.search.trim().toLowerCase();
    const rows = (state.report?.transactions || []).filter((row) => {
      if (state.filter !== 'all' && row.flow !== state.filter) return false;
      if (!needle) return true;
      return [row.transaction, row.category, row.source_label, row.counterparty, row.account, row.reference, row.notes]
        .some((value) => String(value || '').toLowerCase().includes(needle));
    });
    const { key, dir } = state.sort;
    const value = (row) => (key === 'amount' ? Number(row.amount || 0) : String(row[key] || '').toLocaleLowerCase('id-ID'));
    return rows
      .map((row, index) => ({ row, index }))
      .sort((left, right) => {
        const a = value(left.row);
        const b = value(right.row);
        if (a < b) return -dir;
        if (a > b) return dir;
        return left.index - right.index;
      })
      .map(({ row }) => row);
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

  const safeReceipt = (value) => {
    if (!value) return '';
    try {
      const receiptUrl = new URL(value, window.location.href);
      if (['http:', 'https:'].includes(receiptUrl.protocol)) return receiptUrl.href;
    } catch (_error) {
      return '';
    }
    return '';
  };
  const emptyState = (title, text) => `<tr class="cash-flow-empty-row"><td colspan="7"><div class="cash-flow-table-empty"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2M8.5 11h5"/></svg><strong>${escapeHtml(title)}</strong>${text ? `<span>${escapeHtml(text)}</span>` : ''}</div></td></tr>`;

  const renderSortHeaders = () => {
    refs.sortButtons.forEach((button) => {
      const active = state.sort.chosen && button.dataset.cashFlowSort === state.sort.key;
      button.closest('th')?.setAttribute('aria-sort', active ? (state.sort.dir < 0 ? 'descending' : 'ascending') : 'none');
      button.classList.toggle('is-sorted', active);
      button.classList.toggle('is-ascending', active && state.sort.dir > 0);
    });
  };

  const renderTransactions = () => {
    const rows = filteredTransactions();
    renderExportLink(rows.length);
    renderSortHeaders();
    const pages = Math.max(1, Math.ceil(rows.length / PAGE_SIZE));
    state.page = Math.max(0, Math.min(pages - 1, state.page));
    const pageRows = rows.slice(state.page * PAGE_SIZE, state.page * PAGE_SIZE + PAGE_SIZE);
    const monthLabel = monthNames[state.month - 1];
    const filtered = state.filter !== 'all' || state.search.trim() !== '';
    refs.ledgerCount.textContent = !state.report ? refs.ledgerCount.textContent
      : rows.length ? `${count(pageRows.length)} of ${count(rows.length)} ${filtered ? 'matching ' : ''}movement${rows.length === 1 ? '' : 's'} in ${monthLabel}`
        : `No ${filtered ? 'matching ' : ''}movements in ${monthLabel}`;
    refs.pageText.textContent = `${state.page + 1} / ${pages}`;
    refs.pageButtons.forEach((button) => {
      const step = Number(button.dataset.cashFlowPage);
      button.disabled = step < 0 ? state.page === 0 : state.page >= pages - 1;
    });
    if (!state.report) return;
    if (!rows.length) {
      refs.transactions.innerHTML = state.search.trim()
        ? emptyState(`Nothing matches “${state.search.trim()}”`, 'Try a vendor, category or reference.')
        : (state.report.transactions || []).length
          ? emptyState(`No ${state.filter === 'income' ? 'income' : 'costs'} in ${monthLabel}`, 'Show income and cost to see every movement.')
          : emptyState(`No movements in ${monthLabel} ${state.year}`, 'Money received and costs paid appear here on their payment date.');
      return;
    }
    refs.transactions.innerHTML = pageRows.map((row, index) => {
      const receipt = safeReceipt(row.receipt_url);
      const context = [row.counterparty && !String(row.transaction || '').toLowerCase().includes(String(row.counterparty).toLowerCase()) ? row.counterparty : '', row.notes].filter(Boolean).join(' · ');
      return `<tr style="--d:${(index * 0.02).toFixed(2)}s">
        <td data-label="Date"><time datetime="${escapeHtml(row.date)}">${escapeHtml(dayLabel(row.date))}</time></td>
        <td data-label="Flow"><span class="cash-flow-chip is-${escapeHtml(row.flow)}">${row.flow === 'income' ? 'Income' : 'Cost'}</span></td>
        <td data-label="Transaction"><strong>${escapeHtml(row.transaction || 'Cash movement')}</strong>${context ? `<small>${escapeHtml(context)}</small>` : ''}</td>
        <td data-label="Category">${escapeHtml(row.category || 'Uncategorized')}</td>
        <td data-label="Account"><span>${escapeHtml(row.account || '—')}</span>${row.source_label ? `<small>${escapeHtml(row.source_label)}</small>` : ''}</td>
        <td data-label="Reference"><span>${escapeHtml(row.reference || '—')}</span>${receipt ? `<a href="${escapeHtml(receipt)}" target="_blank" rel="noopener">Receipt</a>` : ''}</td>
        <td data-label="Amount" class="is-numeric is-${escapeHtml(row.flow)}">${escapeHtml(signedMoney(row.amount, row.flow))}</td>
      </tr>`;
    }).join('');
  };

  const render = () => {
    const report = state.report || {};
    const totals = report.totals || {};
    const monthLabel = `${monthNames[state.month - 1]} ${state.year}`;
    refs.period.textContent = monthLabel;
    renderKpis();
    renderChart();
    renderBreakdowns();
    renderTransactions();
    refs.methodology.innerHTML = (report.methodology || []).map((item) => `<p>${escapeHtml(item)}</p>`).join('');
    refs.status.textContent = `${count(totals.transaction_count)} actual movements · scheduled and unpaid items excluded`;
    refs.chart.setAttribute('aria-label', `${monthLabel} cash flow by day: income ${money(totals.income)}, cost ${money(totals.cost)}. Use the arrow keys to read each day.`);
    document.title = `Cash Flow · ${monthLabel} | Executive Dashboard`;
  };

  const showError = (message) => {
    refs.status.textContent = message;
    refs.chart.classList.add('is-empty');
    refs.bars.innerHTML = '';
    refs.xlabels.innerHTML = '';
    refs.chartEmpty.hidden = false;
    refs.chartEmpty.textContent = message;
    ['income', 'cost'].forEach((flow) => {
      refs.totals[flow].textContent = '—';
      refs.changes[flow].textContent = '';
      refs.counts[flow].textContent = 'Not loaded';
      sparkline(refs.sparks[flow], []);
    });
    refs.totals.net.textContent = '—';
    refs.biggest.textContent = '—';
    refs.biggestNote.textContent = 'Not loaded';
    refs.sources.innerHTML = `<p class="cash-flow-chart-empty">${escapeHtml(message)}</p>`;
    refs.categories.innerHTML = `<p class="cash-flow-chart-empty">${escapeHtml(message)}</p>`;
    refs.transactions.innerHTML = emptyState('Cash flow could not be loaded', message);
    refs.ledgerCount.textContent = 'No movements loaded';
    refs.pageText.textContent = '1 / 1';
    refs.pageButtons.forEach((button) => { button.disabled = true; });
  };

  const load = async () => {
    const loadId = ++state.loadId;
    refs.refresh.disabled = true;
    refs.refresh.classList.add('is-loading');
    refs.refresh.setAttribute('aria-busy', 'true');
    refs.status.textContent = 'Loading confirmed payments…';
    root.classList.add('is-loading');
    const previous = previousPeriod();
    try {
      const [current, before] = await Promise.all([
        requestJson(reportUrl(periodKey())),
        requestJson(reportUrl(periodKey(previous.year, previous.month))).catch(() => null)
      ]);
      if (loadId !== state.loadId) return;
      state.report = current.data?.cash_flow || {};
      state.previous = before?.data?.cash_flow || null;
      state.page = 0;
      const nextUrl = new URL(window.location.href);
      nextUrl.searchParams.set('month', periodKey());
      window.history.replaceState({}, '', nextUrl);
      render();
    } catch (error) {
      if (loadId !== state.loadId) return;
      state.report = null;
      state.previous = null;
      showError(error?.message || 'Could not load cash flow.');
      renderExportLink(0);
    } finally {
      if (loadId === state.loadId) {
        refs.refresh.disabled = false;
        refs.refresh.classList.remove('is-loading');
        refs.refresh.removeAttribute('aria-busy');
        root.classList.remove('is-loading');
      }
    }
  };

  refs.month.addEventListener('change', () => {
    const [year, month] = refs.month.value.split('-').map(Number);
    if (!year || !month) return;
    state.year = year;
    state.month = month;
    load();
  });
  refs.refresh.addEventListener('click', load);
  refs.filter.addEventListener('change', () => { state.filter = refs.filter.value; state.page = 0; renderTransactions(); });
  refs.search.addEventListener('input', () => { state.search = refs.search.value; state.page = 0; renderTransactions(); });
  refs.pageButtons.forEach((button) => button.addEventListener('click', () => {
    state.page += Number(button.dataset.cashFlowPage) || 0;
    renderTransactions();
  }));
  refs.sortButtons.forEach((button) => button.addEventListener('click', () => {
    const key = button.dataset.cashFlowSort || 'date';
    state.sort = { key, dir: state.sort.chosen && state.sort.key === key ? -state.sort.dir : (['date', 'amount'].includes(key) ? -1 : 1), chosen: true };
    state.page = 0;
    renderTransactions();
  }));
  refs.exportLink?.addEventListener('click', (event) => {
    if (refs.exportLink.getAttribute('aria-disabled') === 'true') event.preventDefault();
  });
  refs.groupButtons.forEach((button) => button.addEventListener('click', () => {
    const [flow, group] = String(button.dataset.cashFlowGroup || '').split(':');
    if (!flow || !group) return;
    state.group[flow] = group;
    renderBreakdowns();
  }));
  window.addEventListener('resize', () => root.querySelectorAll('.fin-chart-seg').forEach(placeSegIndicator), { passive: true });
  initializeControls();
  root.querySelectorAll('.fin-chart-seg').forEach(placeSegIndicator);
  load();
}
