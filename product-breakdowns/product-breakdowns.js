(() => {
  'use strict';

  // Product performance: every product, flavour and exact variant with its sales for a period,
  // the change against the period before, a trend line, its share and how long its stock lasts.
  // Sales come from the per-product analytics endpoint; the catalog search still finds any
  // product, flavour, size, tag or SKU and opens the matching analytics.
  const root = document.querySelector('[data-product-catalog]');
  if (!root) return;

  const refs = {
    search: root.querySelector('[data-catalog-search]'),
    clear: root.querySelector('[data-search-clear]'),
    groups: Array.from(root.querySelectorAll('[data-result-type]')),
    periods: Array.from(root.querySelectorAll('[data-perf-period]')),
    title: root.querySelector('[data-results-title]'),
    count: root.querySelector('[data-results-count]'),
    tree: root.querySelector('[data-catalog-results]'),
    rows: root.querySelector('[data-perf-rows]'),
    empty: root.querySelector('[data-catalog-empty]'),
    emptyText: root.querySelector('[data-perf-empty-text]'),
    emptyReset: root.querySelector('[data-empty-reset]'),
    movers: root.querySelector('[data-perf-movers]'),
    expand: root.querySelector('[data-perf-expand]'),
    sort: root.querySelector('[data-perf-sort]'),
    trendLabel: root.querySelector('[data-perf-trend-label]'),
    exportButton: document.querySelector('[data-perf-export]'),
    compare: document.querySelector('[data-perf-compare]')
  };

  const params = new URLSearchParams(window.location.search);
  const state = {
    catalog: [],
    entries: [],
    query: params.get('q') || '',
    group: ['product', 'flavor', 'volume'].includes(params.get('type')) ? params.get('type') : 'product',
    period: ['today', '30d', 'year', 'all'].includes(params.get('period')) ? params.get('period') : '30d',
    sort: ['revenue', 'quantity', 'change', 'name'].includes(params.get('sort')) ? params.get('sort') : 'revenue',
    open: new Set(),
    openTouched: false,
    stats: new Map(),
    variantStats: new Map(),
    flavourTrends: new Map(),
    stock: null,
    stockState: 'loading',
    range: null,
    loading: true,
    error: '',
    requestId: 0,
  };

  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
  }[character]));
  const normalize = (value) => String(value ?? '')
    .normalize('NFKD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, ' ')
    .trim();
  const number = (value) => new Intl.NumberFormat('id-ID').format(Math.round(Number(value || 0)));
  const rupiah = (value) => {
    const amount = Number(value || 0);
    if (Math.abs(amount) >= 1e9) return `Rp ${(amount / 1e9).toFixed(2)}B`;
    if (Math.abs(amount) >= 1e6) return `Rp ${(amount / 1e6).toFixed(1)}M`;
    return `Rp ${Math.round(amount).toLocaleString('id-ID')}`;
  };
  const percent = (value) => `${value > 0 ? '+' : value < 0 ? '−' : ''}${Math.abs(value).toFixed(1)}%`;
  const analyticsUrl = (product, dimension, flavor = '', volume = '') => {
    const query = new URLSearchParams({ product, dimension });
    if (flavor) query.set('flavor', flavor);
    if (volume) query.set('volume', volume);
    const scope = { today: 'today', year: 'year', all: 'all' }[state.period];
    if (scope) query.set('scope', scope);
    return `../dashboard/product-analytics/?${query.toString()}`;
  };
  const icons = {
    chevron: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m10 8 4 4-4 4"/></svg>',
    arrow: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6"/></svg>'
  };

  // ---------- catalog search index (products, flavours, sizes and exact variants) ----------
  const buildEntries = (products) => {
    const entries = [];
    products.forEach((product) => {
      const brands = Array.isArray(product.brands) ? product.brands : [];
      const variants = Array.isArray(product.variants) ? product.variants : [];
      const sharedTokens = [product.label, product.key, ...brands].join(' ');
      entries.push({
        type: 'product',
        product: product.key,
        href: analyticsUrl(product.key, 'product'),
        search: normalize(`${sharedTokens} ${variants.map((variant) => `${variant.sku} ${variant.tag}`).join(' ')}`)
      });
      (product.flavors || []).forEach((flavor) => {
        const matching = variants.filter((variant) => variant.flavor_key === flavor.key);
        entries.push({
          type: 'flavor',
          product: product.key,
          flavor: flavor.key,
          href: analyticsUrl(product.key, 'flavor', flavor.key),
          search: normalize(`${sharedTokens} ${flavor.label} ${flavor.key} ${matching.map((variant) => `${variant.sku} ${variant.tag}`).join(' ')}`)
        });
      });
      (product.volumes || []).forEach((volume) => {
        const matching = variants.filter((variant) => variant.volume_key === volume.key);
        entries.push({
          type: 'volume',
          product: product.key,
          volume: volume.key,
          href: analyticsUrl(product.key, 'volume', '', volume.key),
          search: normalize(`${sharedTokens} ${volume.label} ${volume.key} ${matching.map((variant) => `${variant.sku} ${variant.tag}`).join(' ')}`)
        });
      });
      const combinations = new Map();
      variants.forEach((variant) => {
        const key = `${variant.flavor_key}:${variant.volume_key}`;
        const existing = combinations.get(key) || { ...variant, skus: [], tags: [] };
        if (variant.sku) existing.skus.push(variant.sku);
        if (variant.tag) existing.tags.push(variant.tag);
        combinations.set(key, existing);
      });
      combinations.forEach((variant) => {
        entries.push({
          type: 'variant',
          product: product.key,
          flavor: variant.flavor_key,
          volume: variant.volume_key,
          href: analyticsUrl(product.key, 'sku', variant.flavor_key, variant.volume_key),
          search: normalize(`${sharedTokens} ${variant.flavor_label} ${variant.volume_label} ${variant.skus.join(' ')} ${variant.tags.join(' ')} ${variant.brand || ''}`)
        });
      });
    });
    return entries;
  };

  const queryWords = () => normalize(state.query).split(' ').filter(Boolean);
  const matchesQuery = (text, words = queryWords()) => !words.length || words.every((word) => text.includes(word));

  // ---------- data ----------
  const fetchJson = async (url) => {
    const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || payload?.ok === false) throw new Error(payload?.message || payload?.error || 'Request failed');
    return payload;
  };
  const ordersUrl = (values) => {
    const url = new URL(root.dataset.ordersEndpoint || '../api/orders/', window.location.href);
    Object.entries(values).forEach(([key, value]) => { if (value) url.searchParams.set(key, value); });
    return url;
  };
  const jakartaToday = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
  const shiftDays = (iso, days) => {
    const date = new Date(`${iso}T12:00:00Z`);
    date.setUTCDate(date.getUTCDate() + days);
    return date.toISOString().slice(0, 10);
  };
  const lastYear = (iso) => {
    const [year, month, day] = iso.split('-').map(Number);
    const last = new Date(Date.UTC(year - 1, month, 0)).getUTCDate();
    return `${year - 1}-${String(month).padStart(2, '0')}-${String(Math.min(day, last)).padStart(2, '0')}`;
  };
  const periodRanges = async (period) => {
    const today = jakartaToday();
    if (period === 'today') {
      return { current: { start: today, end: today, grain: 'hour' }, previous: { start: shiftDays(today, -1), end: shiftDays(today, -1), grain: 'hour' }, label: 'Today', trend: 'Today', compare: 'vs yesterday' };
    }
    if (period === 'year') {
      const start = `${today.slice(0, 4)}-01-01`;
      return { current: { start, end: today, grain: 'month' }, previous: { start: lastYear(start), end: lastYear(today), grain: 'month' }, label: 'This year', trend: 'This year', compare: 'vs the same days last year' };
    }
    if (period === 'all') {
      const status = await fetchJson(ordersUrl({ action: 'status' }));
      const start = String(status?.mirror?.oldest_order_at || `${today.slice(0, 4)}-01-01`).slice(0, 10);
      const end = String(status?.mirror?.newest_order_at || today).slice(0, 10);
      return { current: { start, end, grain: 'month' }, previous: null, label: 'All time', trend: 'All time', compare: '' };
    }
    return { current: { start: shiftDays(today, -29), end: today, grain: 'day' }, previous: { start: shiftDays(today, -59), end: shiftDays(today, -30), grain: 'day' }, label: 'Last 30 days', trend: '30 days', compare: 'vs previous 30 days' };
  };
  const analytics = (product, range, extra = {}) => fetchJson(ordersUrl({
    action: 'product_analytics', product, dimension: extra.dimension || 'product', flavor: extra.flavor || '',
    grain: range.grain, start_date: range.start, end_date: range.end
  }));
  const pool = async (items, limit, worker) => {
    let index = 0;
    const runners = Array.from({ length: Math.min(limit, items.length) }, async () => {
      while (index < items.length) {
        const item = items[index++];
        await worker(item);
      }
    });
    await Promise.all(runners);
  };

  // Stock cover per SKU from Stock coverage (days of stock at the 30-day demand).
  const stockForSkus = (skus) => {
    if (!state.stock) return null;
    let best = null;
    skus.forEach((sku) => {
      const item = state.stock.get(sku);
      if (!item) return;
      if (!best || item.days < best.days) best = item;
    });
    return best;
  };
  const loadStock = async () => {
    state.stockState = 'loading';
    try {
      const payload = await fetchJson(new URL(root.dataset.stockEndpoint || '../api/inventory-recap/', window.location.href));
      const map = new Map();
      const items = Array.isArray(payload?.items) ? payload.items : [];
      items.forEach((item) => {
        const daily = Number(item.average_30_day_demand || 0) / 30;
        const stock = Number(item.covered_stock ?? item.current_stock ?? 0);
        const days = daily > 0 ? Math.max(0, stock / daily) : Infinity;
        const risk = String(item.risk || '');
        const entry = { days, risk, item, tone: risk === 'urgent' ? 'is-bad' : ['triggered', 'partial', 'near'].includes(risk) ? 'is-warn' : '' };
        [item.sku, ...(Array.isArray(item.selling_skus) ? item.selling_skus : [])].filter(Boolean).forEach((sku) => {
          const existing = map.get(String(sku));
          if (!existing || entry.days < existing.days) map.set(String(sku), entry);
        });
      });
      state.stock = map;
      state.stockState = map.size ? 'ready' : 'empty';
    } catch (_error) {
      state.stock = null;
      state.stockState = 'error';
    }
    if (!state.loading) render();
  };

  const load = async () => {
    const requestId = ++state.requestId;
    state.loading = true;
    state.error = '';
    renderLoading();
    try {
      const range = await periodRanges(state.period);
      if (requestId !== state.requestId) return;
      state.range = range;
      const stats = new Map();
      const variantStats = new Map();
      const flavourTrends = new Map();
      // One request for the whole catalog (action=product_performance): every product for this
      // period and the one before, each flavour's sizes and trend line, by the product_analytics rules.
      const batch = await fetchJson(ordersUrl({
        action: 'product_performance', grain: range.current.grain, start_date: range.current.start, end_date: range.current.end,
        previous_start_date: range.previous?.start || '', previous_end_date: range.previous?.end || ''
      })).catch(() => null);
      if (requestId !== state.requestId) return;
      if (batch && Array.isArray(batch.products)) {
        const byKey = new Map(batch.products.map((entry) => [entry.key, entry]));
        state.catalog.forEach((product) => {
          const entry = byKey.get(product.key);
          if (!entry?.current) return;
          stats.set(product.key, { current: entry.current, previous: range.previous ? entry.previous || null : null, failed: false, previousFailed: Boolean(range.previous && !entry.previous) });
          (entry.flavors || []).forEach((flavour) => {
            const key = variantKey(product.key, flavour.key);
            if (flavour.current?.history) flavourTrends.set(key, { history: flavour.current.history });
            variantStats.set(key, { current: flavour.current || null, previous: range.previous ? flavour.previous || null : null, failed: !flavour.current });
          });
        });
      }
      // If the batch fails, or leaves a product out, fall back to one product_analytics request per
      // product. Each of those reads every order in the period, so they run two at a time (the live
      // host times out when eight run at once), and failures are tried again, one at a time.
      const fetchProduct = async (product, previousEntry = null) => {
        const [current, previous] = await Promise.allSettled([
          previousEntry?.current ? Promise.resolve(previousEntry.current) : analytics(product.key, range.current),
          !range.previous ? Promise.resolve(null) : previousEntry?.previous ? Promise.resolve(previousEntry.previous) : analytics(product.key, range.previous)
        ]);
        stats.set(product.key, {
          current: current.status === 'fulfilled' ? current.value : null,
          previous: previous.status === 'fulfilled' ? previous.value : null,
          failed: current.status === 'rejected',
          previousFailed: previous.status === 'rejected'
        });
      };
      const missing = state.catalog.filter((product) => !stats.has(product.key));
      if (missing.length) await pool(missing, 2, (product) => fetchProduct(product));
      if (requestId !== state.requestId) return;
      for (let attempt = 1; attempt <= 2; attempt += 1) {
        const retry = state.catalog.filter((product) => stats.get(product.key)?.failed || stats.get(product.key)?.previousFailed);
        if (!retry.length) break;
        await new Promise((resolve) => window.setTimeout(resolve, 400 * attempt));
        await pool(retry, 1, (product) => fetchProduct(product, stats.get(product.key)));
        if (requestId !== state.requestId) return;
      }
      state.stats = stats;
      state.variantStats = variantStats;
      state.flavourTrends = flavourTrends;
      state.loading = false;
      if (state.catalog.length && [...stats.values()].every((entry) => entry.failed)) state.error = 'Sales could not be loaded for any product.';
      render();
      loadOpenTrends();
      loadMatchedVariants();
    } catch (error) {
      if (requestId !== state.requestId) return;
      state.loading = false;
      state.error = error?.message || 'Sales could not be loaded.';
      render();
    }
  };

  const variantKey = (product, flavor) => `${product}:${flavor}`;
  const loadVariants = async (product, flavor) => {
    const key = variantKey(product, flavor);
    if (state.variantStats.has(key) || !state.range) return;
    state.variantStats.set(key, { loading: true });
    const range = state.range;
    const [current, previous] = await Promise.allSettled([
      analytics(product, range.current, { dimension: 'flavor', flavor }),
      range.previous ? analytics(product, range.previous, { dimension: 'flavor', flavor }) : Promise.resolve(null)
    ]);
    if (range !== state.range) return;
    state.variantStats.set(key, {
      current: current.status === 'fulfilled' ? current.value : null,
      previous: previous.status === 'fulfilled' ? previous.value : null,
      failed: current.status === 'rejected'
    });
    render();
  };

  // ---------- model ----------
  const breakdownFor = (data, list) => (Array.isArray(data?.breakdowns?.[list]) ? data.breakdowns[list] : []);
  const changeOf = (current, previous) => (previous > 0 ? ((current - previous) / previous) * 100 : null);
  const changeMetric = () => (state.sort === 'quantity' ? 'quantity' : 'revenue');
  const sparkFrom = (history) => {
    const values = (Array.isArray(history) ? history : []).map((row) => Number(row?.[changeMetric()] || 0));
    if (values.length < 2) return '';
    const max = Math.max(...values);
    const min = Math.min(...values);
    const span = max - min || 1;
    return values.map((value, index) => `${(2 + (index / (values.length - 1)) * 92).toFixed(1)},${(21 - ((value - min) / span) * 18).toFixed(1)}`).join(' ');
  };
  // Adds product histories point by point (they share the period's grain and dates).
  const sumHistories = (histories) => {
    const lists = histories.filter((history) => Array.isArray(history) && history.length);
    if (!lists.length) return [];
    const length = Math.max(...lists.map((list) => list.length));
    return Array.from({ length }, (_, index) => ({
      quantity: lists.reduce((sum, list) => sum + Number(list[index]?.quantity || 0), 0),
      revenue: lists.reduce((sum, list) => sum + Number(list[index]?.revenue || 0), 0)
    }));
  };
  // Flavour trend lines: the flavour's own history for the current period, fetched when its product opens.
  const loadFlavourTrends = (product) => {
    if (!state.range || !product) return;
    const range = state.range;
    const missing = (product.flavors || []).filter((flavor) => !state.flavourTrends.has(variantKey(product.key, flavor.key)));
    if (!missing.length) return;
    missing.forEach((flavor) => state.flavourTrends.set(variantKey(product.key, flavor.key), { loading: true }));
    let pending = 0;
    // One at a time: every request reads the whole period's orders on the server.
    pool(missing, 1, async (flavor) => {
      try {
        const data = await analytics(product.key, range.current, { dimension: 'flavor', flavor: flavor.key });
        if (range !== state.range) return;
        state.flavourTrends.set(variantKey(product.key, flavor.key), { history: data?.history || [] });
      } catch (_error) {
        if (range === state.range) state.flavourTrends.set(variantKey(product.key, flavor.key), { failed: true });
      }
      pending += 1;
      if (pending % 3 === 0 && range === state.range) render();
    }).then(() => { if (range === state.range) render(); });
  };
  const node = (fields) => ({ children: [], sub: '', href: '', spark: '', prevQuantity: null, prevRevenue: null, cover: null, search: '', lazy: null, ...fields });
  const withChange = (item) => {
    const metric = changeMetric();
    const previous = metric === 'quantity' ? item.prevQuantity : item.prevRevenue;
    const current = metric === 'quantity' ? item.quantity : item.revenue;
    item.change = previous === null || current === null ? null : changeOf(current, previous);
    return item;
  };
  const productSkus = (product, flavor = '', volume = '') => (product.variants || [])
    .filter((variant) => (!flavor || variant.flavor_key === flavor) && (!volume || variant.volume_key === volume))
    .map((variant) => String(variant.sku || ''))
    .filter(Boolean);
  const flavourSizes = (product, flavor) => {
    const keys = new Set((product.variants || []).filter((variant) => variant.flavor_key === flavor).map((variant) => variant.volume_key));
    return (product.volumes || []).filter((volume) => keys.has(volume.key)).map((volume) => volume.label);
  };
  const hasPrevious = () => Boolean(state.range?.previous);

  const variantNodes = (product, flavor, level) => {
    const key = variantKey(product.key, flavor.key);
    const loaded = state.variantStats.get(key);
    const combos = (product.volumes || []).filter((volume) => (product.variants || []).some((variant) => variant.flavor_key === flavor.key && variant.volume_key === volume.key));
    const current = breakdownFor(loaded?.current, 'volumes');
    const previous = breakdownFor(loaded?.previous, 'volumes');
    const known = new Map(combos.map((volume) => [volume.key, volume]));
    current.forEach((row) => { if (!known.has(row.key)) known.set(row.key, { key: row.key, label: row.label }); });
    const total = current.reduce((sum, row) => sum + Number(row[state.sort === 'quantity' ? 'quantity' : 'revenue'] || 0), 0);
    return [...known.values()].map((volume) => {
      const row = current.find((item) => item.key === volume.key);
      const before = previous.find((item) => item.key === volume.key);
      const skus = productSkus(product, flavor.key, volume.key);
      const tags = (product.variants || []).filter((variant) => variant.flavor_key === flavor.key && variant.volume_key === volume.key).map((variant) => variant.tag).filter(Boolean);
      return withChange(node({
        id: `v:${product.key}:${flavor.key}:${volume.key}`,
        level,
        type: 'variant',
        name: volume.label,
        sub: skus.length === 1 ? skus[0] : skus.length ? `${skus.length} SKUs` : '',
        quantity: loaded?.current ? Number(row?.quantity || 0) : null,
        revenue: loaded?.current ? Number(row?.revenue || 0) : null,
        prevQuantity: loaded?.previous && hasPrevious() ? Number(before?.quantity || 0) : null,
        prevRevenue: loaded?.previous && hasPrevious() ? Number(before?.revenue || 0) : null,
        shareBase: total,
        cover: stockForSkus(skus),
        href: analyticsUrl(product.key, 'sku', flavor.key, volume.key),
        search: normalize(`${product.label} ${(product.brands || []).join(' ')} ${flavor.label} ${volume.label} ${skus.join(' ')} ${tags.join(' ')}`),
        pending: !loaded || loaded.loading,
        failed: Boolean(loaded?.failed)
      }));
    });
  };

  const flavourNodesFor = (product, stats, level, nameStyle = 'flavour') => {
    const current = breakdownFor(stats?.current, 'flavors');
    const previous = breakdownFor(stats?.previous, 'flavors');
    const flavours = new Map((product.flavors || []).map((flavor) => [flavor.key, flavor]));
    current.forEach((row) => { if (!flavours.has(row.key)) flavours.set(row.key, { key: row.key, label: row.label }); });
    return [...flavours.values()].map((flavor) => {
      const row = current.find((item) => item.key === flavor.key);
      const before = previous.find((item) => item.key === flavor.key);
      const skus = productSkus(product, flavor.key);
      const sizes = flavourSizes(product, flavor.key);
      const item = withChange(node({
        id: `f:${product.key}:${flavor.key}`,
        level,
        type: 'flavor',
        productKey: product.key,
        flavorKey: flavor.key,
        name: nameStyle === 'product' ? product.label : (flavor.label || 'Unspecified'),
        sub: nameStyle === 'product' ? sizes.join(' · ') : sizes.join(' · '),
        quantity: stats?.current ? Number(row?.quantity || 0) : null,
        revenue: stats?.current ? Number(row?.revenue || 0) : null,
        prevQuantity: stats?.previous && hasPrevious() ? Number(before?.quantity || 0) : null,
        prevRevenue: stats?.previous && hasPrevious() ? Number(before?.revenue || 0) : null,
        cover: stockForSkus(skus),
        href: analyticsUrl(product.key, 'flavor', flavor.key),
        search: normalize(`${product.label} ${product.key} ${(product.brands || []).join(' ')} ${flavor.label} ${flavor.key} ${(product.variants || []).filter((variant) => variant.flavor_key === flavor.key).map((variant) => `${variant.sku} ${variant.tag} ${variant.volume_label}`).join(' ')}`),
        lazy: { product, flavor },
        failed: Boolean(stats?.failed)
      }));
      if (state.open.has(item.id)) item.children = variantNodes(product, flavor, level + 1);
      // The board stops at the flavour: its sizes show only when a search names a size, tag or SKU.
      item.hasKids = false;
      const trend = state.flavourTrends.get(variantKey(product.key, flavor.key));
      item.spark = trend && trend.history ? sparkFrom(trend.history) : '';
      return item;
    });
  };

  const productNode = (product, level) => {
    const stats = state.stats.get(product.key);
    const totals = stats?.current?.totals || null;
    const prev = stats?.previous?.totals || null;
    const flavourCount = Number(product.flavor_count ?? (product.flavors || []).length);
    const sizeCount = Number(product.volume_count ?? (product.volumes || []).length);
    const item = withChange(node({
      id: `p:${product.key}`,
      level,
      type: 'product',
      productKey: product.key,
      name: product.label,
      sub: `${number(flavourCount)} flavour${flavourCount === 1 ? '' : 's'} · ${number(sizeCount)} size${sizeCount === 1 ? '' : 's'}`,
      quantity: totals ? Number(totals.quantity || 0) : null,
      revenue: totals ? Number(totals.revenue || 0) : null,
      prevQuantity: prev && hasPrevious() ? Number(prev.quantity || 0) : null,
      prevRevenue: prev && hasPrevious() ? Number(prev.revenue || 0) : null,
      spark: sparkFrom(stats?.current?.history),
      cover: stockForSkus(productSkus(product)),
      href: analyticsUrl(product.key, 'product'),
      search: normalize(`${product.label} ${product.key} ${(product.brands || []).join(' ')} ${(product.variants || []).map((variant) => `${variant.sku} ${variant.tag}`).join(' ')}`),
      failed: Boolean(stats?.failed)
    }));
    item.children = flavourNodesFor(product, stats, level + 1);
    item.hasKids = item.children.length > 0;
    return item;
  };

  const aggregate = (fields, children) => {
    const known = (field) => children.some((child) => child[field] !== null);
    return withChange(node({
      ...fields,
      children,
      hasKids: children.length > 0,
      quantity: known('quantity') ? children.reduce((sum, child) => sum + Number(child.quantity || 0), 0) : null,
      revenue: known('revenue') ? children.reduce((sum, child) => sum + Number(child.revenue || 0), 0) : null,
      prevQuantity: children.some((child) => child.quantity !== null && child.prevQuantity !== null) ? children.reduce((sum, child) => sum + (child.quantity !== null ? Number(child.prevQuantity || 0) : 0), 0) : null,
      prevRevenue: children.some((child) => child.revenue !== null && child.prevRevenue !== null) ? children.reduce((sum, child) => sum + (child.revenue !== null ? Number(child.prevRevenue || 0) : 0), 0) : null,
      cover: children.reduce((best, child) => (child.cover && (!best || child.cover.days < best.days) ? child.cover : best), null),
      search: children.map((child) => child.search).join(' ')
    }));
  };

  const buildTree = () => {
    if (state.group === 'flavor') {
      const groups = new Map();
      state.catalog.forEach((product) => {
        flavourNodesFor(product, state.stats.get(product.key), 1, 'product').forEach((item) => {
          const label = (product.flavors || []).find((flavor) => flavor.key === item.flavorKey)?.label || item.name;
          const key = normalize(label) || item.flavorKey;
          if (!groups.has(key)) groups.set(key, { label, items: [] });
          groups.get(key).items.push(item);
        });
      });
      return [...groups.entries()].map(([key, group]) => {
        const products = group.items.length;
        return aggregate({ id: `fg:${key}`, level: 0, type: 'flavour-group', name: group.label, sub: `${products} product${products === 1 ? '' : 's'}` }, group.items);
      });
    }
    if (state.group === 'volume') {
      const groups = new Map();
      state.catalog.forEach((product) => {
        const stats = state.stats.get(product.key);
        const current = breakdownFor(stats?.current, 'volumes');
        const previous = breakdownFor(stats?.previous, 'volumes');
        const volumes = new Map((product.volumes || []).map((volume) => [volume.key, volume]));
        current.forEach((row) => { if (!volumes.has(row.key)) volumes.set(row.key, { key: row.key, label: row.label }); });
        volumes.forEach((volume) => {
          const row = current.find((item) => item.key === volume.key);
          const before = previous.find((item) => item.key === volume.key);
          const skus = productSkus(product, '', volume.key);
          const flavours = new Set((product.variants || []).filter((variant) => variant.volume_key === volume.key).map((variant) => variant.flavor_label));
          const item = withChange(node({
            id: `vs:${product.key}:${volume.key}`,
            level: 1,
            type: 'size',
            name: product.label,
            sub: `${flavours.size} flavour${flavours.size === 1 ? '' : 's'}`,
            quantity: stats?.current ? Number(row?.quantity || 0) : null,
            revenue: stats?.current ? Number(row?.revenue || 0) : null,
            prevQuantity: stats?.previous && hasPrevious() ? Number(before?.quantity || 0) : null,
            prevRevenue: stats?.previous && hasPrevious() ? Number(before?.revenue || 0) : null,
            cover: stockForSkus(skus),
            href: analyticsUrl(product.key, 'volume', '', volume.key),
            search: normalize(`${product.label} ${(product.brands || []).join(' ')} ${volume.label} ${volume.key} ${[...flavours].join(' ')} ${(product.variants || []).filter((variant) => variant.volume_key === volume.key).map((variant) => `${variant.sku} ${variant.tag}`).join(' ')}`)
          }));
          const key = normalize(volume.label) || volume.key;
          if (!groups.has(key)) groups.set(key, { label: volume.label, items: [] });
          groups.get(key).items.push(item);
        });
      });
      return [...groups.entries()].map(([key, group]) => aggregate({ id: `sg:${key}`, level: 0, type: 'size-group', name: group.label, sub: `${group.items.length} product${group.items.length === 1 ? '' : 's'}` }, group.items));
    }
    // By product, grouped by brand when the catalog spans several brands.
    const brandOf = (product) => (Array.isArray(product.brands) && product.brands.length === 1 ? product.brands[0] : (Array.isArray(product.brands) && product.brands.length ? 'Several brands' : ''));
    const brands = new Set(state.catalog.map(brandOf));
    if (brands.size < 2 || brands.has('')) return state.catalog.map((product) => productNode(product, 0));
    return [...brands].map((brand) => {
      const products = state.catalog.filter((product) => brandOf(product) === brand).map((product) => productNode(product, 1));
      const skuCount = state.catalog.filter((product) => brandOf(product) === brand).reduce((sum, product) => sum + Number(product.variant_count ?? (product.variants || []).length), 0);
      const item = aggregate({ id: `b:${normalize(brand)}`, level: 0, type: 'brand', name: brand, sub: `${products.length} product${products.length === 1 ? '' : 's'} · ${number(skuCount)} SKU${skuCount === 1 ? '' : 's'}` }, products);
      item.coverText = `Across ${products.length} product${products.length === 1 ? '' : 's'}`;
      item.spark = sparkFrom(sumHistories(state.catalog.filter((product) => brandOf(product) === brand).map((product) => state.stats.get(product.key)?.current?.history)));
      return item;
    });
  };

  const sortValue = (item) => (state.sort === 'change' ? (item.change ?? -Infinity) : Number(item[state.sort === 'quantity' ? 'quantity' : 'revenue'] ?? -1));
  const sortNodes = (nodes) => nodes
    .sort((a, b) => (state.sort === 'name' ? String(a.name).localeCompare(String(b.name)) : (sortValue(b) - sortValue(a)) || String(a.name).localeCompare(String(b.name))))
    .forEach((item) => {
      if (item.children.length) sortNodes(item.children);
    }) || nodes;

  // Shares are measured against every sibling, so a search does not inflate them.
  const assignShares = (nodes) => {
    const metric = state.sort === 'quantity' ? 'quantity' : 'revenue';
    const total = nodes.reduce((sum, item) => sum + Number(item[metric] || 0), 0);
    nodes.forEach((item, index) => {
      item.shareTotal = total;
      item.siblingIndex = index;
      if (item.children.length) assignShares(item.children);
    });
  };

  // Keep the nodes that match the search, their ancestors, and open every ancestor of a match.
  const filterTree = (nodes, words) => {
    if (!words.length) return nodes;
    return nodes.map((item) => {
      const self = matchesQuery(item.search, words) && item.type !== 'brand' && !String(item.type).endsWith('-group');
      const children = filterTree(item.children, words);
      if (!self && !children.length) return null;
      if (children.length) item.forceOpen = true;
      return { ...item, children: self && !children.length ? item.children : children };
    }).filter(Boolean);
  };

  // Variants of flavours that match an exact SKU or tag are fetched so their numbers appear.
  const loadMatchedVariants = () => {
    const words = queryWords();
    if (!words.length || !state.range) return;
    state.entries.filter((entry) => entry.type === 'variant' && matchesQuery(entry.search, words)).slice(0, 6).forEach((entry) => {
      const id = `f:${entry.product}:${entry.flavor}`;
      if (!state.open.has(id)) state.open.add(id);
      loadVariants(entry.product, entry.flavor);
    });
  };

  const loadOpenTrends = () => {
    if (state.group !== 'product') return;
    state.catalog.forEach((product) => { if (state.open.has(`p:${product.key}`)) loadFlavourTrends(product); });
  };

  // ---------- render ----------
  const shareTone = (item, index) => {
    if (item.level === 0) return `var(--ed-p${Math.min(index, 5) + 1})`;
    if (item.level === 1 && state.group === 'product' && item.type === 'product') return `var(--ed-p${Math.min(index, 5) + 1})`;
    return 'var(--ed-ink2)';
  };
  const coverMarkup = (item) => {
    if (item.coverText) return `<span class="pp-cover is-muted">${escapeHtml(item.coverText)}</span>`;
    if (state.stockState === 'loading') return '<span class="pp-cover is-muted">…</span>';
    if (state.stockState === 'error') return '<span class="pp-cover is-muted">—</span>';
    if (!item.cover) return '<span class="pp-cover is-muted">—</span>';
    if (!Number.isFinite(item.cover.days)) return '<span class="pp-cover is-muted">No recent sales</span>';
    const days = Math.round(item.cover.days);
    return `<span class="pp-cover ${item.cover.tone}"><i aria-hidden="true"></i>${days >= 365 ? '1 year +' : `${number(days)} day${days === 1 ? '' : 's'}`}</span>`;
  };
  const rowMarkup = (item, siblingIndex, parentTotal) => {
    if (item.loadingRow) {
      return `<div class="pp-tree-row is-loading-row" role="row" aria-level="${item.level + 1}"><span role="gridcell" class="pp-tree-name" style="--pp-level:${item.level}"><span class="pp-tree-spacer"></span><span class="pp-tree-loading-text"><span class="ed-spin" aria-hidden="true"></span>Loading sizes…</span></span></div>`;
    }
    const open = state.open.has(item.id) || item.forceOpen;
    const kids = item.hasKids;
    const metric = state.sort === 'quantity' ? 'quantity' : 'revenue';
    const base = item.shareTotal ?? parentTotal;
    const share = item[metric] !== null && base > 0 ? (Number(item[metric] || 0) / base) * 100 : null;
    const changeTone = item.change === null ? 'is-flat' : item.change > 0 ? 'is-up' : item.change < 0 ? 'is-down' : 'is-flat';
    const pending = item.quantity === null && (state.loading || item.pending);
    const label = `<strong>${escapeHtml(item.name)}</strong>${item.sub ? `<small>${escapeHtml(item.sub)}</small>` : ''}`;
    return `<div class="pp-tree-row is-l${item.level}${item.level === 0 ? ' is-top' : ''}${item.href ? ' has-link' : ''}" role="row" aria-level="${item.level + 1}"${kids ? ` aria-expanded="${open}"` : ''} data-perf-node="${escapeHtml(item.id)}"${item.href ? ` data-perf-href="${escapeHtml(item.href)}"` : ''}>
      <span role="gridcell" class="pp-tree-name" style="--pp-level:${item.level}">
        ${kids ? `<button type="button" class="pp-tree-toggle" data-perf-toggle="${escapeHtml(item.id)}" aria-label="${open ? 'Collapse' : 'Expand'} ${escapeHtml(item.name)}">${icons.chevron}</button>` : '<span class="pp-tree-spacer"></span>'}
        ${item.href ? `<a class="pp-tree-label" href="${escapeHtml(item.href)}">${label}</a>` : `<span class="pp-tree-label">${label}</span>`}
      </span>
      <span role="gridcell" class="is-num">${pending ? '<span class="ed-skel pp-skel"></span>' : item.quantity === null ? '—' : number(item.quantity)}</span>
      <span role="gridcell" class="is-num is-rev">${pending ? '<span class="ed-skel pp-skel"></span>' : item.revenue === null ? '—' : rupiah(item.revenue)}</span>
      <span role="gridcell" class="is-num is-change ${changeTone}" title="${escapeHtml(`${metric === 'quantity' ? 'Units' : 'Revenue'} ${state.range?.compare || ''}`)}">${item.change === null ? '—' : percent(item.change)}</span>
      <span role="gridcell" class="is-trend">${item.spark ? `<svg viewBox="0 0 96 24" preserveAspectRatio="none" aria-hidden="true"><polyline points="${item.spark}"/></svg>` : ''}</span>
      <span role="gridcell" class="is-share">${share === null ? '' : `<span class="pp-share" aria-hidden="true"><i style="--pp-w:${Math.max(1.5, share).toFixed(1)}%;--pp-c:${shareTone(item, item.siblingIndex ?? siblingIndex)}"></i></span><b>${Math.round(share)}%</b>`}</span>
      <span role="gridcell" class="is-cover">${coverMarkup(item)}</span>
      <span role="gridcell" class="is-go">${item.href ? `<a class="pp-go" href="${escapeHtml(item.href)}" tabindex="-1" aria-label="Open analytics for ${escapeHtml(item.name)}">${icons.arrow}</a>` : ''}</span>
    </div>`;
  };

  const renderRows = (nodes) => {
    const html = [];
    const walk = (list, parentTotal) => list.forEach((item, index) => {
      html.push(rowMarkup(item, index, parentTotal));
      const open = state.open.has(item.id) || item.forceOpen;
      if (!open) return;
      if (item.children.length) {
        const metric = state.sort === 'quantity' ? 'quantity' : 'revenue';
        const total = item.children.reduce((sum, child) => sum + Number(child[metric] || 0), 0);
        walk(item.children, total);
      } else if (item.type === 'flavor' && item.lazy) {
        const entry = state.variantStats.get(variantKey(item.productKey, item.flavorKey));
        if (!entry || entry.loading) html.push(rowMarkup({ loadingRow: true, level: item.level + 1 }));
      }
    });
    const metric = state.sort === 'quantity' ? 'quantity' : 'revenue';
    walk(nodes, nodes.reduce((sum, item) => sum + Number(item[metric] || 0), 0));
    return html.join('');
  };

  const moverMarkup = (kind, dot, name, big, meta, href, tone = '') => `
    <a class="pp-mover${href ? '' : ' is-static'}" ${href ? `href="${escapeHtml(href)}"` : 'aria-disabled="true"'}>
      <span class="pp-mover-kind"><i aria-hidden="true" style="background:${dot}"></i>${escapeHtml(kind)}</span>
      <strong>${escapeHtml(name)}</strong>
      <span class="pp-mover-meta"><b class="${tone}">${escapeHtml(big)}</b>${escapeHtml(meta)}</span>
    </a>`;

  const renderMovers = (tree) => {
    const flavours = [];
    const collect = (nodes) => nodes.forEach((item) => {
      if (item.type === 'flavor' || item.type === 'size') {
        const product = state.catalog.find((entry) => entry.key === item.productKey);
        flavours.push({ ...item, fullName: item.type === 'flavor' && state.group !== 'flavor' ? `${product?.label || ''} ${item.name}`.trim() : item.name });
      }
      collect(item.children);
    });
    const productTree = state.group === 'product' ? tree : null;
    collect(productTree || []);
    if (!productTree) state.catalog.forEach((product) => flavourNodesFor(product, state.stats.get(product.key), 1).forEach((item) => flavours.push({ ...item, fullName: `${product.label} ${item.name}` })));
    const totalUnits = flavours.reduce((sum, item) => sum + Number(item.quantity || 0), 0);
    const best = [...flavours].filter((item) => Number(item.quantity) > 0).sort((a, b) => b.quantity - a.quantity)[0];
    const comparable = flavours.filter((item) => item.change !== null && Number(item.prevQuantity || item.prevRevenue || 0) > 0 && Number(item.quantity || 0) >= 3);
    const rising = [...comparable].sort((a, b) => b.change - a.change)[0];
    const falling = [...comparable].filter((item) => item.change < 0).sort((a, b) => a.change - b.change)[0];
    const cards = [];
    cards.push(best
      ? moverMarkup('Best seller', 'var(--ed-ink3)', best.fullName, number(best.quantity), ` units · ${totalUnits ? Math.round((best.quantity / totalUnits) * 100) : 0}% of all`, best.href)
      : moverMarkup('Best seller', 'var(--ed-ink3)', 'No sales yet', '—', ' in this period', ''));
    const compare = state.range?.compare || '';
    cards.push(rising && rising.change > 0
      ? moverMarkup('Rising fastest', 'var(--ed-mint)', rising.fullName, percent(rising.change), ` ${compare}`, rising.href, 'is-up')
      : moverMarkup('Rising fastest', 'var(--ed-mint)', hasPrevious() ? 'Nothing is rising' : 'Pick a shorter period', '—', hasPrevious() ? ` ${compare}` : ' to compare', ''));
    const fallingCover = falling?.cover && Number.isFinite(falling.cover.days) ? ` and ${number(Math.round(falling.cover.days))} days of stock left` : ` ${compare}`;
    cards.push(falling
      ? moverMarkup('Falling', 'var(--ed-red)', falling.fullName, percent(falling.change), fallingCover, falling.href, 'is-down')
      : moverMarkup('Falling', 'var(--ed-red)', hasPrevious() ? 'Nothing is falling' : 'Pick a shorter period', '—', hasPrevious() ? ` ${compare}` : ' to compare', ''));
    if (state.stockState === 'ready') {
      const items = [...new Set(state.stock.values())].filter((entry) => Number.isFinite(entry.days)).sort((a, b) => a.days - b.days);
      const low = items[0];
      if (low) {
        const item = low.item;
        const name = [item.product_name, item.flavor_name, `${item.volume || ''}${item.unit_name ? ` ${item.unit_name}` : ''}`.trim()].filter(Boolean).join(' ');
        const days = Math.round(low.days);
        cards.push(moverMarkup('Running low', low.tone === 'is-bad' ? 'var(--ed-red)' : 'var(--ed-amber)', name || item.sku, `${number(days)} day${days === 1 ? '' : 's'}`, low.risk === 'urgent' ? ' of cover · order today' : ' of cover', '../dashboard/?view=inventory-recap', low.tone === 'is-bad' ? 'is-down' : 'is-warn'));
      } else cards.push(moverMarkup('Running low', 'var(--ed-ink3)', 'Nothing is running low', '—', ' at the current pace', '../dashboard/?view=inventory-recap'));
    } else if (state.stockState === 'loading') {
      cards.push('<span class="pp-mover is-loading"><span class="ed-skel"></span><span class="ed-skel"></span><span class="ed-skel"></span></span>');
    } else {
      cards.push(moverMarkup('Running low', 'var(--ed-ink3)', 'Stock cover unavailable', '—', ' open Stock coverage', '../dashboard/?view=inventory-recap'));
    }
    refs.movers.innerHTML = cards.join('');
  };

  const renderLoading = () => {
    refs.tree.setAttribute('aria-busy', 'true');
    if (refs.trendLabel) refs.trendLabel.textContent = { today: 'Today', '30d': '30 days', year: 'This year', all: 'All time' }[state.period];
    if (!state.catalog.length) return;
    render();
  };

  const syncUrl = () => {
    const query = new URLSearchParams();
    if (state.query) query.set('q', state.query);
    if (state.group !== 'product') query.set('type', state.group);
    if (state.period !== '30d') query.set('period', state.period);
    if (state.sort !== 'revenue') query.set('sort', state.sort);
    const suffix = query.toString();
    window.history.replaceState(null, '', `${window.location.pathname}${suffix ? `?${suffix}` : ''}`);
  };

  const render = () => {
    syncUrl();
    refs.groups.forEach((button) => button.setAttribute('aria-pressed', button.dataset.resultType === state.group ? 'true' : 'false'));
    refs.periods.forEach((button) => button.setAttribute('aria-pressed', button.dataset.perfPeriod === state.period ? 'true' : 'false'));
    refs.clear.hidden = !state.query;
    refs.title.textContent = state.query.trim() ? `Results for “${state.query.trim()}”` : ({ product: 'All products', flavor: 'All flavours', volume: 'All sizes' }[state.group]);
    if (state.error) {
      refs.tree.setAttribute('aria-busy', 'false');
      refs.rows.innerHTML = `<div class="pp-tree-error" role="alert"><strong>${escapeHtml(state.error)}</strong><span>Check the connection and try again.</span><button type="button" class="ed-btn is-small" data-perf-retry>Try again</button></div>`;
      refs.empty.hidden = true;
      refs.count.textContent = 'Sales unavailable';
      refs.exportButton.disabled = true;
      return;
    }
    const tree = buildTree();
    sortNodes(tree);
    assignShares(tree);
    if (!state.openTouched && !state.query && !state.loading && tree.length) {
      state.open.add(tree[0].id);
      if (tree[0].children[0] && state.group === 'product' && tree[0].type === 'brand') state.open.add(tree[0].children[0].id);
      state.openTouched = true;
    }
    const filtered = filterTree(tree, queryWords());
    refs.tree.setAttribute('aria-busy', state.loading ? 'true' : 'false');
    refs.rows.innerHTML = renderRows(filtered);
    refs.empty.hidden = filtered.length > 0 || state.loading;
    refs.tree.hidden = !filtered.length && !state.loading;
    if (refs.emptyText) refs.emptyText.textContent = state.query ? `Nothing matches “${state.query.trim()}”. Try a flavour, a size like 500 ml, or a SKU.` : 'No products are in the SKU database yet.';
    if (refs.emptyReset) refs.emptyReset.hidden = !state.query;
    const emptyTitle = refs.empty?.querySelector('strong');
    if (emptyTitle) emptyTitle.textContent = state.query ? 'No matching products' : 'No products yet';
    const allProducts = state.catalog.filter((product) => state.stats.get(product.key)?.current);
    const units = allProducts.reduce((sum, product) => sum + Number(state.stats.get(product.key).current.totals?.quantity || 0), 0);
    const revenue = allProducts.reduce((sum, product) => sum + Number(state.stats.get(product.key).current.totals?.revenue || 0), 0);
    const skuCount = state.catalog.reduce((sum, product) => sum + Number(product.variant_count ?? (product.variants || []).length), 0);
    const failed = state.catalog.filter((product) => state.stats.get(product.key)?.failed).length;
    refs.count.textContent = state.loading
      ? 'Loading sales…'
      : `${state.range?.label || ''} · ${number(units)} units · ${rupiah(revenue)} · ${number(skuCount)} SKUs in ${number(state.catalog.length)} product${state.catalog.length === 1 ? '' : 's'}${failed ? ` · ${failed} could not load` : ''}`;
    refs.exportButton.disabled = state.loading || !tree.length;
    const allOpen = tree.length > 0 && tree.every((item) => state.open.has(item.id) && item.children.every((child) => !child.hasKids || child.type === 'flavor' || state.open.has(child.id)));
    refs.expand.textContent = allOpen ? 'Collapse all' : 'Expand all';
    if (!state.loading) renderMovers(tree);
    const ranked = state.catalog.filter((product) => state.stats.get(product.key)?.current)
      .sort((a, b) => Number(state.stats.get(b.key).current.totals?.revenue || 0) - Number(state.stats.get(a.key).current.totals?.revenue || 0));
    if (refs.compare && ranked.length) {
      const query = new URLSearchParams({ product: ranked[0].key });
      if (ranked[1]) query.set('compare', ranked[1].key);
      refs.compare.href = `../dashboard/product-analytics/?${query.toString()}`;
    }
  };

  // ---------- export ----------
  const exportCsv = () => {
    const tree = buildTree();
    sortNodes(tree);
    const lines = [['Level', 'Name', 'Detail', 'Units', 'Revenue', 'Change %', 'Stock cover (days)']];
    const walk = (nodes, depth) => nodes.forEach((item) => {
      lines.push([depth + 1, item.name, item.sub, item.quantity ?? '', item.revenue ?? '', item.change === null ? '' : item.change.toFixed(1), item.cover && Number.isFinite(item.cover.days) ? Math.round(item.cover.days) : '']);
      walk(item.children, depth + 1);
    });
    walk(filterTree(tree, queryWords()), 0);
    const cell = (value) => `"${String(value ?? '').replace(/"/g, '""')}"`;
    const blob = new Blob([lines.map((line) => line.map(cell).join(',')).join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `product-performance-${state.group}-${state.range?.current.start || ''}-to-${state.range?.current.end || ''}.csv`;
    document.body.appendChild(link);
    link.click();
    setTimeout(() => { URL.revokeObjectURL(link.href); link.remove(); }, 0);
  };

  // ---------- events ----------
  const toggle = (id) => {
    state.openTouched = true;
    if (state.open.has(id)) state.open.delete(id);
    else {
      state.open.add(id);
      const [kind, product, flavor] = id.split(':');
      if (kind === 'f') loadVariants(product, flavor);
      if (kind === 'p') loadFlavourTrends(state.catalog.find((entry) => entry.key === product));
    }
    render();
    refs.rows.querySelector(`[data-perf-toggle="${CSS.escape(id)}"]`)?.focus();
  };
  refs.rows.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (!target) return;
    const toggleButton = target.closest('[data-perf-toggle]');
    if (toggleButton) { toggle(toggleButton.dataset.perfToggle); return; }
    if (target.closest('[data-perf-retry]')) { if (state.catalog.length) load(); else loadCatalog(); return; }
    if (target.closest('a')) return;
    const row = target.closest('[data-perf-node]');
    if (!row) return;
    if (row.dataset.perfHref) window.location.href = row.dataset.perfHref;
    else if (row.hasAttribute('aria-expanded')) toggle(row.dataset.perfNode);
  });
  refs.groups.forEach((button) => button.addEventListener('click', () => {
    state.group = button.dataset.resultType || 'product';
    state.open = new Set();
    state.openTouched = false;
    render();
    loadOpenTrends();
  }));
  refs.periods.forEach((button) => button.addEventListener('click', () => {
    if (state.period === button.dataset.perfPeriod) return;
    state.period = button.dataset.perfPeriod || '30d';
    refs.periods.forEach((item) => item.setAttribute('aria-pressed', item === button ? 'true' : 'false'));
    load();
  }));
  refs.sort.value = state.sort;
  refs.sort.addEventListener('change', () => { state.sort = refs.sort.value; render(); });
  refs.expand.addEventListener('click', () => {
    const tree = buildTree();
    const allOpen = refs.expand.textContent === 'Collapse all';
    state.openTouched = true;
    if (allOpen) state.open = new Set();
    else tree.forEach((item) => {
      state.open.add(item.id);
      item.children.forEach((child) => { if (child.hasKids && child.type !== 'flavor') state.open.add(child.id); });
    });
    render();
    if (!allOpen) loadOpenTrends();
  });
  let searchTimer = 0;
  refs.search.value = state.query;
  // Phones get the shorter placeholder so it is not cut off (the board's text is for desktop).
  const narrowSearch = window.matchMedia('(max-width: 480px)');
  const syncSearchPlaceholder = () => {
    refs.search.placeholder = narrowSearch.matches ? 'Product, flavour, size or SKU' : 'Find any product, flavour, size, tag or SKU';
  };
  syncSearchPlaceholder();
  narrowSearch.addEventListener?.('change', syncSearchPlaceholder);
  refs.search.addEventListener('input', () => {
    state.query = refs.search.value;
    render();
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(loadMatchedVariants, 350);
  });
  const resetSearch = () => {
    state.query = '';
    refs.search.value = '';
    render();
    refs.search.focus();
  };
  refs.clear.addEventListener('click', resetSearch);
  refs.emptyReset.addEventListener('click', resetSearch);
  refs.exportButton?.addEventListener('click', exportCsv);
  document.addEventListener('keydown', (event) => {
    if (event.key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey && !/input|textarea|select/i.test(document.activeElement?.tagName || '')) {
      event.preventDefault();
      refs.search.focus();
    }
    if (event.key === 'Escape' && document.activeElement === refs.search && refs.search.value) resetSearch();
  });

  const loadCatalog = async () => {
    try {
      const payload = await fetchJson(root.dataset.endpoint);
      if (!Array.isArray(payload.products)) throw new Error(payload?.message || 'Catalog unavailable');
      state.catalog = payload.products;
      state.entries = buildEntries(payload.products);
      await load();
    } catch (error) {
      state.loading = false;
      state.error = error?.message === 'Request failed' ? 'The product catalog could not be loaded.' : (error?.message || 'Catalog unavailable');
      render();
    }
  };

  loadCatalog();
  loadStock();
})();
