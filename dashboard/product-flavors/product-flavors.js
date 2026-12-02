(() => {
  'use strict';

  const root = document.querySelector('[data-product-flavor-page]');
  if (!root) return;

  const refs = {
    close: root.querySelector('[data-close-detail]'),
    status: root.querySelector('[data-load-status]'),
    statusShell: root.querySelector('.product-flavor-live-status'),
    scopeButtons: Array.from(root.querySelectorAll('[data-scope]')),
    grainButtons: Array.from(root.querySelectorAll('[data-grain]')),
    metricButtons: Array.from(root.querySelectorAll('[data-metric]')),
    dateForm: root.querySelector('[data-date-form]'),
    startDate: root.querySelector('[data-start-date]'),
    endDate: root.querySelector('[data-end-date]'),
    export: root.querySelector('[data-export-csv]'),
    eyebrow: root.querySelector('[data-sheet-eyebrow]'),
    scroll: root.querySelector('[data-sheet-scroll]'),
    head: root.querySelector('[data-sheet-head]'),
    body: root.querySelector('[data-sheet-body]'),
    foot: root.querySelector('[data-sheet-foot]'),
    empty: root.querySelector('[data-empty-state]'),
    chart: root.querySelector('[data-flavor-chart]'),
    chartCard: root.querySelector('[data-flavor-chart-card]'),
    chartTitle: root.querySelector('[data-flavor-chart-title]'),
    chartSub: root.querySelector('[data-flavor-chart-sub]'),
    chartLegend: root.querySelector('[data-flavor-chart-legend]'),
    sheetFootnote: root.querySelector('[data-sheet-footnote]')
  };

  const now = new Date();
  const isoDate = (date) => {
    const formatter = new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Jakarta',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit'
    });
    return formatter.format(date);
  };
  const currentDate = isoDate(now);
  const currentYear = currentDate.slice(0, 4);
  const state = {
    product: root.dataset.product || 'syrup',
    productLabel: root.dataset.productLabel || 'Product',
    scope: 'year',
    grain: 'week',
    metric: 'quantity',
    startDate: `${currentYear}-01-01`,
    endDate: currentDate,
    data: null,
    requestId: 0
  };

  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#039;'
  }[character]));
  const formatInteger = (value) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value || 0));
  const formatCurrency = (value) => `Rp ${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value || 0))}`;
  const formatCompactCurrency = (value) => {
    const number = Number(value || 0);
    if (Math.abs(number) < 1000000) return formatCurrency(number);
    return `Rp ${new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 }).format(number)}`;
  };
  const formatMetric = (value, metric = state.metric) => metric === 'revenue'
    ? formatCompactCurrency(value)
    : formatInteger(value);
  const dateLabel = (value) => {
    const date = new Date(`${value}T00:00:00+07:00`);
    return Number.isNaN(date.getTime())
      ? value
      : new Intl.DateTimeFormat('en-US', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' }).format(date);
  };
  const grainLabel = () => ({ day: 'day', week: 'week', month: 'month' }[state.grain] || state.grain);
  const analyticsHref = (dimension, flavor = '', volume = '') => {
    const params = new URLSearchParams({ product: state.product, dimension });
    params.set('scope', state.scope);
    params.set('start_date', state.startDate);
    params.set('end_date', state.endDate);
    params.set('metric', state.metric);
    if (flavor) params.set('flavor', flavor);
    if (volume) params.set('volume', volume);
    return `../product-analytics/?${params.toString()}`;
  };

  const setStatus = (message, mode = '') => {
    refs.status.textContent = message;
    refs.statusShell?.classList.toggle('is-loading', mode === 'loading');
    refs.statusShell?.classList.toggle('is-error', mode === 'error');
  };

  const setActiveButton = (buttons, key, value) => {
    buttons.forEach((button) => {
      const active = button.dataset[key] === value;
      button.classList.toggle('is-active', active);
      button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
  };

  const volumeTotals = (data, metric) => {
    const totals = {};
    (data?.volumes || []).forEach((volume) => { totals[volume.key] = 0; });
    (data?.periods || []).forEach((period) => {
      (period.flavors || []).forEach((flavor) => {
        Object.entries(flavor.volumes || {}).forEach(([key, values]) => {
          totals[key] = Number(totals[key] || 0) + Number(values?.[metric] || 0);
        });
      });
    });
    return totals;
  };

  // The board's period words: "this year", "this month", "today", "all time" or the custom range.
  const periodPhrase = () => ({ today: 'today', month: 'this month', year: 'this year', all: 'all time' })[state.scope]
    || `${dateLabel(state.data?.start_date || state.startDate)} – ${dateLabel(state.data?.end_date || state.endDate)}`;
  const renderRangeContext = () => {
    refs.eyebrow.textContent = `${state.metric === 'revenue' ? 'Revenue' : 'Units'} ${periodPhrase()}; the bar shows each cell against the biggest seller`;
  };

  // Flavour × size (board): every flavour over the whole period, one column per size with a bar
  // measured against the biggest cell, then the flavour's total. Biggest sellers first.
  const renderSheet = () => {
    const data = state.data;
    const periods = Array.isArray(data?.periods) ? data.periods : [];
    const volumes = Array.isArray(data?.volumes) ? data.volumes : [];
    const metric = state.metric;
    renderRangeContext();
    renderChart();
    const flavours = new Map();
    periods.forEach((period) => (period.flavors || []).forEach((flavor) => {
      const key = flavor.key || flavor.label;
      const entry = flavours.get(key) || { key: flavor.key, label: flavor.label || 'Unspecified', cells: {}, quantity: 0, revenue: 0 };
      volumes.forEach((volume) => {
        const cell = entry.cells[volume.key] || { quantity: 0, revenue: 0 };
        cell.quantity += Number(flavor.volumes?.[volume.key]?.quantity || 0);
        cell.revenue += Number(flavor.volumes?.[volume.key]?.revenue || 0);
        entry.cells[volume.key] = cell;
      });
      entry.quantity += Number(flavor.quantity || 0);
      entry.revenue += Number(flavor.revenue || 0);
      flavours.set(key, entry);
    }));
    const rows = [...flavours.values()].sort((a, b) => b[metric] - a[metric] || a.label.localeCompare(b.label));
    const hasSales = rows.some((row) => row.quantity > 0 || row.revenue > 0);
    refs.empty.hidden = periods.length > 0 && rows.length > 0;
    refs.scroll.hidden = !(periods.length > 0 && rows.length > 0);
    refs.foot.replaceChildren();
    if (!periods.length || !rows.length) {
      refs.head.replaceChildren();
      refs.body.replaceChildren();
      if (refs.sheetFootnote) refs.sheetFootnote.textContent = 'No flavours sold in this period';
      return;
    }
    const maximumCell = Math.max(1, ...rows.flatMap((row) => volumes.map((volume) => Number(row.cells[volume.key]?.[metric] || 0))));
    refs.head.innerHTML = `
      <tr>
        <th class="is-flavor" scope="col">Flavour</th>
        ${volumes.map((volume) => `<th scope="col" class="is-size"><a class="product-flavor-drill-link is-column" href="${escapeHtml(analyticsHref('volume', '', volume.key))}" title="Open analytics for every ${escapeHtml(volume.label)} flavour">${escapeHtml(volume.label)}</a></th>`).join('')}
        <th class="is-total is-num" scope="col">Total</th>
      </tr>
    `;
    refs.body.innerHTML = rows.map((row) => `
      <tr>
        <th class="is-flavor" scope="row"><a class="product-flavor-drill-link" href="${escapeHtml(analyticsHref('flavor', row.key))}" title="Open complete ${escapeHtml(row.label)} analytics">${escapeHtml(row.label)}</a></th>
        ${volumes.map((volume) => {
          const value = Number(row.cells[volume.key]?.[metric] || 0);
          const fill = Math.max(value > 0 ? 1.5 : 0, Math.min(100, (value / maximumCell) * 100));
          const title = `${row.label} · ${volume.label} · ${formatMetric(value)}`;
          return value === 0
            ? '<td class="is-value is-zero"><span class="pp-muted">—</span></td>'
            : `<td class="is-value" style="--cell-fill:${fill.toFixed(1)}%"><a class="product-flavor-cell-link pp-cell-link" href="${escapeHtml(analyticsHref('sku', row.key, volume.key))}" title="${escapeHtml(title)}"><span class="pp-cell-bar" aria-hidden="true"><i></i></span><span class="pp-cell-value">${escapeHtml(formatMetric(value))}</span></a></td>`;
        }).join('')}
        <td class="is-total is-num">${escapeHtml(formatMetric(row[metric]))}</td>
      </tr>
    `).join('');
    if (refs.sheetFootnote) {
      const total = rows.reduce((sum, row) => sum + row[metric], 0);
      refs.sheetFootnote.textContent = `${formatInteger(rows.length)} flavour${rows.length === 1 ? '' : 's'} × ${formatInteger(volumes.length)} size${volumes.length === 1 ? '' : 's'} · ${metric === 'revenue' ? formatCompactCurrency(total) : `${formatInteger(total)} units`}${hasSales ? '' : ' · no sales yet'}`;
    }
  };

  // Stacked bars per period: the top five flavours in the deep palette by order, the rest in grey.
  // Hover moves one tooltip; the bars are not redrawn.
  const chartPalette = ['var(--ed-p1)', 'var(--ed-p2)', 'var(--ed-p3)', 'var(--ed-p4)', 'var(--ed-p5)'];
  let chartModel = null;
  const renderChart = () => {
    if (!refs.chart) return;
    const periods = [...(state.data?.periods || [])].reverse();
    const metric = state.metric;
    refs.chartTitle.textContent = `${metric === 'revenue' ? 'Revenue' : 'Units'} by ${grainLabel()}`;
    if (!periods.length) {
      refs.chart.innerHTML = '';
      refs.chartLegend.innerHTML = '';
      refs.chartCard.hidden = true;
      chartModel = null;
      return;
    }
    refs.chartCard.hidden = false;
    const totals = new Map();
    periods.forEach((period) => (period.flavors || []).forEach((flavor) => {
      const key = flavor.key || flavor.label;
      totals.set(key, { label: flavor.label || 'Unspecified', value: (totals.get(key)?.value || 0) + Number(flavor[metric] || 0) });
    }));
    const ranked = [...totals.entries()].sort((a, b) => b[1].value - a[1].value);
    const top = ranked.slice(0, 5);
    const hasOthers = ranked.length > 5;
    const series = [...top.map(([key, entry], index) => ({ key, label: entry.label, color: chartPalette[index] })), ...(hasOthers ? [{ key: '__others', label: 'Others', color: 'var(--ed-p0)' }] : [])];
    const topKeys = new Set(top.map(([key]) => key));
    const columns = periods.map((period) => {
      const values = Object.fromEntries(series.map((item) => [item.key, 0]));
      (period.flavors || []).forEach((flavor) => {
        const key = flavor.key || flavor.label;
        values[topKeys.has(key) ? key : '__others'] = (values[topKeys.has(key) ? key : '__others'] || 0) + Number(flavor[metric] || 0);
      });
      return { label: period.label || period.key, values, total: Object.values(values).reduce((sum, value) => sum + value, 0) };
    });
    refs.chartSub.textContent = `${hasOthers ? 'Top five flavours and the rest' : 'Every flavour'}, ${periodPhrase()}`;
    refs.chartLegend.innerHTML = series.map((item) => `<span><i style="background:${item.color}"></i>${escapeHtml(item.label)}</span>`).join('');
    if (!columns.some((column) => column.total > 0)) {
      refs.chartLegend.innerHTML = '';
      refs.chart.innerHTML = `<div class="ed-empty pp-chart-empty"><strong>No sales ${escapeHtml(periodPhrase())}</strong><span>Try a wider period or All time.</span></div>`;
      chartModel = null;
      return;
    }
    const peak = Math.max(metric === 'revenue' ? 1 : 2, ...columns.map((column) => column.total));
    const rawStep = peak / 2;
    const magnitude = 10 ** Math.floor(Math.log10(rawStep));
    const step = [1, 2, 2.5, 5, 10].map((factor) => factor * magnitude).find((candidate) => candidate >= rawStep) || rawStep;
    const maximum = step * 2;
    const tick = (value) => (metric === 'revenue' ? `Rp ${new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 }).format(value)}` : new Intl.NumberFormat('en-US', { notation: value >= 1000 ? 'compact' : 'standard', maximumFractionDigits: 1 }).format(value));
    const every = Math.max(1, Math.ceil(columns.length / Math.max(3, Math.min(14, Math.floor((refs.chart.clientWidth - 44) / 48)))));
    chartModel = { columns, series, metric };
    refs.chart.style.setProperty('--pp-cols', String(columns.length));
    refs.chart.innerHTML = `
      <div class="pp-stack-grid" aria-hidden="true">${[maximum, step, 0].map((value) => `<span>${escapeHtml(tick(value))}</span>`).join('')}</div>
      <div class="pp-stack-bars">${columns.map((column, index) => `<div class="pp-stack-col" data-col="${index}">${series.map((item) => {
        const value = column.values[item.key] || 0;
        return value > 0 ? `<i style="height:${((value / maximum) * 100).toFixed(2)}%;background:${item.color}"></i>` : '';
      }).join('')}${index % every === 0 ? `<span>${escapeHtml(column.label)}</span>` : ''}</div>`).join('')}</div>
      <div class="pp-chart-tip" data-flavor-chart-tip role="tooltip" hidden></div>`;
  };
  refs.chart?.addEventListener('pointermove', (event) => {
    const column = event.target instanceof Element ? event.target.closest('[data-col]') : null;
    const tip = refs.chart.querySelector('[data-flavor-chart-tip]');
    if (!tip || !chartModel) return;
    if (!column) { tip.hidden = true; return; }
    const data = chartModel.columns[Number(column.dataset.col)];
    tip.innerHTML = `<strong>${escapeHtml(data.label)}</strong>${chartModel.series.filter((item) => data.values[item.key] > 0).reverse().map((item) => `<span class="pp-tip-row"><i style="background:${item.color}"></i>${escapeHtml(item.label)}<b>${escapeHtml(formatMetric(data.values[item.key], chartModel.metric))}</b></span>`).join('')}<span class="pp-tip-row is-total">Total<b>${escapeHtml(formatMetric(data.total, chartModel.metric))}</b></span>`;
    tip.hidden = false;
    const box = refs.chart.getBoundingClientRect();
    const colBox = column.getBoundingClientRect();
    const left = Math.max(4, Math.min(box.width - tip.offsetWidth - 4, colBox.left - box.left + colBox.width / 2 - tip.offsetWidth / 2));
    tip.style.transform = `translate(${left.toFixed(0)}px, 0)`;
  });
  refs.chart?.addEventListener('pointerleave', () => { const tip = refs.chart.querySelector('[data-flavor-chart-tip]'); if (tip) tip.hidden = true; });
  let chartWidth = 0;
  window.addEventListener('resize', () => {
    if (!refs.chart || !state.data || Math.abs(refs.chart.clientWidth - chartWidth) < 40) return;
    chartWidth = refs.chart.clientWidth;
    renderChart();
  });

  const readAllTimeRange = async () => {
    const url = new URL(root.dataset.endpoint, window.location.href);
    url.searchParams.set('action', 'status');
    const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    const payload = await response.json();
    if (!response.ok || !payload?.ok) throw new Error(payload?.message || 'Could not read the available sales range.');
    const oldest = String(payload?.mirror?.oldest_order_at || '').slice(0, 10);
    const newest = String(payload?.mirror?.newest_order_at || '').slice(0, 10);
    return {
      startDate: oldest || `${currentYear}-01-01`,
      endDate: newest || currentDate
    };
  };

  const loadBreakdown = async () => {
    const requestId = ++state.requestId;
    setStatus('Updating sales…', 'loading');
    refs.body.innerHTML = '<tr><td class="product-flavor-loading-cell">Preparing the breakdown…</td></tr>';
    refs.head.replaceChildren();
    refs.foot.replaceChildren();
    refs.empty.hidden = true;
    refs.scroll.hidden = false;

    try {
      if (state.scope === 'all') {
        const range = await readAllTimeRange();
        if (requestId !== state.requestId) return;
        state.startDate = range.startDate;
        state.endDate = range.endDate;
      }
      const url = new URL(root.dataset.endpoint, window.location.href);
      url.searchParams.set('action', 'product_flavor_breakdown');
      url.searchParams.set('product', state.product);
      url.searchParams.set('grain', state.grain);
      url.searchParams.set('start_date', state.startDate);
      url.searchParams.set('end_date', state.endDate);
      const response = await fetch(url, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
        cache: 'no-store'
      });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok || !payload?.ok) {
        throw new Error(payload?.message || 'The flavor breakdown could not be loaded.');
      }
      if (requestId !== state.requestId) return;
      state.data = payload;
      renderSheet();
      if (refs.export) refs.export.disabled = !payload.periods?.length;
      setStatus(`Updated ${new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`);
    } catch (error) {
      if (requestId !== state.requestId) return;
      refs.scroll.hidden = true;
      refs.empty.hidden = false;
      refs.empty.querySelector('strong').textContent = 'Could not load the breakdown';
      refs.empty.querySelector('p').textContent = error?.message || 'Please try again.';
      setStatus('Sales unavailable', 'error');
      if (refs.export) refs.export.disabled = true;
      if (refs.sheetFootnote) refs.sheetFootnote.textContent = 'Sales unavailable';
    }
  };

  const csvCell = (value) => `"${String(value ?? '').replace(/"/g, '""')}"`;
  const exportCsv = () => {
    const data = state.data;
    if (!data?.periods?.length) return;
    const volumes = data.volumes || [];
    const rows = [
      ['Period', 'Flavor', ...volumes.map((volume) => volume.label), 'Total units', 'Seller revenue']
    ];
    data.periods.forEach((period) => {
      (period.flavors || []).forEach((flavor) => {
        rows.push([
          period.label,
          flavor.label,
          ...volumes.map((volume) => Number(flavor.volumes?.[volume.key]?.quantity || 0)),
          Number(flavor.quantity || 0),
          Number(flavor.revenue || 0)
        ]);
      });
    });
    const blob = new Blob([rows.map((row) => row.map(csvCell).join(',')).join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `${state.product}-flavor-volume-${state.startDate}-to-${state.endDate}.csv`;
    document.body.appendChild(link);
    link.click();
    window.setTimeout(() => {
      URL.revokeObjectURL(link.href);
      link.remove();
    }, 0);
  };

  refs.close?.addEventListener('click', (event) => {
    if (window.history.length <= 1 || !document.referrer.startsWith(window.location.origin)) return;
    event.preventDefault();
    window.history.back();
  });

  refs.scopeButtons.forEach((button) => {
    button.addEventListener('click', async () => {
      state.scope = button.dataset.scope || 'year';
      setActiveButton(refs.scopeButtons, 'scope', state.scope);
      refs.dateForm.hidden = state.scope !== 'custom';
      if (state.scope === 'custom') {
        refs.startDate.value = state.startDate;
        refs.endDate.value = state.endDate;
        refs.startDate.focus();
        return;
      }
      if (['today', 'month', 'year'].includes(state.scope)) {
        const current = isoDate(new Date());
        state.startDate = state.scope === 'today' ? current : state.scope === 'month' ? `${current.slice(0, 7)}-01` : `${current.slice(0, 4)}-01-01`;
        state.endDate = current;
        state.grain = state.scope === 'year' ? 'week' : 'day';
        setActiveButton(refs.grainButtons, 'grain', state.grain);
      }
      await loadBreakdown();
    });
  });

  refs.grainButtons.forEach((button) => {
    button.addEventListener('click', async () => {
      state.grain = button.dataset.grain || 'month';
      setActiveButton(refs.grainButtons, 'grain', state.grain);
      await loadBreakdown();
    });
  });

  refs.metricButtons.forEach((button) => {
    button.addEventListener('click', () => {
      state.metric = button.dataset.metric || 'quantity';
      setActiveButton(refs.metricButtons, 'metric', state.metric);
      renderSheet();
    });
  });

  refs.dateForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const startDate = refs.startDate.value;
    const endDate = refs.endDate.value;
    if (!startDate || !endDate || startDate > endDate) {
      refs.startDate.setCustomValidity(startDate > endDate ? 'Start date must be before the end date.' : '');
      refs.startDate.reportValidity();
      return;
    }
    refs.startDate.setCustomValidity('');
    state.startDate = startDate;
    state.endDate = endDate;
    await loadBreakdown();
  });

  refs.export?.addEventListener('click', exportCsv);
  refs.startDate.value = state.startDate;
  refs.endDate.value = state.endDate;
  loadBreakdown();
})();
