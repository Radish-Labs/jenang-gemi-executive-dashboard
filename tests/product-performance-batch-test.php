<?php
declare(strict_types=1);

// product_performance (one request for the whole catalog) must give every product and flavour
// exactly the numbers the per-product product_analytics action gives for the same sales.
define('JG_ORDERS_API_NO_DISPATCH', true);
require dirname(__DIR__) . '/api/orders/index.php';

function performance_expect(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . "\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true));
    }
}

// Marketplace sales live in the order mirror; the real query (and its Jakarta day bounds) reads them.
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE dashboard_order_mirror (order_id TEXT, order_item_hash TEXT, sku TEXT, item_key TEXT, order_create_time TEXT, platform TEXT, account_key TEXT, quantity INTEGER, revenue INTEGER, is_free_gift INTEGER DEFAULT 0, deleted_at TEXT)');
$insert = $pdo->prepare('INSERT INTO dashboard_order_mirror (order_id, order_item_hash, sku, item_key, order_create_time, platform, account_key, quantity, revenue, is_free_gift, deleted_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$sales = [
    // [order, sku, item key, UTC time, platform, account, quantity, revenue, free gift, deleted]
    ['A1', 'DROPS-VAN-10', '', '2026-09-23 16:59:59', 'shopee', 'jenang-gemi-shopee', 5, 300000, 0, null],   // 23:59:59 WIB on 23 Sep
    ['A2', 'DROPS-VAN-10', '', '2026-09-23 17:00:00', 'shopee', 'jenang-gemi-shopee', 3, 180000, 0, null],   // 00:00 WIB on 24 Sep
    ['A3', 'DROPS-MINT-30', '', '2026-09-24 06:15:00', 'tiktok', 'jenang-gemi-tiktok', 2, 150000, 0, null],
    ['A4', 'SYRUP-MINT-250', '', '2026-09-24 16:59:59', 'shopee', 'zero-shopee', 9, 450000, 0, null],        // 23:59:59 WIB on 24 Sep
    ['A5', 'SYRUP-MINT-250', '', '2026-09-24 17:00:00', 'shopee', 'zero-shopee', 40, 2000000, 0, null],      // 25 Sep WIB: outside
    ['A6', 'ZSYRUP-VAN-500', '', '2026-09-10 02:00:00', 'tokopedia', 'zero-tiktok', 4, 400000, 0, null],     // "ZERO Syrup" also counts as syrup
    ['A7', 'SYRUP-VAN-250', '', '2026-08-31 16:59:59', 'shopee', 'jenang-gemi-shopee', 7, 350000, 0, null],  // 31 Aug WIB: previous month
    ['A8', 'SYRUP-VAN-250', '', '2026-08-31 17:00:00', 'shopee', 'jenang-gemi-shopee', 6, 300000, 0, null],  // 1 Sep WIB
    ['A9', 'SYRUP-VAN-250', '', '2026-09-05 03:00:00', 'shopee', 'jenang-gemi-shopee', 2, 0, 1, null],       // free gift: not counted
    ['A10', 'SYRUP-VAN-250', '', '2026-09-06 03:00:00', 'shopee', 'jenang-gemi-shopee', 50, 1, 0, '2026-09-07 00:00:00'], // deleted
    ['A11', '', 'ZERO Foods Indonesia Sirup Maple Bebas Gula 550ml Topping Rasa Alami Maple Tanpa Gula dan Kalori Ideal untuk Diet Keto dan Sehat Manis Tanpa Sugar - Default', '2026-09-12 03:00:00', 'shopee', 'zero-shopee', 8, 640000, 0, null], // unmapped listing
    ['A12', 'DROPS-VAN-10', '', '2025-09-20 03:00:00', 'shopee', 'jenang-gemi-shopee', 11, 660000, 0, null],  // a year earlier
];
foreach ($sales as [$order, $sku, $itemKey, $time, $platform, $account, $quantity, $revenue, $gift, $deleted]) {
    // DATETIME(6) like the live mirror, so the bounds compare as they do in MySQL.
    $insert->execute([$order, $order . '-h', $sku, $itemKey, $time . '.000000', $platform, $account, $quantity, $revenue, $gift, $deleted]);
}

// Direct and partner sales come from their own sources; add them the same way for both actions.
$direct = [
    ['sku' => 'DROPS-VAN-10', 'order_create_time' => '2026-09-24T02:00:00Z', 'platform' => 'whatsapp', 'account_key' => 'direct', 'quantity' => 4, 'revenue' => 240000],
    ['sku' => 'SYRUP-MINT-250', 'order_create_time' => '2026-09-15T02:00:00Z', 'platform' => 'partner', 'account_key' => 'toko-sumber-rejeki', 'account_label' => 'Toko Sumber Rejeki Abadi Jaya Makmur Sentosa', 'quantity' => 12, 'revenue' => 600000],
    ['sku' => 'SYRUP-MINT-250', 'order_create_time' => '2026-09-16T02:00:00Z', 'platform' => 'website', 'account_key' => 'website', 'quantity' => 1, 'revenue' => 50000, 'status' => 'CANCELLED'],
];
$rowsFor = static function (string $start, string $end, string $grain) use ($pdo, $direct): array {
    [$from, $to] = jg_orders_range_bounds($start, $end);
    $rows = jg_orders_product_analytics_marketplace_rows($pdo, $start, $end, $grain);
    foreach ($direct as $row) {
        $time = (new DateTimeImmutable($row['order_create_time']))->format('Y-m-d H:i:s.u');
        if ($time >= $from && $time < $to) $rows[] = $row;
    }
    return $rows;
};

$sku = static fn (string $code, string $product, string $flavor, float $volume, string $unit): array => [
    'sku' => $code, 'base_product_name' => $product, 'flavor_name' => $flavor, 'volume' => $volume, 'unit_name' => $unit,
];
$records = [
    $sku('DROPS-VAN-10', 'Drops 4x', 'Vanilla', 10, 'ml'),
    $sku('DROPS-MINT-30', 'Drops 4x', 'Mint', 30, 'ml'),
    $sku('SYRUP-MINT-250', 'Syrup', 'Mint', 250, 'ml'),
    $sku('SYRUP-VAN-250', 'Syrup', 'Vanilla', 250, 'ml'),
    $sku('ZSYRUP-VAN-500', 'ZERO Syrup', 'Vanilla', 500, 'ml'),
    $sku('JAMU-UNF-100', 'Jamu', 'UNFLAVORED', 100, 'g'),        // a product with no sales
    $sku('CAJUN-UNF-50', 'Cajun', 'UNFLAVORED', 50, 'g'),         // Pedro's: every product without sales
    $sku('CREOLE-UNF-65', 'Creole', 'UNFLAVORED', 65, 'g'),
];
$lookup = [];
foreach ($records as $record) $lookup[jg_orders_sku_key($record['sku'])] = $record;
$catalog = [
    ['key' => 'drops-4x', 'flavors' => [['key' => 'mint'], ['key' => 'vanilla']]],
    ['key' => 'syrup', 'flavors' => [['key' => 'mint'], ['key' => 'vanilla']]],
    ['key' => 'zero-syrup', 'flavors' => [['key' => 'vanilla']]],
    ['key' => 'jamu', 'flavors' => [['key' => 'unflavored']]],
    ['key' => 'cajun', 'flavors' => [['key' => 'unflavored']]],
    ['key' => 'creole', 'flavors' => [['key' => 'unflavored']]],
];

$strip = static function (array $payload, bool $history = true): array {
    unset($payload['generated_at']);
    if (!$history) unset($payload['history'], $payload['forecast'], $payload['forecast_method']);
    return $payload;
};
$asOf = new DateTimeImmutable('2026-09-24T23:30:00+07:00');
$cases = [
    'today' => ['hour', '2026-09-24', '2026-09-24', ['start_date' => '2026-09-23', 'end_date' => '2026-09-23']],
    '30 days' => ['day', '2026-08-26', '2026-09-24', ['start_date' => '2026-07-27', 'end_date' => '2026-08-25']],
    'this month' => ['day', '2026-09-01', '2026-09-24', ['start_date' => '2026-08-01', 'end_date' => '2026-08-24']],
    'this year' => ['month', '2026-01-01', '2026-09-24', ['start_date' => '2025-01-01', 'end_date' => '2025-09-24']],
    'all time' => ['month', '2025-01-01', '2026-09-24', null],
];
foreach ($cases as $label => [$grain, $start, $end, $previous]) {
    $batch = jg_orders_product_performance_payload($catalog, $lookup, static fn (string $s, string $e): array => $rowsFor($s, $e, $grain), $grain, $start, $end, $previous, $asOf);
    performance_expect(true, $batch['ok'], "$label: the batch answers ok");
    performance_expect(array_column($catalog, 'key'), array_column($batch['products'], 'key'), "$label: every catalog product is returned in catalog order");
    foreach ($batch['products'] as $product) {
        $key = $product['key'];
        $single = jg_orders_aggregate_product_analytics_rows($rowsFor($start, $end, $grain), $lookup, $key, $grain, $start, $end, ['dimension' => 'product', 'flavor' => '', 'volume' => ''], $asOf);
        performance_expect($strip($single), $product['current'], "$label: $key equals product_analytics for the period");
        if ($previous === null) {
            performance_expect(null, $product['previous'], "$label: $key has no previous period");
        } else {
            $singlePrevious = jg_orders_aggregate_product_analytics_rows($rowsFor($previous['start_date'], $previous['end_date'], $grain), $lookup, $key, $grain, $previous['start_date'], $previous['end_date'], ['dimension' => 'product', 'flavor' => '', 'volume' => ''], $asOf);
            performance_expect($strip($singlePrevious, false), $product['previous'], "$label: $key equals product_analytics for the previous period");
        }
        foreach ($product['flavors'] as $flavor) {
            $selection = ['dimension' => 'flavor', 'flavor' => $flavor['key'], 'volume' => ''];
            $singleFlavor = jg_orders_aggregate_product_analytics_rows($rowsFor($start, $end, $grain), $lookup, $key, $grain, $start, $end, $selection, $asOf);
            performance_expect($singleFlavor['totals'], $flavor['current']['totals'], "$label: $key {$flavor['key']} totals");
            performance_expect($singleFlavor['breakdowns']['volumes'], $flavor['current']['breakdowns']['volumes'], "$label: $key {$flavor['key']} sizes");
            performance_expect(array_map(static fn (array $period): array => ['key' => (string) $period['key'], 'quantity' => (int) $period['quantity'], 'revenue' => (int) $period['revenue']], $singleFlavor['history']), $flavor['current']['history'], "$label: $key {$flavor['key']} trend line");
            if ($previous !== null) {
                $singleFlavorPrevious = jg_orders_aggregate_product_analytics_rows($rowsFor($previous['start_date'], $previous['end_date'], $grain), $lookup, $key, $grain, $previous['start_date'], $previous['end_date'], $selection, $asOf);
                performance_expect($singleFlavorPrevious['totals'], $flavor['previous']['totals'], "$label: $key {$flavor['key']} previous totals");
                performance_expect($singleFlavorPrevious['breakdowns']['volumes'], $flavor['previous']['breakdowns']['volumes'], "$label: $key {$flavor['key']} previous sizes");
                performance_expect(false, array_key_exists('history', $flavor['previous']), "$label: the previous period sends no trend line");
            }
        }
    }
}

// The figures themselves, so a shared mistake in both paths cannot hide.
$byKey = static fn (array $batch): array => array_column($batch['products'], null, 'key');
$endOfDay = new DateTimeImmutable('2026-09-24T23:59:59+07:00');
$today = $byKey(jg_orders_product_performance_payload($catalog, $lookup, static fn (string $s, string $e): array => $rowsFor($s, $e, 'hour'), 'hour', '2026-09-24', '2026-09-24', ['start_date' => '2026-09-23', 'end_date' => '2026-09-23'], $endOfDay));
performance_expect(9, $today['drops-4x']['current']['totals']['quantity'], 'Today starts at 00:00 WIB (17:00 UTC the day before) and adds the direct sale');
performance_expect(5, $today['drops-4x']['previous']['totals']['quantity'], 'The 23:59:59 WIB sale belongs to the day before');
performance_expect(9, $today['syrup']['current']['totals']['quantity'], 'Today ends at 23:59:59 WIB; the 00:00 WIB sale the next day is left out');
performance_expect(24, count($today['syrup']['current']['history']), 'Today has one point per hour to 23:00');
$month = $byKey(jg_orders_product_performance_payload($catalog, $lookup, static fn (string $s, string $e): array => $rowsFor($s, $e, 'day'), 'day', '2026-09-01', '2026-09-24', ['start_date' => '2026-08-01', 'end_date' => '2026-08-24'], $asOf));
performance_expect(31, $month['syrup']['current']['totals']['quantity'], 'Syrup counts its own sales, the partner sale and ZERO Syrup (same rule as product_analytics), not the gift, the deleted or the cancelled sale');
performance_expect(4, $month['zero-syrup']['current']['totals']['quantity'], 'ZERO Syrup counts its own sale');
performance_expect(6, $month['syrup']['flavors'][1]['current']['totals']['quantity'] - 4, 'Syrup Vanilla starts on 1 Sep WIB (17:00 UTC on 31 Aug)');
performance_expect(1, count($month['syrup']['current']['breakdowns']['partners']), 'Partner sales keep their partner breakdown');
foreach (['jamu', 'cajun', 'creole'] as $empty) {
    performance_expect(['quantity' => 0, 'revenue' => 0, 'transactions' => 0], $month[$empty]['current']['totals'], "$empty has no sales and a zero total");
    performance_expect(24, count($month[$empty]['current']['history']), "$empty still has a zero point for every day");
    performance_expect(0, array_sum(array_column($month[$empty]['flavors'][0]['current']['history'], 'quantity')), "$empty flavour trend line is all zero");
    performance_expect([], $month[$empty]['current']['breakdowns']['flavors'], "$empty has no flavour sales");
}
$year = $byKey(jg_orders_product_performance_payload($catalog, $lookup, static fn (string $s, string $e): array => $rowsFor($s, $e, 'month'), 'month', '2026-01-01', '2026-09-24', ['start_date' => '2025-01-01', 'end_date' => '2025-09-24'], $asOf));
performance_expect(11, $year['drops-4x']['previous']['totals']['quantity'], 'This year compares with the same days last year');
performance_expect(9, count($year['drops-4x']['current']['history']), 'This year has one point per month');
$none = jg_orders_product_performance_payload([], $lookup, static fn (string $s, string $e): array => $rowsFor($s, $e, 'day'), 'day', '2026-09-01', '2026-09-24', null, $asOf);
performance_expect([], $none['products'], 'An empty catalog returns no products');

// The endpoint is wired to the same row source as product_analytics.
$source = (string) file_get_contents(dirname(__DIR__) . '/api/orders/index.php');
performance_expect(true, str_contains($source, "\$action === 'product_performance'") && str_contains($source, 'jg_orders_product_analytics_source_rows($pdo, $start, $end, $grain)'), 'product_performance reads sales exactly like product_analytics');

echo "product-performance-batch-test: ok\n";
