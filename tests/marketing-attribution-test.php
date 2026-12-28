<?php
declare(strict_types=1);

// The campaign link of a website order: saved beside the order, cleaned, and never able to stop a checkout.
// Real checkouts over HTTP on a private database with invented products.

require __DIR__ . '/fixtures/marketing-lab.php';
$lab = MarketingLab::start('marketing-attribution-test');
$lab->serve();
$lab->signIn();
[$db, $sku] = [$lab->db, $lab->sku];

// The product and store tables, made by Executive's own code.
$lab->php('require "analytics-bootstrap.php"; require "sku-db-bootstrap.php"; require "website-commerce-bootstrap.php"; jg_website_ensure_schema(analyticsDb()); jg_sku_db(); return true;');
$at = '2026-01-01 00:00:00';
$sku->exec("INSERT INTO sku_brands VALUES ('b-zero','ZERO','01','$at'),('b-jg','Jenang Gemi','02','$at')");
$sku->exec("INSERT INTO sku_units VALUES ('u-ml','ml','01','$at')");
$sku->exec("INSERT INTO sku_products VALUES ('p-syr','b-zero','Syrup','01','$at'),('p-bub','b-jg','Bubur','01','$at')");
$sku->exec("INSERT INTO sku_flavors VALUES ('f-van','b-zero','Vanilla','01','$at'),('f-ori','b-jg','Original','01','$at')");
$sku->exec("INSERT INTO sku_skus (sku, tag, brand_id, unit_id, volume, astra, flavor_id, product_id, starting_stock, current_stock, stock_trigger, cogs, sale_price, created_at, updated_at) VALUES
    ('010101010101','ZERO-SYR-VAN','b-zero','u-ml',750,750,'f-van','p-syr',1000,1000,1,30000,100000,'$at','$at'),
    ('020201010101','JG-BUB-ORI','b-jg','u-ml',750,750,'f-ori','p-bub',1000,1000,1,20000,45000,'$at','$at')");
foreach (['zero-store', 'jenang-gemi-store'] as $store) $lab->request('GET', '/api/' . $store . '/'); // makes its tables. The real product list is not in the lab
$lab->phpErrors();
foreach (['zero_store' => ['010101010101', ', fallback_sku', ', "x"'], 'jenang_gemi_store' => ['020201010101', '', '']] as $prefix => [$code, $column, $value]) {
    $sku->exec("INSERT INTO {$prefix}_items (item_key, product_slug, product_name, option_id, option_name, size_id, size_label, sku, site_price, is_active, created_at, updated_at{$column})
        VALUES ('lab-item', 'lab', 'Lab product', 'lab', 'Lab', '750ml', '750 ml', '$code', 50000, 1, '$at', '$at'{$value})");
}

$number = 0;
$checkout = static function (array $body, string $path = '/api/website-orders/', int $status = 201) use ($lab, &$number): array {
    $body += ['platform' => 'zero_website', 'idempotency_key' => 'lab-' . ++$number, 'customer' => ['name' => 'Lab Customer', 'address' => 'Lab street 1', 'phone' => '081234567890'], 'items' => [['item_key' => 'lab-item', 'quantity' => 1]]];
    $answer = $lab->request('POST', $path . '?action=checkout', $body);
    lab_same($status, $answer['status'], 'Checkout: ' . substr($answer['text'], 0, 300));
    return $answer['json']['order'] + ['text' => $answer['text'], 'body' => $body];
};
$stored = static function (string $order) use ($db): ?array {
    $row = $db->query('SELECT * FROM website_order_attribution WHERE order_id = ' . $db->quote($order))->fetch();
    return $row === false ? null : array_diff_key($row, ['created_at' => 1]);
};
$now = time() * 1000;
$full = ['link' => 'k7m2qd', 'campaign' => 'ZERO-0012', 'source' => 'instagram', 'medium' => 'bio', 'content' => 'Story 3', 'term' => 'kopi tanpa gula', 'landing' => '/p/kopi-tanpa-gula/', 'referrer' => 'l.instagram.com',
    'at' => $now, 'first_link' => 'abc234', 'first_at' => $now - 86400000];

// ---- No attribution: exactly as before, and not even the table is needed ----
$plain = $checkout([]);
lab_check((int) $db->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "website_order_attribution"')->fetchColumn() === 0, 'A checkout without a campaign link touches nothing new.');

// ---- Saved beside the order, on both websites ----
$order = $checkout(['attribution' => $full]);
lab_same(['order_id' => $order['order_id'], 'platform' => 'zero_website', 'link_code' => 'k7m2qd', 'campaign' => 'ZERO-0012', 'source' => 'instagram', 'medium' => 'bio', 'content' => 'Story 3', 'term' => 'kopi tanpa gula',
    'landing' => '/p/kopi-tanpa-gula/', 'referrer' => 'l.instagram.com', 'touched_at' => $now, 'first_link' => 'abc234', 'first_at' => $now - 86400000], $stored($order['order_id']), 'Everything the website sent.');
foreach (['attribution', 'k7m2qd', 'instagram', 'ZERO-0012'] as $word) lab_check(!str_contains($order['text'], $word), 'The answer to the customer says nothing about the campaign: ' . $word);
lab_same(array_keys(array_diff_key($plain, ['body' => 1])), array_keys(array_diff_key($order, ['body' => 1])), 'The same answer as without a campaign link.');
$own = $checkout(['platform' => 'jenang_gemi_website', 'attribution' => ['link' => 'abc234']]);
lab_same(['jenang_gemi_website', 'abc234', '', null], [$stored($own['order_id'])['platform'], $stored($own['order_id'])['link_code'], $stored($own['order_id'])['campaign'], $stored($own['order_id'])['touched_at']], 'The other website, with a link only.');
$zero = $checkout(['platform' => 'jenang_gemi_website', 'attribution' => $full], '/api/zero-website-orders/');
lab_same('zero_website', $stored($zero['order_id'])['platform'], 'The address of the ZERO website.');

// ---- The same checkout again ----
$again = $checkout(['attribution' => ['campaign' => 'OTHER'] + $full] + $order['body']);
lab_same([$order['order_id'], 'ZERO-0012'], [$again['order_id'], $stored($order['order_id'])['campaign']], 'A repeated checkout is the same order, and what was saved first stays.');
$again = $checkout(['attribution' => $full] + $plain['body']);
lab_same([$plain['order_id'], 'ZERO-0012'], [$again['order_id'], $stored($plain['order_id'])['campaign']], 'A repeated checkout may still bring the campaign link that was missing.');
lab_same(1, (int) $db->query('SELECT COUNT(*) FROM website_order_attribution WHERE order_id = ' . $db->quote($plain['order_id']))->fetchColumn(), 'One row per order.');

// ---- Whatever somebody puts in the link, the order goes through ----
foreach ([null, '', 'text', 5, 1.5, true, [], [1, 2], [[]], ['link' => ''], ['link' => ['x' => 'y'], 'campaign' => null, 'source' => ['a']], ['link' => 'TOOLONGCODE', 'content' => 'only this'], ['at' => $now], ['campaign' => " \t\n "], ['unknown' => 'field']] as $garbage) {
    $order = $checkout(['attribution' => $garbage]);
    lab_same(null, $stored($order['order_id']), 'Nothing worth saving in ' . json_encode($garbage));
}
$order = $checkout(['attribution' => ['link' => 'K7M2QD', 'campaign' => 'zero-0012', 'source' => str_repeat('InstaGram ', 30), 'medium' => "bio\u{0000}\r\nX-Header: 1\u{202e}", 'content' => "<script>alert(1)</script>\u{200b}", 'term' => str_repeat("\u{1f600}", 300),
    'landing' => 'https://evil.example/p/kopi/?email=somebody@example.com#top', 'referrer' => 'HTTPS://L.Instagram.com:443/path?x=1', 'at' => '1e99', 'first_link' => 'k7m2q0', 'first_at' => -5]]);
$row = $stored($order['order_id']);
lab_same(['k7m2qd', 'ZERO-0012', '', null, null], [$row['link_code'], $row['campaign'], $row['first_link'], $row['touched_at'], $row['first_at']], 'Codes in one form, wrong codes and moments left out.');
lab_same([64, 'bio x-header: 1', '<script>alert(1)</script>', 120], [mb_strlen($row['source']), $row['medium'], $row['content'], mb_strlen($row['term'])], 'Cut to size and without control characters.');
lab_same(['/p/kopi/', 'l.instagram.com'], [$row['landing'], $row['referrer']], 'A path and a host name, never a full address with personal details.');
lab_same([null, $now], array_values(array_intersect_key($stored($checkout(['attribution' => ['link' => 'k7m2qd', 'at' => $now + 10 * 86400000, 'first_at' => (string) $now]])['order_id']), ['touched_at' => 1, 'first_at' => 1])), 'A moment in the future is not kept.');
foreach (['content' => 'somebody@example.com', 'term' => 'wa 0812-3456-7890', 'source' => '+62 812 3456 7890', 'medium' => 'a%40example.com', 'landing' => '/u/somebody@example.com/', 'campaign' => '6281234567890'] as $field => $personal) {
    $row = $stored($checkout(['attribution' => ['link' => 'k7m2qd', $field => $personal]])['order_id']);
    lab_same(['k7m2qd', ''], [$row['link_code'], $row[$field]], 'An email address or a phone number is not kept: ' . $personal);
}
foreach (['campaign' => 'diskon 8.8 2026', 'content' => '1794200000000', 'term' => '0812', 'medium' => 'reels-20261108'] as $field => $fine) {
    lab_same($fine, $stored($checkout(['attribution' => ['link' => 'k7m2qd', $field => $fine]])['order_id'])[$field], 'Ordinary numbers stay: ' . $fine);
}
// Bodies that json_encode would never write.
$raw = static function (string $attribution) use ($lab, $db, $stored, &$number): array {
    $body = '{"platform":"zero_website","idempotency_key":"raw-' . ++$number . '","customer":{"name":"Lab \\ud83d\\ude00 Customer","address":"Lab \\\\ud83d 1"},"items":[{"item_key":"lab-item"}],"attribution":' . $attribution . '}';
    $answer = $lab->request('POST', '/api/website-orders/?action=checkout', $body);
    lab_same(201, $answer['status'], 'Checkout with ' . $attribution . ': ' . substr($answer['text'], 0, 300));
    $order = $answer['json']['order']['order_id'];
    lab_same(["Lab \u{1f600} Customer", 'Lab \\ud83d 1'], array_values($db->query('SELECT customer_name, customer_address FROM website_orders WHERE order_id = ' . $db->quote($order))->fetch()), 'The rest of the body stays as it was.');
    return $stored($order);
};
lab_same(null, $raw('{"link":"k7m2qd","at":99999999999999999999999}')['touched_at'], 'A number that is much too large.');
foreach (['\ud83d', '\uDE00', '\ude00\ud83d'] as $half) lab_same("emoji \u{fffd}", mb_substr($raw('{"content":"emoji ' . $half . '","link":"k7m2qd"}')['content'], 0, 7), 'Half an emoji does not stop the checkout: ' . $half);
lab_same("emoji \u{1f600}", $raw('{"content":"emoji \ud83d\ude00","link":"k7m2qd"}')['content'], 'A whole emoji stays.');
foreach (['website-orders', 'zero-commerce'] as $api) {
    $code = (string) file_get_contents(dirname(__DIR__) . '/api/' . $api . '/index.php');
    lab_check(str_contains($code, 'jg_website_json_body('), 'api/' . $api . ' must read its body with jg_website_json_body().');
}

// ---- A problem with the table never stops a checkout ----
$lab->phpErrors();
$db->exec('ALTER TABLE website_order_attribution DROP COLUMN medium');
$order = $checkout(['attribution' => $full]);
lab_same([null, 1], [$stored($order['order_id']), (int) $db->query('SELECT COUNT(*) FROM website_orders WHERE order_id = ' . $db->quote($order['order_id']))->fetchColumn()], 'The order is there, only the campaign link is not.');
$errors = $lab->phpErrors();
lab_check(str_contains($errors, 'The campaign link of website order ' . $order['order_id'] . ' was not saved') && !str_contains($errors, 'Lab Customer'), 'The error log says so, without the customer: ' . $errors);

// ---- The affiliate fields and the traffic kind stay what they were ----
$source = (string) file_get_contents(dirname(__DIR__) . '/website-commerce-bootstrap.php');
foreach (['affiliate_code', 'affiliate_name', 'traffic_kind'] as $word) lab_check(!str_contains($source, $word), 'The order code must not touch ' . $word . '.');
// The checkout with online payment hands the whole body over, so it brings the campaign link too.
lab_check(preg_match('/\$orderPayload = \$payload;.{0,900}jg_website_create_order\(\$pdo, \$skuPdo, \$orderPayload\)/s', (string) file_get_contents(dirname(__DIR__) . '/zero-commerce-bootstrap.php')) === 1, 'The online checkout must pass on the attribution.');

$errors = $lab->phpErrors();
lab_check(!preg_match('/PHP (Warning|Notice|Fatal|Deprecated)/', $errors), "Unexpected PHP messages:\n" . $errors);
echo "marketing-attribution-test: ok\n";
