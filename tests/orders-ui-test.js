const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const admin = fs.readFileSync(path.join(root, 'admin.js'), 'utf8');
const dashboard = fs.readFileSync(path.join(root, 'dashboard', 'index.php'), 'utf8');
const styles = fs.readFileSync(path.join(root, 'admin.css'), 'utf8');
const ordersApi = fs.readFileSync(path.join(root, 'api', 'orders', 'index.php'), 'utf8');
const ordersFilterStyles = styles.slice(
  styles.indexOf('.admin-modal-card.admin-orders-filter-card'),
  styles.indexOf('@media (max-width: 900px)', styles.indexOf('.admin-modal-card.admin-orders-filter-card'))
);
const ordersActivation = admin.slice(
  admin.indexOf('const activateOrdersViewInstantly'),
  admin.indexOf('const activateWalletViewInstantly')
);

assert(
  admin.includes('formatCurrency(orderNetRevenue(row))') && admin.includes('formatCurrency(row.cogs || 0)'),
  'The Orders table must display the recalculated item-level revenue and COGS as full Rupiah (Orders board).'
);
assert(
  /const orderNetRevenue = \(row\) => \{[\s\S]*?Number\(row\?\.revenue \?\? row\?\.net_revenue\)[\s\S]*?: 0;/.test(admin)
    && !admin.includes('Number(row?.gross_revenue || 0)'),
  'Orders must use recalculated net proceeds without falling back to gross revenue.'
);
assert(
  /<th[^>]*>Net revenue<\/th>/i.test(dashboard),
  'The Orders revenue column must identify the displayed amount as net revenue.'
);
assert(
  /<th[^>]*>(<button[^>]*data-orders-sort="funds"[^>]*>)?Funds/.test(dashboard)
    && /<select data-orders-paid-select[\s\S]*?value="unpaid"/.test(dashboard)
    && dashboard.includes('data-orders-phone-chip="unpaid"')
    && dashboard.includes('data-order-payment-dialog'),
  'Orders must expose payment status, paid/unpaid filtering, and the direct-order payment confirmation dialog.'
);
assert(
  admin.includes('data-confirm-order-payment')
    && admin.includes("payment_status: 'paid'")
    && admin.includes("method === 'cash' ? 'cash-office' : 'bca-main'"),
  'Unpaid direct-order dots must confirm and route payments to Cash Office or Bank Balance.'
);
assert(
  /\['shopee', 'tiktok', 'tokopedia'\]\.includes\(platform\)[\s\S]*?funds_released[\s\S]*?return fundsReleased \? 'paid' : 'unpaid'/.test(admin),
  'Marketplace payment dots must expose only paid or unpaid from seller-wallet release history.'
);
assert(
  dashboard.includes('data-orders-payment-audit')
    && dashboard.includes('Order and payment statuses reconcile automatically in the background')
    && admin.includes("ordersRefs.paymentAuditStatus.className = 'admin-orders-payment-audit is-automatic'")
    && styles.includes('.admin-orders-payment-audit.is-automatic')
    && !dashboard.includes('data-toggle-order-payment="unknown"')
    && !styles.includes('.admin-order-payment-dot.is-unknown'),
  'Orders must explain that lifecycle and payment reconciliation is automatic without exposing a fourth payment state.'
);
assert(
  !admin.includes('ensureOrdersPaymentHistoryAudit')
    && !admin.includes('reconcileOrdersPaymentStatus')
    && !admin.includes('Current paid-status check needs retry')
    && !admin.includes('history verification is still running')
    && !styles.includes('admin-orders-payment-audit-track'),
  'Opening or focusing Orders must never start a browser-driven reconciliation or show a manual retry state.'
);
assert(
  /marketplaceOrder[\s\S]*?'Funds not released[^']*'[\s\S]*?: 'Payment outstanding'/.test(admin),
  'Partner and other non-marketplace unpaid orders must be labeled as payment outstanding, not as unreleased wallet funds.'
);
assert(
  /const orderIdAccent = \(value\) => \{[\s\S]*?Math\.imul\(hash, 16777619\)[\s\S]*?getOverviewAccountColor\(hash >>> 0\)/.test(admin)
    && admin.includes('class="admin-order-id"')
    && admin.includes('const orderAccent = orderIdAccent(orderId);')
    && admin.includes('--admin-order-id-rgb: ${hexToRgbParts(orderAccent)}')
    && styles.includes('.admin-orders-table .admin-order-id'),
  'Each order ID must receive a stable, high-visibility accent badge so every line from the same order is easy to identify.'
);
assert(
  dashboard.includes('data-toggle-order-cancellation="active"')
    && dashboard.includes('data-toggle-order-cancellation="canceled"')
    && dashboard.includes('data-orders-cancellation-quick')
    && admin.includes('orderCancellationStatus')
    && admin.includes('filters.cancellations.has(orderCancellationStatus(row))')
    && admin.includes('findingCanceledOrders ? state.orders.monthRanges.length')
    && admin.includes("ensureEnoughOrderRows({ repair: cancellation === 'canceled' })"),
  'Orders must expose a visible cancellation filter and search older windows until canceled rows are found.'
);
assert(
  ordersApi.includes("'include_canceled' => '1'"),
  'The dashboard mirror import must explicitly request canceled marketplace orders from API Ingest.'
);
assert(
  admin.includes('class="is-canceled"')
    && admin.includes('row?.funds_release_status')
    && styles.includes('.admin-orders-table tbody tr.is-canceled > td')
    && styles.includes('rgba(153, 27, 27, 0.62)'),
  'Canceled orders must receive a red treatment across the whole row.'
);
assert(
  admin.includes('data-order-detail-url')
    && admin.includes('../order/?order_id=${encodeURIComponent(orderId)}')
    && admin.includes("window.open(detailUrl, '_blank', 'noopener,noreferrer')"),
  'Clicking or keyboard-activating an order row must open the order breakdown in a safe new tab.'
);
assert(
  !admin.includes('preloadOrderMemory') && /const warmOrders = \(\) => \{\s*if \(ordersWarmStarted \|\| state\.activeView === 'orders'/.test(admin),
  'No view starts the large background order preload; orders load on demand and only warm up from an Orders link.'
);
assert(
  ordersActivation.includes('writeOrdersClientCache();') &&
    !ordersActivation.includes('preloadOrderMemory('),
  'Orders activation must stop after filling the visible table and caching those rows.'
);
assert(
  dashboard.includes('data-orders-export') && dashboard.includes('Export CSV'),
  'Orders must expose a CSV export action.'
);
assert(
  admin.includes('if (!filters.startDate || !filters.endDate || state.orders.exporting) return;'),
  'CSV export must require an explicit custom start and end date.'
);
assert(
  admin.includes('limit: 2000') && admin.includes('data.next_offset'),
  'CSV export must page through the complete custom range instead of exporting only visible rows.'
);
assert(
  admin.includes("'Net Revenue'") && admin.includes('orderNetRevenue(row)'),
  'CSV exports must include the recalculated item-level revenue.'
);
assert(
  /\.admin-orders-table th:nth-child\(7\),[\s\S]*?width: 132px;[\s\S]*?padding-right: 24px;[\s\S]*?nth-child\(8\)[\s\S]*?padding-left: 18px;/.test(styles),
  'Net Revenue and COGS columns must have independent width and spacing.'
);
assert(
  // Orders board: Date ▾, Paid ▾ and Product ▾ toolbar filters, channel chips, no separate filter screen.
  !dashboard.includes('data-orders-filter-open')
    && !dashboard.includes('data-orders-filter-modal')
    && /data-orders-date-range[^>]*><span>Date<\/span><b data-orders-date-range-label>All time</.test(dashboard)
    && /data-orders-product-filter[^>]*><span>Product<\/span><b data-orders-product-label>Any</.test(dashboard)
    && /data-orders-product-pop[\s\S]*?data-orders-catalog-search[\s\S]*?data-orders-company-tree/.test(dashboard)
    && /ordersRefs\.dateRangeButton\?\.addEventListener\('click'[\s\S]*?edDateRange\.open\(/.test(admin)
    && /const edDateRange = \(\(\) => \{[\s\S]*?'Last 7 days'[\s\S]*?'Last 30 days'[\s\S]*?'This month'[\s\S]*?'Last month'[\s\S]*?'This year'[\s\S]*?'Custom'/.test(admin)
    && /<span>Paid<\/span><select data-orders-paid-select[\s\S]*value="paid"[\s\S]*value="unpaid"/.test(dashboard)
    && dashboard.includes('data-orders-search placeholder="Order ID, product, buyer, address"')
    && admin.includes("state.orders.filters.companies = [];")
    && admin.includes('const sortOrderRows = (rows) =>')
    && /data-orders-sort="time"/.test(dashboard)
    && dashboard.includes('data-orders-page="1"')
    && admin.includes('const ORDER_PAGE_SIZE = 12;')
    && admin.includes('await loadNextOrderWindow();')
    && dashboard.includes('data-orders-phone-more')
    && admin.includes('const ORDER_PHONE_BATCH = 20;'),
  'The Orders filters must sit in the toolbar as on the board (Date, Paid, searchable Product catalog), with sortable headers, a pager that loads older windows, and "Load 20 more" on phones.'
);
assert(
  dashboard.includes('Loading marketplace, partner, WhatsApp, website, and walk-in orders')
    && admin.includes("label: name === 'Partner' ? 'Partners' : name")
    && admin.includes("const ORDER_DIRECT_CHANNELS = new Set(['WhatsApp', 'Website', 'Walk-in']);"),
  'The Orders view must state that partner orders are part of its all-channel scope, with Direct and Partners chips as on the board.'
);
assert(
  admin.includes('accounts: []')
    && admin.includes('accounts: new Set(filters.accounts')
    && admin.includes('data-toggle-order-account')
    && admin.includes('orderAccountLabel(account.platform, account.account, account.company)')
    && admin.includes('filters.accounts.has(row._accountFilterKey'),
  'Orders must support friendly account-level filters in addition to marketplace filters.'
);
assert(
  admin.includes('accountSources: []')
    && admin.includes('mergeOrderSources(data.order_sources)')
    && admin.includes('state.orders.accountSources.forEach((source)')
    && admin.includes('account.label || orderAccountLabel')
    && admin.includes('<strong>All sales accounts</strong>'),
  'Orders must keep every configured source, including Partner DB accounts with zero loaded orders, visible in the source filter.'
);
assert(
  admin.includes('state.orders.filters.platforms = [];')
    && admin.includes("addOrderFilter('accounts', account)")
    && admin.includes('state.orders.filters.accounts = [];'),
  'Marketplace and account choices must remain mutually exclusive to avoid contradictory filters.'
);
assert(
  /const orderQuickRangeDates = \(range\)[\s\S]*?'7-days'[\s\S]*?'30-days'[\s\S]*?'month'/.test(admin),
  'Quick date choices must resolve to real custom ranges.'
);
assert(
  /const selected = Array\.isArray\(state\.orders\.filters\[kind\]\)[\s\S]*?state\.orders\.filters\[kind\] = state\.orders\.filters\[kind\]\.filter/.test(admin),
  'Selected catalog filters must be removable from the same control.'
);
assert(
  /\.admin-modal-card\.admin-orders-filter-card \{[\s\S]*?width: min\(1520px,[\s\S]*?height: min\(960px,[\s\S]*?background: var\(--admin-surface\);[\s\S]*?backdrop-filter: none;[\s\S]*?\.admin-orders-filter-head \{[\s\S]*?background: var\(--admin-surface\);[\s\S]*?grid-template-columns: minmax\(480px, 0\.9fr\) minmax\(600px, 1\.1fr\)[\s\S]*?background: var\(--admin-bg\);/.test(styles)
    && /@media \(max-width: 720px\)[\s\S]*?width: 100vw;[\s\S]*?height: 100svh;/.test(styles),
  'The filter workspace must be large, theme-aware, and full-screen on mobile without a whole-dialog scroll.'
);
assert(
  !ordersFilterStyles.includes('background: #0b0b0b;')
    && !ordersFilterStyles.includes('background: #080808;')
    && ordersFilterStyles.includes('color: var(--admin-text);')
    && ordersFilterStyles.includes('color: var(--admin-bg);'),
  'The Orders filter must use light/dark theme tokens instead of a hardcoded dark canvas.'
);
console.log('orders-ui-test: ok');
