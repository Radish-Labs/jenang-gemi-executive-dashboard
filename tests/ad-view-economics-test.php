<?php
declare(strict_types=1);

require dirname(__DIR__) . '/ads-bootstrap.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE sku_brands (id TEXT PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE sku_units (id TEXT PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE sku_products (id TEXT PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE sku_flavors (id TEXT PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE sku_skus (
    sku TEXT NOT NULL,
    tag TEXT NOT NULL,
    brand_id TEXT NOT NULL,
    unit_id TEXT NOT NULL,
    product_id TEXT NOT NULL,
    flavor_id TEXT NOT NULL,
    volume REAL NOT NULL,
    cogs REAL NOT NULL
)');
$pdo->exec('CREATE TABLE dashboard_order_mirror (
    platform TEXT NOT NULL,
    account_key TEXT NOT NULL,
    sku TEXT NOT NULL,
    quantity INTEGER NOT NULL,
    revenue REAL NOT NULL,
    gross_revenue REAL NOT NULL,
    is_free_gift INTEGER NOT NULL DEFAULT 0,
    order_create_date TEXT NOT NULL,
    deleted_at TEXT NULL
)');
$pdo->exec("INSERT INTO sku_brands VALUES ('jg', 'Jenang Gemi'), ('zero', 'ZERO'), ('zfit', 'ZFit')");
$pdo->exec("INSERT INTO sku_units VALUES ('sachet', 'Sachet'), ('ml', 'ml')");
$pdo->exec("INSERT INTO sku_products VALUES ('bubur', 'Bubur'), ('syrup', 'Syrup'), ('fiber-syrup', 'Fiber Syrup'), ('zero-drops', 'Zero Drops')");
$pdo->exec("INSERT INTO sku_flavors VALUES ('original', 'Original'), ('melon', 'Melon'), ('unflavored', 'Unflavored'), ('vanilla', 'Vanilla')");
$pdo->exec("INSERT INTO sku_skus VALUES
    ('SKU-A', 'BAGGOSMEDIA_BUBUR_ORIGINAL', 'jg', 'sachet', 'bubur', 'original', 30, 10000),
    ('SKU-B', 'MARKET-B', 'zero', 'ml', 'syrup', 'melon', 250, 30000),
    ('SKU-C', 'FIBER_SYRUP_UNFLAVORED', 'zfit', 'ml', 'fiber-syrup', 'unflavored', 250, 40000),
    ('SKU-D', 'BAGGOSMEDIA_ZERO_DROPS_VANILLA', 'zero', 'ml', 'zero-drops', 'vanilla', 30, 12000)");
$pdo->exec("INSERT INTO dashboard_order_mirror VALUES
    ('shopee', 'zero-shopee', 'sku-a', 3, 270000, 300000, 0, '2026-07-14', NULL),
    ('shopee', 'zero-shopee', 'SKU-B', 1, 80000, 100000, 0, '2026-07-14', NULL),
    ('shopee', 'zero-shopee', 'SKU-B', 2, 0, 40000, 1, '2026-07-14', NULL),
    ('shopee', 'zero-shopee', 'SKU-B', 9, 720000, 900000, 0, '2026-07-13', NULL),
    ('shopee', 'jenang-gemi-shopee', 'SKU-A', 8, 720000, 800000, 0, '2026-07-14', NULL)");

$costs = jgAdViewSkuCostMap($pdo, ['JGBUBUR_ORIGINAL_30SACHET', 'JGBUBUR_ORIGINAL_60SACHET', 'BAGGOSMEDIA_BUBUR_ORIGINAL', 'SKU-B', 'FSUN-250', 'ZDROPS_VANILLA_30ML']);
if (($costs['JGBUBUR_ORIGINAL_30SACHET']['cogs'] ?? null) !== 10000.0
    || ($costs['JGBUBUR_ORIGINAL_60SACHET']['cogs'] ?? null) !== 10000.0
    || ($costs['BAGGOSMEDIA_BUBUR_ORIGINAL']['cogs'] ?? null) !== 10000.0
    || ($costs['SKU-B']['cogs'] ?? null) !== 30000.0
    || ($costs['FSUN-250']['cogs'] ?? null) !== 40000.0
    || ($costs['ZDROPS_VANILLA_30ML']['cogs'] ?? null) !== 12000.0) {
    throw new RuntimeException('Ad View must read current COGS from SKU DB by normalized internal SKU or marketplace tag.');
}
if (($costs['JGBUBUR_ORIGINAL_30SACHET']['sku'] ?? null) !== 'SKU-A' || ($costs['JGBUBUR_ORIGINAL_30SACHET']['matched_by'] ?? null) !== 'attributes') {
    throw new RuntimeException('Shopee variant SKUs must resolve from SKU DB brand, product, flavor, volume, and unit attributes.');
}
if (($costs['BAGGOSMEDIA_BUBUR_ORIGINAL']['matched_by'] ?? null) !== 'tag'
    || ($costs['FSUN-250']['matched_by'] ?? null) !== 'attributes') {
    throw new RuntimeException('Direct marketplace tags and abbreviated semantic SKUs must use the correct match source.');
}

$familyCosts = jgAdViewProductFamilyCosts($pdo, [
    'product_name' => 'ZFit Fiber Syrup Sugar Free untuk Diet',
    'source_ad_name' => '',
    'settings' => [],
]);
if (count($familyCosts) !== 1
    || ($familyCosts[0]['sku'] ?? null) !== 'SKU-C'
    || ($familyCosts[0]['matched_by'] ?? null) !== 'product_family') {
    throw new RuntimeException('Unambiguous listing product families must supply COGS when a seller SKU alias is new.');
}

$quantities = jgAdViewPurchasedSkuQuantities(
    $pdo,
    'zero-shopee',
    '2026-07-14',
    '2026-07-14',
    ['JGBUBUR_ORIGINAL_30SACHET', 'SKU-A', 'SKU-B']
);
if (($quantities['SKU-A'] ?? null) !== 3.0 || ($quantities['SKU-B'] ?? null) !== 1.0) {
    throw new RuntimeException('Purchased SKU mix must follow the selected account and timeframe.');
}

$purchasedEconomics = jgAdViewPurchasedSkuEconomics(
    $pdo,
    'zero-shopee',
    '2026-07-14',
    '2026-07-14',
    ['SKU-A', 'SKU-B']
);
if (($purchasedEconomics['SKU-A']['net_revenue'] ?? null) !== 270000.0
    || ($purchasedEconomics['SKU-B']['net_revenue'] ?? null) !== 80000.0
    || ($purchasedEconomics['SKU-B']['gross_revenue'] ?? null) !== 100000.0) {
    throw new RuntimeException('Ad View must use seller-received SKU revenue and exclude free gifts.');
}
if (jgAdViewEstimateNetRevenue(100000, 2, 0.8, 35000) !== 80000.0
    || jgAdViewEstimateNetRevenue(0, 2, null, 35000) !== 70000.0
    || jgAdViewEstimateNetRevenue(100000, 2, null, null) !== null) {
    throw new RuntimeException('Ad View net revenue must prefer the actual SKU net-to-gross ratio and never fall back to Shopee gross value.');
}

$creditAlertAccounts = jgAdViewApplyCreditAlerts([
    ['account_key' => 'jenang-gemi-shopee', 'balance' => ['total_balance' => 100000]],
    ['account_key' => 'zero-shopee', 'balance' => ['total_balance' => 100001]],
    ['account_key' => 'zfit-shopee', 'balance' => ['total_balance' => 0]],
], [
    'jenang-gemi-shopee' => 100000,
    'zero-shopee' => 100000,
    'zfit-shopee' => 0,
]);
if (($creditAlertAccounts[0]['credit_alert_active'] ?? null) !== true
    || ($creditAlertAccounts[1]['credit_alert_active'] ?? null) !== false
    || ($creditAlertAccounts[2]['credit_alert_active'] ?? null) !== true) {
    throw new RuntimeException('Ad credit alerts must trigger when balance is equal to or below the account threshold.');
}

// The credit alert status carries today's spend per account (phone ad alert: "out around 15.00").
$pdo->exec('CREATE TABLE ad_view_credit_alerts (account_key TEXT PRIMARY KEY, alert_threshold REAL NOT NULL)');
$creditStatus = jgAdViewCreditAlertStatusPayload($pdo, ['accounts' => [
    ['account_key' => 'zero-shopee', 'balance' => ['total_balance' => 80000], 'metrics' => [
        ['campaign_id' => '1', 'metric_date' => '2026-12-02', 'expense' => 120000],
        ['campaign_id' => '2', 'metric_date' => '2026-12-02', 'expense' => 30500.5],
        ['campaign_id' => '1', 'metric_date' => '2026-12-01', 'expense' => 999999],
    ]],
    ['account_key' => 'jenang-gemi-shopee', 'balance' => ['total_balance' => 5000000]],
]], '2026-12-02');
$zeroStatus = array_values(array_filter($creditStatus['accounts'], static fn (array $a): bool => $a['account_key'] === 'zero-shopee'))[0] ?? [];
$jgStatus = array_values(array_filter($creditStatus['accounts'], static fn (array $a): bool => $a['account_key'] === 'jenang-gemi-shopee'))[0] ?? [];
if (abs(($zeroStatus['spent_today'] ?? -1) - 150500.5) > 0.001 || ($jgStatus['spent_today'] ?? null) !== 0.0 || ($zeroStatus['credit_alert_active'] ?? null) !== true) {
    throw new RuntimeException('The credit alert status must report today\'s spend per account from the summary metrics.');
}

$tagMatchedQuantity = $quantities[$costs['JGBUBUR_ORIGINAL_30SACHET']['source_key']] ?? $quantities[$costs['JGBUBUR_ORIGINAL_30SACHET']['sku']] ?? 0;
$weightedCogs = (($costs['JGBUBUR_ORIGINAL_30SACHET']['cogs'] * $tagMatchedQuantity) + ($costs['SKU-B']['cogs'] * $quantities['SKU-B']))
    / array_sum($quantities);
if (abs($weightedCogs - 15000.0) > 0.001) {
    throw new RuntimeException('Purchased product mix must weight SKU DB COGS.');
}

$bootstrapSource = file_get_contents(dirname(__DIR__) . '/ads-bootstrap.php');
if (!is_string($bootstrapSource)
    || !str_contains($bootstrapSource, '$skuPdo = jg_sku_db()')
    || !str_contains($bootstrapSource, 'jgAdViewSkuCostMap($skuPdo, $allSellerSkus)')) {
    throw new RuntimeException('Ad View COGS must query the dedicated SKU database, not the analytics database.');
}

echo "Ad View economics tests passed.\n";
