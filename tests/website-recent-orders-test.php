<?php
declare(strict_types=1);

// The Websites view's "Latest website orders" table: newest first, one site only, every status,
// removed unpaid orders flagged, units summed per order, and a Monday-to-now WIB week count.
require dirname(__DIR__) . '/website-commerce-bootstrap.php';

function recent_expect(mixed $expected, mixed $actual, string $message): void
{
    if ($expected === $actual) return;
    fwrite(STDERR, $message . PHP_EOL . 'Expected: ' . var_export($expected, true) . PHP_EOL . 'Actual: ' . var_export($actual, true) . PHP_EOL);
    exit(1);
}

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE website_orders (id INTEGER PRIMARY KEY, platform TEXT, order_id TEXT, status TEXT, customer_name TEXT, net_revenue REAL, gross_revenue REAL, created_at TEXT, paid_at TEXT)');
$pdo->exec('CREATE TABLE website_order_items (id INTEGER PRIMARY KEY, website_order_id INTEGER, quantity INTEGER)');
$pdo->exec('CREATE TABLE website_order_dismissals (order_id TEXT PRIMARY KEY, reason TEXT, created_at TEXT)');

$orders = [
    // Wednesday 2 Dec 2026, 10:30 WIB = 03:30 UTC. Monday 30 Nov 00:00 WIB = Sunday 29 Nov 17:00 UTC.
    [1, 'jenang_gemi_website', 'JGW-2026-48812', 'AWAITING_FULFILLMENT_SETUP', 'Yuni Pratiwi', 270000, '2026-12-02 03:10:00', '2026-12-02 03:20:00', [2, 1]],
    [2, 'jenang_gemi_website', 'JGW-2026-48807', 'PENDING_PAYMENT', 'Bu Ratna', 178000, '2026-12-01 09:00:00', null, [2]],
    [3, 'jenang_gemi_website', 'JGW-2026-48801', 'FULFILLED', 'hendra88', 534000, '2026-11-29 17:30:00', '2026-11-29 18:00:00', [6]],
    [4, 'jenang_gemi_website', 'JGW-2026-48790', 'PENDING_PAYMENT', 'Removed buyer', 99000, '2026-11-29 16:59:00', null, [1]],
    [5, 'zero_website', 'ZRW-2026-11920', 'IS_LISTED', 'fit.andre', 396000, '2026-12-02 03:00:00', '2026-12-02 03:05:00', [4]],
];
$insert = $pdo->prepare('INSERT INTO website_orders VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
$item = $pdo->prepare('INSERT INTO website_order_items (website_order_id, quantity) VALUES (?, ?)');
foreach ($orders as [$id, $platform, $orderId, $status, $name, $net, $created, $paid, $quantities]) {
    $insert->execute([$id, $platform, $orderId, $status, $name, $net, $net, $created, $paid]);
    foreach ($quantities as $quantity) $item->execute([$id, $quantity]);
}
$pdo->exec("INSERT INTO website_order_dismissals VALUES ('JGW-2026-48790', 'not paid', '2026-11-30 00:00:00')");

$now = new DateTimeImmutable('2026-12-02 10:30:00', new DateTimeZone('Asia/Jakarta'));
$recent = jg_website_recent_orders($pdo, 'jenang_gemi_website', 5, $now);
recent_expect(['JGW-2026-48812', 'JGW-2026-48807', 'JGW-2026-48801', 'JGW-2026-48790'], array_column($recent['orders'], 'order_id'), 'Orders must be the one site, newest first.');
recent_expect([3, 2, 6, 1], array_column($recent['orders'], 'units'), 'Units must add up every line of the order.');
recent_expect([false, false, false, true], array_column($recent['orders'], 'dismissed'), 'Removed unpaid orders must be flagged.');
recent_expect('AWAITING_FULFILLMENT_SETUP', $recent['orders'][0]['status'], 'The raw status must be kept for the status pill.');
recent_expect(null, $recent['orders'][1]['paid_at'], 'An unpaid order has no paid time.');
recent_expect('2026-12-02T03:10:00.000000Z', $recent['orders'][0]['created_at'], 'Times must be UTC ISO strings.');
recent_expect(3, $recent['week_count'], 'The week starts on Monday 00:00 WIB (17:00 UTC on Sunday).');
recent_expect(2, count(jg_website_recent_orders($pdo, 'jenang_gemi_website', 2, $now)['orders']), 'The limit must cap the rows.');
recent_expect(['ZRW-2026-11920'], array_column(jg_website_recent_orders($pdo, 'zero_website', 5, $now)['orders'], 'order_id'), 'ZERO must only see its own orders.');
try {
    jg_website_recent_orders($pdo, 'shopee', 5, $now);
    fwrite(STDERR, "An unknown platform must be rejected.\n");
    exit(1);
} catch (InvalidArgumentException) {
}

echo "website-recent-orders-test: ok\n";
