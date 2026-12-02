<?php
declare(strict_types=1);

require dirname(__DIR__) . '/analytics-reporting.php';

function affiliate_expect(mixed $expected, mixed $actual, string $message): void
{
    if ($expected === $actual) return;
    fwrite(STDERR, $message . PHP_EOL);
    fwrite(STDERR, 'Expected: ' . var_export($expected, true) . PHP_EOL);
    fwrite(STDERR, 'Actual: ' . var_export($actual, true) . PHP_EOL);
    exit(1);
}

$tz = new DateTimeZone('Asia/Jakarta');
$now = new DateTimeImmutable('2026-12-02 10:30:00', $tz);
$window = analyticsReportingWindow('30d', $now);
$event = static fn (string $code, string $type, string $at, array $extra = []): array => [
    'affiliate_code' => $code,
    'event_type' => $type,
    'session_id' => $extra['session_id'] ?? 's-' . $code,
    'elapsed_ms' => $extra['elapsed_ms'] ?? 0,
    '_occurred_at_dt' => new DateTimeImmutable($at, $tz),
] + $extra;

$events = [
    $event('AFF-NISA', 'page_view', '2026-12-02 09:00:00'),
    $event('AFF-NISA', 'page_view', '2026-12-01 09:00:00'),
    $event('AFF-NISA', 'order_now_click', '2026-12-01 09:01:00'),
    $event('AFF-NISA', 'checkout_click', '2026-12-01 09:02:00'),
    $event('AFF-NISA', 'checkout_click', '2026-12-02 09:02:00'),
    $event('AFF-NISA', 'add_to_cart', '2026-12-02 09:01:30'),
    $event('AFF-NISA', 'time_spent', '2026-12-02 09:05:00', ['session_id' => 'a', 'elapsed_ms' => 30000]),
    $event('AFF-NISA', 'time_spent', '2026-12-02 09:06:00', ['session_id' => 'a', 'elapsed_ms' => 60000]),
    $event('AFF-NISA', 'time_spent', '2026-12-02 09:07:00', ['session_id' => 'b', 'elapsed_ms' => 20000]),
    $event('AFF-RANI', 'page_view', '2026-11-20 12:00:00'),
    $event('AFF-RANI', 'checkout_click', '2026-11-20 12:01:00'),
    $event('AFF-GHOST', 'page_view', '2026-12-02 08:00:00', ['affiliate_name' => 'Unlisted']),
];
$affiliates = [
    ['code' => 'AFF-NISA', 'name' => 'Mama Nisa', 'created_at' => '2026-11-03T00:00:00+00:00'],
    ['code' => 'aff-rani', 'name' => 'dr. Rani Fit', 'created_at' => '2026-08-01T00:00:00+00:00'],
    ['code' => 'AFF-QUIET', 'name' => 'Quiet Affiliate', 'created_at' => '2026-12-01T00:00:00+00:00'],
];

$board = analyticsBuildAffiliateLeaderboard($events, $affiliates, $now, $window['range_start'], 30, 2);
$rows = array_column($board['affiliates'], null, 'code');

affiliate_expect(['AFF-NISA', 'AFF-RANI', 'AFF-GHOST', 'AFF-QUIET'], array_column($board['affiliates'], 'code'), 'Affiliates must rank by checkouts, then views, and keep quiet affiliates with zeros.');
affiliate_expect(2, $rows['AFF-NISA']['views'], 'Page views must count as views.');
affiliate_expect(1, $rows['AFF-NISA']['order_now_clicks'], 'Order Now clicks must be counted per affiliate.');
affiliate_expect(2, $rows['AFF-NISA']['checkout_clicks'], 'Checkout clicks must be counted per affiliate.');
affiliate_expect(1, $rows['AFF-NISA']['add_to_cart_events'], 'Cart adds must be counted per affiliate.');
affiliate_expect(40.0, $rows['AFF-NISA']['avg_time_spent_seconds'], 'Time spent must average the longest time of each session (60 s and 20 s).');
affiliate_expect(100.0, $rows['AFF-NISA']['view_to_checkout_percent'], 'View to checkout must divide checkouts by views.');
affiliate_expect('dr. Rani Fit', $rows['AFF-RANI']['name'], 'Codes must match affiliate records case-insensitively.');
affiliate_expect('Unlisted', $rows['AFF-GHOST']['name'], 'Codes without a record fall back to the event name.');
affiliate_expect(0, $rows['AFF-QUIET']['views'], 'An affiliate without events is listed with zeros.');
affiliate_expect(null, $rows['AFF-QUIET']['view_to_checkout_percent'], 'No views means no conversion rate, not zero percent.');

affiliate_expect(30, count($board['daily_dates']), 'A 30-day window must yield 30 daily points.');
affiliate_expect('2026-11-03', $board['daily_dates'][0], 'Daily points must start 29 days before today in the display timezone.');
affiliate_expect('2026-12-02', end($board['daily_dates']), 'Daily points must end today.');
$nisaDaily = array_column($rows['AFF-NISA']['daily'], null, 'date');
affiliate_expect(1, $nisaDaily['2026-12-01']['checkout_clicks'], 'Daily checkouts must land on their Jakarta day.');
affiliate_expect(1, $nisaDaily['2026-12-02']['views'], 'Daily views must land on their Jakarta day.');
affiliate_expect(0, $nisaDaily['2026-11-25']['checkout_clicks'], 'Days without events stay at zero.');

affiliate_expect(4, $board['totals']['views'], 'Totals must add every affiliate.');
affiliate_expect(3, $board['totals']['checkout_clicks'], 'Total checkouts must add every affiliate.');
affiliate_expect(3, $board['totals']['active_affiliates'], 'Active affiliates are those with at least one view.');
affiliate_expect(40.0, $board['totals']['avg_time_spent_seconds'], 'The total time spent averages every session.');
affiliate_expect('AFF-NISA', $board['best_converting']['code'] ?? null, 'Best converting needs the minimum views and picks the highest rate.');

$strict = analyticsBuildAffiliateLeaderboard($events, $affiliates, $now, $window['range_start'], 30, 20);
affiliate_expect(null, $strict['best_converting'], 'Below the minimum views no affiliate is called best converting.');

$day = analyticsBuildAffiliateLeaderboard($events, $affiliates, $now, analyticsReportingWindow('24h', $now)['range_start'], 30, 2);
affiliate_expect(['2026-12-01', '2026-12-02'], $day['daily_dates'], 'Short windows only list the days they cover.');

affiliate_expect(['views' => 2, 'order_now_clicks' => 1, 'checkout_clicks' => 3], analyticsCountAffiliateTotals([
    $event('A', 'page_view', '2026-11-01 00:00:00'),
    $event('A', 'page_view', '2026-11-01 00:00:00'),
    $event('A', 'order_now_click', '2026-11-01 00:00:00'),
    $event('A', 'checkout_click', '2026-11-01 00:00:00'),
    $event('B', 'checkout_click', '2026-11-01 00:00:00'),
    $event('B', 'checkout_click', '2026-11-01 00:00:00'),
]), 'Comparison totals must count views, Order Now clicks and checkouts.');

// Revenue: only paid website orders linked by a checkout click, never estimated.
$revenue = analyticsBuildAffiliateRevenue([
    ['order_id' => 'JGWEB-1', 'net_revenue' => '180000.00', 'affiliate_code' => 'aff-nisa', 'device_id' => '', 'source' => 'tiktok'],
    ['order_id' => 'JGWEB-1', 'net_revenue' => '180000.00', 'affiliate_code' => 'AFF-NISA', 'device_id' => '', 'source' => 'tiktok'],
    ['order_id' => 'JGWEB-2', 'net_revenue' => '90000', 'affiliate_code' => 'AFF-RANI', 'device_id' => '', 'source' => 'youtube'],
    ['order_id' => 'JGWEB-3', 'net_revenue' => '500000', 'affiliate_code' => 'AFF-RANI', 'device_id' => 'device-tester', 'source' => 'youtube'],
    ['order_id' => 'JGWEB-4', 'net_revenue' => '700000', 'affiliate_code' => 'AFF-RANI', 'device_id' => '', 'source' => 'internal'],
], ['device-tester' => true], 1350000.0);
affiliate_expect(2, $revenue['paid_orders'], 'Duplicate orders, excluded devices and internal traffic must not count.');
affiliate_expect(270000.0, $revenue['net_revenue'], 'Revenue must add the stored net revenue of linked paid orders.');
affiliate_expect(20.0, $revenue['share_of_website_percent'], 'The share must divide by all paid Jenang Gemi website revenue.');
affiliate_expect(['paid_orders' => 1, 'net_revenue' => 180000.0], $revenue['by_affiliate']['AFF-NISA'] ?? null, 'Revenue must be split by affiliate code.');
affiliate_expect(null, analyticsBuildAffiliateRevenue([], [], 0.0)['share_of_website_percent'], 'Without website revenue there is no share.');

// The loader joins paid website orders to affiliate checkout clicks by order ID.
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE website_orders (order_id TEXT, platform TEXT, net_revenue REAL, paid_at TEXT)');
$pdo->exec('CREATE TABLE analytics_events (event_type TEXT, affiliate_code TEXT, order_code TEXT, device_id TEXT, source TEXT, occurred_at TEXT)');
$pdo->exec("INSERT INTO website_orders VALUES
    ('JGWEB-1', 'jenang_gemi_website', 180000, '2026-12-01 02:00:00.000000'),
    ('JGWEB-2', 'jenang_gemi_website', 90000, NULL),
    ('JGWEB-3', 'jenang_gemi_website', 70000, '2026-12-01 03:00:00.000000'),
    ('JGWEB-OLD', 'jenang_gemi_website', 999000, '2026-09-01 03:00:00.000000'),
    ('ZEROWEB-1', 'zero_website', 50000, '2026-12-01 04:00:00.000000')");
$pdo->exec("INSERT INTO analytics_events VALUES
    ('checkout_click', 'aff-nisa', 'JGWEB-1', '', 'tiktok', '2026-12-01 01:59:00.000000'),
    ('checkout_click', 'AFF-NISA', 'JGWEB-2', '', 'tiktok', '2026-12-01 01:59:00.000000'),
    ('checkout_click', '', 'JGWEB-3', '', 'tiktok', '2026-12-01 02:59:00.000000'),
    ('checkout_click', 'AFF-RANI', 'JGWEB-OLD', '', 'youtube', '2026-09-01 02:59:00.000000'),
    ('checkout_click', 'AFF-RANI', 'TKJGB30GU', '', 'youtube', '2026-12-01 02:59:00.000000'),
    ('page_view', 'AFF-RANI', 'JGWEB-3', '', 'youtube', '2026-12-01 02:59:00.000000')");
$loaded = analyticsLoadAffiliateRevenue($pdo, $window['range_start'], $now, []);
affiliate_expect(1, $loaded['paid_orders'], 'Only paid website orders in the window with an affiliate checkout click count.');
affiliate_expect(180000.0, $loaded['net_revenue'], 'Unpaid orders, orders without an affiliate and old orders are excluded.');
affiliate_expect(250000.0, $loaded['website_net_revenue'], 'Website revenue covers paid Jenang Gemi website orders in the window only.');
affiliate_expect(['AFF-NISA'], array_keys($loaded['by_affiliate']), 'The checkout click supplies the affiliate code.');

$api = (string) file_get_contents(dirname(__DIR__) . '/analytics-api.php');
affiliate_expect(true, str_contains($api, "\$action === 'affiliate_leaderboard'"), 'The analytics API must expose the affiliate_leaderboard action.');
affiliate_expect(true, str_contains($api, "'revenue_error' => \$revenueError"), 'A failed revenue read must be reported, never replaced by an estimate.');

echo 'affiliate-leaderboard-test: ok' . PHP_EOL;
