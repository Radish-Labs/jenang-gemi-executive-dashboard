export const separatePnlSalesRevenue = (sale = {}) => {
  const read = (row, keys) => {
    for (const key of keys) {
      const value = Number(row?.[key]);
      if (Number.isFinite(value)) return value;
    }
    return 0;
  };
  const objectRows = (value) => {
    if (!value || typeof value !== 'object') return [];
    return Object.entries(value)
      .filter(([, row]) => row && typeof row === 'object')
      .map(([collectionKey, row]) => ({ collectionKey, ...row }));
  };
  const allChannelSales = Math.max(0, read(sale, ['revenue', 'net_revenue', 'seller_received', 'sales']));
  const explicitPartnerRevenue = Number(sale?.revenue_breakdown?.partner_orders ?? sale?.partner_order_revenue);
  const partner = [...objectRows(sale?.platforms), ...objectRows(sale?.accounts)].find((row) => {
    const key = String(row?.key || row?.platform || row?.account_key || row?.collectionKey || '').trim().toLowerCase();
    return key === 'partner';
  });
  const reportedPartnerRevenue = Number.isFinite(explicitPartnerRevenue)
    ? Math.max(0, explicitPartnerRevenue)
    : Math.max(0, read(partner, ['revenue', 'net_revenue', 'seller_received', 'sales']));
  const partnerOrders = Math.min(allChannelSales, reportedPartnerRevenue);
  return {
    allChannelSales,
    partnerOrders,
    sellerReceivedSales: allChannelSales - partnerOrders
  };
};

const ALLOCATION_PERCENTAGE_SCALE = 10000;
const ALLOCATION_TOTAL_UNITS = 100 * ALLOCATION_PERCENTAGE_SCALE;
const ALLOCATION_ROUNDING_TOLERANCE_UNITS = 0.01 * ALLOCATION_PERCENTAGE_SCALE;
const allocationPercentageUnits = (value) => Math.round((Number(value) || 0) * ALLOCATION_PERCENTAGE_SCALE);
const allocationLevelUnits = (nodes) => (Array.isArray(nodes) ? nodes : [])
  .reduce((sum, node) => sum + allocationPercentageUnits(node?.percentage), 0);
const allocationLevelIsComplete = (nodes) => Math.abs(allocationLevelUnits(nodes) - ALLOCATION_TOTAL_UNITS) <= ALLOCATION_ROUNDING_TOLERANCE_UNITS;

// Change against the same period last year. Costs are compared by size, and a cost that grows is
// marked as bad; for revenue and profit, growth is good. No base means no percentage.
export const yearOverYear = (current, previous, { cost = false } = {}) => {
  const now = Number(current);
  const before = Number(previous);
  if (!Number.isFinite(now) || !Number.isFinite(before)) return { text: '—', tone: 'none', change: null };
  const nowValue = cost ? Math.abs(now) : now;
  const beforeValue = cost ? Math.abs(before) : before;
  if (beforeValue === 0) return nowValue === 0 ? { text: '—', tone: 'none', change: null } : { text: 'new', tone: 'none', change: null };
  const change = (nowValue - beforeValue) / Math.abs(beforeValue) * 100;
  const rounded = Math.round(change * 10) / 10;
  const text = rounded === 0 ? '0.0%' : `${rounded > 0 ? '+' : '−'}${Math.abs(rounded).toFixed(1)}%`;
  const better = cost ? rounded < 0 : rounded > 0;
  return { text, tone: rounded === 0 ? 'none' : (better ? 'good' : 'bad'), change };
};

export const balanceAllocationRounding = (nodes) => {
  const balanced = JSON.parse(JSON.stringify(Array.isArray(nodes) ? nodes : []));
  const balanceLevel = (level) => {
    level.forEach((node) => {
      if (Array.isArray(node.children) && node.children.length) balanceLevel(node.children);
    });

    const adjustment = ALLOCATION_TOTAL_UNITS - allocationLevelUnits(level);
    if (adjustment === 0 || Math.abs(adjustment) > ALLOCATION_ROUNDING_TOLERANCE_UNITS) return;
    for (let index = level.length - 1; index >= 0; index -= 1) {
      const adjustedUnits = allocationPercentageUnits(level[index]?.percentage) + adjustment;
      if (adjustedUnits < 0 || adjustedUnits > ALLOCATION_TOTAL_UNITS) continue;
      level[index].percentage = adjustedUnits / ALLOCATION_PERCENTAGE_SCALE;
      break;
    }
  };
  balanceLevel(balanced);
  return balanced;
};

const root = typeof document === 'object' ? document.querySelector('[data-pnl-page]') : null;

if (root) {
  // P&L reads the monthly totals only, so it asks for the lean summary (without the 2.4 MB of per-SKU month rows).
  const salesEndpoint = root.dataset.salesEndpoint || '../api/sales/';
  const accountingEndpoint = root.dataset.accountingEndpoint || '../api/accounting/';
  const profitLossEndpoint = root.dataset.profitLossEndpoint || '../api/profit-loss/';
  const now = new Date();
  const currentYear = now.getFullYear();
  const currentMonth = now.getMonth() + 1;
  const monthNames = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  const PACKING_COST_PER_SOLD_UNIT = 1000;
  const state = {
    year: currentYear,
    period: String(currentMonth),
    // The allocation tab keeps its own month (its stepper and history), like the board.
    allocationMonth: currentMonth,
    tab: 'statement',
    rows: [],
    reviewItems: 0,
    loadedAt: null,
    loadedYear: null,
    loading: false,
    loadError: '',
    note: '',
    allocationTree: [],
    allocationSettings: null,
    allocationMonths: [],
    allocationDraft: [],
    allocationId: 0,
    categorySettings: [],
    expandedExpenses: new Set(),
    donutRows: [],
    trendRows: [],
    // The same months of the previous year, for the "vs" column and the KPI changes.
    compare: { year: null, forYear: null, rows: [], status: 'idle', reason: '' }
  };
  const $ = (selector) => root.querySelector(selector);
  const refs = {
    year: $('[data-pnl-year]'),
    period: $('[data-pnl-period]'),
    refresh: $('[data-pnl-refresh]'),
    tablist: $('[data-pnl-tablist]'),
    tabPill: $('[data-pnl-tab-pill]'),
    note: $('[data-pnl-bottom-period]'),
    periodTitle: $('[data-pnl-period-title]'),
    bridge: $('[data-pnl-bridge]'),
    bridgePanel: $('.pnl-bridge-panel'),
    months: $('[data-pnl-months]'),
    monthlySub: $('[data-pnl-monthly-sub]'),
    trend: $('[data-pnl-trend]'),
    trendSub: $('[data-pnl-trend-sub]'),
    consumedSub: $('[data-pnl-consumed-sub]'),
    expenseComposition: $('[data-pnl-expense-composition]'),
    revenueTotal: $('[data-pnl-revenue-total]'),
    revenueMeta: $('[data-pnl-revenue-meta]'),
    grossTotal: $('[data-pnl-gross-total]'),
    grossMeta: $('[data-pnl-gross-meta]'),
    costTotal: $('[data-pnl-cost-total]'),
    costMeta: $('[data-pnl-cost-meta]'),
    netProfit: $('[data-pnl-net-profit]'),
    netLabel: $('[data-pnl-net-label]'),
    netMargin: $('[data-pnl-net-margin]'),
    netSpark: $('[data-pnl-net-spark]'),
    formulaRevenue: $('[data-pnl-formula-revenue]'),
    formulaGross: $('[data-pnl-formula-gross]'),
    formulaNet: $('[data-pnl-formula-net]'),
    reviewStatus: $('[data-pnl-review-status]'),
    allocationTree: $('[data-pnl-allocation-tree]'),
    allocationIntro: $('[data-pnl-allocation-intro]'),
    editAllocation: $('[data-pnl-edit-allocation]'),
    allocationDialog: $('[data-pnl-allocation-dialog]'),
    allocationForm: $('[data-pnl-allocation-form]'),
    allocationEditor: $('[data-pnl-allocation-editor]'),
    allocationError: $('[data-pnl-allocation-error]'),
    allocationPeriod: $('[data-pnl-allocation-period]'),
    allocationPeriodNote: $('[data-pnl-allocation-period-note]'),
    allocationMonth: $('[data-pnl-allocation-month]'),
    allocationShare: $('[data-pnl-allocation-share]'),
    allocationShareLabel: $('[data-pnl-allocation-share-label]'),
    allocationSource: $('[data-pnl-allocation-source]'),
    allocationHistory: $('[data-pnl-allocation-history]'),
    saveAllocation: $('[data-pnl-save-allocation]'),
    compareHeading: $('[data-pnl-compare-heading]'),
    compareNote: $('[data-pnl-compare-note]'),
    yoy: Object.fromEntries([...root.querySelectorAll('[data-pnl-yoy]')].map((node) => [node.dataset.pnlYoy, node]))
  };
  const escapeHtml = (value) => String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
  // Full Rupiah in Indonesian grouping (Rp 21.600.000); compact values in English style (Rp 2.38B).
  const digits = (value) => Math.round(Math.abs(Number(value) || 0)).toLocaleString('id-ID');
  const money = (value) => `${Number(value) < 0 ? '−' : ''}Rp ${digits(value)}`;
  const compactMoney = (value) => {
    const amount = Number(value) || 0;
    const sign = amount < 0 ? '−' : '';
    const abs = Math.abs(amount);
    if (abs >= 1e9) { const v = abs / 1e9; return `${sign}Rp ${v >= 10 ? v.toFixed(1) : v.toFixed(2).replace(/(\.\d)0$/, '$1')}B`; }
    if (abs >= 1e6) { const v = abs / 1e6; return `${sign}Rp ${v >= 100 ? v.toFixed(1) : v.toFixed(2).replace(/(\.\d)0$/, '$1')}M`; }
    return money(amount);
  };
  // Two decimals in the unit of the value (Rp 56.20M, Rp 1.41B), as the board's tables show them.
  const unitMoney = (value) => {
    const amount = Number(value) || 0;
    const sign = amount < 0 ? '−' : '';
    const abs = Math.abs(amount);
    if (abs >= 1e9) return `${sign}Rp ${(abs / 1e9).toFixed(2)}B`;
    if (abs >= 1e6) return `${sign}Rp ${(abs / 1e6).toFixed(2)}M`;
    return money(amount);
  };
  // Statement lines share one unit (the unit of total revenue), so the column reads at a glance.
  const statementMoney = (value, base, deduction = false) => {
    const amount = Number(value) || 0;
    const abs = Math.abs(amount);
    const unit = base >= 1e9 ? 1e9 : (base >= 1e6 ? 1e6 : 0);
    const negative = deduction ? amount !== 0 : amount < 0;
    const sign = negative ? '− ' : '';
    if (unit && abs >= unit * 0.005) return `${sign}Rp ${(abs / unit).toFixed(2)}${unit === 1e9 ? 'B' : 'M'}`;
    if (abs >= 1e6) return `${sign}Rp ${(abs / 1e6).toFixed(2)}M`;
    return `${sign}Rp ${digits(abs)}`;
  };
  // Axis and tooltip values, like the board's charts (Rp 150M, Rp 1.2B).
  const chartMoney = (value) => {
    const amount = Number(value) || 0;
    const abs = Math.abs(amount);
    const sign = amount < 0 ? '−' : '';
    const trim = (number, decimals) => number.toFixed(decimals).replace(/\.0$/, '');
    if (abs >= 1e9) return `${sign}Rp ${trim(abs / 1e9, abs >= 1e10 ? 0 : 1)}B`;
    if (abs >= 1e6) return `${sign}Rp ${trim(abs / 1e6, abs >= 1e8 ? 0 : 1)}M`;
    if (abs >= 1e3) return `${sign}Rp ${trim(abs / 1e3, 0)}K`;
    return `${sign}Rp ${Math.round(abs)}`;
  };
  const percentNumber = (numerator, denominator) => denominator ? Number(numerator || 0) / Number(denominator) * 100 : 0;
  const percent = (numerator, denominator) => {
    if (!denominator) return '—';
    const value = percentNumber(numerator, denominator);
    return Math.abs(Math.abs(value) - 100) < 0.05 ? `${value < 0 ? '−' : ''}100%` : `${value < 0 ? '−' : ''}${Math.abs(value).toFixed(1)}%`;
  };
  const toneAttr = (tone) => (tone === 'good' ? 'up' : (tone === 'bad' ? 'down' : ''));
  const requestJson = async (url) => {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 30000);
    try {
      const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }, signal: controller.signal });
      const payload = await response.json();
      if (!response.ok || payload?.ok === false) throw new Error(payload?.error || `HTTP ${response.status}`);
      if (!payload || typeof payload !== 'object') throw new Error('The server returned an invalid report.');
      return payload;
    } catch (error) {
      if (controller.signal.aborted) throw new Error('The report took too long to load. Select Refresh to try again.');
      if (error instanceof SyntaxError) throw new Error('The server returned an invalid report. Select Refresh to try again.');
      throw error;
    } finally {
      clearTimeout(timeout);
    }
  };
  // Preserve the empty HTML state so switching years cannot show the previous
  // year's figures or turn missing responses into a zero-profit report.
  const emptyReport = Object.fromEntries([
    'revenueTotal', 'revenueMeta', 'grossTotal', 'grossMeta', 'costTotal', 'costMeta', 'netProfit', 'netMargin', 'netSpark',
    'periodTitle', 'bridge', 'months', 'monthlySub', 'trend', 'trendSub', 'consumedSub', 'expenseComposition',
    'formulaRevenue', 'formulaGross', 'formulaNet', 'reviewStatus', 'allocationTree', 'allocationIntro'
  ].filter((key) => refs[key]).map((key) => [key, refs[key].innerHTML]));
  const clearReport = () => {
    state.rows = [];
    state.loadedAt = null;
    state.loadedYear = null;
    root.dataset.pnlReady = 'false';
    Object.entries(emptyReport).forEach(([key, html]) => { refs[key].innerHTML = html; });
    Object.values(refs.yoy).forEach((node) => { node.hidden = true; node.textContent = ''; });
    root.classList.remove('is-pnl-loss');
    if (refs.editAllocation) refs.editAllocation.disabled = true;
  };
  const postJson = async (payload) => {
    const response = await fetch(profitLossEndpoint, {
      method: 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok || result.ok === false) throw new Error(result.error || result.details || `HTTP ${response.status}`);
    return result;
  };
  const cloneAllocations = (nodes) => JSON.parse(JSON.stringify(Array.isArray(nodes) ? nodes : []));
  const allocationTotal = (nodes) => allocationLevelUnits(nodes) / ALLOCATION_PERCENTAGE_SCALE;
  const formatPercentage = (value) => Number(value || 0).toLocaleString('en-US', { maximumFractionDigits: 4 });
  const lastMonthOf = (year) => (year === currentYear ? currentMonth : (year > currentYear ? 0 : 12));
  const selectedAllocationMonth = () => {
    const month = Number(state.allocationMonth);
    return Number.isInteger(month) && month >= 1 && month <= 12 ? month : null;
  };
  const findAllocation = (id, nodes = state.allocationDraft) => {
    for (const node of nodes) {
      if (String(node.id) === String(id)) return node;
      const child = findAllocation(id, Array.isArray(node.children) ? node.children : []);
      if (child) return child;
    }
    return null;
  };
  const removeAllocation = (id, nodes = state.allocationDraft) => {
    const index = nodes.findIndex((node) => String(node.id) === String(id));
    if (index >= 0) {
      nodes.splice(index, 1);
      return true;
    }
    return nodes.some((node) => removeAllocation(id, Array.isArray(node.children) ? node.children : []));
  };
  const newAllocation = (name = 'New allocation', percentage = 0) => ({
    id: `allocation-${Date.now()}-${++state.allocationId}`,
    name,
    percentage,
    children: []
  });
  const validateAllocationTree = (nodes, parentName = 'Net profit', depth = 1) => {
    if (!Array.isArray(nodes) || !nodes.length) throw new Error(`${parentName} needs at least one allocation.`);
    if (depth > 8) throw new Error('Profit allocations can be split up to 8 levels deep.');
    for (const node of nodes) {
      if (!String(node?.name || '').trim()) throw new Error('Every profit allocation needs a name.');
      const value = Number(node?.percentage);
      if (!Number.isFinite(value) || value < 0 || value > 100) throw new Error(`${node.name} must be between 0% and 100%.`);
      if (Array.isArray(node.children) && node.children.length) validateAllocationTree(node.children, node.name, depth + 1);
    }
    const total = allocationTotal(nodes);
    if (!allocationLevelIsComplete(nodes)) throw new Error(`${parentName} allocations must total 100% (currently ${formatPercentage(total)}%).`);
  };
  const numeric = (row, keys) => {
    for (const key of keys) {
      const value = Number(row?.[key]);
      if (Number.isFinite(value)) return value;
    }
    return 0;
  };
  const monthNumber = (row, fallback) => {
    const direct = Number(row?.month || row?.month_number);
    if (direct >= 1 && direct <= 12) return direct;
    const matched = String(row?.period_key || row?.month_key || '').match(/-(\d{2})$/);
    return matched ? Number(matched[1]) : fallback;
  };
  // Seller-received sales split into marketplace and direct channels, from the month's platform rows
  // (or its account rows when the sales service sends no platform rows).
  const channelSplit = (sale, sellerReceivedSales) => {
    // Marketplace channels; everything else that is not a Partner order is a direct sale.
    const marketplacePlatform = /^(shopee|tiktok|tokopedia|lazada|blibli)/;
    const rowsOf = (value) => (value && typeof value === 'object' ? Object.entries(value) : [])
      .filter(([, row]) => row && typeof row === 'object')
      .map(([key, row]) => ({ key: String(row.platform || row.key || key || '').toLowerCase(), revenue: numeric(row, ['revenue', 'net_revenue', 'seller_received', 'sales']) }))
      .filter((row) => row.key !== 'partner');
    const platformRows = rowsOf(sale?.platforms);
    const rows = platformRows.length ? platformRows : rowsOf(sale?.accounts);
    if (!rows.length) return { known: sellerReceivedSales === 0, marketplace: 0, direct: sellerReceivedSales };
    const marketplace = Math.min(sellerReceivedSales, Math.max(0, rows.filter((row) => marketplacePlatform.test(row.key)).reduce((sum, row) => sum + row.revenue, 0)));
    return { known: true, marketplace, direct: sellerReceivedSales - marketplace };
  };
  const combine = (sales, accounting) => {
    const salesMonths = Array.isArray(sales?.months) ? sales.months : [];
    const accountingMonths = Array.isArray(accounting?.months) ? accounting.months : [];
    return Array.from({ length: 12 }, (_, index) => {
      const month = index + 1;
      const sale = salesMonths.find((row, rowIndex) => monthNumber(row, rowIndex + 1) === month) || {};
      const books = accountingMonths.find((row, rowIndex) => monthNumber(row, rowIndex + 1) === month) || {};
      const { allChannelSales, partnerOrders, sellerReceivedSales } = separatePnlSalesRevenue(sale);
      const channels = channelSplit(sale, sellerReceivedSales);
      const refunds = numeric(books, ['manual_refunds']);
      const partnerPayments = numeric(books, ['partner_payments']);
      const otherIncome = numeric(books, ['other_income']);
      const revenue = sellerReceivedSales + partnerPayments + otherIncome - refunds;
      const soldUnits = Math.max(0, numeric(sale, ['item_count', 'items_qty', 'units', 'quantity']));
      const productCosts = Math.max(0, numeric(sale, ['cogs', 'cost_of_goods_sold']));
      const packingCosts = soldUnits * PACKING_COST_PER_SOLD_UNIT;
      const adCost = numeric(books, ['ad_cost']);
      const marketingOther = numeric(books, ['marketing_other']);
      const payroll = numeric(books, ['payroll']);
      const operations = numeric(books, ['operations']);
      const fees = numeric(books, ['fees', 'transfer_fees']);
      const transferFees = numeric(books, ['transfer_fees']);
      const opex = adCost + marketingOther + payroll + operations + fees;
      const grossProfit = revenue - productCosts - packingCosts;
      return {
        month,
        revenue,
        sellerReceivedSales,
        marketplaceSales: channels.marketplace,
        directSales: channels.direct,
        channelSplitMissing: channels.known ? 0 : 1,
        allChannelSales,
        partnerOrderRevenue: partnerOrders,
        soldUnits,
        partnerPayments,
        refunds,
        cogs: productCosts,
        packing: packingCosts,
        grossProfit,
        marketing: adCost,
        marketingOther,
        payroll,
        operations,
        transferFees,
        fees,
        opex,
        otherIncome,
        netProfit: revenue - productCosts - packingCosts - opex,
        categoryAmounts: books?.category_amounts && typeof books.category_amounts === 'object' ? books.category_amounts : {},
        categoryBreakdowns: books?.category_breakdowns && typeof books.category_breakdowns === 'object' ? books.category_breakdowns : {}
      };
    });
  };
  const sumRows = (rows) => rows.reduce((total, row) => {
    Object.keys(row).forEach((key) => {
      if (key !== 'month' && typeof row[key] === 'number') total[key] = (total[key] || 0) + row[key];
    });
    return total;
  }, { month: 0 });
  const selectedRows = () => {
    if (state.period !== 'ytd') return state.rows.filter((row) => row.month === Number(state.period));
    const through = state.year === currentYear ? currentMonth : 12;
    return state.rows.filter((row) => row.month <= through);
  };
  const operatingBuckets = new Set(['ad_cost', 'marketing', 'payroll', 'operations', 'fees']);
  const categoryDisplay = (category) => {
    const rawName = String(category?.name || 'Category').trim();
    const leafName = rawName.includes(' | ') ? rawName.split(' | ').at(-1).trim() : rawName;
    const codeMatch = leafName.match(/(?:\s+[–—-]\s*|\s+)([0-9]{4,}(?:-[A-Za-z0-9]+)?)\s*$/);
    const code = String(category?.account_code || codeMatch?.[1] || '').trim();
    const withoutCode = codeMatch ? leafName.slice(0, codeMatch.index).trim() : leafName;
    const translationMatch = withoutCode.match(/\(([^()]*)\)\s*$/);
    const translation = String(translationMatch?.[1] || '').trim();
    const title = (translationMatch ? withoutCode.slice(0, translationMatch.index) : withoutCode).trim() || withoutCode || 'Category';
    const rawParent = String(category?.parent_name || '').trim();
    const parentLeaf = rawParent.includes(' | ') ? rawParent.split(' | ').at(-1).trim() : rawParent;
    const parent = parentLeaf.replace(/\s*\([^()]*(?:\([^()]*\)[^()]*)*\)\s*$/, '').trim();
    return { title, translation, code, parent, rawName, rawParent };
  };
  const categoryTotals = (rows) => rows.reduce((totals, row) => {
    Object.entries(row.categoryAmounts || {}).forEach(([categoryId, amount]) => {
      totals[categoryId] = (totals[categoryId] || 0) + Number(amount || 0);
    });
    return totals;
  }, {});
  const categoryBreakdownTotals = (rows) => rows.reduce((totals, row) => {
    Object.entries(row.categoryBreakdowns || {}).forEach(([categoryId, entries]) => {
      if (!Array.isArray(entries)) return;
      if (!totals[categoryId]) totals[categoryId] = new Map();
      entries.forEach((entry) => {
        const key = String(entry?.key || `${entry?.kind || 'other'}:${entry?.label || 'Other'}`);
        const existing = totals[categoryId].get(key) || {
          key,
          label: String(entry?.label || 'Other'),
          kind: String(entry?.kind || 'other'),
          amount: 0
        };
        existing.amount += Number(entry?.amount || 0);
        totals[categoryId].set(key, existing);
      });
    });
    return totals;
  }, {});
  const advertisingPlatformLabels = {
    shopee: 'Shopee Ads',
    tiktok: 'TikTok Ads',
    tokopedia: 'Tokopedia Ads',
    meta: 'Meta Ads',
    facebook: 'Meta Ads',
    google: 'Google Ads'
  };
  const expenseRollup = (category) => {
    if (String(category.pnl_bucket || '') !== 'ad_cost') {
      return { key: `category:${category.category_id}`, title: '', parent: '', code: null };
    }
    const display = categoryDisplay(category);
    const search = `${category.category_key || ''} ${display.rawName} ${display.rawParent}`.toLocaleLowerCase();
    const platform = Object.keys(advertisingPlatformLabels).find((key) => search.includes(key));
    if (!platform) return { key: `category:${category.category_id}`, title: '', parent: '', code: null };
    return {
      key: `platform-ads:${advertisingPlatformLabels[platform].toLocaleLowerCase().replaceAll(' ', '-')}`,
      title: advertisingPlatformLabels[platform],
      parent: 'Marketing',
      code: ''
    };
  };
  const operatingCategoryRows = (rows) => {
    const totals = categoryTotals(rows);
    const breakdownTotals = categoryBreakdownTotals(rows);
    const rollups = new Map();
    state.categorySettings
      .filter((category) => category.include_in_net_profit && operatingBuckets.has(String(category.pnl_bucket || '')))
      .map((category) => ({
        ...category,
        amount: Number(totals[String(category.category_id)] || 0),
        breakdown: [...(breakdownTotals[String(category.category_id)]?.values() || [])]
      }))
      .filter((category) => category.amount !== 0)
      .forEach((category) => {
        const rollup = expenseRollup(category);
        const display = categoryDisplay(category);
        const sources = category.breakdown.length ? category.breakdown : [{
          key: `category:${category.category_id}`,
          label: display.title,
          kind: 'category',
          amount: category.amount
        }];
        const existing = rollups.get(rollup.key);
        if (existing) {
          existing.amount += category.amount;
          existing.source_category_count += 1;
          sources.forEach((source) => {
            const sourceKey = `${source.kind}:${String(source.label).toLocaleLowerCase()}`;
            const child = existing.breakdown.find((entry) => entry.key === sourceKey);
            if (child) child.amount += source.amount;
            else existing.breakdown.push({ ...source, key: sourceKey });
          });
          return;
        }
        rollups.set(rollup.key, {
          ...category,
          name: rollup.title || category.name,
          parent_name: rollup.parent || category.parent_name,
          account_code: rollup.code === null ? category.account_code : rollup.code,
          source_category_count: 1,
          expense_key: rollup.key,
          breakdown: sources.map((source) => ({
            ...source,
            key: `${source.kind}:${String(source.label).toLocaleLowerCase()}`
          }))
        });
      });
    return [...rollups.values()].sort((a, b) => Number(b.amount) - Number(a.amount));
  };
  const expenseChildLabel = (parentLabel, child) => {
    const label = String(child?.label || 'Other').trim() || 'Other';
    if (String(child?.kind || '') !== 'brand') return label;
    const platform = String(parentLabel || '').match(/^(Shopee|TikTok|Tokopedia|Meta|Google)\b/i)?.[1] || '';
    if (!platform) return label;
    if (platform.toLowerCase() === 'shopee') {
      if (/\bzero\b/i.test(label)) return 'ZERO Shopee';
      if (/jenang\s*gemi/i.test(label)) return 'Jenang Gemi Shopee';
    }
    return new RegExp(`\\b${platform}\\b`, 'i').test(label) ? label : `${label} ${platform}`;
  };
  // Operating costs as the board lists them: the four largest, then "Other" with the rest, so the
  // lines always add up to the operating-cost total. Each line keeps what it is made of.
  const operatingLines = (rows, selected) => {
    const lines = operatingCategoryRows(rows).map((category) => {
      const display = categoryDisplay(category);
      const label = display.title;
      return {
        key: category.expense_key || `category:${category.category_id}`,
        label,
        value: Number(category.amount) || 0,
        children: category.breakdown
          .filter((child) => Number(child?.amount || 0) !== 0)
          .map((child) => ({ label: expenseChildLabel(label, child), value: Number(child.amount) || 0 }))
          .sort((a, b) => b.value - a.value)
      };
    });
    const transferFees = Number(selected.transferFees || 0);
    if (transferFees) lines.push({ key: 'system:transfer-fees', label: 'Transfer fees', value: transferFees, children: [] });
    lines.sort((a, b) => b.value - a.value);
    const total = Number(selected.opex || 0);
    const shown = lines.length <= 5 ? lines : lines.slice(0, 4);
    const rest = lines.slice(shown.length);
    const remainder = total - shown.reduce((sum, line) => sum + line.value, 0);
    if (rest.length || Math.abs(remainder) >= 1) {
      shown.push({ key: 'other', label: 'Other', value: remainder, children: rest.map((line) => ({ label: line.label, value: line.value })) });
    }
    return shown.map((line) => ({
      ...line,
      // A line opens when it is made of more than one thing, or of something with another name.
      expandable: line.children.length > 1 || (line.children.length === 1 && line.children[0].label.toLocaleLowerCase() !== line.label.toLocaleLowerCase())
    }));
  };
  const allocationPalette = ['var(--ed-p1)', 'var(--ed-p2)', 'var(--ed-p3)', 'var(--ed-p4)', 'var(--ed-p5)', 'var(--ed-p6)'];
  const shortPercentage = (value) => `${Number(value || 0).toLocaleString('en-US', { maximumFractionDigits: 2 })}%`;
  const allocationRows = (nodes, parentAmount, parentName = 'Net profit', depth = 0, color = '', parentShare = 100) => nodes.map((node, index) => {
    const amount = parentAmount * (Number(node.percentage) || 0) / 100;
    const share = parentShare * (Number(node.percentage) || 0) / 100;
    const children = Array.isArray(node.children) ? node.children : [];
    const tone = color || allocationPalette[index % allocationPalette.length];
    return `<div class="pnl-allocation-row${children.length ? ' has-children' : ''}${depth ? ' is-child' : ''}" role="row" style="--pnl-allocation-depth:${depth};--pnl-allocation-color:${tone}">
      <span role="cell" class="pnl-allocation-name"><i aria-hidden="true"></i><strong>${escapeHtml(node.name)}</strong><small class="fin-sr">${formatPercentage(node.percentage)}% of ${escapeHtml(parentName)}</small></span>
      <span role="cell" class="pnl-allocation-meter" aria-hidden="true"><b style="width:${Math.min(100, Math.max(0, share))}%"></b></span>
      <span role="cell" class="pnl-allocation-pct">${shortPercentage(node.percentage)}</span>
      <span role="cell" class="pnl-allocation-pct">${shortPercentage(share)}</span>
      <b role="cell" title="${escapeHtml(money(amount))}">${unitMoney(amount)}</b>
    </div>${children.length ? allocationRows(children, amount, node.name, depth + 1, tone, share) : ''}`;
  }).join('');
  const monthLabel = (year, month) => `${monthNames[month - 1]}${Number(year) !== state.year ? ` ${year}` : ''}`;
  const savedOn = (value) => {
    const match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
    if (!match) return '';
    // Saved times are UTC; show the Jakarta day.
    const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3]), Number(match[4]), Number(match[5])));
    return new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', timeZone: 'Asia/Jakarta' }).format(date);
  };
  // What a saved split changed against the split that applied before it, in a few words.
  const allocationChange = (tree, previous) => {
    if (!Array.isArray(previous) || !previous.length) return 'first saved split';
    const flatten = (nodes, path = [], out = new Map()) => {
      (Array.isArray(nodes) ? nodes : []).forEach((node) => {
        const key = [...path, String(node.name || '').trim().toLowerCase()].join(' › ');
        out.set(key, { name: String(node.name || ''), percentage: Number(node.percentage) || 0, children: Array.isArray(node.children) ? node.children.length : 0 });
        flatten(node.children, [...path, String(node.name || '').trim().toLowerCase()], out);
      });
      return out;
    };
    const before = flatten(previous);
    const after = flatten(tree);
    const changes = [];
    after.forEach((node, key) => {
      const old = before.get(key);
      if (!old) changes.push(`${node.name} added`);
      else if (Math.abs(old.percentage - node.percentage) > 0.00001) changes.push(`${node.name} ${shortPercentage(old.percentage)} → ${shortPercentage(node.percentage)}`);
    });
    before.forEach((node, key) => { if (!after.has(key)) changes.push(`${node.name} removed`); });
    if (!changes.length) return 'same as before';
    return changes.length > 1 ? `${changes[0]} · ${changes.length - 1} more` : changes[0];
  };
  const allocationSourceCopy = (settings, month) => {
    const source = String(settings?.allocation_source || '');
    const fromYear = Number(settings?.allocation_source_year || state.year);
    const fromMonth = Number(settings?.allocation_source_month || 0);
    if (source === 'month') {
      const day = savedOn(settings?.updated_at);
      return { kind: 'saved', title: `Saved for ${monthNames[month - 1]}`, text: day ? `This month has its own split, saved ${day}. Later months without their own split carry it forward.` : 'This month has its own split. Later months without their own split carry it forward.' };
    }
    if (source === 'carried' && fromMonth) {
      return { kind: 'carried', title: `Carried from ${monthLabel(fromYear, fromMonth)}’s split`, text: 'Nothing changed this month, so the latest split carries over. Change it only if it is different.' };
    }
    if (source === 'year_fallback') return { kind: 'carried', title: `Using the ${fromYear} yearly split`, text: 'No month before this one has its own split yet, so the older yearly split applies.' };
    return { kind: 'default', title: 'Using the default split', text: 'No split has been saved yet. Change it to save one for this month and the months after it.' };
  };
  const monthProfit = (month) => Number(state.rows.find((row) => row.month === month)?.netProfit || 0);
  const renderAllocationSide = (month, distributableProfit) => {
    if (refs.allocationMonth) refs.allocationMonth.textContent = month === null ? 'Choose a month' : `${monthNames[month - 1]} ${state.year}`;
    root.querySelectorAll('[data-pnl-allocation-step]').forEach((button) => {
      const step = Number(button.dataset.pnlAllocationStep);
      button.disabled = state.loading || month === null || month + step < 1 || month + step > 12;
    });
    if (refs.allocationShareLabel) refs.allocationShareLabel.textContent = month === null ? 'Net profit to share' : `Net profit to share · ${monthNames[month - 1]} ${state.year}`;
    if (refs.allocationShare) {
      refs.allocationShare.textContent = month === null ? '—' : unitMoney(distributableProfit);
      refs.allocationShare.title = month === null ? '' : money(distributableProfit);
    }
    if (refs.allocationSource) {
      const settings = state.allocationSettings;
      if (month === null || !settings || Number(settings.allocation_month) !== month) {
        refs.allocationSource.hidden = true;
      } else {
        const copy = allocationSourceCopy(settings, month);
        refs.allocationSource.hidden = false;
        refs.allocationSource.className = `pnl-allocation-source is-${copy.kind}`;
        refs.allocationSource.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${copy.kind === 'saved' ? 'M5 12.5 10 17l9-10' : 'M4 12a8 8 0 0 1 13.7-5.6L20 9M20 4v5h-5M20 12a8 8 0 0 1-13.7 5.6L4 15M4 20v-5h5'}"/></svg><span><strong>${escapeHtml(copy.title)}</strong>${escapeHtml(copy.text)}</span>`;
      }
    }
    if (refs.allocationHistory) {
      const end = Math.max(lastMonthOf(state.year), month || 0);
      const all = (Array.isArray(state.allocationMonths) ? state.allocationMonths : [])
        .filter((row) => Number(row.month) >= 1 && Number(row.month) <= end)
        .sort((a, b) => Number(b.month) - Number(a.month));
      // The six latest months, moved along so the chosen month is always in the list.
      const at = all.findIndex((row) => Number(row.month) === month);
      const first = at >= 6 ? at - 5 : 0;
      const rows = all.slice(first, first + 6);
      refs.allocationHistory.innerHTML = rows.length ? rows.map((row) => {
        const rowMonth = Number(row.month);
        const source = String(row.source || '');
        const label = source === 'month' ? 'Saved' : (source === 'carried' && row.source_month ? `Carried from ${monthLabel(row.source_year, Number(row.source_month))}` : (source === 'year_fallback' ? 'Yearly split' : 'Default split'));
        const running = state.year === currentYear && rowMonth === currentMonth;
        const detail = source === 'month'
          ? [savedOn(row.updated_at), allocationChange(row.allocation_tree, row.previous_allocation_tree)].filter(Boolean).join(' · ')
          : (running ? 'in progress' : (source === 'carried' ? 'no change needed' : ''));
        return `<button type="button" class="pnl-allocation-month${rowMonth === month ? ' is-current' : ''}" data-pnl-allocation-pick="${rowMonth}" aria-current="${rowMonth === month ? 'true' : 'false'}">
          <span>${escapeHtml(monthNames[rowMonth - 1].slice(0, 3))} ${state.year}</span>
          <small><b class="is-${source === 'month' ? 'saved' : 'carried'}">${escapeHtml(label)}</b>${detail ? ` · ${escapeHtml(detail)}` : ''}</small>
        </button>`;
      }).join('') : '<p class="pnl-allocation-empty">No months to show for this year yet.</p>';
    }
  };
  const renderAllocation = () => {
    if (!refs.allocationTree) return;
    const month = selectedAllocationMonth();
    if (refs.editAllocation) refs.editAllocation.disabled = month === null || !state.loadedAt;
    const netProfit = month === null ? 0 : monthProfit(month);
    // Only positive net profit is shared out.
    const distributableProfit = Math.max(0, Number(netProfit) || 0);
    renderAllocationSide(month, distributableProfit);
    if (month === null) {
      refs.allocationTree.innerHTML = '<p class="pnl-allocation-empty">Select a month to view or change its profit split.</p>';
      return;
    }
    if (!state.allocationTree.length) {
      refs.allocationTree.innerHTML = '<p class="pnl-allocation-empty">No profit allocation is configured.</p>';
      return;
    }
    const topBar = state.allocationTree.map((node, index) => `<span style="flex-grow:${Math.max(0.0001, Number(node.percentage) || 0)};background:${allocationPalette[index % allocationPalette.length]}" title="${escapeHtml(`${node.name} ${shortPercentage(node.percentage)}`)}"></span>`).join('');
    refs.allocationTree.innerHTML = `<div class="pnl-allocation-split" role="img" aria-label="Top-level split of net profit">${topBar}</div>
      <div class="pnl-allocation-table" role="table" aria-label="Allocation tree">
        <div class="pnl-allocation-head" role="row"><span role="columnheader">Goes to</span><span role="columnheader" aria-hidden="true"></span><span role="columnheader">Of parent</span><span role="columnheader">Of profit</span><span role="columnheader">Amount</span></div>
        ${allocationRows(state.allocationTree, distributableProfit)}
      </div>`;
    if (refs.allocationIntro) refs.allocationIntro.textContent = distributableProfit > 0
      ? `How ${monthNames[month - 1]} ${state.year} net profit is shared. Every level adds up to 100%.`
      : `There is no positive net profit to share in ${monthNames[month - 1]} ${state.year}, so every amount is Rp 0.`;
  };
  const applyAllocationResponse = (response) => {
    state.allocationTree = cloneAllocations(response?.settings?.allocation_tree || []);
    state.allocationSettings = response?.settings || null;
    if (Array.isArray(response?.months)) state.allocationMonths = response.months;
  };
  const renderAllocationEditorLevel = (nodes, parentName = 'Net profit', depth = 0) => `
    <section class="pnl-allocation-editor-level" style="--pnl-editor-depth:${depth}">
      <div class="pnl-allocation-level-summary"><span>${escapeHtml(parentName)} split</span><strong class="${allocationLevelIsComplete(nodes) ? 'is-valid' : 'is-invalid'}" title="Each level must add up to 100%">${formatPercentage(allocationTotal(nodes))}%</strong></div>
      ${nodes.map((node) => `
        <div class="pnl-allocation-editor-item">
          <div class="pnl-allocation-editor-row">
            <label><span class="fin-sr">Name</span><input type="text" maxlength="120" value="${escapeHtml(node.name)}" data-pnl-allocation-name="${escapeHtml(node.id)}" aria-label="Allocation name"></label>
            <label class="pnl-allocation-percentage"><span class="fin-sr">Percent</span><input type="number" min="0" max="100" step="0.0001" inputmode="decimal" value="${escapeHtml(node.percentage)}" data-pnl-allocation-percentage="${escapeHtml(node.id)}" aria-label="Percentage of ${escapeHtml(parentName)}"><b>%</b></label>
            <button type="button" class="ed-icon-btn pnl-allocation-add-child" data-pnl-add-child="${escapeHtml(node.id)}" aria-label="Add a sub-split under ${escapeHtml(node.name)}" title="Add a sub-split"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 5v9a3 3 0 0 0 3 3h9M15 14l3 3-3 3"/></svg></button>
            <button type="button" class="ed-icon-btn pnl-allocation-remove" data-pnl-remove-allocation="${escapeHtml(node.id)}" aria-label="Remove ${escapeHtml(node.name)}" title="Remove"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 7h14M10 7V5h4v2M7 7l1 12h8l1-12"/></svg></button>
          </div>
          ${Array.isArray(node.children) && node.children.length ? renderAllocationEditorLevel(node.children, node.name, depth + 1) : ''}
        </div>`).join('')}
    </section>`;
  const renderAllocationEditor = () => {
    if (!refs.allocationEditor) return;
    refs.allocationEditor.innerHTML = state.allocationDraft.length
      ? renderAllocationEditorLevel(state.allocationDraft)
      : '<p class="pnl-allocation-empty">Add an allocation to begin.</p>';
  };
  const showAllocationError = (message = '') => {
    if (!refs.allocationError) return;
    refs.allocationError.textContent = message;
    refs.allocationError.hidden = !message;
  };

  // ---------- tabs ----------
  const placeTabPill = () => {
    const active = root.querySelector('[data-pnl-tab][aria-selected="true"]');
    if (!refs.tabPill || !(active instanceof HTMLElement)) return;
    refs.tabPill.style.width = `${active.offsetWidth}px`;
    refs.tabPill.style.transform = `translateX(${active.offsetLeft - (refs.tablist?.clientLeft || 0) - 4}px)`;
  };
  const tabNotes = { statement: '', monthly: 'Rules match the statement', allocation: 'Each month keeps its own split' };
  const renderNote = () => {
    if (!refs.note) return;
    if (state.note) { refs.note.textContent = state.note; return; }
    if (state.loadError) { refs.note.textContent = state.loadError; return; }
    if (state.tab !== 'statement') { refs.note.textContent = tabNotes[state.tab]; return; }
    refs.note.textContent = state.loadedAt
      ? `Updated ${new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' }).format(state.loadedAt).replace(':', '.')} WIB · from Accounting`
      : 'Loading financial report…';
  };
  const setActiveTab = (tabName = 'statement') => {
    state.tab = tabName;
    root.querySelectorAll('[data-pnl-tab]').forEach((button) => {
      const active = button.dataset.pnlTab === tabName;
      button.classList.toggle('is-active', active);
      button.setAttribute('aria-selected', active ? 'true' : 'false');
      button.tabIndex = active ? 0 : -1;
    });
    root.querySelectorAll('[data-pnl-tab-panel]').forEach((panel) => {
      panel.hidden = panel.dataset.pnlTabPanel !== tabName;
    });
    placeTabPill();
    renderNote();
  };

  // ---------- period words ----------
  const dayMonth = (day, month) => `${day} ${monthNames[month - 1].slice(0, 3)}`;
  const lastDay = (year, month) => new Date(year, month, 0).getDate();
  const periodWords = () => {
    if (state.period === 'ytd') {
      const running = state.year === currentYear;
      const through = running ? `${dayMonth(now.getDate(), currentMonth)} ${state.year}` : `31 Dec ${state.year}`;
      return { title: `${running ? 'Year to date' : 'Full year'} · 1 Jan to ${through}`, short: running ? 'year to date' : `${state.year}`, kpi: running ? 'Year to date' : `Full year ${state.year}` };
    }
    const month = Number(state.period);
    const name = `${monthNames[month - 1]} ${state.year}`;
    if (state.year === currentYear && month > currentMonth) return { title: `${name} · not started yet`, short: name, kpi: name };
    const running = state.year === currentYear && month === currentMonth;
    const end = running ? now.getDate() : lastDay(state.year, month);
    return { title: `${name} · 1 ${monthNames[month - 1].slice(0, 3)} to ${dayMonth(end, month)} ${state.year}`, short: name, kpi: running ? `${monthNames[month - 1]} so far` : name };
  };

  // ---------- KPI cards ----------
  const sparkPoints = (values) => {
    if (values.length < 2) return '';
    const max = Math.max(...values, 0);
    const min = Math.min(...values);
    return values.map((value, index) => `${(index / (values.length - 1) * 86).toFixed(1)},${(27 - (value - min) / ((max - min) || 1) * 24).toFixed(1)}`).join(' ');
  };
  const setTone = (key, current, previous, cost, comparing, span) => {
    const node = refs.yoy[key];
    if (!node) return false;
    if (!comparing) { node.hidden = true; node.textContent = ''; return false; }
    const change = yearOverYear(current, previous, { cost });
    node.hidden = false;
    node.className = 'ed-kpi-tone';
    const tone = toneAttr(change.tone);
    if (tone) node.dataset.tone = tone; else delete node.dataset.tone;
    node.textContent = change.text === 'new' ? 'new' : change.text;
    node.title = `${money(previous)} in ${span} ${state.compare.year}`;
    return true;
  };
  const renderKpis = (selected, before, comparing, span) => {
    const revenue = Number(selected.revenue || 0);
    const gross = Number(selected.grossProfit || 0);
    const opex = Number(selected.opex || 0);
    const net = Number(selected.netProfit || 0);
    const words = periodWords();
    const value = (node, amount) => { if (!node) return; node.textContent = compactMoney(amount); node.title = money(amount); };
    value(refs.revenueTotal, revenue);
    value(refs.grossTotal, gross);
    value(refs.costTotal, opex);
    value(refs.netProfit, net);
    refs.netProfit?.classList.toggle('is-loss', net < 0);
    if (refs.netLabel) refs.netLabel.textContent = net < 0 ? 'Net loss' : 'Net profit';
    const previousYear = state.compare.year || state.year - 1;
    const revenueCompared = setTone('revenue', revenue, before?.revenue || 0, false, comparing, span);
    if (refs.revenueMeta) refs.revenueMeta.textContent = revenueCompared ? `vs ${previousYear}` : words.kpi;
    if (refs.grossMeta) refs.grossMeta.textContent = revenue ? `${percent(gross, revenue)} margin` : 'No revenue';
    const costCompared = setTone('cost', opex, before?.opex || 0, true, comparing, span);
    if (refs.costMeta) refs.costMeta.textContent = costCompared ? `vs ${previousYear}` : (revenue ? `${percent(opex, revenue)} of revenue` : words.kpi);
    setTone('net', net, before?.netProfit || 0, false, comparing, span);
    if (refs.netMargin) refs.netMargin.textContent = revenue ? `${percent(net, revenue)} of revenue` : words.kpi;
    if (refs.netSpark) {
      const through = state.year === currentYear ? currentMonth - 1 : 12;
      const points = sparkPoints(state.rows.filter((row) => row.month <= through).map((row) => row.netProfit));
      refs.netSpark.innerHTML = points ? `<polyline points="${points}" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" stroke-linecap="round"></polyline>` : '';
    }
  };

  // ---------- statement ----------
  const statementLine = (line, revenue, base, index) => {
    const deduction = Boolean(line.cost);
    const change = line.previous === undefined || line.kind === 'head' ? null : (line.previous === null ? { text: 'new', tone: 'none' } : yearOverYear(line.value, line.previous, { cost: deduction }));
    const panelId = `pnl-line-${index}`;
    const expanded = line.expandable && state.expandedExpenses.has(line.key);
    const label = line.expandable
      ? `<button type="button" class="pnl-line-toggle" data-pnl-expense-toggle="${escapeHtml(line.key)}" aria-expanded="${expanded ? 'true' : 'false'}" aria-controls="${panelId}"><span>${escapeHtml(line.label)}</span><svg viewBox="0 0 16 16" aria-hidden="true"><path d="m4 6 4 4 4-4"/></svg></button>`
      : `<span>${escapeHtml(line.label)}</span>`;
    const head = line.kind === 'head';
    const row = `<div class="pnl-line is-${line.kind}${line.expandable ? ' is-expandable' : ''}${expanded ? ' is-expanded' : ''}" role="row">
      <span role="${head ? 'rowheader' : 'cell'}" class="pnl-line-label">${label}</span>
      <span role="cell" class="pnl-line-amount${deduction && line.value ? ' is-deduction' : ''}"${head ? '' : ` title="${escapeHtml(`${deduction && line.value ? '−' : ''}${money(Math.abs(line.value))}`)}"`}>${head ? '' : escapeHtml(statementMoney(line.value, base, deduction))}</span>
      <span role="cell" class="pnl-line-share">${head ? '' : escapeHtml(revenue ? percent(Math.abs(line.value), revenue) : '—')}</span>
      <span role="cell" class="pnl-line-change${change ? ` is-${change.tone}` : ''}"${change && line.previous !== null ? ` title="${escapeHtml(`${money(Math.abs(line.previous))} in the same months of ${state.compare.year}`)}"` : ''}>${head ? '' : escapeHtml(change ? change.text : '—')}</span>
    </div>`;
    if (!line.expandable) return row;
    return `${row}<div class="pnl-expense-breakdown" id="${panelId}" role="rowgroup"${expanded ? '' : ' hidden'}>${line.children.map((child) => `<div class="pnl-line is-child" role="row">
      <span role="cell" class="pnl-line-label"><span>${escapeHtml(child.label)}</span></span>
      <span role="cell" class="pnl-line-amount" title="${escapeHtml(money(child.value))}">${escapeHtml(statementMoney(child.value, base, true))}</span>
      <span role="cell" class="pnl-line-share">${escapeHtml(revenue ? percent(child.value, revenue) : '—')}</span>
      <span role="cell" class="pnl-line-change">${escapeHtml(percent(child.value, line.value))} of ${escapeHtml(line.label === 'Other' ? 'other' : 'line')}</span>
    </div>`).join('')}</div>`;
  };
  const statementLines = (selected, before, comparing, periodRows, previousRows) => {
    const lines = [];
    const prev = (key, sign = 1) => (comparing ? sign * Number(before?.[key] || 0) : undefined);
    const add = (kind, label, value = 0, previous = undefined, extra = {}) => lines.push({ kind, label, value, previous, ...extra });
    add('head', 'Revenue');
    if (selected.channelSplitMissing) {
      add('sub', 'Seller-received sales', selected.sellerReceivedSales || 0, prev('sellerReceivedSales'));
    } else {
      add('sub', 'Marketplace sales', selected.marketplaceSales || 0, prev('marketplaceSales'));
      add('sub', 'Direct sales (WhatsApp, walk-in and website)', selected.directSales || 0, prev('directSales'));
    }
    add('sub', 'Partner revenue', selected.partnerPayments || 0, prev('partnerPayments'));
    if (selected.otherIncome || (comparing && before?.otherIncome)) add('sub', 'Other revenue', selected.otherIncome || 0, prev('otherIncome'));
    if (selected.refunds || (comparing && before?.refunds)) add('sub', 'Customer refunds', selected.refunds || 0, prev('refunds'), { cost: true });
    add('total', 'Total revenue', selected.revenue || 0, prev('revenue'));
    add('head', 'Cost of goods');
    add('sub', 'COGS', selected.cogs || 0, prev('cogs'), { cost: true });
    add('sub', 'Packing (Rp 1.000 per unit sold)', selected.packing || 0, prev('packing'), { cost: true });
    add('total', 'Gross profit', selected.grossProfit || 0, prev('grossProfit'));
    add('head', 'Operating costs');
    const operating = operatingLines(periodRows, selected);
    const previousLines = comparing ? new Map(operatingLines(previousRows, before || {}).map((line) => [line.key, line.value])) : null;
    const shownKeys = operating.filter((line) => line.key !== 'other').map((line) => line.key);
    operating.forEach((line) => {
      let previous;
      if (previousLines) {
        previous = line.key === 'other'
          ? Number(before?.opex || 0) - shownKeys.reduce((sum, key) => sum + Number(previousLines.get(key) || 0), 0)
          : (previousLines.has(line.key) ? previousLines.get(line.key) : null);
      }
      add('sub', line.label, line.value, previous, { cost: true, key: line.key, children: line.children, expandable: line.expandable });
    });
    if (!operating.length) add('sub', 'No operating costs posted', 0, prev('opex'), { cost: true });
    add('final', 'Net profit', selected.netProfit || 0, prev('netProfit'));
    return { lines, operating };
  };

  // ---------- "What consumed profit" donut ----------
  const DONUT_C = 2 * Math.PI * 46;
  const donutCenter = (index) => {
    const row = state.donutRows[index >= 0 ? index : 0];
    const box = refs.expenseComposition;
    if (!box || !row) return;
    const value = box.querySelector('[data-pnl-donut-value]');
    value.textContent = compactMoney(row.value);
    value.classList.toggle('is-long', value.textContent.length > 8);
    box.querySelector('[data-pnl-donut-label]').textContent = row.label;
  };
  const setDonutActive = (index) => {
    const box = refs.expenseComposition;
    if (!box) return;
    box.classList.toggle('is-hovering', index >= 0);
    box.querySelectorAll('[data-pnl-slice]').forEach((node) => node.classList.toggle('is-active', Number(node.dataset.pnlSlice) === index));
    donutCenter(index);
  };
  const renderDonut = (operating, base) => {
    const box = refs.expenseComposition;
    if (!box) return;
    const palette = ['var(--ed-p1)', 'var(--ed-p2)', 'var(--ed-p3)', 'var(--ed-p4)', 'var(--ed-p5)', 'var(--ed-p6)'];
    state.donutRows = operating.filter((line) => line.value > 0).map((line, index) => ({
      label: line.label,
      value: line.value,
      display: statementMoney(line.value, base),
      color: line.key === 'other' ? 'var(--ed-p0)' : palette[index % palette.length]
    }));
    const rows = state.donutRows;
    if (!rows.length) {
      box.innerHTML = '<p class="pnl-chart-empty">No operating costs in this period.</p>';
      return;
    }
    const sum = rows.reduce((total, row) => total + row.value, 0) || 1;
    const gap = rows.length > 1 ? 1.6 : 0;
    let offset = 0;
    const arcs = rows.map((row, index) => {
      const length = row.value / sum * DONUT_C;
      const dash = Math.max(0, length - gap);
      const arc = `<circle class="pnl-donut-slice" data-pnl-slice="${index}" cx="60" cy="60" r="46" style="stroke:${row.color};stroke-dashoffset:${(-offset).toFixed(2)}" stroke-dasharray="0 ${DONUT_C.toFixed(2)}" data-dash="${dash.toFixed(2)} ${(DONUT_C - dash).toFixed(2)}"><title>${escapeHtml(`${row.label}: ${money(row.value)} · ${percent(row.value, sum)}`)}</title></circle>`;
      offset += length;
      return arc;
    }).join('');
    box.innerHTML = `<div class="pnl-donut-ring"><svg viewBox="0 0 120 120" role="img" aria-label="Operating costs by line"><circle class="pnl-donut-track" cx="60" cy="60" r="46"></circle>${arcs}</svg>
      <div class="pnl-donut-center" aria-hidden="true"><strong data-pnl-donut-value></strong><small data-pnl-donut-label></small></div></div>
      <ul class="pnl-donut-legend">${rows.map((row, index) => `<li data-pnl-slice="${index}" tabindex="0"><i style="background:${row.color}" aria-hidden="true"></i><span title="${escapeHtml(row.label)}">${escapeHtml(row.label)}</span><em title="${escapeHtml(money(row.value))}">${escapeHtml(row.display)}</em></li>`).join('')}</ul>`;
    donutCenter(-1);
    requestAnimationFrame(() => box.querySelectorAll('.pnl-donut-slice').forEach((arc) => arc.setAttribute('stroke-dasharray', arc.dataset.dash)));
  };

  // ---------- "Net profit by month" bars ----------
  const niceMax = (value, steps) => {
    if (value <= 0) return steps;
    const raw = value / steps;
    const exponent = 10 ** Math.floor(Math.log10(raw));
    const fraction = raw / exponent;
    const pick = [1, 1.2, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10].find((step) => step >= fraction - 1e-9) || 10;
    return pick * exponent * steps;
  };
  const setBarActive = (index) => {
    const box = refs.trend;
    if (!box) return;
    const rows = state.trendRows;
    const row = index >= 0 ? rows[index] : null;
    box.classList.toggle('is-hovering', Boolean(row && row.value !== null));
    box.querySelectorAll('[data-pnl-bar]').forEach((node) => node.classList.toggle('is-active', Number(node.dataset.pnlBar) === index));
    const hover = box.querySelector('[data-pnl-bar-hover]');
    if (!hover) return;
    if (!row || row.value === null) { hover.hidden = true; return; }
    const left = (index + 0.5) / rows.length * 100;
    hover.hidden = false;
    hover.style.left = `${left}%`;
    // The tooltip sits right of the line, or left of it when it would leave the card.
    const plotWidth = box.querySelector('.pnl-bars-plot')?.clientWidth || 0;
    const at = plotWidth * left / 100;
    const wanted = at + 14 + 184 <= plotWidth + 14 ? at + 14 : at - 198;
    const placed = Math.max(-50, Math.min(plotWidth + 14 - 184, wanted));
    hover.querySelector('[data-pnl-tip]').style.marginLeft = `${Math.round(placed - at)}px`;
    hover.querySelector('[data-pnl-tip-title]').textContent = `${monthNames[row.month - 1]} ${state.year}${row.partial ? ' · so far' : ''}`;
    const value = hover.querySelector('[data-pnl-tip-value]');
    value.textContent = chartMoney(row.value);
    value.classList.toggle('is-loss', row.value < 0);
  };
  const renderTrend = () => {
    const box = refs.trend;
    if (!box) return;
    const through = lastMonthOf(state.year);
    state.trendRows = state.rows.map((row) => ({ month: row.month, value: row.month <= through ? row.netProfit : null, partial: state.year === currentYear && row.month === currentMonth }));
    const values = state.trendRows.map((row) => row.value).filter((value) => value !== null);
    if (refs.trendSub) refs.trendSub.textContent = state.year === currentYear ? `${state.year} · ${monthNames[currentMonth - 1]} so far` : String(state.year);
    if (!values.some((value) => value !== 0)) {
      box.innerHTML = `<p class="pnl-chart-empty">No profit or loss recorded in ${state.year}${state.year === currentYear ? ' yet' : ''}.</p>`;
      return;
    }
    const top = niceMax(Math.max(0, ...values) * 1.04, 2);
    const low = Math.min(0, ...values);
    const bottom = low < 0 ? -niceMax(-low * 1.04, 1) : 0;
    const range = top - bottom || 1;
    const y = (value) => (top - value) / range * 100;
    const ticks = bottom < 0 ? [top, 0, bottom] : [top, top / 2, 0];
    box.innerHTML = `<div class="pnl-bars-plot">
        ${ticks.map((tick) => `<div class="pnl-bars-tick${tick === 0 ? ' is-zero' : ''}" style="top:${y(tick).toFixed(2)}%" aria-hidden="true"><span>${tick === 0 ? 'Rp 0' : escapeHtml(chartMoney(tick))}</span></div>`).join('')}
        <div class="pnl-bars-cols">${state.trendRows.map((row, index) => {
          const name = `${monthNames[row.month - 1]} ${state.year}`;
          if (row.value === null) return `<span class="pnl-bar-col is-empty" data-pnl-bar="${index}" aria-hidden="true"></span>`;
          const topPct = y(Math.max(0, row.value));
          const height = Math.abs(row.value) / range * 100;
          return `<span class="pnl-bar-col" data-pnl-bar="${index}" data-pnl-focus-month="${row.month}" role="img" aria-label="${escapeHtml(`${name}${row.partial ? ' so far' : ''}: ${money(row.value)}`)}"><i class="pnl-bar${row.value < 0 ? ' is-negative' : ''}${row.partial ? ' is-partial' : ''}" style="top:${topPct.toFixed(2)}%;height:${Math.max(row.value ? 1 : 0, height).toFixed(2)}%;animation-delay:${(index * 0.025).toFixed(3)}s"></i></span>`;
        }).join('')}</div>
        <div class="pnl-bars-hover" data-pnl-bar-hover hidden aria-hidden="true"><i></i><div class="pnl-bars-tip" data-pnl-tip><strong data-pnl-tip-title></strong><div><span><i></i>Net profit</span><b data-pnl-tip-value></b></div></div></div>
      </div>
      <div class="pnl-bars-x" aria-hidden="true">${state.trendRows.map((row, index) => `<span style="left:${((index + 0.5) / state.trendRows.length * 100).toFixed(2)}%">${monthNames[row.month - 1].slice(0, 1)}</span>`).join('')}</div>`;
  };

  // ---------- monthly performance ----------
  const renderMonthly = () => {
    if (!refs.months) return;
    const through = lastMonthOf(state.year);
    if (refs.monthlySub) refs.monthlySub.textContent = state.year === currentYear ? `${monthNames[currentMonth - 1]} is still running` : `Every month of ${state.year}`;
    const rows = state.rows.filter((row) => row.month <= through);
    if (!rows.length) {
      refs.months.innerHTML = '<p class="pnl-bridge-empty">No months to show for this year yet.</p>';
      return;
    }
    refs.months.innerHTML = rows.map((row) => {
      const empty = !row.revenue && !row.cogs && !row.opex;
      const margin = row.revenue ? row.netProfit / row.revenue * 100 : null;
      const bar = margin === null ? 0 : Math.max(0, Math.min(100, margin / 20 * 100));
      const cell = (label, value, extra = '') => `<span role="cell" class="pnl-month-value${extra}" data-label="${label}"${empty ? '' : ` title="${escapeHtml(money(value))}"`}>${empty ? '—' : escapeHtml(unitMoney(value))}</span>`;
      return `<div class="pnl-month-row${state.period === String(row.month) ? ' is-selected' : ''}${empty ? ' is-empty' : ''}" role="row" data-pnl-month="${row.month}">
        <span role="rowheader" class="pnl-month-name"><button type="button" data-pnl-focus-month="${row.month}">${monthNames[row.month - 1]}${state.year === currentYear && row.month === currentMonth ? ' · so far' : ''}</button>${empty ? '<small>No entries</small>' : ''}</span>
        ${cell('Revenue', row.revenue)}${cell('Gross profit', row.grossProfit)}${cell('Operating costs', row.opex, ' is-muted')}${cell('Net profit', row.netProfit, row.netProfit < 0 ? ' is-loss' : '')}
        <span role="cell" class="pnl-month-margin"><i aria-hidden="true"><b style="width:${bar.toFixed(1)}%"></b></i><em class="${margin !== null && margin < 0 ? 'is-loss' : ''}">${margin === null ? '—' : `${margin < 0 ? '−' : ''}${Math.abs(margin).toFixed(1)}%`}</em></span>
      </div>`;
    }).join('');
  };

  const monthSpan = (rows) => {
    const months = rows.map((row) => row.month).sort((a, b) => a - b);
    if (!months.length) return '';
    const first = monthNames[months[0] - 1].slice(0, 3);
    const last = monthNames[months[months.length - 1] - 1].slice(0, 3);
    return first === last ? monthNames[months[0] - 1] : `${first}–${last}`;
  };
  const renderComparison = (comparing) => {
    const previousYear = state.year - 1;
    if (refs.compareHeading) refs.compareHeading.textContent = `vs ${previousYear}`;
    if (refs.compareNote) {
      let note = '';
      const runningMonth = state.year === currentYear && state.period === String(currentMonth);
      if (comparing && runningMonth) note = `${monthNames[currentMonth - 1]} ${state.year} is still running, so its change against ${monthNames[currentMonth - 1]} ${previousYear} is not final.`;
      else if (!comparing && state.compare.forYear === state.year && state.compare.status === 'unavailable') note = state.compare.reason;
      else if (!comparing && state.compare.forYear === state.year && state.compare.status === 'error') note = `${previousYear} figures could not be loaded, so there is no comparison.`;
      refs.compareNote.textContent = note;
      refs.compareNote.hidden = !note;
    }
  };

  const render = () => {
    if (state.loadedYear !== state.year || !state.rows.length) return;
    root.dataset.pnlReady = 'true';
    const periodRows = selectedRows();
    const selected = sumRows(periodRows);
    const revenue = Number(selected.revenue || 0);
    const productCosts = Number(selected.cogs || 0);
    const packingCosts = Number(selected.packing || 0);
    const operatingExpenses = Number(selected.opex || 0);
    const grossProfit = Number(selected.grossProfit || 0);
    const netProfit = Number(selected.netProfit || 0);
    const words = periodWords();
    root.classList.toggle('is-pnl-loss', netProfit < 0);

    const comparing = state.compare.status === 'ready' && state.compare.forYear === state.year;
    const previousRows = comparing ? state.compare.rows.filter((row) => periodRows.some((current) => current.month === row.month)) : [];
    const before = comparing ? sumRows(previousRows) : null;
    const span = monthSpan(periodRows);
    renderComparison(comparing);
    renderKpis(selected, before, comparing, span);

    if (refs.periodTitle) refs.periodTitle.textContent = words.title;
    const base = Math.max(Math.abs(revenue), productCosts + packingCosts + operatingExpenses);
    const { lines, operating } = statementLines(selected, before, comparing, periodRows, previousRows);
    if (refs.bridge) refs.bridge.innerHTML = lines.map((line, index) => statementLine(line, revenue, base, index)).join('');
    if (refs.consumedSub) refs.consumedSub.textContent = `Costs after COGS, ${words.short}`;
    renderDonut(operating, base);
    renderTrend();
    renderMonthly();

    if (refs.formulaRevenue) refs.formulaRevenue.textContent = [
      money(selected.sellerReceivedSales || 0),
      `+ ${money(selected.partnerPayments || 0)}`,
      `+ ${money(selected.otherIncome || 0)}`,
      ...(selected.refunds ? [`− ${money(selected.refunds || 0)}`] : []),
      `= ${money(revenue)}`
    ].join(' ');
    if (refs.formulaGross) refs.formulaGross.textContent = `${money(revenue)} − ${money(productCosts)} − ${money(packingCosts)} = ${money(grossProfit)}`;
    if (refs.formulaNet) refs.formulaNet.textContent = `${money(grossProfit)} − ${money(operatingExpenses)} = ${money(netProfit)}`;
    if (refs.reviewStatus) refs.reviewStatus.textContent = state.reviewItems > 0 ? `${state.reviewItems.toLocaleString('id-ID')} open item${state.reviewItems === 1 ? '' : 's'} should be corrected before relying on final profit.` : 'No open Accounting review items.';
    renderAllocation();
    renderNote();
  };
  const loadComparison = async (force = false) => {
    const year = state.year;
    const previousYear = year - 1;
    if (!force && state.compare.forYear === year && ['ready', 'loading', 'unavailable'].includes(state.compare.status)) return;
    state.compare = { year: previousYear, forYear: year, rows: [], status: 'loading', reason: '' };
    // Accounting books start in 2025; earlier years have no costs to compare with.
    if (previousYear < 2025) {
      state.compare = { year: previousYear, forYear: year, rows: [], status: 'unavailable', reason: `Accounting starts in 2025, so there is no ${previousYear} statement to compare with.` };
      if (state.loadedYear === year) render();
      return;
    }
    try {
      const suffix = force ? `&_ts=${Date.now()}` : '';
      const [sales, accountingResponse] = await Promise.all([
        requestJson(`${salesEndpoint}?year=${previousYear}&lean=1${suffix}`),
        requestJson(`${accountingEndpoint}?action=pnl_summary&year=${previousYear}${suffix}`)
      ]);
      if (state.year !== year) return;
      const accounting = accountingResponse?.data;
      const booksMatch = Number(accounting?.year) === previousYear;
      if (!booksMatch || !Array.isArray(sales?.months) || !sales.months.length || !Array.isArray(accounting?.months) || !accounting.months.length) {
        state.compare = { year: previousYear, forYear: year, rows: [], status: 'unavailable', reason: `There is no complete ${previousYear} statement to compare with.` };
      } else {
        state.compare = { year: previousYear, forYear: year, rows: combine(sales, accounting), status: 'ready', reason: '' };
      }
    } catch (_error) {
      if (state.year !== year) return;
      state.compare = { year: previousYear, forYear: year, rows: [], status: 'error', reason: '' };
    }
    if (state.loadedYear === year) render();
  };
  const renderControls = (years = []) => {
    const options = [...new Set([currentYear, currentYear - 1, ...years.map(Number).filter(Number.isFinite)])].sort((a, b) => b - a);
    refs.year.innerHTML = options.map((year) => `<option value="${year}"${year === state.year ? ' selected' : ''}>${year}</option>`).join('');
    refs.period.innerHTML = [`<option value="ytd">${state.year === currentYear ? 'Year to date' : 'Full year'}</option>`, ...monthNames.map((name, index) => `<option value="${index + 1}">${name}</option>`)].join('');
    refs.period.value = state.period;
  };
  const loadAllocationSettings = async (force = false) => {
    const month = selectedAllocationMonth();
    if (month === null) {
      state.allocationTree = [];
      state.allocationSettings = null;
      render();
      return;
    }
    const requestedYear = state.year;
    const requestedMonth = month;
    const suffix = force ? `&_ts=${Date.now()}` : '';
    try {
      const response = await requestJson(`${profitLossEndpoint}?year=${requestedYear}&month=${requestedMonth}&scope=allocation_settings${suffix}`);
      if (state.year !== requestedYear || selectedAllocationMonth() !== requestedMonth) return;
      applyAllocationResponse(response);
      render();
    } catch (error) {
      if (state.year !== requestedYear || selectedAllocationMonth() !== requestedMonth) return;
      state.allocationTree = [];
      state.allocationSettings = null;
      if (refs.allocationTree) refs.allocationTree.innerHTML = `<p class="pnl-allocation-empty">${escapeHtml(error?.message || 'Unable to load this month’s profit allocation.')}</p>`;
    }
  };
  const load = async (force = false) => {
    if (state.loading) return;
    if (state.loadedYear !== state.year) clearReport();
    state.loading = true;
    state.loadError = '';
    state.note = state.loadedAt ? 'Refreshing report — showing the previous update…' : 'Loading financial report…';
    renderNote();
    refs.refresh?.classList.add('is-loading');
    if (refs.refresh) refs.refresh.disabled = true;
    if (refs.year) refs.year.disabled = true;
    if (refs.period) refs.period.disabled = true;
    const slowTimer = setTimeout(() => {
      state.note = state.loadedAt
        ? 'The server is taking longer than usual. Showing the previous update while waiting…'
        : 'The server is taking longer than usual. Waiting for sales and Accounting data…';
      renderNote();
    }, 8000);
    try {
      const suffix = force ? `&_ts=${Date.now()}` : '';
      const month = selectedAllocationMonth();
      const [sales, accountingResponse, profitLossResponse] = await Promise.all([
        requestJson(`${salesEndpoint}?year=${state.year}&lean=1${suffix}`),
        requestJson(`${accountingEndpoint}?action=pnl_summary&year=${state.year}${suffix}`),
        month === null
          ? Promise.resolve({ settings: { allocation_tree: [] } })
          : requestJson(`${profitLossEndpoint}?year=${state.year}&month=${month}&scope=allocation_settings${suffix}`)
      ]);
      const accounting = accountingResponse.data;
      if (!Array.isArray(sales?.months) || !sales.months.length || !Array.isArray(accounting?.months) || !accounting.months.length) {
        throw new Error('The server returned an incomplete report. Select Refresh to try again.');
      }
      state.rows = combine(sales, accounting);
      state.categorySettings = Array.isArray(accounting.category_settings) ? accounting.category_settings : [];
      applyAllocationResponse(profitLossResponse);
      state.reviewItems = Number(accounting.open_review_items || 0);
      state.loadedAt = new Date();
      state.loadedYear = state.year;
      state.loading = false;
      state.note = '';
      renderControls(Array.isArray(sales.years) ? sales.years : []);
      render();
      loadComparison(force);
    } catch (error) {
      state.loadError = `${error?.message || 'Unable to load the P&L. Select Refresh to try again.'}${state.loadedAt ? ' Showing the previous update.' : ''}`;
      state.note = '';
      renderNote();
      if (!state.loadedAt) {
        if (refs.reviewStatus) refs.reviewStatus.textContent = 'Accounting review status is unavailable.';
        if (refs.bridge) refs.bridge.innerHTML = `<p class="pnl-bridge-empty">${escapeHtml(state.loadError)}</p>`;
        if (refs.months) refs.months.innerHTML = `<p class="pnl-bridge-empty">${escapeHtml(state.loadError)}</p>`;
      }
    } finally {
      clearTimeout(slowTimer);
      state.loading = false;
      refs.refresh?.classList.remove('is-loading');
      if (refs.refresh) refs.refresh.disabled = false;
      if (refs.year) refs.year.disabled = false;
      if (refs.period) refs.period.disabled = false;
      renderAllocationSide(selectedAllocationMonth(), Math.max(0, monthProfit(selectedAllocationMonth())));
    }
  };

  // ---------- events ----------
  const tabButtons = [...root.querySelectorAll('[data-pnl-tab]')];
  tabButtons.forEach((button, index) => {
    button.addEventListener('click', () => setActiveTab(button.dataset.pnlTab || 'statement'));
    button.addEventListener('keydown', (event) => {
      const direction = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
      let targetIndex = direction ? (index + direction + tabButtons.length) % tabButtons.length : index;
      if (event.key === 'Home') targetIndex = 0;
      if (event.key === 'End') targetIndex = tabButtons.length - 1;
      if (!direction && event.key !== 'Home' && event.key !== 'End') return;
      event.preventDefault();
      const target = tabButtons[targetIndex];
      setActiveTab(target.dataset.pnlTab || 'statement');
      target.focus();
    });
  });
  if (refs.tablist && 'ResizeObserver' in window) new ResizeObserver(placeTabPill).observe(refs.tablist);
  refs.year?.addEventListener('change', () => {
    state.year = Number(refs.year.value) || currentYear;
    state.period = 'ytd';
    state.allocationMonth = Math.max(1, lastMonthOf(state.year) || 1);
    load();
  });
  const chooseAllocationMonth = (month) => {
    if (state.loading || month < 1 || month > 12) return;
    state.allocationMonth = month;
    state.allocationTree = [];
    renderAllocation();
    loadAllocationSettings();
  };
  refs.period?.addEventListener('change', () => {
    state.period = refs.period.value || 'ytd';
    // Choosing a month also shows its split; the year view keeps the split month as it is.
    if (state.period !== 'ytd') chooseAllocationMonth(Number(state.period));
    render();
  });
  refs.refresh?.addEventListener('click', () => load(true));
  root.querySelectorAll('[data-pnl-allocation-step]').forEach((button) => button.addEventListener('click', () => {
    const current = selectedAllocationMonth() ?? Math.max(1, lastMonthOf(state.year));
    chooseAllocationMonth(current + Number(button.dataset.pnlAllocationStep));
  }));
  refs.allocationHistory?.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-pnl-allocation-pick]') : null;
    if (button instanceof HTMLElement) chooseAllocationMonth(Number(button.dataset.pnlAllocationPick));
  });
  refs.bridge?.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-pnl-expense-toggle]') : null;
    if (!button) return;
    const key = String(button.dataset.pnlExpenseToggle || '');
    if (!key) return;
    if (state.expandedExpenses.has(key)) state.expandedExpenses.delete(key);
    else state.expandedExpenses.add(key);
    const expanded = state.expandedExpenses.has(key);
    const panel = document.getElementById(button.getAttribute('aria-controls') || '');
    button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    button.closest('.pnl-line')?.classList.toggle('is-expanded', expanded);
    if (panel) panel.hidden = !expanded;
  });
  // Donut: hovering or focusing a slice or its legend row thickens the slice, fades the rest,
  // highlights the row and names it in the middle.
  if (refs.expenseComposition) {
    const box = refs.expenseComposition;
    const sliceOf = (target) => (target instanceof Element ? target.closest('[data-pnl-slice]') : null);
    box.addEventListener('mouseover', (event) => { const slice = sliceOf(event.target); if (slice) setDonutActive(Number(slice.dataset.pnlSlice)); });
    box.addEventListener('mouseout', (event) => { if (!sliceOf(event.relatedTarget)) setDonutActive(-1); });
    box.addEventListener('focusin', (event) => { const slice = sliceOf(event.target); if (slice) setDonutActive(Number(slice.dataset.pnlSlice)); });
    box.addEventListener('focusout', (event) => { if (!sliceOf(event.relatedTarget)) setDonutActive(-1); });
  }
  // Bars: the column under the pointer stays, the others fade, and a tooltip names the month.
  if (refs.trend) {
    const box = refs.trend;
    box.addEventListener('mousemove', (event) => {
      const cols = box.querySelector('.pnl-bars-cols');
      if (!cols || !state.trendRows.length) return;
      const rect = cols.getBoundingClientRect();
      const index = Math.floor((event.clientX - rect.left) / Math.max(1, rect.width) * state.trendRows.length);
      setBarActive(Math.max(0, Math.min(state.trendRows.length - 1, index)));
    });
    box.addEventListener('mouseleave', () => setBarActive(-1));
  }
  refs.editAllocation?.addEventListener('click', () => {
    const month = selectedAllocationMonth();
    if (month === null) return;
    state.allocationDraft = cloneAllocations(state.allocationTree);
    if (refs.allocationPeriod) refs.allocationPeriod.textContent = `${monthNames[month - 1]} ${state.year}`;
    if (refs.allocationPeriodNote) refs.allocationPeriodNote.textContent = `${monthNames[month - 1]} ${state.year}`;
    showAllocationError();
    renderAllocationEditor();
    refs.allocationDialog?.showModal();
  });
  root.querySelectorAll('[data-pnl-close-allocation], [data-pnl-cancel-allocation]').forEach((button) => button.addEventListener('click', () => refs.allocationDialog?.close()));
  root.querySelector('[data-pnl-add-allocation]')?.addEventListener('click', () => {
    state.allocationDraft.push(newAllocation());
    showAllocationError();
    renderAllocationEditor();
  });
  refs.allocationEditor?.addEventListener('input', (event) => {
    const input = event.target instanceof HTMLInputElement ? event.target : null;
    if (!input) return;
    const id = input.dataset.pnlAllocationName || input.dataset.pnlAllocationPercentage || '';
    const node = findAllocation(id);
    if (!node) return;
    if (input.matches('[data-pnl-allocation-name]')) node.name = input.value;
    if (input.matches('[data-pnl-allocation-percentage]')) node.percentage = input.value;
    const level = input.closest('.pnl-allocation-editor-level');
    const summary = level?.querySelector(':scope > .pnl-allocation-level-summary strong');
    if (summary) {
      const item = input.closest('.pnl-allocation-editor-item');
      const siblingsContainer = item?.parentElement;
      const siblingIds = siblingsContainer ? [...siblingsContainer.children].filter((child) => child.classList.contains('pnl-allocation-editor-item')).map((child) => child.querySelector('[data-pnl-allocation-name]')?.dataset.pnlAllocationName).filter(Boolean) : [];
      const siblings = siblingIds.map((siblingId) => findAllocation(siblingId));
      const total = allocationTotal(siblings);
      const isComplete = allocationLevelIsComplete(siblings);
      summary.textContent = `${formatPercentage(total)}%`;
      summary.classList.toggle('is-valid', isComplete);
      summary.classList.toggle('is-invalid', !isComplete);
    }
    showAllocationError();
  });
  refs.allocationEditor?.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const addButton = target?.closest('[data-pnl-add-child]');
    const removeButton = target?.closest('[data-pnl-remove-allocation]');
    if (addButton instanceof HTMLElement) {
      const node = findAllocation(addButton.dataset.pnlAddChild || '');
      if (!node) return;
      if (!Array.isArray(node.children)) node.children = [];
      node.children.push(newAllocation('New sub-allocation', node.children.length ? 0 : 100));
      showAllocationError();
      renderAllocationEditor();
    }
    if (removeButton instanceof HTMLElement) {
      removeAllocation(removeButton.dataset.pnlRemoveAllocation || '');
      showAllocationError();
      renderAllocationEditor();
    }
  });
  refs.allocationForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    showAllocationError();
    try {
      state.allocationDraft = balanceAllocationRounding(state.allocationDraft);
      validateAllocationTree(state.allocationDraft);
      renderAllocationEditor();
      if (refs.saveAllocation) refs.saveAllocation.disabled = true;
      const month = selectedAllocationMonth();
      if (month === null) throw new Error('Select a month before saving its profit allocation.');
      const response = await postJson({ action: 'save_allocation_tree', year: state.year, month, allocation_tree: state.allocationDraft });
      applyAllocationResponse(response);
      if (!state.allocationTree.length) state.allocationTree = cloneAllocations(state.allocationDraft);
      refs.allocationDialog?.close();
      render();
    } catch (error) {
      showAllocationError(error?.message || 'Unable to save the profit allocation.');
    } finally {
      if (refs.saveAllocation) refs.saveAllocation.disabled = false;
    }
  });
  // A month in the monthly table or the bars focuses the statement on that month.
  root.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-pnl-focus-month]') : null;
    if (!(button instanceof HTMLElement)) return;
    if (state.loading) return;
    state.period = button.dataset.pnlFocusMonth || 'ytd';
    refs.period.value = state.period;
    setActiveTab('statement');
    if (state.period !== 'ytd') chooseAllocationMonth(Number(state.period));
    render();
    root.querySelector('.pnl-totals')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
  setActiveTab('statement');
  renderControls();
  document.fonts?.ready?.then(placeTabPill);
  load();
}
