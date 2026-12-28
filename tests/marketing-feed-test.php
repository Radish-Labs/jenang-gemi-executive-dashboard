<?php
declare(strict_types=1);

// The read feed for the Marketing dashboard and the campaign list, over HTTP on a private database with invented data.
// The sales summary is made by the real api/sales, so the comparison with Profit and Loss covers the whole chain.

require __DIR__ . '/fixtures/marketing-lab.php';
$lab = MarketingLab::start('marketing-feed-test');

const READ = 'Authorization: Bearer read-token-for-the-lab';
const WRITE = 'Authorization: Bearer write-token-for-the-lab';
// Personal details that are in the database and must never be in an answer.
const SECRETS = ['SECRET NAME', 'Secret Buyer', 'SECRET STREET', '81234567890', '812 3456', '812-3456', '0811', '82222', 'secret@example.com', '203.0.113.9', 'Vendor Person'];

$feed = static function (string $action, string $query = '', int $status = 200, array $headers = [READ]) use ($lab): array {
    $answer = $lab->request('GET', '/api/marketing/?action=' . $action . $query, null, $headers);
    lab_same($status, $answer['status'], 'GET ' . $action . $query . ': ' . substr($answer['text'], 0, 300));
    foreach (SECRETS as $secret) lab_check(stripos($answer['text'], $secret) === false, $action . ' gives away "' . $secret . '".');
    lab_check(is_array($answer['json']) && $answer['json']['ok'] === ($status === 200), $action . ' must answer with ok.');
    return $answer['json'];
};
$send = static function (mixed $body, int $status = 200, array $headers = [WRITE]) use ($lab): array {
    $answer = $lab->request('POST', '/api/marketing/?action=campaigns', $body, $headers);
    lab_same($status, $answer['status'], 'POST campaigns: ' . substr($answer['text'], 0, 300));
    return $answer['json'];
};

// ---- Closed until both tokens exist ----
$lab->serve();
lab_same('marketing_token_not_configured', $feed('status', '', 503)['error'], 'Closed without a read token.');
lab_same('marketing_token_not_configured', $send(['campaigns' => []], 503)['error'], 'Closed without a write token.');

$lab->serve(['JG_MARKETING_READ_TOKEN' => 'read-token-for-the-lab', 'JG_MARKETING_WRITE_TOKEN' => 'write-token-for-the-lab']);
foreach ([[], ['Authorization: Bearer wrong'], ['Authorization: Basic cmVhZA=='], [WRITE]] as $headers) $feed('status', '', 401, $headers);
$feed('status', '&token=read-token-for-the-lab', 401, []);
foreach ([[], ['Authorization: Bearer wrong'], [READ]] as $headers) $send(['campaigns' => []], 401, $headers);
lab_check(str_contains($lab->request('GET', '/api/marketing/?action=status')['headers'], 'WWW-Authenticate: Bearer'), 'A 401 names the scheme.');
$wrongMethod = $lab->request('POST', '/api/marketing/?action=orders', [], [READ]);
lab_same([405, 1], [$wrongMethod['status'], preg_match('/^Allow: GET$/mi', $wrongMethod['headers'])], 'The feed only reads.');
lab_same(405, $lab->request('GET', '/api/marketing/?action=campaigns', null, [WRITE])['status'], 'Campaigns are only sent.');
lab_same('unknown_action', $feed('customers', '', 404)['error'], 'No other actions.');
foreach (['orders' => ['', '&from=2026-11-01', '&from=2026-11-01&to=2026-10-31', '&from=2026-02-30&to=2026-03-01', '&from=2024-01-01&to=2026-01-01', '&from[]=1&to=2026-01-01', '&from=2026-11-01&to=2026-11-02&cursor=nonsense'],
    'spend' => ['', '&from=2026-11-01&to=2026-11-02', '&from=2026-13&to=2026-14', '&from=2020-01&to=2026-01']] as $action => $queries) {
    foreach ($queries as $query) $feed($action, $query, 422);
}

// ---- The campaign list ----
$campaign = static fn (string $code, array $more = []): array => $more + ['code' => $code, 'brand' => ['ZERO' => 'zero', 'JG' => 'jenang-gemi', 'ZFIT' => 'zfit'][strtoupper((string) strstr($code, '-', true))],
    'name' => 'Campaign ' . $code, 'status' => 'active', 'starts_on' => '2026-10-01', 'ends_on' => null, 'budget' => 5000000, 'version' => 3];
foreach ([null, 'x', ['code' => 'ZERO-0001'], ['zero' => $campaign('ZERO-0001')], [$campaign('zero-0001')], [$campaign('ZERO-1')], [$campaign('ZERO-0001', ['brand' => 'zfit'])],
    [$campaign('ZERO-0001', ['name' => " \u{200b} "])], [$campaign('ZERO-0001', ['status' => 'live'])], [$campaign('ZERO-0001', ['starts_on' => '2026-13-01'])],
    [$campaign('ZERO-0001', ['ends_on' => '2026-09-01'])], [$campaign('ZERO-0001', ['budget' => 1.5])], [$campaign('ZERO-0001', ['budget' => -1])], [$campaign('ZERO-0001', ['version' => 0])],
    [$campaign('ZERO-0001', ['version' => '3'])], [$campaign('ZERO-0001'), $campaign('ZERO-0001')], [$campaign('ZERO-0001'), 'x']] as $bad) $send(['campaigns' => $bad], 422);
$send('{not json', 422);
$send('{"campaigns":"' . str_repeat('x', 2 * 1024 * 1024) . '"}', 413);
lab_same('{"ok":true,"saved":0,"versions":{}}', $lab->request('POST', '/api/marketing/?action=campaigns', ['campaigns' => []], [WRITE])['text'], 'An empty list changes nothing.');
lab_same(0, (int) $lab->db->query('SELECT COUNT(*) FROM marketing_campaigns')->fetchColumn(), 'A list with one mistake is not saved at all.');
lab_same(['ok' => true, 'saved' => 3, 'versions' => ['JG-0001' => 3, 'ZERO-0001' => 3, 'ZFIT-0001' => 3]], $send(['campaigns' => [$campaign('ZERO-0001'), $campaign('JG-0001'), $campaign('ZFIT-0001')]]), 'Three new campaigns.');
$stored = static fn (string $code): array => array_values($lab->db->query('SELECT name, status, ends_on, budget, version FROM marketing_campaigns WHERE code = "' . $code . '"')->fetch());
lab_same(['ok' => true, 'saved' => 0, 'versions' => ['ZERO-0001' => 3]], $send(['campaigns' => [$campaign('ZERO-0001', ['version' => 2, 'name' => 'Old name'])]]), 'A late message does not count.');
lab_same(['Campaign ZERO-0001', 'active', null, 5000000, 3], $stored('ZERO-0001'), 'A lower version changes nothing.');
lab_same(['ok' => true, 'saved' => 1, 'versions' => ['ZERO-0001' => 7]], $send(['campaigns' => [$campaign('ZERO-0001', ['version' => 7, 'name' => 'Kopi Tanpa Gula', 'ends_on' => '2026-11-30', 'budget' => null])]]), 'A newer message counts.');
lab_same(['Kopi Tanpa Gula', 'active', '2026-11-30', null, 7], $stored('ZERO-0001'), 'All fields of the newer version.');
lab_same(1, $send(['campaigns' => [$campaign('ZERO-0001', ['version' => 7, 'name' => 'Kopi Tanpa Gula', 'ends_on' => '2026-11-30', 'budget' => null])]])['saved'], 'The same message twice is fine.');

// ---- Invented data. First every table, made by Executive's own code ----
$lab->php('define("JG_ORDERS_API_NO_DISPATCH", true); define("JG_WALLET_API_NO_DISPATCH", true); require "api/orders/index.php"; require "accounting-bootstrap.php"; require "profit-loss-bootstrap.php"; require "zero-commerce-bootstrap.php"; require "api/wallet/index.php";
    $pdo = analyticsDb(); jg_orders_ensure_mirror_schema($pdo); jg_website_ensure_schema($pdo); jg_website_attribution_ensure_schema($pdo); jg_whatsapp_ensure_schema($pdo);
    jg_accounting_ensure_schema($pdo); jg_profit_loss_ensure_schema($pdo); jg_zero_commerce_ensure_schema($pdo); jg_wallet_ensure_schema($pdo); jg_sku_db();
    jg_admin_partner_billing_ensure_schema(jg_partner_db()); return true;');
[$db, $sku, $partner] = [$lab->db, $lab->sku, $lab->partner];
$at = '2026-01-01 00:00:00';
$sku->exec("INSERT INTO sku_brands VALUES ('b-zero','ZERO','01','$at'),('b-zfit','ZFIT','06','$at'),('b-jg','Jenang Gemi','02','$at')");
$sku->exec("INSERT INTO sku_units VALUES ('u-ml','ml','01','$at'),('u-sac','Sachet','02','$at')");
$sku->exec("INSERT INTO sku_products VALUES ('p-syr','b-zero','Syrup','01','$at'),('p-fib','b-zfit','Fiber Syrup','01','$at'),('p-bub','b-jg','Bubur','01','$at')");
$sku->exec("INSERT INTO sku_flavors VALUES ('f-van','b-zero','Vanilla','01','$at'),('f-van2','b-zfit','Vanilla','01','$at'),('f-ori','b-jg','Original','01','$at'),('f-new','b-jg','Pandan','02','$at')");
$sku->exec("INSERT INTO sku_skus (sku, tag, brand_id, unit_id, volume, astra, flavor_id, product_id, starting_stock, current_stock, stock_trigger, cogs, packing_required, sale_price, created_at, updated_at) VALUES
    ('010101010101','ZERO-SYR-VAN','b-zero','u-ml',750,750,'f-van','p-syr',10,10,1,30000,1,100000,'$at','$at'),
    ('060101010101','ZFIT-FIB-VAN','b-zfit','u-ml',750,750,'f-van2','p-fib',10,10,1,40000,1,150000,'$at','$at'),
    ('020201010115','JG-BUB-15','b-jg','u-sac',15,15,'f-ori','p-bub',10,10,1,20000,0,45000,'$at','$at'),
    ('020201020115','JG-BUB-NEW','b-jg','u-sac',15,15,'f-new','p-bub',10,10,1,0,0,45000,'$at','$at')");
// The syrup cost 25.000 until the end of October and 30.000 from November.
$sku->exec("INSERT INTO sku_cogs_history (sku, old_price, new_price, takes_place, change_mode, effective_at, recorded_at) VALUES ('010101010101', 25000, 30000, 'November', 'effective', '2026-11-01 00:00:00', '2026-10-15 10:00:00')");
$sku->exec('CREATE TABLE store_ops_returns (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id VARCHAR(160) NOT NULL, source_platform VARCHAR(40) NOT NULL, customer_name VARCHAR(160) NOT NULL DEFAULT "", status VARCHAR(32) NOT NULL)');
$sku->exec('CREATE TABLE store_ops_return_items (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, return_id BIGINT UNSIGNED NOT NULL, sku VARCHAR(32) NOT NULL, returned_qty INT UNSIGNED NOT NULL)');
$sku->exec("INSERT INTO store_ops_returns VALUES (1,'ZEROWEB-3','zero_website','SECRET NAME','completed'),(2,'ZEROWEB-3','zero_website','SECRET NAME','draft'),(3,'ZEROWEB-1','shopee','SECRET NAME','completed')");
$sku->exec("INSERT INTO store_ops_return_items (return_id, sku, returned_qty) VALUES (1,'010101010101',1),(2,'010101010101',2),(3,'010101010101',1)");

$order = $db->prepare('INSERT INTO website_orders (id, platform, order_id, idempotency_key, status, era, customer_name, customer_address, customer_phone, gross_revenue, net_revenue, cogs, paid_at, created_at, updated_at)
    VALUES (?, ?, ?, ?, "IS_LISTED", "manual", ?, "SECRET STREET 1", ?, ?, ?, ?, ?, ?, ?)');
$item = $db->prepare('INSERT INTO website_order_items (website_order_id, item_key, sku, product_name, option_name, size_label, quantity, unit_gross_price, unit_net_price, unit_cogs, created_at) VALUES (?, "key", ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$syrup = ['010101010101', 'ZERO Syrup', 'Vanilla', '750 ml'];
$fiber = ['060101010101', 'ZFIT Fiber Syrup', 'Vanilla', '750 ml'];
$bubur = ['020201010115', 'Bubur', 'Original', '15 Sachet'];
foreach ([ // id, platform, order, name, phone, paid (UTC), lines [product, units, price, cost]
    [1, 'zero_website', 'ZEROWEB-1', 'SECRET NAME', '0812-3456-7890', '2026-10-31 17:30:00', [[$syrup, 2, 100000, 25000], [$fiber, 1, 150000, 40000]]],
    [2, 'zero_website', 'ZEROWEB-2', 'SECRET NAME', '0812-3456-7890', null, [[$syrup, 1, 100000, 25000]]],
    [3, 'zero_website', 'ZEROWEB-3', 'Other Person', '+62 812 3456 7890', '2026-11-10 05:00:00', [[$syrup, 3, 33333.33, 30000], [$fiber, 1, 120000.5, 0]]],
    [4, 'jenang_gemi_website', 'JGWEB-4', 'Secret Buyer', '', '2026-11-12 05:00:00', [[$bubur, 1, 45000, 20000], [['OLD-CODE', 'Bubur ZERO', '', ''], 1, 10000, 0]]],
    [5, 'jenang_gemi_website', 'JGWEB-5', 'secret  BUYER', '', '2026-11-12 05:00:00', [[$bubur, 2, 45000, 20000]]],
    [6, 'jenang_gemi_website', 'JGWEB-6', 'Guest', '', '2026-11-30 16:59:59', [[$bubur, 1, 45000, 20000]]],
    [7, 'zero_website', 'ZEROWEB-7', 'SECRET NAME', '0811 111 111', '2026-11-15 05:00:00', [[$syrup, 1, 100000, 30000]]],
    [8, 'zero_website', 'ZEROWEB-8', 'SECRET NAME', '082222222222', '2026-11-30 17:00:00', [[$syrup, 1, 100000, 30000]]],
] as [$id, $platform, $code, $name, $phone, $paid, $lines]) {
    $sum = static fn (int $field): float => array_sum(array_map(static fn (array $line): float => $line[1] * $line[$field], $lines));
    $order->execute([$id, $platform, $code, $code, $name, $phone, $sum(2), $sum(2), $sum(3), $paid, '2026-10-30 10:00:00', '2026-10-30 10:00:00']);
    foreach ($lines as [$product, $units, $price, $cost]) $item->execute([$id, ...$product, $units, $price, $price, $cost, '2026-10-30 10:00:00']);
}
$db->exec("INSERT INTO website_order_attribution (order_id, platform, link_code, campaign, source, medium, landing, referrer, touched_at, first_link, first_at, created_at) VALUES
    ('ZEROWEB-3','zero_website','k7m2qd','ZERO-0001','instagram','bio','/p/kopi-tanpa-gula/','l.instagram.com',1794200000000,'abc234',NULL,'2026-11-10 04:00:00')");
$db->exec("INSERT INTO zero_commerce_orders (website_order_id, public_token_hash, customer_email, destination_area_id, destination_area_name, destination_postal_code, total_weight_grams, courier_company, courier_type, courier_name,
    courier_service_name, shipping_price, payment_total, payment_status, created_at, updated_at, paid_at) VALUES (3, REPEAT('a', 64), 'secret@example.com', 'x', 'SECRET STREET', '1', 1, 'x', 'x', 'x', 'x', 0, 220000, 'PAID', '$at', '$at', '2026-11-10 05:00:00')");
$db->exec("INSERT INTO analytics_events (event_type, order_code, affiliate_code, affiliate_name, ip_address, occurred_at) VALUES ('checkout_click', 'JGWEB-4', 'AFF1', 'SECRET NAME', '203.0.113.9', '2026-11-12 04:00:00'), ('checkout_click', 'JGWEB-5', ' ', '', '203.0.113.9', '2026-11-12 04:00:00')");

$db->exec("INSERT INTO whatsapp_orders (id, order_id, status, sales_channel, customer_name, customer_phone, pay_later, payment_status, payment_method, payment_account_key, paid_at, archive_hide_charts, archive_hide_financials, merchandise_total, shipping_cost, label_storage_key, label_original_name, listed_at, created_at, updated_at) VALUES
    (1,'WA-1','IS_LISTED','whatsapp','SECRET NAME','62811111111',1,'unpaid','','',NULL,0,0,80001,15000,'','','2026-11-02 04:00:00','2026-11-02 04:00:00','2026-11-02 04:00:00'),
    (2,'WA-2','CANCELLED','whatsapp','SECRET NAME','',0,'paid','bank','bca-main','2026-11-03 04:00:00',0,0,45000,0,'','','2026-11-03 04:00:00','2026-11-03 04:00:00','2026-11-03 05:00:00'),
    (3,'WALK-3','FULFILLED','walk_in','SECRET NAME','',0,'paid','cash','cash-office','2026-11-05 04:00:00',0,0,45000,0,'','','2026-11-05 04:00:00','2026-11-05 04:00:00','2026-11-05 04:00:00')");
$db->exec("INSERT INTO whatsapp_order_items (whatsapp_order_id, sku, product_name, brand_name, base_product_name, flavor_name, quantity, unit_price, unit_cogs, discount_total, line_total, created_at) VALUES
    (1,'020201010115','Bubur 15','Jenang Gemi','Bubur','Original',2,45000,20000,10000,60000,'$at'),(1,'gone','Syrup','ZERO','Syrup','Vanilla',1,20001,25000,0,20001,'$at'),
    (2,'020201010115','Bubur 15','Jenang Gemi','Bubur','Original',1,45000,20000,0,45000,'$at'),(3,'020201020115','Bubur Pandan','Jenang Gemi','Bubur','Pandan',1,45000,0,0,45000,'$at')");
$mirror = $db->prepare('INSERT INTO dashboard_order_mirror (order_item_hash, platform, account_key, order_id, item_key, sku, status, order_create_time, quantity, cogs_quantity, is_free_gift, revenue, order_net_revenue, gross_revenue, marketplace_fees,
    funds_release_status, username, address, phone, raw_json, mirrored_at) VALUES (SHA2(?, 256), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, "Secret Buyer", "SECRET STREET", ?, "{\"buyer\":\"SECRET NAME\"}", "2026-11-10 00:00:00")');
foreach ([ // platform, account, order, item, sku, status, ordered (UTC), units, shipped, gift, line amount, order amount, release status, phone
    ['shopee', 'zero-shopee', 'S-1', 'a', 'ZERO-SYR-VAN', 'COMPLETED', '2026-11-03 02:00:00', 1, 1, 0, 60000, 95000, 'COMPLETED', '(+62) 822 2222 2222'],
    ['shopee', 'zero-shopee', 'S-1', 'b', 'ZFIT-FIB-VAN', 'COMPLETED', '2026-11-03 02:00:00', 1, 1, 0, 40000, 95000, 'COMPLETED', '(+62) 822 2222 2222'],
    ['shopee', 'zero-shopee', 'S-1', 'c', 'zero-syr-van', 'COMPLETED', '2026-11-03 02:00:00', 1, 1, 1, 0, 95000, 'COMPLETED', '(+62) 822 2222 2222'],
    ['shopee', 'zero-shopee', 'S-2', 'a', 'ZERO-SYR-VAN', 'CANCELLED', '2026-11-03 02:00:00', 1, 1, 0, 50000, 50000, '', ''],
    ['shopee', 'zero-shopee', 'S-3', 'a', 'ZERO-SYR-VAN', 'SHIPPED', '2026-11-04 02:00:00', 1, 1, 0, 50000, 50000, 'CANCELLED', ''],
    ['shopee', 'zero-shopee', 'S-4', 'a', 'ZERO-SYR-VAN', 'COMPLETED', '2026-10-31 16:59:59', 2, 2, 0, 90000, 90000, '', ''],
    ['tiktok', 'zero-tiktok', 'T-1', 'a', 'ZERO-SYR-VAN', 'IN_TRANSIT', '2026-10-31 17:00:00', 2, 2, 0, 80000, 0, '', ''],
    ['tiktok', 'zero-tiktok', 'T-2', 'a', 'UNKNOWN-CODE-9', 'DELIVERED', '2026-11-05 02:00:00', 1, 1, 0, 30000, 30000, '', ''],
] as $row) $mirror->execute([implode('|', $row), $row[0], $row[1], $row[2], $row[3], $row[4], $row[5], $row[6], $row[7], $row[8], $row[9], $row[10], $row[11], $row[10], $row[12], $row[13]]);
$partner->exec("INSERT INTO partner_orders (id, partner_code, customer_name, brand_name, product_name, sku_code, sku_label, quantity, status, order_timestamp, revenue_total, items_json, created_at, updated_at) VALUES
    ('P-1','p1','SECRET NAME','Jenang Gemi','Bubur','020201010115','Bubur 15',10,'IS_LISTED','2026-11-05 20:00:00',300000,'[{\"sku_code\":\"020201010115\",\"brand\":\"Jenang Gemi\",\"product\":\"Bubur\",\"quantity\":10,\"line_revenue\":300000}]','2026-11-05 20:00:00','2026-11-05 20:00:00'),
    ('P-2','p1','SECRET NAME','Jenang Gemi','Bubur','020201010115','Bubur 15',5,'CANCELLED','2026-11-06 02:00:00',150000,NULL,'2026-11-06 02:00:00','2026-11-06 02:00:00')");

// Accounting. Entries with campaigns go through its API, the rest straight into the tables.
$lab->signIn();
$book = static function (array $body, int $status = 201) use ($lab): int {
    $answer = $lab->request('POST', '/api/accounting/', $body);
    lab_same($status, $answer['status'], $body['action'] . ': ' . substr($answer['text'], 0, 300));
    return (int) ($answer['json']['data']['result']['id'] ?? 0);
};
$category = static fn (string $key): int => (int) $db->query('SELECT id FROM accounting_categories WHERE category_key = "' . $key . '"')->fetchColumn();
$account = static fn (string $key): int => (int) $db->query('SELECT id FROM accounting_accounts WHERE account_key = "' . $key . '"')->fetchColumn();
$db->exec("INSERT INTO accounting_categories (category_key, name, type, requires_receipt, is_billable, is_active, sort_order) VALUES ('ppn-iklan', 'PPN Iklan Meta', 'expense', 0, 0, 1, 99), ('partner-bill-collections', 'Partner bill collections', 'income', 0, 0, 1, 12)");
$db->exec('INSERT INTO accounting_pnl_category_settings (category_id, include_in_net_profit, pnl_bucket, updated_at) VALUES (' . $category('ppn-iklan') . ', 1, "ad_cost", UTC_TIMESTAMP()), (' . $category('google-ads') . ', 0, "ad_cost", UTC_TIMESTAMP())
    ON DUPLICATE KEY UPDATE include_in_net_profit = VALUES(include_in_net_profit), pnl_bucket = VALUES(pnl_bucket)');
$db->exec("INSERT INTO accounting_accounts (account_key, name, type, brand, is_spendable, is_active, sort_order) VALUES ('meta-ads-balance', 'Meta Ads balance', 'ewallet', 'ZERO', 1, 1, 90)");
$bank = $account('bca-main');
$expense = static fn (array $more): array => $more + ['action' => 'create_transaction', 'type' => 'expense', 'transaction_date' => '2026-11-04', 'amount' => 1000000, 'account_id' => $bank,
    'category_id' => $category('meta-ads'), 'counterparty_name' => 'Vendor Person', 'brand' => 'ZERO', 'receipt_status' => 'not_required', 'notes' => 'SECRET NAME'];
$ads = $book($expense(['transfer_fee_amount' => 2500, 'campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 600000]]]));
$removed = $book($expense(['amount' => 999999, 'campaign_allocations' => [['campaign_code' => 'ZERO-0001']]]));
$book(['action' => 'void_transaction', 'transaction_id' => $removed, 'admin_key' => MarketingLab::CODE, 'confirmation' => 'REMOVE TRANSACTION ' . $removed, 'removal_reason' => 'Entered twice by mistake']);
$tax = $book($expense(['amount' => 110000, 'category_id' => $category('ppn-iklan'), 'campaign_exempt' => ['note' => 'SECRET NAME']]));
$off = $book($expense(['amount' => 77000, 'category_id' => $category('google-ads'), 'campaign_allocations' => [['campaign_code' => 'ZERO-0001']]]));
$content = $book($expense(['amount' => 200000, 'category_id' => $category('content-production'), 'campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 150000]]]));
$shopeeAds = $book($expense(['amount' => 250000, 'transaction_date' => '2026-11-09', 'category_id' => $category('shopee-ads'), 'channel' => 'Shopee', 'campaign_exempt' => ['note' => '']]));
$book($expense(['amount' => 60000, 'transaction_date' => '2026-10-11', 'category_id' => $category('shopee-ads'), 'brand' => 'Jenang Gemi', 'campaign_exempt' => ['note' => '']]));
$book($expense(['amount' => 500000, 'category_id' => $category('salary'), 'brand' => '']));
$agency = $book(['action' => 'create_bill', 'issue_date' => '2026-10-20', 'due_date' => '2026-11-30', 'total_amount' => 900001, 'category_id' => $category('meta-ads'), 'vendor_name' => 'Vendor Person', 'brand' => 'General / Shared',
    'campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 500000], ['campaign_code' => 'JG-0001', 'amount' => 300000]]]);
$book(['action' => 'mark_bill_paid', 'bill_id' => $agency, 'amount' => 300000, 'account_id' => $bank, 'payment_date' => '2026-10-25', 'receipt_status' => 'not_required']);
$book(['action' => 'mark_bill_paid', 'bill_id' => $agency, 'amount' => 600001, 'account_id' => $bank, 'payment_date' => '2026-11-25', 'receipt_status' => 'not_required']);
$open = $book(['action' => 'create_bill', 'issue_date' => '2026-11-20', 'due_date' => '2026-12-20', 'total_amount' => 400000, 'category_id' => $category('meta-ads'), 'vendor_name' => 'Vendor Person', 'brand' => 'ZFIT',
    'campaign_allocations' => [['campaign_code' => 'ZFIT-0001', 'amount' => 300000]]]);
$book(['action' => 'mark_bill_paid', 'bill_id' => $open, 'amount' => 100000, 'account_id' => $bank, 'payment_date' => '2026-11-26', 'receipt_status' => 'not_required']);
$raw = $db->prepare('INSERT INTO accounting_transactions (transaction_key, transaction_date, business_month, type, direction, status, account_id, to_account_id, category_id, brand, amount, order_no, description, created_at) VALUES (?, ?, LEFT(?, 7), ?, ?, ?, ?, ?, ?, ?, ?, ?, "SECRET NAME", UTC_TIMESTAMP())');
foreach ([
    ['r1', '2026-11-11', 'refund', 'money_out', 'posted', $bank, null, $category('refund-paid'), 'ZERO', 100000, 'zeroweb-1'],
    ['r2', '2026-11-12', 'refund', 'money_out', 'posted', $bank, null, $category('refund-paid'), 'ZERO', 40000, '0812-3456-7890 SECRET NAME'],
    ['r3', '2026-11-13', 'refund', 'money_out', 'posted', $bank, null, $category('refund-paid'), '', 5000, null],
    ['r4', '2026-11-13', 'refund', 'money_out', 'void', $bank, null, $category('refund-paid'), 'ZERO', 999, 'ZEROWEB-3'],
    ['i1', '2026-11-20', 'manual_income', 'money_in', 'posted', $bank, null, $category('partner-bill-collections'), 'Jenang Gemi', 400000, null],
    ['i2', '2026-11-21', 'manual_income', 'money_in', 'posted', $bank, null, $category('other-income') ?: null, '', 55000, null],
    ['d1', '2026-11-01', 'transfer', 'internal_transfer', 'posted', $bank, $account('meta-ads-balance'), null, '', 3000000, null],
    ['p1', '2026-11-14', 'expense', 'money_out', 'pending_review', $bank, null, $category('meta-ads'), 'ZERO', 777777, null],
] as $row) $raw->execute([$row[0], $row[1], $row[1], ...array_slice($row, 2)]);

// Wallets: one row per day, one ad payment that Accounting has, two that it has not, and a hole of eleven days.
$wallet = $db->prepare('INSERT INTO dashboard_wallet_platform_transactions (platform, account_key, transaction_id, transaction_type, money_flow, amount, transaction_at, raw_json, synced_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(6))');
foreach (['jenang-gemi-shopee', 'zero-shopee'] as $key) {
    for ($day = new DateTimeImmutable('2026-05-20'); $day < new DateTimeImmutable('2026-12-05'); $day = $day->modify('+1 day')) {
        if ($key === 'zero-shopee' && $day->format('Y-m-d') >= '2026-11-10' && $day->format('Y-m-d') <= '2026-11-20') continue;
        if ($key === 'jenang-gemi-shopee' && $day->format('Y-m') === '2026-08') continue;
        $wallet->execute(['shopee', $key, $key . $day->format('md'), 'ESCROW_VERIFIED_ADD', 'MONEY_IN', 1000, $day->format('Y-m-d') . ' 05:00:00', '{"buyer_name":"SECRET NAME"}']);
    }
}
$wallet->execute(['shopee', 'jenang-gemi-shopee', 'w1', 'SPM_DEDUCT', 'MONEY_OUT', -300000, '2026-11-07 05:00:00', '{}']);
$wallet->execute(['shopee', 'jenang-gemi-shopee', 'w2', 'PAID_ADS_CHARGE', 'MONEY_OUT', -50000, '2026-11-08 05:00:00', '{}']);
$wallet->execute(['shopee', 'zero-shopee', 'w3', 'SPM_DEDUCT', 'MONEY_OUT', -250000, '2026-11-08 05:00:00', '{}']);
$wallet->execute(['shopee', 'zero-shopee', 'w4', 'WITHDRAWAL_CREATED', 'MONEY_OUT', -123456, '2026-11-08 05:00:00', '{}']);
foreach (['w6', 'w7'] as $twin) $wallet->execute(['shopee', 'jenang-gemi-shopee', $twin, 'SPM_DEDUCT', 'MONEY_OUT', -60000, '2026-10-10 05:00:00', '{}']); // one of these two is booked
$wallet->execute(['shopee', 'zero-shopee', 'w8', 'AFFILIATE_FEE_DEDUCT', 'MONEY_OUT', -15000, '2026-11-22 05:00:00', '{}']);
$wallet->execute(['shopee', 'zero-shopee', 'w9', 'ADS_TOPUP', 'MONEY_OUT', -90000, '2026-11-23 05:00:00', '{"note":"Isi Saldo Iklan"}']);
$wallet->execute(['tiktok', 'zero-tiktok', 'w5', 'SETTLE', 'MONEY_IN', 5000, '2026-11-08 05:00:00', '{}']);

// The marketplace service adds up the marketplace orders per month. Written apart from the feed, so both can be compared.
$months = $products = [];
foreach ($db->query('SELECT MONTH(DATE_ADD(order_create_time, INTERVAL 7 HOUR)) AS month, platform, account_key, order_id, SUM(IF(is_free_gift = 1, 0, quantity)) AS units, IF(MAX(order_net_revenue) > 0, MAX(order_net_revenue), SUM(revenue)) AS net
    FROM dashboard_order_mirror WHERE order_id NOT IN ("S-2", "S-3") GROUP BY month, platform, account_key, order_id') as $row) {
    $months[(int) $row['month']] ??= ['month' => (int) $row['month'], 'orders' => 0, 'item_count' => 0, 'net_revenue' => 0, 'gross_revenue' => 0, 'marketplace_fees' => 0, 'platforms' => [], 'accounts' => []];
    $months[(int) $row['month']]['orders']++;
    $months[(int) $row['month']]['item_count'] += (int) $row['units'];
    $months[(int) $row['month']]['net_revenue'] += (float) $row['net'];
    $months[(int) $row['month']]['gross_revenue'] += (float) $row['net'];
}
foreach ($db->query('SELECT MONTH(DATE_ADD(order_create_time, INTERVAL 7 HOUR)) AS month, platform, account_key, UPPER(sku) AS sku, SUM(IF(is_free_gift = 1, 0, quantity)) AS quantity, SUM(cogs_quantity) AS cogs_quantity, SUM(revenue) AS net_revenue, SUM(revenue) AS gross_revenue
    FROM dashboard_order_mirror WHERE order_id NOT IN ("S-2", "S-3") GROUP BY month, platform, account_key, UPPER(sku)') as $row) $products[] = $row;
for ($month = 1; $month <= 12; $month++) $months[$month] ??= ['month' => $month, 'orders' => 0, 'item_count' => 0, 'net_revenue' => 0, 'gross_revenue' => 0, 'marketplace_fees' => 0, 'platforms' => [], 'accounts' => []];
ksort($months);
$total = static fn (string $key): float => array_sum(array_column($months, $key));
file_put_contents($lab->dir . '/ingest.json', json_encode(['ok' => true, 'year' => 2026, 'months' => array_values($months), 'platforms' => [], 'accounts' => [], 'products' => ['by_month' => $products, 'by_product' => []], 'meta' => [], 'sync_status' => ['fresh' => true, 'status' => 'ok'],
    'totals' => ['orders' => $total('orders'), 'item_count' => $total('item_count'), 'net_revenue' => $total('net_revenue'), 'gross_revenue' => $total('gross_revenue'), 'marketplace_fees' => 0]]));

// ---- The company result needs the sales summary. Without it nothing is invented ----
$before = $feed('company', '&from=2026-11&to=2026-11')['months'][0];
lab_same([false, null, null, null], [$before['complete'], $before['revenue'], $before['gross_profit'], $before['net_profit']], 'No sales summary: unknown, not zero.');
lab_check(str_contains($before['why'], 'no complete sales summary') && $before['ads'] > 0, 'The reason, and the costs that are known.');
lab_check(in_array('sales-summary', array_column($feed('status')['gaps'], 'id'), true), 'A missing sales summary is a gap.');
$summary = $lab->request('GET', '/api/sales/?year=2026&refresh=0');
lab_check($summary['status'] === 200 && ($summary['json']['meta']['summary_complete'] ?? false) === true, 'The sales page must build its summary: ' . substr($summary['text'], 0, 300));

// ---- Orders ----
$orders = array_column($feed('orders', '&from=2026-11-01&to=2026-11-30')['orders'], null, 'order_id');
lab_same(['ZEROWEB-1', 'ZEROWEB-3', 'JGWEB-4', 'JGWEB-5', 'ZEROWEB-7', 'JGWEB-6'], array_keys($orders), 'Paid orders of the month in Jakarta, by payment. Not paid means not listed.');
lab_same(['order_id' => 'ZEROWEB-1', 'platform' => 'zero_website', 'created_at' => strtotime('2026-10-30 10:00:00 UTC') * 1000, 'paid_at' => strtotime('2026-10-31 17:30:00 UTC') * 1000, 'net' => 350000,
    'customer' => ['kind' => 'new', 'matched_by' => 'phone'], 'affiliate' => false, 'attribution' => null, 'returned_units' => 0, 'lines' => [
        ['brand' => 'zero', 'sku' => '010101010101', 'name' => 'ZERO Syrup Vanilla 750 ml', 'quantity' => 2, 'net' => 200000, 'cost' => 50000, 'packing' => 2000, 'variable' => 0],
        ['brand' => 'zfit', 'sku' => '060101010101', 'name' => 'ZFIT Fiber Syrup Vanilla 750 ml', 'quantity' => 1, 'net' => 150000, 'cost' => 40000, 'packing' => 1000, 'variable' => 0],
    ]], $orders['ZEROWEB-1'], 'An order with two brands keeps one line per brand.');
$third = $orders['ZEROWEB-3'];
lab_same([220000, 220000, null, null, 1, 'repeat', 'phone'], [$third['net'], array_sum(array_column($third['lines'], 'net')), $third['lines'][1]['cost'], $third['lines'][0]['variable'], $third['returned_units'], $third['customer']['kind'], $third['customer']['matched_by']],
    'Lines add up, an unknown cost and unknown payment fees are empty, returns and the second order of a phone number.');
lab_same(['link' => 'k7m2qd', 'campaign' => 'ZERO-0001', 'source' => 'instagram', 'medium' => 'bio', 'content' => '', 'term' => '', 'landing' => '/p/kopi-tanpa-gula/', 'referrer' => 'l.instagram.com', 'at' => 1794200000000, 'first_link' => 'abc234', 'first_at' => null], $third['attribution'], 'The campaign link of an order.');
lab_same([['new', 'name'], ['repeat', 'name'], ['unknown', ''], ['repeat', 'phone']], array_map(static fn (string $id): array => array_values($orders[$id]['customer']), ['JGWEB-4', 'JGWEB-5', 'JGWEB-6', 'ZEROWEB-7']), 'By name within one shop, unknown for a guest, by phone over WhatsApp.');
lab_same([true, false, ''], [$orders['JGWEB-4']['affiliate'], $orders['JGWEB-5']['affiliate'], $orders['JGWEB-4']['lines'][1]['brand']], 'Affiliate orders, and a product that is not in the product list has no brand.');
lab_same(['repeat', 'phone'], array_values($feed('orders', '&from=2026-12-01&to=2026-12-01')['orders'][0]['customer']), 'By phone over the marketplaces, and midnight belongs to the new day.');
// The same answer per customer as the order page of Executive.
$expected = $lab->php('define("JG_ORDERS_API_NO_DISPATCH", true); require "api/orders/index.php"; require_once "customer-profiles-bootstrap.php"; $db = analyticsFreshDb(); $all = [];
    foreach ($db->query("SELECT platform AS channel, platform AS account, order_id, paid_at AS occurred_at, customer_name, \"\" AS username, customer_phone AS phone FROM website_orders WHERE paid_at IS NOT NULL") as $row) {
        $history = jg_customer_profiles_order_history($db, $row); $all[$row["order_id"]] = $history === null ? ["unknown", ""] : [$history["order_number"] > 1 ? "repeat" : "new", $history["matched_by"]]; } return $all;');
foreach ($feed('orders', '&from=2026-10-01&to=2026-12-31')['orders'] as $one) lab_same($expected[$one['order_id']], array_values($one['customer']), 'The customer of ' . $one['order_id'] . ' equals the order page.');
// Pages: nothing twice, nothing missing, also when two orders were paid in the same second.
$paged = $lab->php('require "marketing-feed-bootstrap.php"; $db = jg_marketing_feed_db(); $sku = jg_marketing_feed_sku_db(); $cursor = ""; $ids = [];
    do { $page = jg_marketing_feed_orders($db, $sku, "2026-11-01", "2026-11-30", $cursor, 1); foreach ($page["orders"] as $order) $ids[] = $order["order_id"]; $cursor = (string) $page["next"]; } while ($cursor !== "" && count($ids) < 50); return $ids;');
lab_same(array_keys($orders), $paged, 'The same orders page by page.');

// ---- Refunds ----
lab_same([['refund:r1', 'ZEROWEB-1', 'zero', '2026-11-11', 100000, 'Refund'], ['refund:r2', '', 'zero', '2026-11-12', 40000, 'Refund, order number not found'], ['refund:r3', '', '', '2026-11-13', 5000, 'Refund without an order number']],
    array_map(static function (array $refund) use ($db): array {
        $key = $db->query('SELECT transaction_key FROM accounting_transactions WHERE id = ' . (int) substr($refund['id'], 7))->fetchColumn();
        return ['refund:' . $key, $refund['order_id'], $refund['brand'], $refund['day'], $refund['amount'], $refund['label']];
    }, $feed('refunds', '&from=2026-11-01&to=2026-11-30')['refunds']), 'Refunds with a real order number are matched, others stay visible, removed ones are gone.');
// The form of a refund asks for the number before it is saved, so that a mistake can still be corrected.
foreach (['ZEROWEB-1' => true, 'zeroweb-1' => true, 'WA-1' => true, 't-1' => true, '#ZEROWEB-1' => false, 'ZEROWEB-1 T-1' => false, 'ZEROWEB-11' => false, '' => false] as $number => $known) {
    $answer = $lab->request('GET', '/api/accounting/?action=marketing_order_known&order_no=' . rawurlencode($number));
    lab_same([200, $known], [$answer['status'], $answer['json']['data']['known'] ?? null], 'An order with the number "' . $number . '".');
}

// ---- Everything adds up to the Profit and Loss page ----
$books = $lab->request('GET', '/api/accounting/?action=pnl_summary&year=2026')['json']['data'];
$sales = $lab->request('GET', '/api/sales/?year=2026')['json'];
file_put_contents($lab->dir . '/sales.json', json_encode($sales));
file_put_contents($lab->dir . '/books.json', json_encode($books));
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
$page = [];
if ($node !== '') { // the formula that the browser runs on the Profit and Loss page
    $page = array_column((array) json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/profit-share-pnl-combine.mjs') . ' ' . escapeshellarg($lab->dir . '/sales.json') . ' ' . escapeshellarg($lab->dir . '/books.json')), true), null, 'month');
    lab_check(isset($page[11]), 'The formula of the page must run.');
}
$company = array_column($feed('company', '&from=2026-01&to=2026-12')['months'], null, 'month');
$rows = $feed('sales', '&from=2026-10-01&to=2026-11-30')['sales'];
$spend = $feed('spend', '&from=2026-10&to=2026-11');
$refunds = $feed('refunds', '&from=2026-10-01&to=2026-11-30')['refunds'];
foreach (['2026-10', '2026-11'] as $month) {
    $line = $books['months'][(int) substr($month, 5) - 1];
    $result = $company[$month];
    foreach (['ads' => 'ad_cost', 'other_marketing' => 'marketing_other', 'payroll' => 'payroll', 'operations' => 'operations', 'fees' => 'fees'] as $mine => $theirs) lab_same((int) $line[$theirs], $result[$mine], $month . ': ' . $mine);
    if ($page !== []) {
        $row = $page[(int) substr($month, 5)];
        foreach (['revenue' => 'revenue', 'product_cost' => 'cogs', 'packing' => 'packing', 'net_profit' => 'netProfit'] as $mine => $theirs) lab_same((int) round($row[$theirs]), $result[$mine], $month . ': ' . $mine . ' equals the page.');
    }
    lab_same($result['revenue'] - $result['product_cost'] - $result['packing'], $result['gross_profit'], $month . ': gross profit');
    lab_same($result['gross_profit'] - $result['ads'] - $result['other_marketing'] - $result['payroll'] - $result['operations'] - $result['fees'], $result['net_profit'], $month . ': net profit');
    lab_same([true, ''], [$result['complete'], $result['why']], $month . ' is complete.');
    $sum = static fn (array $list, string $key, ?callable $only = null): int => (int) array_sum(array_column(array_filter($list, static fn (array $row): bool => str_starts_with($row['month'] ?? $row['day'], $month) && ($only === null || $only($row))), $key));
    lab_same($result['revenue'], $sum($rows, 'net') + (int) $line['other_income'] - $sum($refunds, 'amount'), $month . ': sales + other income - refunds = revenue');
    lab_same($result['product_cost'], $sum($rows, 'cost'), $month . ': product cost');
    lab_same($result['packing'], $sum($rows, 'packing'), $month . ': packing');
    lab_same($result['ads'], $sum($spend['spend'], 'amount', static fn (array $row): bool => $row['counted'] && in_array($row['kind'], ['ads', 'tax'], true)), $month . ': ads');
    lab_same($result['other_marketing'], $sum($spend['spend'], 'amount', static fn (array $row): bool => $row['counted'] && $row['kind'] === 'campaign_cost'), $month . ': other marketing');
}

// ---- Sales rows ----
$row = static function (string $day, string $brand, string $channel) use ($rows): array {
    foreach ($rows as $row) if ([$row['day'], $row['brand'], $row['channel']] === [$day, $brand, $channel]) return $row;
    throw new RuntimeException('No sales of ' . $brand . ' on ' . $channel . ' on ' . $day);
};
lab_same(['orders' => 1, 'units' => 2, 'net' => 90000, 'cost' => 50000, 'packing' => 2000, 'variable' => 0, 'units_without_cost' => 0], array_slice($row('2026-10-31', 'zero', 'shopee'), 3), 'October has the cost of October.');
lab_same(['orders' => 1, 'units' => 2, 'net' => 80000, 'cost' => 60000, 'packing' => 2000, 'variable' => 0, 'units_without_cost' => 0], array_slice($row('2026-11-01', 'zero', 'tiktok'), 3), 'November has the cost of November, and midnight is the next day.');
lab_same(['orders' => 1, 'units' => 1, 'net' => 57000, 'cost' => 60000, 'packing' => 1000, 'variable' => 0, 'units_without_cost' => 0], array_slice($row('2026-11-03', 'zero', 'shopee'), 3), 'What the seller receives, shared over the lines. A gift costs something but is not a sold unit.');
lab_same([38000, 40000], [$row('2026-11-03', 'zfit', 'shopee')['net'], $row('2026-11-03', 'zfit', 'shopee')['cost']], 'The other brand in the same order.');
lab_same([null, 1], [$row('2026-11-05', '', 'tiktok')['cost'], $row('2026-11-05', '', 'tiktok')['units_without_cost']], 'An unknown product has no cost and no brand.');
lab_same([null, 1], [$row('2026-11-05', 'jenang-gemi', 'walk_in')['cost'], $row('2026-11-05', 'jenang-gemi', 'walk_in')['units_without_cost']], 'A product without a price is unknown, not free.');
lab_same([60000, 20001], [$row('2026-11-02', 'jenang-gemi', 'whatsapp')['net'], $row('2026-11-02', 'zero', 'whatsapp')['net']], 'WhatsApp per brand.');
lab_same([10, 0, 200000], array_values(array_intersect_key($row('2026-11-06', 'jenang-gemi', 'partner'), ['units' => 1, 'net' => 1, 'cost' => 1])), 'Partner units on the day of the order in Jakarta.');
lab_same([0, 400000, 0], array_values(array_intersect_key($row('2026-11-20', 'jenang-gemi', 'partner'), ['units' => 1, 'net' => 1, 'cost' => 1])), 'Partner money on the day of payment.');
lab_same(null, $row('2026-11-10', 'zero', 'website')['variable'], 'Payment fees of online payments are unknown.');

// ---- Costs ----
$entry = static function (string $id) use ($spend): array {
    foreach ($spend['spend'] as $row) if ($row['id'] === $id) return $row;
    throw new RuntimeException($id . ' is missing.');
};
lab_same(['id' => 'txn:' . $ads, 'brand' => 'zero', 'day' => '2026-11-04', 'month' => '2026-11', 'kind' => 'ads', 'channel' => 'meta', 'label' => $entry('txn:' . $ads)['label'], 'amount' => 1000000, 'counted' => true, 'why' => '', 'state' => 'posted',
    'source' => 'accounting', 'allocations' => [['campaign' => 'ZERO-0001', 'brand' => 'zero', 'amount' => 600000]], 'no_campaign' => false], $entry('txn:' . $ads), 'An ad cost with a part of it on a campaign.');
lab_same(['void', false, 'Removed in Accounting.'], [$entry('txn:' . $removed)['state'], $entry('txn:' . $removed)['counted'], $entry('txn:' . $removed)['why']], 'A removed entry.');
lab_same(['tax', true, true], [$entry('txn:' . $tax)['kind'], $entry('txn:' . $tax)['counted'], $entry('txn:' . $tax)['no_campaign']], 'Tax on ads counts inside the ads.');
lab_same(['google', false, 'This category is switched off in Profit and Loss.'], [$entry('txn:' . $off)['channel'], $entry('txn:' . $off)['counted'], $entry('txn:' . $off)['why']], 'A category that Profit and Loss leaves out.');
lab_same(['campaign_cost', 150000], [$entry('txn:' . $content)['kind'], $entry('txn:' . $content)['allocations'][0]['amount']], 'Other marketing.');
lab_same(['shopee', true], [$entry('txn:' . $shopeeAds)['channel'], $entry('txn:' . $shopeeAds)['counted']], 'Shopee ads.');
$parts = array_values(array_filter($spend['spend'], static fn (array $row): bool => str_starts_with($row['id'], 'billpay:') && $row['brand'] === ''));
lab_same([[300000, '2026-10'], [600001, '2026-11']], array_map(static fn (array $row): array => [$row['amount'], $row['month']], $parts), 'A bill counts through its payments.');
lab_same(['ZERO-0001' => 500000, 'JG-0001' => 300000], array_reduce($parts, static function (array $sum, array $part): array {
    foreach ($part['allocations'] as $link) $sum[$link['campaign']] = ($sum[$link['campaign']] ?? 0) + $link['amount'];
    return $sum;
}, []), 'The payments carry the campaigns of the bill, without losing a rupiah.');
$ids = array_column($spend['spend'], 'id');
lab_same(count($ids), count(array_unique($ids)), 'Every cost once.');
foreach ($db->query('SELECT id FROM accounting_transactions WHERE type = "bill_payment"')->fetchAll(PDO::FETCH_COLUMN) as $id) lab_check(!in_array('txn:' . $id, $ids, true), 'The payment entry of a bill never appears.');
$byKey = static fn (string $key): string => (string) $db->query('SELECT id FROM accounting_transactions WHERE transaction_key = "' . $key . '"')->fetchColumn();
lab_same(['deposit', false, 'meta', 3000000], [$entry('txn:' . $byKey('d1'))['kind'], $entry('txn:' . $byKey('d1'))['counted'], $entry('txn:' . $byKey('d1'))['channel'], $entry('txn:' . $byKey('d1'))['amount']], 'Money moved to an ad account is a deposit.');
lab_same(['pending', false], [$entry('txn:' . $byKey('p1'))['state'], $entry('txn:' . $byKey('p1'))['counted']], 'An entry that waits for review.');
$wallets = array_values(array_filter($spend['spend'], static fn (array $row): bool => $row['source'] === 'wallet'));
lab_same([['jenang-gemi', '2026-10-10', 60000, 'ads'], ['jenang-gemi', '2026-11-07', 300000, 'ads'], ['jenang-gemi', '2026-11-08', 50000, 'ads'], ['zero', '2026-11-22', 15000, 'campaign_cost'], ['zero', '2026-11-23', 90000, 'deposit']],
    array_map(static fn (array $row): array => [$row['brand'], $row['day'], $row['amount'], $row['kind']], $wallets), 'Wallet ads that Accounting does not have. The booked ones and the withdrawal are not listed, and one booking explains one payment.');
lab_same([['Paid from the wallet, but not booked in Accounting yet.', 'A deposit is not a cost. The ads count when they are booked.'], [false], ['shopee']],
    array_map(static fn (string $key): array => array_values(array_unique(array_column($wallets, $key))), ['why', 'counted', 'channel']), 'Shown, not counted.');
lab_same([['id' => 'bill:' . $open, 'brand' => 'zfit', 'label' => $entry('txn:' . $ads)['label'], 'amount' => 300000, 'due' => '2026-12-20', 'allocations' => [['campaign' => 'ZFIT-0001', 'brand' => 'zfit', 'amount' => 225000]]]], $spend['committed'], 'A bill that is still open, with the rest of its campaign.');

// ---- Status ----
$statusAt = static fn (string $time): array => $lab->php('require "marketing-feed-bootstrap.php"; return jg_marketing_feed_status(jg_marketing_feed_db(), new DateTimeImmutable("2026-12-05 ' . $time . '", new DateTimeZone("Asia/Jakarta")));');
lab_check($feed('status')['ok'] === true, 'The status over HTTP.');
$status = $statusAt('12:00');
lab_same([strtotime('2026-12-05 05:00:00 UTC') * 1000, ['zero', 'jenang-gemi', 'zfit']], [$status['now'], $status['brands']], 'The clock and the brands.');
lab_check(preg_match('/^exec\d+\.\d+\.\d+$/', $status['build']) === 1, 'The build: ' . $status['build']);
$gaps = array_column($status['gaps'], null, 'id');
lab_same(['payment-fees', 'sales-history', 'tiktok-ads:zero-tiktok', 'wallet-ads:jenang-gemi-shopee:2026-10', 'wallet-ads:jenang-gemi-shopee:2026-11', 'wallet-affiliates:zero-shopee:2026-11', 'wallet:jenang-gemi-shopee:2026-08', 'wallet:zero-shopee:2026-11'], (static function (array $ids): array { sort($ids); return $ids; })(array_keys($gaps)), 'Exactly the known gaps.');
lab_same(['shopee' => true, 'month' => '2026-11', 'brand' => 'zero', 'days' => true], ['shopee' => $gaps['wallet:zero-shopee:2026-11']['source'] === 'Shopee wallet', 'month' => $gaps['wallet:zero-shopee:2026-11']['month'], 'brand' => $gaps['wallet:zero-shopee:2026-11']['brand'],
    'days' => str_contains($gaps['wallet:zero-shopee:2026-11']['note'], 'from 10 Nov 2026 to 20 Nov 2026')], 'A hole in the wallet import.');
lab_check(str_contains($gaps['wallet-ads:jenang-gemi-shopee:2026-11']['note'], 'Rp 350.000'), 'The amount that is not booked: ' . $gaps['wallet-ads:jenang-gemi-shopee:2026-11']['note']);
// A shop that has orders is named too when nothing was ever imported from its wallet. Without that its ads would look like zero.
foreach ([['shopee', 'zfit-shopee'], ['tiktok', 'jenang-gemi-tiktok']] as [$platform, $shop]) $mirror->execute([$shop, $platform, $shop, 'NEW-' . $shop, 'a', 'ZFIT-FIB-VAN', 'CANCELLED', '2026-11-03 02:00:00', 1, 1, 0, 50000, 50000, 50000, '', '']);
$new = array_diff_key(array_column($statusAt('12:10')['gaps'], null, 'id'), $gaps);
lab_same(['wallet:zfit-shopee' => ['zfit', 'Shopee wallet', ''], 'tiktok-ads:jenang-gemi-tiktok' => ['jenang-gemi', 'TikTok wallet', '']], array_map(static fn (array $gap): array => [$gap['brand'], $gap['source'], $gap['month']], $new), 'One gap for each shop without a wallet.');
lab_same('This wallet was never imported. Ads that were paid from it are missing.', $new['wallet:zfit-shopee']['note'], 'What that means.');
// A sale that never reached Profit and Loss is reported.
$db->exec('UPDATE dashboard_order_mirror SET order_net_revenue = order_net_revenue + 70000 WHERE order_id = "T-2"');
lab_check(!isset(array_column($statusAt('12:50')['gaps'], null, 'id')['sales:2026-11']), 'The comparison is kept for an hour.');
$gaps = array_column($statusAt('13:10')['gaps'], null, 'id');
lab_same('The sales per day are Rp 70.000 higher than Profit and Loss for this month.', $gaps['sales:2026-11']['note'] ?? null, 'A difference with Profit and Loss is a gap.');
// The partner database is down: the status still answers and says so, the sales fail instead of being too low.
array_map('unlink', (array) glob($lab->dir . '/tmp/jg-marketing-sales-check-*'));
$lab->serve(['JG_MARKETING_READ_TOKEN' => 'read-token-for-the-lab', 'JG_MARKETING_WRITE_TOKEN' => 'write-token-for-the-lab', 'JG_PARTNER_DB_PORT' => '9']);
lab_check(in_array('sales-check', array_column($feed('status')['gaps'], 'id'), true), 'The check that could not run is a gap.');
lab_same('marketing_feed_unavailable', $feed('sales', '&from=2026-11-01&to=2026-11-30', 500)['error'], 'Never sales without the partners.');
lab_check(str_contains($lab->phpErrors(), 'Marketing feed sales failed'), 'The reason is in the error log, not in the answer.');
$lab->serve(['JG_MARKETING_READ_TOKEN' => 'read-token-for-the-lab', 'JG_MARKETING_WRITE_TOKEN' => 'write-token-for-the-lab']);
// Finance books the ads of the whole month in one entry: the wallet rows are covered, and nothing counts twice.
$book($expense(['amount' => 350000, 'transaction_date' => '2026-11-30', 'category_id' => $category('shopee-ads'), 'channel' => 'Shopee', 'brand' => 'Jenang Gemi', 'campaign_exempt' => ['note' => '']]));
$later = $feed('spend', '&from=2026-11&to=2026-11')['spend'];
lab_same(['Accounting already has these costs of the wallet for the month as other entries.'], array_values(array_unique(array_column(array_filter($later, static fn (array $row): bool => $row['source'] === 'wallet' && $row['brand'] === 'jenang-gemi'), 'why'))), 'Covered by one entry for the month.');
lab_check(!in_array('wallet-ads:jenang-gemi-shopee:2026-11', array_column($feed('status')['gaps'], 'id'), true), 'Then it is no gap any more.');
// Where the payment fee is recorded with the order, the lines carry it, and it is a gap no longer.
$fees = static function () use ($feed): array {
    $lines = array_column($feed('orders', '&from=2026-11-01&to=2026-11-30')['orders'], 'lines', 'order_id')['ZEROWEB-3'];
    $sales = array_filter($feed('sales', '&from=2026-11-01&to=2026-11-30')['sales'], static fn (array $row): bool => $row['day'] === '2026-11-10' && $row['channel'] === 'website');
    return [array_column($lines, 'variable'), array_column($sales, 'variable')];
};
$db->exec('ALTER TABLE zero_commerce_orders ADD COLUMN IF NOT EXISTS payment_fee DECIMAL(14,2) NULL DEFAULT NULL');
[$onLines, $inSales] = $fees();
lab_same([[null], [null]], [array_values(array_unique($onLines)), array_values(array_unique($inSales))], 'A fee that is not known yet stays unknown.');
lab_same('What the payment provider keeps is not recorded for 1 online order, so it is not in the costs of that order.', $gaps['payment-fees']['note'] ?? null, 'The gap says how many.');
$db->exec('UPDATE zero_commerce_orders SET payment_fee = 4000 WHERE website_order_id = 3');
[$onLines, $inSales] = $fees();
lab_same([4000, 4000], [array_sum($onLines), array_sum($inSales)], 'The fee of the order, shared over its lines.');
lab_check(!in_array(null, [...$onLines, ...$inSales], true) && count($onLines) > 1, 'Every line has its part.');
lab_check(!in_array('payment-fees', array_column($statusAt('13:20')['gaps'], 'id'), true), 'Nothing is unknown any more.');
// The current month is never complete, and a month that did not start is not there.
$running = $lab->php('require "marketing-feed-bootstrap.php"; return jg_marketing_feed_company(jg_marketing_feed_db(), "2026-10", "2026-12", new DateTimeImmutable("2026-11-15 12:00:00", new DateTimeZone("Asia/Jakarta")));');
lab_same([['2026-10', true, ''], ['2026-11', false, 'This month is not over yet.']], array_map(static fn (array $row): array => [$row['month'], $row['complete'], $row['why']], $running), 'Complete months only when they are over.');

// ---- The feed never changes anything ----
// Executive remembers for ten minutes which tables it has checked. After that the feed must not start to change tables.
$everything = static function () use ($feed): array {
    $answers = ['status' => array_diff_key($feed('status'), ['now' => 1])];
    foreach (['orders', 'refunds', 'sales'] as $action) $answers[$action] = $feed($action, '&from=2026-10-01&to=2026-12-31');
    foreach (['spend', 'company'] as $action) $answers[$action] = $feed($action, '&from=2026-10&to=2026-12');
    return $answers;
};
// The pages of Executive put this partner into class A whenever they open the partner database. The feed must not.
$partner->exec("INSERT INTO partner_profiles (code, name, partner_slug, partner_class, created_at, updated_at) VALUES ('p1', 'Orezz', 'orezz', 'B', '$at', '$at')");
$first = $everything();
$markers = $lab->dir . '/tmp/jg-dashboard-schema';
lab_check(count((array) glob($markers . '/*')) > 3, 'The checks are remembered in ' . $markers);
array_map('unlink', (array) glob($markers . '/*'));
lab_same($first, $everything(), 'The same answers after the checks have expired.');
lab_same(1, count((array) glob($markers . '/*')), 'Only the campaign tables were checked again.');
lab_same('B', $partner->query('SELECT partner_class FROM partner_profiles WHERE code = "p1"')->fetchColumn(), 'The partner database is only read.');
foreach (['jg_marketing_feed_db' => 'website_orders SET customer_name', 'jg_marketing_feed_sku_db' => 'sku_skus SET tag', 'jg_marketing_feed_partner_db' => 'partner_profiles SET name'] as $connection => $change) {
    $refused = $lab->php('require "marketing-feed-bootstrap.php"; try { ' . $connection . '()->exec("UPDATE ' . $change . ' = \\"x\\""); return "changed"; } catch (PDOException $error) { return $error->getMessage(); }');
    lab_check(str_contains($refused, 'READ ONLY'), 'The database refuses changes from the feed, ' . $connection . ': ' . $refused);
}

// ---- A big shop ----
// PHP stops a request that takes too much memory, and the first thing the dashboard asks for is the status.
$db->exec('INSERT INTO dashboard_wallet_platform_transactions (platform, account_key, transaction_id, transaction_type, money_flow, amount, transaction_at, raw_json, synced_at)
    SELECT "shopee", "zero-shopee", CONCAT("big-", seq), "ESCROW_VERIFIED_ADD", "MONEY_IN", 1000, DATE_ADD("2026-06-01 05:00:00", INTERVAL seq MOD 180 DAY), CONCAT("{\"buyer_name\":\"", REPEAT("x", 1500), "\"}"), UTC_TIMESTAMP(6) FROM seq_1_to_20000');
$db->exec('INSERT INTO website_orders (id, platform, order_id, idempotency_key, status, era, customer_name, customer_address, customer_phone, gross_revenue, net_revenue, cogs, paid_at, created_at, updated_at)
    SELECT 1000 + seq, "zero_website", CONCAT("BIG-", seq), CONCAT("BIG-", seq), "IS_LISTED", "manual", "SECRET NAME", "SECRET STREET 1", "", 100000, 100000, 25000, DATE_ADD("2025-01-01 05:00:00", INTERVAL seq MOD 360 DAY), "2025-01-01 05:00:00", "2025-01-01 05:00:00" FROM seq_1_to_20000');
$db->exec('INSERT INTO website_order_items (website_order_id, item_key, sku, product_name, option_name, size_label, quantity, unit_gross_price, unit_net_price, unit_cogs, created_at)
    SELECT id, "key", "010101010101", "ZERO Syrup", "Vanilla", "750 ml", 1, 100000, 100000, 25000, created_at FROM website_orders WHERE id > 1000');
$enough = static fn (string $read): mixed => $lab->php('ini_set("memory_limit", "32M"); require "marketing-feed-bootstrap.php"; $db = jg_marketing_feed_db(); return ' . $read . ';');
lab_same(false, in_array('sales-check', array_column($enough('jg_marketing_feed_status($db, new DateTimeImmutable("2026-12-05 14:00", new DateTimeZone("Asia/Jakarta")))')['gaps'], 'id'), true), 'The status of a big shop.');
lab_same(5, count(array_filter($enough('jg_marketing_feed_spend($db, "2026-01", "2026-12")')['spend'], static fn (array $row): bool => $row['source'] === 'wallet')), 'The costs of a whole year.');
lab_same([20000, 2000000000], array_map(static fn (string $key): int => array_sum(array_column($enough('jg_marketing_feed_sales($db, jg_marketing_feed_sku_db(), "2025-01-01", "2025-12-31")'), $key)), ['orders', 'net']), 'The sales of a whole year.');
$errors = $lab->phpErrors();
lab_check(!preg_match('/PHP (Warning|Notice|Fatal|Deprecated)|failed:/', $errors), "Unexpected PHP messages:\n" . $errors);

echo 'marketing-feed-test: ok' . ($node === '' ? ' (without the formula of the page: node is not installed)' : '') . "\n";
