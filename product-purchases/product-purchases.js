const root = document.querySelector('[data-product-purchases]');

if (root) {
  const refs = Object.fromEntries(['form', 'product', 'period', 'start', 'end', 'apply', 'status', 'results', 'title', 'caption', 'all', 'ordered', 'received', 'remaining', 'value', 'order-count', 'table-title', 'search-label', 'search', 'table-head', 'rows', 'export', 'avg', 'avg-change', 'received-share', 'chart', 'chart-title', 'chart-sub', 'foot', 'head', 'pager', 'page-prev', 'page-next', 'page-text'].map((key) => [key, root.querySelector(`[data-purchases-${key}]`)]));
  const metricButtons = Array.from(root.querySelectorAll('[data-purchases-metric-value]'));
  let chartMetric = 'units';
  let monthly = null;
  let previousYear = null;
  // Six purchased products a page, like the board ("6 of 38 purchased products", 1 / 7).
  const pageSize = 6;
  let page = 0;
  const integer = (value) => Number(value || 0).toLocaleString('id-ID');
  const money = (value) => `Rp ${Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 })}`;
  const compactRupiah = (value) => {
    const amount = Number(value || 0);
    if (Math.abs(amount) < 1e6) return money(Math.round(amount));
    const [divisor, suffix, digits] = Math.abs(amount) >= 1e9 ? [1e9, 'B', 2] : [1e6, 'M', 1];
    return `Rp ${(amount / divisor).toFixed(digits)}${suffix}`;
  };
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
  const dateLabel = (value) => new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' }).format(new Date(`${value}T00:00:00+07:00`));
  const orderDate = (value) => new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' }).format(new Date(`${value.replace(' ', 'T')}Z`));
  const today = () => {
    const parts = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date());
    const part = (type) => parts.find((item) => item.type === type).value;
    return `${part('year')}-${part('month')}-${part('day')}`;
  };
  const presetDates = (preset) => {
    const end = today();
    const date = new Date(`${end}T12:00:00Z`);
    if (preset === 'all') return { start_date: '', end_date: '' };
    if (preset === 'month') return { start_date: `${end.slice(0, 7)}-01`, end_date: end };
    if (preset === 'year') return { start_date: `${end.slice(0, 4)}-01-01`, end_date: end };
    if (preset === 'lastmonth') {
      date.setUTCDate(1);
      date.setUTCDate(0);
      const last = date.toISOString().slice(0, 10);
      return { start_date: `${last.slice(0, 7)}-01`, end_date: last };
    }
    date.setUTCDate(date.getUTCDate() - 29);
    return { start_date: date.toISOString().slice(0, 10), end_date: end };
  };
  let data = null;
  let controller = null;
  let requestedSku = '';
  let appliedFilters = null;

  const setDateControls = (filters) => {
    refs.start.value = filters.start_date;
    refs.end.value = filters.end_date;
    refs.start.disabled = refs.end.disabled = refs.period.value === 'all';
  };
  const readLocation = () => {
    const params = new URLSearchParams(location.search);
    requestedSku = params.get('sku') || '';
    const hasDates = params.has('start_date') || params.has('end_date');
    const allTime = params.get('period') === 'all';
    refs.period.value = allTime ? 'all' : hasDates ? 'custom' : 'year';
    setDateControls(hasDates && !allTime
      ? { start_date: params.get('start_date') || '', end_date: params.get('end_date') || '' }
      : presetDates(refs.period.value));
    if (requestedSku && ![...refs.product.options].some((option) => option.value === requestedSku)) refs.product.add(new Option(requestedSku, requestedSku));
    refs.product.value = requestedSku;
    refs.search.value = '';
  };
  const reportUrl = (sku, filters = appliedFilters) => {
    const url = new URL('./', location.href);
    if (sku) url.searchParams.set('sku', sku);
    if (filters.start_date && filters.end_date) {
      url.searchParams.set('start_date', filters.start_date);
      url.searchParams.set('end_date', filters.end_date);
    } else url.searchParams.set('period', 'all');
    return `${url.pathname}${url.search}`;
  };
  const unitCost = (value, quantity) => (Number(quantity) > 0 ? Number(value) / Number(quantity) : 0);
  const visibleProducts = () => {
    const query = refs.search.value.trim().toLowerCase();
    return data.products.filter((product) => product.order_count > 0 && (!query || `${product.product_name} ${product.sku}`.toLowerCase().includes(query)));
  };
  const renderRows = () => {
    if (!data) return;
    if (data.selected_product) {
      refs['table-head'].innerHTML = '<tr><th scope="col">Purchase order</th><th scope="col">PO date</th><th scope="col" class="is-num">Ordered</th><th scope="col" class="is-num">Received</th><th scope="col" class="is-num">Still to arrive</th><th scope="col" class="is-num">Unit cost</th><th scope="col" class="is-num">Value</th></tr>';
      refs.rows.innerHTML = data.orders.length ? data.orders.map((order) => {
        const status = { pending: 'Waiting for delivery', partially_received: 'Partially received', received: 'Received in full' }[order.status] || order.status;
        const type = order.order_type === 'overflow' ? 'Overflow stock' : 'Stock reorder';
        const remaining = Math.max(0, Number(order.ordered_qty || 0) - Number(order.received_qty || 0));
        return `<tr><td class="pp-name"><a class="pp-mono" href="../dashboard/?view=po-detail&amp;po=${Number(order.id)}">${escapeHtml(order.po_number)}</a><small>${escapeHtml(status)} · ${escapeHtml(type)}${order.tag ? ` · ${escapeHtml(order.tag)}` : ''}</small></td><td class="pp-nowrap">${escapeHtml(orderDate(order.ordered_at))}</td><td class="is-num">${integer(order.ordered_qty)}</td><td class="is-num">${integer(order.received_qty)}</td><td class="is-num${remaining ? ' is-open' : ''}">${integer(remaining)}</td><td class="is-num">${money(order.unit_cost)}</td><td class="is-num">${money(order.purchase_value)}</td></tr>`;
      }).join('') : '<tr><td colspan="7" class="pp-table-empty product-purchases-empty"><strong>No purchases for this product in the selected period.</strong><span>Try a wider date range.</span></td></tr>';
      refs.foot.textContent = `${integer(data.orders.length)} purchase order${data.orders.length === 1 ? '' : 's'} · the PO number opens its details`;
      if (refs.pager) refs.pager.hidden = true;
    } else {
      const query = refs.search.value.trim();
      const allRows = visibleProducts();
      const pages = Math.max(1, Math.ceil(allRows.length / pageSize));
      page = Math.min(Math.max(0, page), pages - 1);
      const rows = allRows.slice(page * pageSize, (page + 1) * pageSize);
      // The API has no PO number per product, so Latest PO shows the latest PO date and opens its POs.
      refs['table-head'].innerHTML = '<tr><th scope="col">Product</th><th scope="col" class="is-num">POs</th><th scope="col" class="is-num">Ordered</th><th scope="col" class="is-num">Received</th><th scope="col" class="is-num">Value</th><th scope="col" class="is-num">Unit cost</th><th scope="col">Latest PO</th></tr>';
      refs.rows.innerHTML = rows.length ? rows.map((product) => `<tr><td class="pp-name"><a class="pp-plain-link" href="${escapeHtml(reportUrl(product.sku))}" data-purchases-sku="${escapeHtml(product.sku)}"><strong>${escapeHtml(product.product_name)}</strong></a><small class="pp-mono">${escapeHtml(product.sku)}</small></td><td class="is-num">${integer(product.order_count)}</td><td class="is-num">${integer(product.ordered_qty)}</td><td class="is-num">${integer(product.received_qty)}</td><td class="is-num" title="${escapeHtml(money(product.purchase_value))}">${compactRupiah(product.purchase_value)}</td><td class="is-num">${money(Math.round(unitCost(product.purchase_value, product.ordered_qty)))}</td><td class="pp-nowrap">${product.last_order_at ? `<a class="pp-mono" href="${escapeHtml(reportUrl(product.sku))}" data-purchases-chart-sku="${escapeHtml(product.sku)}" title="Open the POs for this product">${escapeHtml(orderDate(product.last_order_at))}</a>` : '<span class="pp-muted">—</span>'}</td></tr>`).join('') : `<tr><td colspan="7" class="pp-table-empty product-purchases-empty">${query ? '<strong>No purchased products match your search.</strong><span>Try a product name or SKU.</span>' : '<strong>No purchases in the selected period.</strong><span>Try a wider date range.</span>'}</td></tr>`;
      const bought = data.products.filter((product) => product.order_count > 0).length;
      refs.foot.textContent = `${integer(rows.length)} of ${integer(query ? allRows.length : bought)} purchased product${bought === 1 ? '' : 's'} · each links to its POs`;
      if (refs.pager) refs.pager.hidden = allRows.length <= pageSize;
      if (refs['page-text']) refs['page-text'].textContent = `${page + 1} / ${pages}`;
      if (refs['page-prev']) refs['page-prev'].disabled = page <= 0;
      if (refs['page-next']) refs['page-next'].disabled = page >= pages - 1;
    }
  };
  // "Bought each month" from the API's monthly totals (action=monthly). All products: the five largest
  // products by order in the deep palette, the rest in grey. One product: a single ink series.
  // Hover moves one tooltip; nothing is redrawn.
  const chartPalette = ['var(--ed-p1)', 'var(--ed-p2)', 'var(--ed-p3)', 'var(--ed-p4)', 'var(--ed-p5)'];
  let chartModel = null;
  const compactMoney = (value) => `Rp ${new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 }).format(value)}`;
  const renderChart = () => {
    if (!data || !refs.chart) return;
    const isValue = chartMetric === 'value';
    const field = isValue ? 'purchase_value' : 'ordered_qty';
    metricButtons.forEach((button) => button.setAttribute('aria-pressed', button.dataset.purchasesMetricValue === chartMetric ? 'true' : 'false'));
    const selected = data.selected_product;
    refs['chart-title'].textContent = 'Bought each month';
    refs['chart-sub'].textContent = selected
      ? `${isValue ? 'Purchase value' : 'Units'} on this product's confirmed purchase orders`
      : `${isValue ? 'Purchase value' : 'Units'} on confirmed purchase orders, by product`;
    chartModel = null;
    if (!monthly || monthly.error || !Array.isArray(monthly.months)) {
      refs.chart.innerHTML = `<div class="ed-empty pp-chart-empty" role="status"><strong>Monthly totals could not be loaded</strong><span>${escapeHtml(monthly?.error || 'Apply the filters again to retry.')}</span></div>`;
      return;
    }
    const months = monthly.months;
    if (!months.length || months.every((month) => !Number(month.ordered_qty))) {
      refs.chart.innerHTML = '<div class="ed-empty pp-chart-empty"><strong>No purchase orders in this period</strong><span>Try a wider date range.</span></div>';
      return;
    }
    // Stack by product (the board's Syrup / Drops / Bubur): SKUs share a product when their brand and
    // product codes match (SKU = brand · unit · volume · flavour · product). The legend names the
    // product by the words every SKU name in it ends with.
    const families = new Map();
    (monthly.products || []).forEach((product) => {
      const sku = String(product.sku || '');
      const key = /^\d{12}$/.test(sku) ? `${sku.slice(0, 2)}:${sku.slice(10, 12)}` : sku;
      const family = families.get(key) || { key, names: [], skus: new Set(), units: 0, value: 0 };
      family.names.push(String(product.product_name || sku));
      family.skus.add(sku);
      family.units += Number(product.ordered_qty || 0);
      family.value += Number(product.purchase_value || 0);
      families.set(key, family);
    });
    const familyLabel = (family) => {
      const words = family.names.map((name) => name.trim().split(/\s+/));
      if (words.length > 1) {
        const shared = [];
        for (let index = 1; index <= Math.min(...words.map((list) => list.length)); index += 1) {
          const word = words[0][words[0].length - index];
          if (words.every((list) => list[list.length - index].toLowerCase() === word.toLowerCase())) shared.unshift(word);
          else break;
        }
        if (shared.length) return shared.join(' ');
      }
      return family.names[0].replace(/^\d+(?:[.,]\d+)?\s*[a-zA-Z]+\s+/, '');
    };
    const ranked = [...families.values()].sort((a, b) => (field === 'purchase_value' ? b.value - a.value : b.units - a.units));
    const top = selected ? ranked.slice(0, 1) : ranked.slice(0, 5);
    const skuFamily = new Map();
    top.forEach((family) => family.skus.forEach((sku) => skuFamily.set(sku, family.key)));
    const hasOthers = !selected && ranked.length > top.length;
    const series = [
      ...top.map((family, index) => ({ key: family.key, label: selected ? (selected.product_name || family.names[0]) : familyLabel(family), color: selected ? 'var(--ed-ink)' : chartPalette[index] })),
      ...(hasOthers ? [{ key: '__others', label: `${ranked.length - top.length} other product${ranked.length - top.length === 1 ? '' : 's'}`, color: 'var(--ed-p0)' }] : [])
    ];
    const multiYear = months[0].month.slice(0, 4) !== months.at(-1).month.slice(0, 4);
    const columns = months.map((month) => {
      const values = Object.fromEntries(series.map((item) => [item.key, 0]));
      (month.skus || []).forEach((line) => {
        const key = skuFamily.get(line.sku) || '__others';
        if (key in values) values[key] += Number(line[field] || 0);
      });
      const date = new Date(`${month.month}-01T00:00:00Z`);
      return {
        label: new Intl.DateTimeFormat('en-US', { month: 'short', year: multiYear ? '2-digit' : undefined, timeZone: 'UTC' }).format(date),
        title: month.label,
        values,
        total: Number(month[field] || 0),
        orders: Number(month.order_count || 0)
      };
    });
    const peak = Math.max(1, ...columns.map((column) => column.total));
    const rawStep = peak / 2;
    const magnitude = 10 ** Math.floor(Math.log10(rawStep));
    const step = [1, 2, 2.5, 5, 10].map((factor) => factor * magnitude).find((candidate) => candidate >= rawStep) || rawStep;
    const maximum = step * 2;
    const tick = (value) => (isValue ? compactMoney(value) : new Intl.NumberFormat('en-US', { notation: value >= 1000 ? 'compact' : 'standard', maximumFractionDigits: 1 }).format(value));
    // Leave about 44px per month label so narrow phones skip labels instead of crowding them.
    const every = Math.max(1, Math.ceil(columns.length / Math.max(3, Math.min(12, Math.floor((refs.chart.clientWidth - 44) / 44)))));
    chartModel = { columns, series, isValue };
    refs.chart.innerHTML = `
      ${series.length > 1 ? `<div class="pp-legend is-squares" aria-hidden="true">${series.map((item) => `<span><i style="background:${item.color}"></i>${escapeHtml(item.label)}</span>`).join('')}</div>` : ''}
      <div class="pp-stack-wrap is-inline" role="img" aria-label="${escapeHtml(`${isValue ? 'Purchase value' : 'Units bought'} each month, ${columns[0].title} to ${columns.at(-1).title}`)}" style="--pp-cols:${columns.length}">
        <div class="pp-stack-grid" aria-hidden="true">${[maximum, step, 0].map((value) => `<span>${escapeHtml(tick(value))}</span>`).join('')}</div>
        <div class="pp-stack-bars${columns.length <= 8 ? ' is-few' : ''}">${columns.map((column, index) => `<div class="pp-stack-col" data-col="${index}">${series.map((item) => {
          const value = column.values[item.key] || 0;
          return value > 0 ? `<i style="height:${((value / maximum) * 100).toFixed(2)}%;background:${item.color}"></i>` : '';
        }).join('')}${index % every === 0 || index === columns.length - 1 ? `<span>${escapeHtml(column.label)}</span>` : ''}</div>`).join('')}</div>
        <div class="pp-chart-tip" data-purchases-chart-tip role="tooltip" hidden></div>
      </div>`;
  };
  refs.chart?.addEventListener('pointermove', (event) => {
    const column = event.target instanceof Element ? event.target.closest('[data-col]') : null;
    const tip = refs.chart.querySelector('[data-purchases-chart-tip]');
    if (!tip || !chartModel) return;
    if (!column) { tip.hidden = true; return; }
    const entry = chartModel.columns[Number(column.dataset.col)];
    const fmt = (value) => (chartModel.isValue ? money(Math.round(value)) : integer(value));
    tip.innerHTML = `<strong>${escapeHtml(entry.title)}</strong>${chartModel.series.length > 1 ? chartModel.series.filter((item) => entry.values[item.key] > 0).map((item) => `<span class="pp-tip-row"><i style="background:${item.color}"></i>${escapeHtml(item.label)}<b>${escapeHtml(fmt(entry.values[item.key]))}</b></span>`).join('') : ''}<span class="pp-tip-row is-total">${chartModel.isValue ? 'Purchase value' : 'Units'}<b>${escapeHtml(fmt(entry.total))}</b></span><span class="pp-tip-row">Purchase orders<b>${escapeHtml(integer(entry.orders))}</b></span>`;
    tip.hidden = false;
    const box = column.closest('.pp-stack-wrap').getBoundingClientRect();
    const colBox = column.getBoundingClientRect();
    const left = Math.max(0, Math.min(box.width - tip.offsetWidth, colBox.left - box.left + colBox.width / 2 - tip.offsetWidth / 2));
    tip.style.transform = `translate(${left.toFixed(0)}px, 0)`;
  });
  refs.chart?.addEventListener('pointerleave', () => { const tip = refs.chart.querySelector('[data-purchases-chart-tip]'); if (tip) tip.hidden = true; });
  let chartWidth = 0;
  const rerenderOnWidth = () => {
    if (!refs.chart || Math.abs(refs.chart.clientWidth - chartWidth) < 40) return;
    chartWidth = refs.chart.clientWidth;
    renderChart();
  };
  window.addEventListener('resize', rerenderOnWidth);
  // The chart can first draw while its card is still hidden (no width, so every 4th month label);
  // drawing again once the card has its width keeps every month label the board shows.
  if (refs.chart && 'ResizeObserver' in window) new ResizeObserver(rerenderOnWidth).observe(refs.chart);
  // Average unit cost against the same dates a year earlier (a second, smaller request).
  const renderAverageChange = (average) => {
    const node = refs['avg-change'];
    if (!node) return;
    const before = previousYear && Number(previousYear.ordered_qty) > 0 ? unitCost(previousYear.purchase_value, previousYear.ordered_qty) : null;
    if (average === null || before === null || !before) {
      node.textContent = appliedFilters?.start_date ? (average === null ? 'No units ordered' : 'No purchases a year earlier') : 'Across all purchase orders';
      return;
    }
    const change = ((average - before) / before) * 100;
    // A higher unit cost is worse, so it reads red; a lower one green.
    node.innerHTML = `<span class="${change > 0 ? 'is-down' : change < 0 ? 'is-up' : ''}">${change > 0 ? '+' : change < 0 ? '−' : ''}${Math.abs(change).toFixed(1)}%</span> vs last year`;
  };
  const shiftYear = (iso) => {
    const [year, month, day] = String(iso).split('-').map(Number);
    const last = new Date(Date.UTC(year - 1, month, 0)).getUTCDate();
    return `${year - 1}-${String(month).padStart(2, '0')}-${String(Math.min(day, last)).padStart(2, '0')}`;
  };
  const render = () => {
    const selected = data.selected_product;
    const products = [...data.products].sort((a, b) => a.product_name.localeCompare(b.product_name) || a.sku.localeCompare(b.sku));
    refs.product.replaceChildren(new Option('All products', ''), ...products.map((product) => new Option(`${product.product_name} · ${product.sku}`, product.sku)));
    refs.product.value = data.sku;
    refs.title.textContent = selected?.product_name || 'All products';
    if (refs.head) refs.head.hidden = !selected;
    const period = data.period.start_date ? `${dateLabel(data.period.start_date)} – ${dateLabel(data.period.end_date)}` : 'All time';
    refs.caption.textContent = `${selected ? `SKU ${selected.sku} · ` : ''}${period} · Jakarta time`;
    document.title = `${selected?.product_name || 'Purchases by product'} | Purchase history`;
    refs.all.hidden = !selected;
    refs.all.href = reportUrl('');
    refs.ordered.textContent = integer(data.totals.ordered_qty);
    refs.received.textContent = integer(data.totals.received_qty);
    const totalValue = Number(data.totals.purchase_value || 0);
    refs.value.textContent = totalValue >= 1e7 ? `Rp ${new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: totalValue >= 1e9 ? 2 : 1 }).format(totalValue)}` : money(totalValue);
    refs.value.title = money(totalValue);
    refs['order-count'].textContent = `${integer(data.totals.order_count)} purchase order${data.totals.order_count === 1 ? '' : 's'}`;
    const average = Number(data.totals.ordered_qty) > 0 ? unitCost(data.totals.purchase_value, data.totals.ordered_qty) : null;
    refs.avg.textContent = average === null ? '—' : money(Math.round(average));
    renderAverageChange(average);
    refs['received-share'].textContent = Number(data.totals.ordered_qty) > 0 ? `${Math.round((Number(data.totals.received_qty) / Number(data.totals.ordered_qty)) * 100)}% of units` : 'Nothing ordered yet';
    refs['table-title'].textContent = selected ? 'Purchase orders for this product' : 'By product';
    refs['search-label'].hidden = Boolean(selected);
    renderRows();
    renderChart();
    refs.results.hidden = false;
    refs.export.disabled = false;
  };
  const exportCsv = () => {
    if (!data) return;
    const cell = (value) => `"${String(value ?? '').replace(/"/g, '""')}"`;
    const lines = data.selected_product
      ? [['PO number', 'Status', 'Type', 'Tag', 'PO date', 'Ordered', 'Received', 'Still to arrive', 'Unit cost', 'Purchase value'],
        ...data.orders.map((order) => [order.po_number, order.status, order.order_type, order.tag, order.ordered_at, order.ordered_qty, order.received_qty, Math.max(0, order.ordered_qty - order.received_qty), order.unit_cost, order.purchase_value])]
      : [['Product', 'SKU', 'POs', 'Ordered', 'Received', 'Still to arrive', 'Purchase value', 'Average unit cost', 'Last ordered'],
        ...visibleProducts().map((product) => [product.product_name, product.sku, product.order_count, product.ordered_qty, product.received_qty, product.remaining_qty, product.purchase_value, Math.round(unitCost(product.purchase_value, product.ordered_qty)), product.last_order_at])];
    const blob = new Blob([lines.map((line) => line.map(cell).join(',')).join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `purchases-${data.sku || 'all-products'}-${data.period.start_date || 'all-time'}${data.period.end_date ? `-to-${data.period.end_date}` : ''}.csv`;
    document.body.appendChild(link);
    link.click();
    setTimeout(() => { URL.revokeObjectURL(link.href); link.remove(); }, 0);
  };
  const load = async ({ updateHistory = true } = {}) => {
    controller?.abort();
    const requestController = new AbortController();
    controller = requestController;
    const filters = { sku: requestedSku, start_date: refs.start.value, end_date: refs.end.value };
    if (refs.period.value === 'all') filters.start_date = filters.end_date = '';
    refs.results.hidden = true;
    refs.apply.disabled = true;
    if (refs.export) refs.export.disabled = true;
    refs.status.classList.remove('is-error');
    refs.status.textContent = 'Loading purchase history…';
    root.setAttribute('aria-busy', 'true');
    const timeout = setTimeout(() => requestController.abort(new Error('Purchase history took too long to load. Please try again.')), 30000);
    try {
      if (refs.period.value !== 'all' && (!filters.start_date || !filters.end_date)) throw new Error('Choose a valid start and end date, or use All time.');
      const url = new URL(root.dataset.apiEndpoint, location.href);
      Object.entries(filters).forEach(([key, value]) => { if (value) url.searchParams.set(key, value); });
      // Monthly totals for the chart come from the same report rules (action=monthly), in parallel.
      const monthlyUrl = new URL(url);
      monthlyUrl.searchParams.set('action', 'monthly');
      const monthlyRequest = fetch(monthlyUrl, { credentials: 'same-origin', cache: 'no-store', signal: requestController.signal, headers: { Accept: 'application/json' } })
        .then(async (monthlyResponse) => {
          const monthlyPayload = await monthlyResponse.json().catch(() => ({}));
          if (!monthlyResponse.ok || monthlyPayload.ok !== true || !Array.isArray(monthlyPayload.months)) return { error: monthlyPayload.message || 'Monthly totals could not be loaded.' };
          return monthlyPayload;
        })
        .catch((error) => ({ error: error?.message || 'Monthly totals could not be loaded.' }));
      const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', signal: requestController.signal, headers: { Accept: 'application/json' } });
      const payload = await response.json();
      if (!response.ok || payload.ok !== true) throw new Error(payload.message || (response.status === 401 ? 'Your session expired. Open PO History to sign in again.' : 'Purchase history could not be loaded. Please try again.'));
      if (controller !== requestController) return;
      const monthlyPayload = await monthlyRequest;
      if (controller !== requestController) return;
      previousYear = null;
      if (filters.start_date && filters.end_date) {
        const previousUrl = new URL(url);
        previousUrl.searchParams.set('start_date', shiftYear(filters.start_date));
        previousUrl.searchParams.set('end_date', shiftYear(filters.end_date));
        previousUrl.searchParams.set('compare', 'previous_year');
        previousYear = await fetch(previousUrl, { credentials: 'same-origin', cache: 'no-store', signal: requestController.signal, headers: { Accept: 'application/json' } })
          .then((previousResponse) => previousResponse.json().then((body) => (previousResponse.ok && body.ok === true ? body.totals : null)))
          .catch(() => null);
        if (controller !== requestController) return;
      }
      monthly = monthlyPayload;
      data = payload;
      appliedFilters = filters;
      page = 0;
      render();
      refs.status.textContent = '';
      if (updateHistory) {
        const next = reportUrl(data.sku);
        if (`${location.pathname}${location.search}` !== next) history.pushState(null, '', next);
      }
    } catch (error) {
      if (controller !== requestController) return;
      refs.status.textContent = error.message || 'Purchase history could not be loaded. Please try again.';
      refs.status.classList.add('is-error');
    } finally {
      clearTimeout(timeout);
      if (controller === requestController) {
        refs.apply.disabled = false;
        root.setAttribute('aria-busy', 'false');
      }
    }
  };

  refs.form.addEventListener('submit', (event) => { event.preventDefault(); load(); });
  refs.period.addEventListener('change', () => {
    refs.start.disabled = refs.end.disabled = refs.period.value === 'all';
    if (refs.period.value === 'custom') return;
    setDateControls(presetDates(refs.period.value));
    load();
  });
  [refs.start, refs.end].forEach((input) => input.addEventListener('input', () => { refs.period.value = 'custom'; }));
  refs.product.addEventListener('change', () => { requestedSku = refs.product.value; load(); });
  refs.search.addEventListener('input', () => { page = 0; renderRows(); });
  refs['page-prev']?.addEventListener('click', () => { page -= 1; renderRows(); });
  refs['page-next']?.addEventListener('click', () => { page += 1; renderRows(); });
  refs.export?.addEventListener('click', exportCsv);
  metricButtons.forEach((button) => button.addEventListener('click', () => { chartMetric = button.dataset.purchasesMetricValue || 'units'; renderChart(); }));
  root.addEventListener('click', (event) => {
    const link = event.target.closest('[data-purchases-sku], [data-purchases-chart-sku], [data-purchases-all]');
    if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    requestedSku = link.dataset.purchasesSku || link.dataset.purchasesChartSku || '';
    refs.product.value = requestedSku;
    // A product link always keeps the range shown in the report, even if inputs were edited.
    refs.period.value = appliedFilters.start_date ? 'custom' : 'all';
    setDateControls(appliedFilters);
    refs.search.value = '';
    load();
  });
  window.addEventListener('popstate', () => { readLocation(); load({ updateHistory: false }); });
  readLocation();
  load({ updateHistory: false });
}
