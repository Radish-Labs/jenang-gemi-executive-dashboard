<?php
declare(strict_types=1);

// Order pages: "the customer's nth order", the WhatsApp number used for Send invoice, and the
// Shopee Seller Centre link. The nth order must agree with how Customer Profiles counts orders.
define('JG_ORDERS_API_NO_DISPATCH', true);
require dirname(__DIR__) . '/api/orders/index.php';

function order_history_expect(mixed $expected, mixed $actual, string $message): void
{
    if ($expected === $actual) return;
    fwrite(STDERR, $message . PHP_EOL);
    fwrite(STDERR, 'Expected: ' . var_export($expected, true) . PHP_EOL);
    fwrite(STDERR, 'Actual: ' . var_export($actual, true) . PHP_EOL);
    exit(1);
}

// WhatsApp numbers for wa.me links.
order_history_expect('6281233441902', jg_customer_profiles_whatsapp_number('0812-3344-1902'), 'Local numbers become international digits.');
order_history_expect('6281233441902', jg_customer_profiles_whatsapp_number('+62 812 3344 1902'), 'International numbers keep their digits.');
order_history_expect('', jg_customer_profiles_whatsapp_number('0812****1902'), 'Masked numbers never become a WhatsApp target.');
order_history_expect('', jg_customer_profiles_whatsapp_number(''), 'A missing phone has no WhatsApp target.');

// Pure ordering over already-read rows.
$rows = [
    ['channel' => 'shopee', 'account' => 'jg-shopee', 'order_id' => 'S-1', 'occurred_at' => '2026-01-02 08:00:00', 'customer_name' => 'ayu.shop', 'phone' => '0812 3456 7890'],
    ['channel' => 'shopee', 'account' => 'jg-shopee', 'order_id' => 'S-1', 'occurred_at' => '2026-01-02 08:00:00', 'customer_name' => 'ayu.shop', 'phone' => '0812 3456 7890'],
    ['channel' => 'whatsapp', 'account' => 'whatsapp', 'order_id' => 'W-1', 'occurred_at' => '2026-03-03 08:00:00', 'customer_name' => 'Ayu W.', 'phone' => '+62 812-3456-7890'],
    ['channel' => 'walk_in', 'account' => 'walk_in', 'order_id' => 'C-9', 'occurred_at' => '2026-07-01 08:00:00', 'customer_name' => 'Ayu', 'phone' => '081234567890'],
    ['channel' => 'whatsapp', 'account' => 'whatsapp', 'order_id' => 'W-OTHER', 'occurred_at' => '2026-02-01 08:00:00', 'customer_name' => 'Ayu', 'phone' => '0819 0000 1111'],
];
$target = ['channel' => 'whatsapp', 'account' => 'whatsapp', 'order_id' => 'W-1', 'occurred_at' => '2026-03-03 08:00:00', 'customer_name' => 'Ayu W.', 'phone' => '0812-3456-7890'];
order_history_expect(['order_number' => 2, 'orders_total' => 3, 'matched_by' => 'phone', 'counted' => true], jg_customer_profiles_order_position($target, $rows), 'A phone links channels; item rows collapse to one order; other phones are ignored.');

$queued = ['channel' => 'whatsapp', 'account' => 'whatsapp', 'order_id' => 'W-NEW', 'occurred_at' => '2026-08-01 08:00:00', 'customer_name' => 'Ayu', 'phone' => '0812-3456-7890'];
order_history_expect(['order_number' => 4, 'orders_total' => 4, 'matched_by' => 'phone', 'counted' => false], jg_customer_profiles_order_position($queued, $rows), 'An order that does not count yet is placed after the recorded orders before it.');

$tieRows = [
    ['channel' => 'walk_in', 'account' => 'walk_in', 'order_id' => 'C-2', 'occurred_at' => '2026-07-20 08:00:00', 'customer_name' => 'Budi', 'phone' => ''],
    ['channel' => 'walk_in', 'account' => 'walk_in', 'order_id' => 'C-1', 'occurred_at' => '2026-07-20 08:00:00', 'customer_name' => 'budi', 'phone' => ''],
    ['channel' => 'whatsapp', 'account' => 'whatsapp', 'order_id' => 'W-9', 'occurred_at' => '2026-07-01 08:00:00', 'customer_name' => 'Budi', 'phone' => ''],
];
$budi = ['channel' => 'walk_in', 'account' => 'walk_in', 'order_id' => 'C-2', 'occurred_at' => '2026-07-20 08:00:00', 'customer_name' => 'Budi', 'phone' => ''];
order_history_expect(['order_number' => 2, 'orders_total' => 2, 'matched_by' => 'name', 'counted' => true], jg_customer_profiles_order_position($budi, $tieRows), 'Without a phone, a name links only within one channel, and equal times are ordered by order ID.');
order_history_expect(null, jg_customer_profiles_order_position(['channel' => 'walk_in', 'order_id' => 'C-3', 'occurred_at' => '2026-07-21', 'customer_name' => 'Walk-in customer'], $tieRows), 'Generic counter names have no order history.');

// Reading the candidates from the three sources with Customer Profiles' qualifying rules.
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE dashboard_order_mirror (
    platform TEXT, account_key TEXT, order_id TEXT, order_create_time TEXT, username TEXT, customer_identity TEXT,
    customer_identity_confidence TEXT, phone TEXT, address TEXT, revenue REAL, quantity INTEGER, product_name TEXT,
    status TEXT, raw_json TEXT, deleted_at TEXT NULL
)');
$pdo->exec('CREATE TABLE website_orders (id INTEGER PRIMARY KEY, platform TEXT, order_id TEXT, paid_at TEXT NULL, customer_name TEXT, customer_phone TEXT, customer_address TEXT)');
$pdo->exec('CREATE TABLE website_order_items (website_order_id INTEGER, unit_net_price REAL, quantity INTEGER, product_name TEXT)');
$pdo->exec('CREATE TABLE whatsapp_orders (
    id INTEGER PRIMARY KEY, order_id TEXT, sales_channel TEXT, status TEXT, listed_at TEXT NULL, created_at TEXT,
    customer_name TEXT, customer_phone TEXT, customer_address TEXT, archive_hide_charts INTEGER DEFAULT 0
)');
$pdo->exec('CREATE TABLE whatsapp_order_items (whatsapp_order_id INTEGER, line_total REAL, quantity INTEGER, product_name TEXT)');
$pdo->exec("INSERT INTO dashboard_order_mirror VALUES
    ('shopee', 'jg-shopee', 'SP-1', '2026-01-05 03:00:00', 'rina.wulan', '', '', '', '', 50000, 1, 'Syrup', 'COMPLETED', '{}', NULL),
    ('shopee', 'jg-shopee', 'SP-1', '2026-01-05 03:00:00', 'rina.wulan', '', '', '', '', 20000, 1, 'Drops', 'COMPLETED', '{}', NULL),
    ('shopee', 'jg-shopee', 'SP-2', '2026-02-05 03:00:00', 'rina.wulan', '', '', '', '', 50000, 1, 'Syrup', 'CANCELLED', '{}', NULL),
    ('shopee', 'jg-shopee', 'SP-3', '2026-03-05 03:00:00', 'rina.wulan', '', '', '', '', 50000, 1, 'Syrup', 'SHIPPED', '{}', NULL),
    ('shopee', 'jg-shopee', 'SP-4', '2026-04-05 03:00:00', 'rina.wulan', '', '', '', '', 50000, 1, 'Syrup', 'COMPLETED', '{}', '2026-04-06 00:00:00'),
    ('tiktok', 'jg-tiktok', 'TT-1', '2026-02-10 03:00:00', 'rina.wulan', '', '', '', '', 50000, 1, 'Syrup', 'COMPLETED', '{}', NULL),
    ('shopee', 'jg-shopee', 'SP-9', '2026-01-09 03:00:00', 'buyer.sari', '', '', '0812****1902', '', 40000, 1, 'Syrup', 'COMPLETED', '{}', NULL),
    ('tokopedia', 'jg-toped', 'TP-1', '2026-01-20 03:00:00', 'sari', '', '', '0812-3344-1902', '', 40000, 1, 'Syrup', 'COMPLETED', '{}', NULL)");
$pdo->exec("INSERT INTO website_orders VALUES
    (1, 'jenang_gemi_website', 'WEB-1', '2026-02-01 03:00:00', 'Sari R', '+62 812 3344 1902', ''),
    (2, 'jenang_gemi_website', 'WEB-2', NULL, 'Sari R', '0812 3344 1902', '')");
$pdo->exec("INSERT INTO website_order_items VALUES (1, 100000, 1, 'Syrup'), (2, 100000, 1, 'Syrup')");
$pdo->exec("INSERT INTO whatsapp_orders VALUES
    (1, 'WAEXEC-1', 'whatsapp', 'FULFILLED', '2026-03-01 03:00:00', '2026-03-01 02:59:00', 'Ibu Sari', '0812-3344-1902', '', 0),
    (2, 'WAEXEC-2', 'whatsapp', 'CANCELLED', '2026-03-10 03:00:00', '2026-03-10 02:59:00', 'Ibu Sari', '0812-3344-1902', '', 0),
    (3, 'WAEXEC-3', 'whatsapp', 'FULFILLED', '2026-03-20 03:00:00', '2026-03-20 02:59:00', 'Ibu Sari', '0812-3344-1902', '', 1),
    (4, 'WAEXEC-4', 'whatsapp', 'IS_LISTED', '2026-04-01 03:00:00', '2026-04-01 02:59:00', 'Ibu Sari', '081233441902', '', 0),
    (5, 'WAEXEC-5', 'whatsapp', 'QUEUED', NULL, '2026-05-01 02:59:00', 'Ibu Sari', '0812 3344 1902', '', 0)");
$pdo->exec("INSERT INTO whatsapp_order_items VALUES (1, 90000, 1, 'Syrup'), (2, 90000, 1, 'Syrup'), (3, 90000, 1, 'Syrup'), (4, 90000, 2, 'Syrup'), (5, 90000, 1, 'Syrup')");

// Sari by phone: TP-1 (Jan 20), WEB-1 (Feb 1), WAEXEC-1 (Mar 1), WAEXEC-4 (Apr 1). Masked, unpaid,
// cancelled and chart-hidden orders do not count.
$sariListed = jg_whatsapp_order_customer_history($pdo, $pdo->query("SELECT * FROM whatsapp_orders WHERE order_id = 'WAEXEC-4'")->fetch());
order_history_expect(['order_number' => 4, 'orders_total' => 4, 'matched_by' => 'phone', 'counted' => true], $sariListed, 'A listed direct order is the customer\'s 4th qualifying order across channels.');
$sariQueued = jg_whatsapp_order_customer_history($pdo, $pdo->query("SELECT * FROM whatsapp_orders WHERE order_id = 'WAEXEC-5'")->fetch());
order_history_expect(['order_number' => 5, 'orders_total' => 5, 'matched_by' => 'phone', 'counted' => false], $sariQueued, 'A queued order would be the 5th order and is not counted yet.');

// Rina by marketplace username: SP-1 (Jan), SP-3 (Mar) on Shopee; TikTok is another channel.
$rina = jg_customer_profiles_order_history($pdo, ['channel' => 'shopee', 'account' => 'jg-shopee', 'order_id' => 'SP-3', 'occurred_at' => '2026-03-05T03:00:00+00:00', 'customer_name' => 'rina.wulan', 'username' => 'rina.wulan', 'phone' => '']);
order_history_expect(['order_number' => 2, 'orders_total' => 2, 'matched_by' => 'name', 'counted' => true], $rina, 'A Shopee buyer name counts only that channel\'s qualifying, undeleted orders.');

// The narrowed read must give the same answer as Customer Profiles' full source read.
$fullRows = jg_customer_profiles_source_rows_read($pdo);
foreach ([
    ['channel' => 'whatsapp', 'account' => 'whatsapp', 'order_id' => 'WAEXEC-4', 'occurred_at' => '2026-04-01 03:00:00', 'customer_name' => 'Ibu Sari', 'phone' => '081233441902'],
    ['channel' => 'shopee', 'account' => 'jg-shopee', 'order_id' => 'SP-3', 'occurred_at' => '2026-03-05 03:00:00', 'customer_name' => 'rina.wulan', 'phone' => ''],
    ['channel' => 'tokopedia', 'account' => 'jg-toped', 'order_id' => 'TP-1', 'occurred_at' => '2026-01-20 03:00:00', 'customer_name' => 'sari', 'phone' => '0812-3344-1902'],
] as $check) {
    order_history_expect(jg_customer_profiles_order_position($check, $fullRows), jg_customer_profiles_order_history($pdo, $check), 'Order history for ' . $check['order_id'] . ' must match Customer Profiles\' full history.');
}
$profiles = jg_customer_profiles_build($fullRows, new DateTimeImmutable('2026-06-01 00:00:00 UTC'));
$sariProfile = array_values(array_filter($profiles['profiles'], static fn (array $profile): bool => $profile['phone'] === '6281233441902'))[0] ?? [];
order_history_expect(4, $sariProfile['orders'] ?? 0, 'The last counted order number equals the profile\'s order count.');

// A source that cannot be read makes the answer unknown instead of a short count.
$broken = new PDO('sqlite::memory:');
$broken->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
order_history_expect(null, jg_customer_profiles_order_history($broken, $check), 'Missing sources return no order number.');

// Shopee Seller Centre link from the order SN.
order_history_expect([
    'platform' => 'shopee',
    'label' => 'Open in Shopee',
    'url' => 'https://seller.shopee.co.id/portal/sale/order?search=2512020041JX7QP',
    'order_sn' => '2512020041JX7QP',
], jg_orders_marketplace_order_link('shopee', '2512020041JX7QP'), 'Shopee orders link to Seller Centre by order SN.');
order_history_expect(null, jg_orders_marketplace_order_link('tiktok', '578123456789'), 'Only Shopee orders get a Seller Centre link.');
order_history_expect(null, jg_orders_marketplace_order_link('shopee', 'bad id/../x'), 'Unexpected order IDs never become a link.');

echo "customer-order-history-test: ok\n";
