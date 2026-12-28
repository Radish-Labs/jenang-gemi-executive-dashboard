<?php
declare(strict_types=1);

/*
 * Online payment from start to end, for real: the PHP web server, a private MariaDB and the stand-in for DOKU and Biteship, all on this
 * computer. Needs MariaDB (mariadbd, mariadb-install-db) and takes about a minute:
 *
 *   php tests/zero-doku-run-test.php            all cases
 *   php tests/zero-doku-run-test.php --keep     and then keep everything running to click through (Ctrl+C stops it)
 *
 * The code is copied to a temporary folder first, without config.local.php, config.runtime.php or any other *.local.php, so that no real
 * setting can be used. Everything in the databases is made up.
 */

// This folder may end up on a web server. Nothing here is for visitors.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
foreach (['mariadbd', 'mariadb-install-db', 'curl_multi_init'] as $needed) {
    if ($needed === 'curl_multi_init' ? !function_exists($needed) : trim((string) shell_exec('command -v ' . $needed)) === '') {
        echo "Skipped: $needed is not installed\n";
        exit(0);
    }
}

// --------------------------------------------------------------------------------------------------------------- the world

// Not sys_get_temp_dir(): PHP remembers its first answer, and everything after this belongs inside the folder.
$home = rtrim((string) getenv('TMPDIR') ?: '/tmp', '/') . '/zero-doku-run-' . getmypid();
foreach (['copy', 'tmp', 'log', 'stand-in'] as $folder) mkdir("$home/$folder", 0775, true);
$copy = "$home/copy";
$running = [];
$stop = static function () use (&$running, $home): void {
    foreach (array_reverse($running) as $process) proc_terminate($process);
    foreach ($running as $process) proc_close($process);
    $running = [];
    if (str_contains($home, '/zero-doku-run-')) exec('rm -rf ' . escapeshellarg($home));
};
register_shutdown_function($stop);

$files = array_filter(explode("\n", (string) shell_exec('cd ' . escapeshellarg($root) . ' && git ls-files --cached --others --exclude-standard')));
foreach ($files as $file) {
    if (preg_match('~(^|/)([^/]*\.local\.php|config\.runtime\.php|\.env[^/]*)$~', $file) || !is_file("$root/$file")) continue;
    if (preg_match('~\.(png|jpe?g|webp|gif|mp4|pdf|woff2?|ico|svg)$~', $file)) continue;
    @mkdir(dirname("$copy/$file"), 0775, true);
    copy("$root/$file", "$copy/$file");
}
if (is_file("$copy/config.local.php") || is_file("$copy/config.runtime.php")) exit("Real settings were copied, stopping.\n");

$freePort = static function () use (&$lastPort): int {
    for ($port = ($lastPort ?? (int) (getenv('ZERO_RUN_PORT') ?: 4940)) + 1; ; $port++) {
        $socket = @stream_socket_server("tcp://127.0.0.1:$port");
        if ($socket === false) continue;
        fclose($socket);
        return $lastPort = $port;
    }
};
$start = static function (string $name, array $command, ?array $env = null) use (&$running, $home) {
    $log = ['file', "$home/log/$name.log", 'a'];
    return $running[$name] = proc_open($command, [['file', '/dev/null', 'r'], $log, $log], $pipes, $home, $env);
};
$until = static function (string $what, callable $check): void {
    for ($i = 0; $i < 300; $i++) {
        try {
            if ($check()) return;
        } catch (Throwable) {
        }
        usleep(200000);
    }
    throw new RuntimeException("$what did not start");
};

$db = $freePort();
$asRoot = posix_geteuid() === 0 ? ['--user=root'] : [];
exec('mariadb-install-db --no-defaults --auth-root-authentication-method=normal --skip-test-db ' . implode(' ', $asRoot) . ' --datadir=' . escapeshellarg("$home/db") . ' > /dev/null 2>&1');
$start('database', ['mariadbd', '--no-defaults', ...$asRoot, "--datadir=$home/db", "--socket=$home/m.sock", "--port=$db", '--bind-address=127.0.0.1', '--innodb-flush-log-at-trx-commit=0']);
$until('The database', static fn (): bool => (bool) new PDO("mysql:unix_socket=$home/m.sock", 'root', ''));
$boss = new PDO("mysql:unix_socket=$home/m.sock", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['run_exec', 'run_sku', 'run_partner'] as $name) $boss->exec("CREATE DATABASE $name CHARACTER SET utf8mb4");
$boss->exec("CREATE USER 'run'@'127.0.0.1' IDENTIFIED BY 'run'");
$boss->exec("GRANT ALL ON `run\\_%`.* TO 'run'@'127.0.0.1'");

$standIn = $freePort();
$closed = 'http://127.0.0.1:1';
$env = [
    'PATH' => (string) getenv('PATH'), 'HOME' => $home, 'TMPDIR' => "$home/tmp", 'PHP_CLI_SERVER_WORKERS' => '6',
    'http_proxy' => $closed, 'https_proxy' => $closed, 'HTTP_PROXY' => $closed, 'HTTPS_PROXY' => $closed, 'no_proxy' => '127.0.0.1,localhost',
    'JG_API_INGEST_BASE_URL' => $closed, 'JG_MARKETPLACE_API_BASE_URL' => $closed, 'JG_API_INGEST_SETUP_TOKEN' => 'run', 'JG_STORE_OPS_BASE_URL' => $closed,
    'JG_STORE_OPS_WEBSITE_TOKEN' => 'run', 'JG_PRIMARY_SITE_URL' => $closed, 'JG_ANALYTICS_BASE_URL' => $closed, 'JG_PARTNER_PORTAL_URL' => $closed,
    'JG_ZERO_COMMERCE_ENABLED' => 'true', 'JG_ZERO_COMMERCE_MODE' => 'sandbox', 'JG_ZERO_COMMERCE_SIGNING_SECRET' => str_repeat('run-secret-', 4),
    'JG_ZERO_PUBLIC_SITE_URL' => 'http://127.0.0.1:' . $standIn . '/shop', 'JG_ZERO_PAYMENT_PROVIDER' => 'doku', 'JG_ZERO_PAYMENT_HELD_BY' => 'EZkart',
    'JG_DOKU_CLIENT_ID' => 'TEST-SHOP', 'JG_DOKU_SECRET_KEY' => 'test-secret-of-the-stand-in', 'JG_DOKU_TEST_URL' => "http://127.0.0.1:$standIn",
    'JG_DUITKU_MERCHANT_CODE' => 'TESTDUITKU', 'JG_DUITKU_MERCHANT_KEY' => 'test', 'JG_BITESHIP_API_TOKEN' => 'biteship_test.run', 'JG_BITESHIP_TEST_URL' => "http://127.0.0.1:$standIn",
    'JG_BITESHIP_WEBHOOK_SECRET' => 'run-hook', 'JG_BITESHIP_ORIGIN_AREA_ID' => 'TESTAREA1', 'JG_BITESHIP_ORIGIN_CONTACT_NAME' => 'Test Pickup',
    'JG_BITESHIP_ORIGIN_CONTACT_PHONE' => '081200000000', 'JG_BITESHIP_ORIGIN_ADDRESS' => 'Test address 1',
];
foreach (['JG_DB' => 'run_exec', 'JG_SKU_DB' => 'run_sku', 'JG_PARTNER_DB' => 'run_partner'] as $prefix => $name) {
    $env += ["{$prefix}_HOST" => '127.0.0.1', "{$prefix}_PORT" => (string) $db, "{$prefix}_NAME" => $name, "{$prefix}_USER" => 'run', "{$prefix}_PASSWORD" => 'run'];
}
$start('stand-in', ['php', '-S', "127.0.0.1:$standIn", "$copy/tests/fixtures/fake-payment-company.php"], [
    'PATH' => $env['PATH'], 'PHP_CLI_SERVER_WORKERS' => '12', 'FAKE_PAYMENT_HOME' => "$home/stand-in", 'FAKE_DOKU_CLIENT_ID' => $env['JG_DOKU_CLIENT_ID'], 'FAKE_DOKU_SECRET' => $env['JG_DOKU_SECRET_KEY'],
]);
/** Executive with these settings. All of them share the databases, the way one installation has other settings the next day. */
$executive = static function (string $name, array $more = []) use ($start, $freePort, $env, $copy, $home, $until): string {
    $port = $freePort();
    $url = "http://127.0.0.1:$port";
    $ini = ['-d', 'variables_order=EGPCS', '-d', "sys_temp_dir=$home/tmp", '-d', "session.save_path=$home/tmp", '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', "error_log=$home/log/$name-errors.log"];
    $start($name, ['php', ...$ini, '-S', "127.0.0.1:$port", '-t', $copy], $more + ['JG_ZERO_COMMERCE_API_URL' => "$url/api/zero-commerce/"] + $env);
    $until("Executive ($name)", static fn (): bool => @fsockopen('127.0.0.1', $port) !== false);
    return $url;
};

foreach ($env as $key => $value) putenv("$key=$value");
require "$copy/zero-payments-bootstrap.php";
require "$copy/storefront-catalog-read.php";
run_seed(jg_sku_db());
$pdo = analyticsDb();
jg_zero_payments_ensure_schema($pdo);

$counts = $executive('counts', ['JG_ZERO_TEST_PAYMENTS_COUNT' => 'true']);   // a test installation: test payments behave like real ones
$tests = $executive('tests');                                                  // sandbox on the real installation: they do not count
$duitku = $executive('duitku', ['JG_ZERO_PAYMENT_PROVIDER' => 'duitku', 'JG_ZERO_TEST_PAYMENTS_COUNT' => 'true']);
$noKeys = $executive('no-keys', ['JG_ZERO_PAYMENT_PROVIDER' => 'duitku', 'JG_DOKU_CLIENT_ID' => '', 'JG_DOKU_SECRET_KEY' => '']);
$wrong = $executive('wrong', ['JG_ZERO_COMMERCE_MODE' => 'production', 'JG_BITESHIP_API_TOKEN' => 'biteship_live.run']);   // live, with the addresses of the stand-in still set
$closedShop = $executive('closed', ['JG_ZERO_COMMERCE_ENABLED' => 'false', 'JG_ZERO_TEST_PAYMENTS_COUNT' => 'true']);
run_http('GET', "$counts/api/zero-store/?action=catalog");
$boss->exec("UPDATE run_sku.zero_store_items SET is_active = 1, price_source = 'website', site_price = CASE product_slug WHEN 'syrup' THEN 45000 ELSE 39000 END");

// --------------------------------------------------------------------------------------------------------------- helpers

function run_seed(PDO $pdo): void
{
    $now = gmdate('Y-m-d H:i:s');
    $add = static fn (string $table, array $row) => $pdo->prepare('INSERT IGNORE INTO ' . $table . ' (' . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
    foreach ([['zero', 'ZERO', '01'], ['zfit', 'ZFIT', '06']] as [$id, $name, $code]) $add('sku_brands', ['id' => $id, 'name' => $name, 'code' => $code, 'created_at' => $now]);
    $add('sku_units', ['id' => 'ml', 'name' => 'ml', 'code' => '01', 'created_at' => $now]);
    foreach ([['syrup', 'zero', '01'], ['drops', 'zero', '02'], ['maple-topping', 'zero', '06'], ['fiber-syrup', 'zfit', '05'], ['acvs', 'zfit', '07']] as [$id, $brand, $code]) {
        $add('sku_products', ['id' => $id, 'brand_id' => $brand, 'name' => ucwords(str_replace('-', ' ', $id)), 'code' => $code, 'created_at' => $now]);
    }
    $sku = static function (string $code, string $brand, float $volume, string $product, string $flavor) use ($add, $now): void {
        $id = $brand . '-' . substr($code, 8, 2);
        $add('sku_flavors', ['id' => $id, 'brand_id' => $brand, 'name' => $flavor . ' ' . substr($code, 8, 2), 'code' => substr($code, 8, 2), 'created_at' => $now]);
        $add('sku_skus', ['sku' => $code, 'tag' => 'RUN-' . $code, 'brand_id' => $brand, 'unit_id' => 'ml', 'volume' => $volume, 'astra' => $volume, 'astra_weight_grams' => (int) max(50, $volume), 'flavor_id' => $id,
            'product_id' => $product, 'starting_stock' => 5000, 'current_stock' => 5000, 'stock_trigger' => 10, 'cogs' => 12000, 'sale_price' => 0, 'created_at' => $now, 'updated_at' => $now]);
    };
    foreach (zero_store_explicit_sku_links() as $key => $code) {
        [$product, $flavor] = explode(':', $key);
        $sku((string) $code, str_starts_with((string) $code, '06') ? 'zfit' : 'zero', ((int) substr((string) $code, 4, 4)) / 10, $product, ucwords(str_replace('-', ' ', $flavor)));
    }
    $sku('060125000907', 'zfit', 250, 'acvs', 'Apple');
    $sku('060110000907', 'zfit', 100, 'acvs', 'Apple');
}

/** @return array{0:int,1:array,2:string} status, decoded answer, Location */
function run_http(string $method, string $url, array|string|null $body = null, array $headers = []): array
{
    return run_together([[$method, $url, $body, $headers]])[0];
}

/** All requests at the same moment. */
function run_together(array $requests): array
{
    $multi = curl_multi_init();
    $handles = [];
    foreach ($requests as [$method, $url, $body, $headers]) {
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 90, CURLOPT_NOPROXY => '*', CURLOPT_FOLLOWLOCATION => false]);
        if (is_array($body)) {
            $body = json_encode($body, JSON_UNESCAPED_SLASHES);
            $headers[] = 'Content-Type: application/json';
        }
        if ($body !== null) curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        curl_multi_add_handle($multi, $curl);
        $handles[] = $curl;
    }
    do {
        curl_multi_exec($multi, $active);
        curl_multi_select($multi, 0.2);
    } while ($active);
    return array_map(static function (CurlHandle $curl): array {
        $raw = (string) curl_multi_getcontent($curl);
        $head = substr($raw, 0, (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE));
        return [
            (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
            json_decode(substr($raw, strlen($head)), true) ?: [],
            preg_match('/^Location: (\S+)/mi', $head, $match) === 1 ? $match[1] : '',
        ];
    }, $handles);
}

$failures = 0;
$expect = static function (mixed $wanted, mixed $found, string $what) use (&$failures): void {
    if ($wanted === $found) return;
    $failures++;
    echo "   WRONG  $what\n          expected " . json_encode($wanted) . "\n          got      " . json_encode($found) . "\n";
};
$case = static function (string $title): void {
    echo "- $title\n";
};
$behave = static fn (array $behaviour) => file_put_contents("$home/stand-in/behaviour.json", json_encode($behaviour));
$one = static function (string $sql, array $values = []) use ($pdo): mixed {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($values);
    return $stmt->fetchColumn();
};
$row = static function (string $sql, array $values = []) use ($pdo): array {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($values);
    return $stmt->fetch() ?: [];
};
$column = static function (string $sql, array $values = []) use ($pdo): array {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($values);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
};
$api = static fn (string $base, string $method, string $action, ?array $body = null, string $more = '', array $headers = []): array
    => run_http($method, "$base/api/zero-commerce/?action=$action$more", $body, ['Origin: https://zerofoods.id', ...$headers]);

$items = [['item_key' => 'syrup:vanilla:250ml', 'sku' => '', 'quantity' => 2], ['item_key' => 'drops:vanilla:30ml', 'sku' => '', 'quantity' => 1]];
$items = array_values(array_filter($items, static fn (array $item): bool => (bool) (jg_sku_db()->query('SELECT 1 FROM zero_store_items WHERE item_key = ' . jg_sku_db()->quote($item['item_key']))->fetchColumn())));
$request = static function (string $base, array $change = []) use ($api, $items): array {
    [, $rates] = $api($base, 'POST', 'rates', ['voucher_code' => '', 'items' => $change['items'] ?? $items, 'destination_area_id' => 'TESTAREA2', 'destination_area_name' => 'Gambir, Jakarta Pusat', 'destination_postal_code' => '10110']);
    return array_replace_recursive([
        'idempotency_key' => 'run-' . bin2hex(random_bytes(12)), 'public_token' => bin2hex(random_bytes(20)), 'quote_token' => $rates['rates'][0]['quote_token'] ?? '', 'voucher_code' => '', 'items' => $items,
        'customer' => ['name' => 'Siti Contoh', 'phone' => '0812 0000 0001', 'email' => 'siti@example.invalid', 'address' => 'Jalan Contoh 5'],
    ], array_diff_key($change, ['items' => 1])) + [];
};
/** A new order with an open page. @return array{order:string,token:string,url:string,total:int,body:array} */
$buy = static function (string $base) use ($request, $api): array {
    $body = $request($base);
    [$status, $answer] = $api($base, 'POST', 'checkout', $body);
    if ($status !== 201) throw new RuntimeException("checkout answered $status: " . json_encode($answer));
    return ['order' => $answer['checkout']['order_id'], 'token' => $body['public_token'], 'url' => $answer['checkout']['payment_url'], 'total' => $answer['checkout']['payment_total'], 'body' => $body, 'answer' => $answer['checkout']];
};
$status = static function (string $base, array $order) use ($api): array {
    [$code, $answer] = $api($base, 'GET', 'status', null, '&order=' . $order['order'] . '&token=' . $order['token']);
    return $code === 200 ? $answer['order'] : ['http' => $code] + $answer;
};
$press = static fn (string $url, string $button, array $more = []): array => run_http('POST', $url, http_build_query(['do' => $button] + $more));
/** A message as DOKU would send it, without the stand-in. $change can spoil it. */
$message = static function (string $base, string $invoice, string $state, int|string $amount, array $change = []) use ($env): array {
    $body = json_encode(($change['body'] ?? []) + ['order' => ['invoice_number' => $invoice, 'amount' => $amount], 'transaction' => ['status' => $state, 'date' => gmdate('Y-m-d\TH:i:s\Z')], 'channel' => ['id' => 'QRIS']]);
    $id = $change['id'] ?? bin2hex(random_bytes(10));
    $time = gmdate('Y-m-d\TH:i:s\Z');
    $client = $change['client'] ?? $env['JG_DOKU_CLIENT_ID'];
    $text = "Client-Id:$client\nRequest-Id:$id\nRequest-Timestamp:$time\nRequest-Target:" . ($change['path'] ?? '/api/zero-commerce/doku/') . "\nDigest:" . base64_encode(hash('sha256', $change['signed'] ?? $body, true));
    $signature = 'HMACSHA256=' . base64_encode(hash_hmac('sha256', $text, $change['secret'] ?? $env['JG_DOKU_SECRET_KEY'], true));
    $headers = ['Content-Type: application/json', "Client-Id: $client", "Request-Id: $id", "Request-Timestamp: $time"];
    if (!($change['unsigned'] ?? false)) $headers[] = "Signature: $signature";
    return ['POST', "$base/api/zero-commerce/doku/", $body, $headers];
};
$send = static fn (array $prepared): array => run_http(...$prepared);
$outcomes = static fn (string $order): array => $column('SELECT outcome FROM zero_payment_events WHERE order_id = ? ORDER BY id', [$order]);
$states = static fn (string $order): array => $column('SELECT state FROM zero_payment_attempts WHERE order_id = ? ORDER BY attempt_no', [$order]);
$isPaid = static fn (string $order): bool => $one('SELECT paid_at FROM website_orders WHERE order_id = ?', [$order]) > '';
$courierCalls = static fn (string $order): int => count(array_filter(file("$home/stand-in/requests.log") ?: [], static fn (string $line): bool => str_contains($line, '"path":"/v1/orders"') && str_contains($line, '"reference_id":"' . $order . '"')));
$courierOrder = static fn (string $order): string => (string) $one('SELECT c.biteship_order_id FROM zero_commerce_orders c JOIN website_orders o ON o.id = c.website_order_id WHERE o.order_id = ?', [$order]);
$shipped = static function (string $order, bool $wanted = true) use ($courierOrder): bool {
    // The courier is booked after the answer, so it can take a moment.
    for ($i = 0; $i < ($wanted ? 100 : 8); $i++) {
        if ($courierOrder($order) !== '') return true;
        usleep(150000);
    }
    return false;
};
/** As if this page had run out some time ago, on our side and at DOKU. */
$letTimePass = static function (string $invoice, int $minutes) use ($pdo, $home): void {
    $pdo->prepare('UPDATE zero_payment_attempts SET created_at = created_at - INTERVAL ? MINUTE, expires_at = expires_at - INTERVAL ? MINUTE, last_checked_at = last_checked_at - INTERVAL ? MINUTE WHERE invoice_number = ?')->execute([$minutes, $minutes, $minutes, $invoice]);
    $file = "$home/stand-in/payments/$invoice.json";
    $payment = json_decode((string) @file_get_contents($file), true);
    if ($payment) file_put_contents($file, json_encode(['expires' => $payment['expires'] - $minutes * 60] + $payment));
};
$again = static fn (string $base, array $order): array => $api($base, 'POST', 'pay_again', ['order' => $order['order'], 'token' => $order['token']]);

// ----------------------------------------------------------------------------------------------------------------- cases

$behave([]);
$case('what the website is told before the checkout');
$expect([200, ['ok' => true, 'provider' => 'doku', 'paid_through' => 'EZkart', 'mode' => 'sandbox', 'enabled' => true]], array_slice($api($counts, 'GET', 'options'), 0, 2), 'options');
$expect(false, $api($closedShop, 'GET', 'options')[1]['enabled'], 'options while the checkout is switched off');
$expect(['duitku', ''], array_values(array_intersect_key($api($duitku, 'GET', 'options')[1], ['provider' => 1, 'paid_through' => 1])), 'options with Duitku');
$expect(403, run_http('GET', "$counts/api/zero-commerce/?action=options", null, ['Origin: https://example.com'])[0], 'another website may not ask');

$case('a wrong setting closes the checkout, and customers do not read about settings');
$orders = $one('SELECT COUNT(*) FROM website_orders');
$expect([200, false], [($answer = $api($wrong, 'GET', 'options'))[0], $answer[1]['enabled'] ?? null], 'options');
$expect([500, ['ok' => false, 'error' => 'ZERO commerce service is unavailable.']], array_slice($api($wrong, 'GET', 'areas', null, '&q=Jakarta'), 0, 2), 'delivery areas');
$expect([503, ['ok' => false, 'error' => 'The payment page could not be opened. Please try again in a moment.', 'code' => 'payment_unavailable', 'start_again' => false]], array_slice($api($wrong, 'POST', 'checkout', ['idempotency_key' => 'x']), 0, 2), 'checkout');
$expect($orders, $one('SELECT COUNT(*) FROM website_orders'), 'no order was made');

$case('checkout opens a payment page');
$order = $buy($counts);
$expect(['doku', 'EZkart', 'waiting', 'sandbox'], [$order['answer']['provider'], $order['answer']['paid_through'], $order['answer']['state'], $order['answer']['mode']], 'the answer of the checkout');
$expect(['open'], $states($order['order']), 'one page');
$expect(['doku', 'sandbox', '', 'PENDING', null, null], array_values($row('SELECT c.payment_provider, c.payment_mode, c.payment_held_by, c.payment_status, c.payment_fee, c.paid_at FROM zero_commerce_orders c JOIN website_orders o ON o.id = c.website_order_id WHERE o.order_id = ?', [$order['order']])), 'the order before the payment');
$sent = json_decode((string) file_get_contents("$home/stand-in/payments/{$order['order']}.json"), true)['request'];
$expect([$order['total'], 'ID', true, "$counts/api/zero-commerce/doku/", 60], [$sent['order']['amount'], $sent['order']['language'], $sent['order']['auto_redirect'], $sent['additional_info']['override_notification_url'], $sent['payment']['payment_due_date']], 'what DOKU was asked for');
$expect("{$env['JG_ZERO_PUBLIC_SITE_URL']}/payment-status?order={$order['order']}&token={$order['token']}", $sent['order']['callback_url'], 'the way back');
$expect(['name' => 'Siti Contoh', 'email' => 'siti@example.invalid', 'phone' => '6281200000001'], $sent['customer'], 'the customer, without the address');
$seen = $status($counts, $order);
$expect(['waiting', $order['url'], false, 'EZkart', null], [$seen['state'], $seen['payment_url'], $seen['can_pay_again'], $seen['paid_through'], $seen['paid_at']], 'the status while waiting');
$expect(true, abs(strtotime($seen['expires_at']) - time() - 3600) < 60, 'the page closes in an hour');
$expect(422, $api($counts, 'GET', 'status', null, "&order={$order['order']}&token=" . str_repeat('x', 40))[0], 'a wrong token shows nothing');

$case('pay');
$expect([303, $sent['order']['callback_url']], [($pressed = $press($order['url'], 'pay'))[0], $pressed[2]], 'the customer goes back to the shop');
$expect([true, ['paid'], ['paid']], [$isPaid($order['order']), $states($order['order']), $outcomes($order['order'])], 'the order is paid');
$paidRow = $row('SELECT c.payment_status, c.payment_held_by, c.payment_channel, c.payment_mode, c.payment_fee, c.payment_transfer_id, c.paid_at IS NOT NULL AS has_date, o.status FROM zero_commerce_orders c JOIN website_orders o ON o.id = c.website_order_id WHERE o.order_id = ?', [$order['order']]);
$expect(['PAID', 'EZkart', 'VIRTUAL_ACCOUNT_BCA', 'sandbox', null, null, 1, 'PAID_MANUAL_ERA'], array_values($paidRow), 'the order after the payment');
$expect([true, 1], [$shipped($order['order']), $courierCalls($order['order'])], 'one courier');
$seen = $status($counts, $order);
$expect(['paid', '', false, 'PAID', null], [$seen['state'], $seen['payment_url'], $seen['can_pay_again'], $seen['payment_status'], $seen['expires_at']], 'the status after paying');
$expect(true, $seen['paid_at'] !== null && $seen['waybill_id'] !== '', 'day of payment and waybill');
$kept = json_decode((string) $one('SELECT payload_json FROM zero_payment_events WHERE order_id = ?', [$order['order']]), true);
$expect(['invoice_number', 'status', 'amount', 'service', 'channel', 'acquirer', 'date'], array_keys($kept), 'nothing personal is kept');

$case('the same payment again, and other messages after it');
$repeat = $message($counts, $order['order'], 'SUCCESS', $order['total'], ['id' => 'same-message']);
$expect([200, 200], [$send($repeat)[0], $send($repeat)[0]], 'repeats are accepted');
$expect(['paid', 'already_paid'], $outcomes($order['order']), 'one row per distinct message');
$send($message($counts, $order['order'], 'FAILED', $order['total']));
$send($message($counts, $order['order'], 'EXPIRED', $order['total']));
$expect(['paid', 'already_paid', 'ignored', 'ignored'], $outcomes($order['order']), 'failed and expired after paid change nothing');
$expect([true, ['paid'], 1], [$isPaid($order['order']), $states($order['order']), $courierCalls($order['order'])], 'still paid, still one courier');
$expect('order_paid', $again($counts, $order)[1]['code'] ?? '', 'a paid order cannot be paid again');
$expect("{$env['JG_ZERO_PUBLIC_SITE_URL']}/payment-status?order={$order['order']}&token={$order['token']}", $api($counts, 'POST', 'checkout', $order['body'])[1]['checkout']['payment_url'] ?? '', 'the same checkout again leads to the status page');
$send($message($counts, $order['order'], 'REFUNDED', $order['total']));
$expect([1, true], [$one('SELECT needs_attention FROM zero_payment_events WHERE order_id = ? AND outcome = "refund_reported"', [$order['order']]), $isPaid($order['order'])], 'a refund waits for a person');

$case('messages that are not from DOKU');
$order = $buy($counts);
$before = $one('SELECT COUNT(*) FROM zero_payment_events');
foreach ([
    'another secret' => ['secret' => 'guess'], 'another client id' => ['client' => 'SOMEBODY-ELSE'], 'no signature' => ['unsigned' => true], 'changed after signing' => ['signed' => '{}'], 'signed for another address' => ['path' => '/api/other/'],
] as $what => $change) $expect([401, ['ok' => false]], array_slice($send($message($counts, $order['order'], 'SUCCESS', $order['total'], $change)), 0, 2), $what);
$expect(405, run_http('GET', "$counts/api/zero-commerce/doku/")[0], 'reading the address');
$expect([$before, false, ['open']], [$one('SELECT COUNT(*) FROM zero_payment_events'), $isPaid($order['order']), $states($order['order'])], 'nothing happened');

$case('EZkart\'s own payment reaches our address');
$expect([200, ['ok' => true]], array_slice($send($message($counts, 'EZ-2026-000123', 'SUCCESS', 125000)), 0, 2), 'accepted');
$expect(['not_ours', 0, ''], array_values($row('SELECT outcome, needs_attention, order_id FROM zero_payment_events WHERE invoice_number = "EZ-2026-000123"')), 'nothing touched');

$case('failed, then paid');
$press($order['url'], 'fail');
$seen = $status($counts, $order);
$expect(['failed', $order['url'], true, 'PENDING'], [$seen['state'], $seen['payment_url'], $seen['can_pay_again'], $seen['payment_status']], 'the customer can try again');
$press($order['url'], 'pay');
$expect([true, ['failed', 'paid'], ['paid']], [$isPaid($order['order']), $outcomes($order['order']), $states($order['order'])], 'paid on the same page');

$case('failed, then paid on the same page, and the message did not arrive');
$order = $buy($counts);
$press($order['url'], 'fail');
$press($order['url'], 'pay', ['quiet' => 1]);
$expect('failed', $status($counts, $order)['state'], 'we only know that it failed');
$letTimePass($order['order'], 2);
$expect(['paid', true], [$status($counts, $order)['state'], $shipped($order['order'])], 'the status page asks and finds the payment');

$case('failed, then a new page');
$order = $buy($counts);
$press($order['url'], 'fail');
[$code, $answer] = $again($counts, $order);
$expect([200, true, ['failed', 'open']], [$code, ($answer['checkout']['payment_url'] ?? '') !== $order['url'], $states($order['order'])], 'a new page');
$expect(['order_id', 'payment_url', 'payment_total', 'mode', 'expires_at'], array_keys($answer['checkout'] ?? []), 'the fields of pay_again');
$expect($answer['checkout']['payment_url'] ?? '', $again($counts, $order)[1]['checkout']['payment_url'] ?? null, 'asking again gives the same open page');

$case('paid on the first page after a second one was opened, and the message did not arrive');
$twoPages = static function () use ($buy, $press, $again, $counts, $letTimePass): array {
    $order = $buy($counts);
    $press($order['url'], 'fail');
    $order['second'] = $again($counts, $order)[1]['checkout']['payment_url'] ?? '';
    $press($order['url'], 'pay', ['quiet' => 1]);
    return $order;
};
$order = $twoPages();
$seen = [];
for ($minute = 1; $minute <= 2; $minute++) {
    foreach (['', '-2'] as $page) $letTimePass($order['order'] . $page, 1);
    $seen[] = $status($counts, $order)['state'];
}
$expect([true, 'paid', ['paid', 'open']], [in_array('paid', $seen, true), end($seen), $states($order['order'])], 'the status page asks about both pages in turn');
$order = $twoPages();
$behave(['status' => 'broken']);
$expect('cannot_check', $again($counts, $order)[1]['code'] ?? '', 'DOKU does not answer: no other page before we know');
$behave([]);
$expect(['order_paid', true], [$again($counts, $order)[1]['code'] ?? '', $isPaid($order['order'])], '"pay again" asks about both pages');

$case('a different amount');
$order = $buy($counts);
$press($order['url'], 'pay_other');
$expect([false, ['amount_differs'], ['amount_differs'], 1], [$isPaid($order['order']), $outcomes($order['order']), $states($order['order']), (int) $one('SELECT needs_attention FROM zero_payment_events WHERE order_id = ?', [$order['order']])], 'not paid, a person has to look');
$seen = $status($counts, $order);
$expect(['waiting', '', false, true], [$seen['state'], $seen['payment_url'], $seen['can_pay_again'], $seen['needs_help']], 'the customer is not asked to pay again');
$expect(['needs_help', 'needs_help'], [$again($counts, $order)[1]['code'] ?? '', $api($counts, 'POST', 'checkout', $order['body'])[1]['code'] ?? ''], 'and gets no new page');
jg_zero_payments_resolve($pdo, (int) $one('SELECT id FROM zero_payment_events WHERE order_id = ?', [$order['order']]), 'EZkart paid it back');
$seen = $status($counts, $order);
$expect(['expired', true, false], [$seen['state'], $seen['can_pay_again'], $seen['needs_help']], 'after "Done" the customer may pay again');
$press($again($counts, $order)[1]['checkout']['payment_url'] ?? '', 'pay');
$expect([true, ['settled', 'paid']], [$isPaid($order['order']), $states($order['order'])], 'and does');

$case('ran out, then paid again, then the first page is paid as well');
$order = $buy($counts);
$letTimePass($order['order'], 70);
$seen = $status($counts, $order);
$expect(['expired', '', true, ['expired']], [$seen['state'], $seen['payment_url'], $seen['can_pay_again'], $states($order['order'])], 'ran out');
[, $answer] = $again($counts, $order);
$expect("{$order['order']}-2", json_decode((string) @file_get_contents("$home/stand-in/payments/{$order['order']}-2.json"), true)['invoice'] ?? '', 'the second number');
$press($answer['checkout']['payment_url'], 'pay');
$expect([true, ['expired', 'paid']], [$isPaid($order['order']), $states($order['order'])], 'paid on the second page');
$send($message($counts, $order['order'], 'SUCCESS', $order['total']));
$expect([['paid', 'paid_twice'], ['paid', 'paid'], 1], [$outcomes($order['order']), $states($order['order']), (int) $one('SELECT needs_attention FROM zero_payment_events WHERE order_id = ? AND outcome = "paid_twice"', [$order['order']])], 'the first page was paid too: a person has to look');
$expect([true, 1], [$shipped($order['order']), $courierCalls($order['order'])], 'one courier');

$case('paid at the last moment, and the message did not arrive');
$order = $buy($counts);
$press($order['url'], 'pay', ['quiet' => 1]);
$letTimePass($order['order'], 70);
$expect(['order_paid', true, ['paid']], [$again($counts, $order)[1]['code'] ?? '', $isPaid($order['order']), $outcomes($order['order'])], 'asked before opening a second page, so nobody pays twice');
$expect([true, 1], [$shipped($order['order']), $courierCalls($order['order'])], 'and the courier is booked');

$case('the status page asks DOKU itself, at most once a minute');
$order = $buy($counts);
$asked = static fn (): int => count(array_filter(file("$home/stand-in/requests.log") ?: [], static fn (string $line): bool => str_contains($line, '"path":"/orders/v1/status/' . $order['order'] . '"')));
$press($order['url'], 'pay', ['quiet' => 1]);
$expect(['waiting', 0], [$status($counts, $order)['state'], $asked()], 'not in the first minute');
$letTimePass($order['order'], 2);
$behave(['status' => 'broken']);
$expect(['waiting', 'waiting', 1], [$status($counts, $order)['state'], $status($counts, $order)['state'], $asked()], 'DOKU does not answer: still waiting, asked once');
$behave([]);
$letTimePass($order['order'], 2);
$many = run_together(array_fill(0, 5, ['GET', "$counts/api/zero-commerce/?action=status&order={$order['order']}&token={$order['token']}", null, []]));
$expect([2, true, 'paid'], [$asked(), $isPaid($order['order']), $status($counts, $order)['state']], 'five open tabs ask once and find the payment');
$expect([true, 1, 'status'], [$shipped($order['order']), $courierCalls($order['order']), $one('SELECT source FROM zero_payment_events WHERE order_id = ?', [$order['order']])], 'the courier is booked once');
$order = $buy($counts);
$press($order['url'], 'pay', ['quiet' => 1]);
$letTimePass($order['order'], 2);
$behave(['courier' => 'slow']);
$expect(['paid', ''], [$status($counts, $order)['state'], $courierOrder($order['order'])], 'the customer does not wait for the courier company');
$behave([]);
$expect(true, $shipped($order['order']), 'which is asked after the answer');

$case('the server stops after the money was saved and before the order is marked as paid');
/** Everything up to that moment, and nothing after it. */
$stopHalfWay = static function (array $order) use ($pdo, $press, $isPaid, $expect, $row): void {
    $press($order['url'], 'pay', ['quiet' => 1]);
    putenv('JG_ZERO_TEST_PAYMENTS_COUNT=true');
    jg_zero_doku_apply_locked($pdo, jg_zero_doku_ask($order['order'])['message'], 'status', 'status', $order['order']);
    putenv('JG_ZERO_TEST_PAYMENTS_COUNT');
    $pdo->prepare('UPDATE zero_payment_events SET received_at = received_at - INTERVAL 1 MINUTE WHERE order_id = ?')->execute([$order['order']]);
    $expect([false, 'PAID'], [$isPaid($order['order']), $row('SELECT c.payment_status FROM zero_commerce_orders c JOIN website_orders o ON o.id = c.website_order_id WHERE o.order_id = ?', [$order['order']])['payment_status']], 'the money is saved, the order still looks unpaid');
};
$openItems = static fn (string $order): array => $column('SELECT outcome FROM zero_payment_events WHERE order_id = ? AND needs_attention = 1 AND resolved_at IS NULL', [$order]);
$order = $buy($counts);
$stopHalfWay($order);
$expect(['paid', true, true, 1, []], [$status($counts, $order)['state'], $isPaid($order['order']), $shipped($order['order']), $courierCalls($order['order']), $openItems($order['order'])], 'the status page finishes it');
$order = $buy($counts);
$stopHalfWay($order);
$expect(['paid'], $openItems($order['order']), 'until then it is marked as unfinished');
jg_zero_doku_finish_payments($pdo);
$expect([true, []], [$isPaid($order['order']), $openItems($order['order'])], 'the page Online payments finishes it');
$order = $buy($counts);
$stopHalfWay($order);
$expect([200, true, true], [$send($message($counts, $order['order'], 'SUCCESS', $order['total']))[0], $isPaid($order['order']), $shipped($order['order'])], 'DOKU\'s next message finishes it');
$order = $buy($counts);
$stopHalfWay($order);
jg_website_order_remove($pdo, $order['order']);
jg_zero_doku_finish_payments($pdo);
$expect(['order_missing'], $openItems($order['order']), 'somebody removed the order that looked unpaid: the money waits for a person');
[$broken, $order] = [$buy($counts), $buy($counts)];
$stopHalfWay($broken);
$stopHalfWay($order);
$pdo->exec('CREATE TRIGGER run_broken BEFORE UPDATE ON website_orders FOR EACH ROW BEGIN IF NEW.order_id = "' . $broken['order'] . '" THEN SIGNAL SQLSTATE "45000"; END IF; END');
$log = ini_set('error_log', "$home/log/test-errors.log"); // This one is on purpose.
jg_zero_doku_finish_payments($pdo);
ini_set('error_log', (string) $log);
$expect([true, false, ['paid']], [$isPaid($order['order']), $isPaid($broken['order']), $openItems($broken['order'])], 'an order that cannot be marked waits for a person and does not hold up the others');
$expect('paid', $status($counts, $broken)['state'], 'its customer still sees that the money arrived');
$pdo->exec('DROP TRIGGER run_broken');

$case('the message never arrives and the customer does not come back either');
$openPages = 'SELECT COUNT(*) FROM zero_payment_attempts WHERE state IN ("creating", "unsure", "open", "failed")';
$pdo->exec('UPDATE zero_payment_attempts SET state = "expired" WHERE state IN ("creating", "unsure", "open", "failed")');   // left open by the cases above
$lost = $buy($counts);
$press($lost['url'], 'pay', ['quiet' => 1]);
$gone = $buy($counts);
$failed = $buy($counts);
$press($failed['url'], 'fail');
$removed = $buy($counts);
jg_website_order_remove($pdo, $removed['order']);
$press($removed['url'], 'pay', ['quiet' => 1]);
$visit = static fn (): array => $api($counts, 'GET', 'areas', null, '&q=Jakarta');   // another customer in the checkout
$visit();
$expect(4, (int) $one($openPages), 'nobody is asked before the pages close');
foreach ([$lost, $gone, $failed, $removed] as $order) $letTimePass($order['order'], 70);
for ($i = 0; $i < 60 && (int) $one($openPages) > 0; $i++) {
    $visit();
    usleep(100000);
}
$expect([true, true, 1], [$isPaid($lost['order']), $shipped($lost['order']), $courierCalls($lost['order'])], 'the payment is found, and the order is sent');
$expect([['expired'], ['expired']], [$states($gone['order']), $states($failed['order'])], 'pages without a payment are closed');
$expect(['order_missing'], $openItems($removed['order']), 'money for a removed order waits for a person');
$behave(['status' => 'broken']);
$order = $buy($counts);
$letTimePass($order['order'], 70);
for ($i = 0; $i < 6; $i++) {
    $visit();
    usleep(100000);
}
$expect([1, ['open']], [count(array_filter(file("$home/stand-in/requests.log") ?: [], static fn (string $line): bool => str_contains($line, '"path":"/orders/v1/status/' . $order['order'] . '"'))), $states($order['order'])], 'DOKU does not answer: asked once an hour, not at every visit');
$behave([]);

$case('DOKU gets its answer before the courier company is asked');
$order = $buy($counts);
$behave(['courier' => 'slow']);
$expect([200, ''], [$send($message($counts, $order['order'], 'SUCCESS', $order['total']))[0], $courierOrder($order['order'])], 'answered, and the courier company is still busy');
$expect([true, 1], [$shipped($order['order']), $courierCalls($order['order'])], 'booked a moment later');

$case('ten messages at the same moment');
$order = $buy($counts);
$answers = run_together(array_map(static fn (): array => $message($counts, $order['order'], 'SUCCESS', $order['total']), range(1, 10)));
$expect(array_fill(0, 10, 200), array_column($answers, 0), 'all accepted');
$found = array_count_values($outcomes($order['order']));
ksort($found);
$expect(['already_paid' => 9, 'paid' => 1], $found, 'paid once');
$expect(true, $shipped($order['order']), 'the courier is booked');
usleep(1500000);
$expect(1, $courierCalls($order['order']), 'the courier company was asked once');
$behave([]);

$case('a double click makes one order and one page');
$body = $request($counts);
$answers = run_together(array_fill(0, 4, ['POST', "$counts/api/zero-commerce/?action=checkout", $body, []]));
$expect([[201, 201, 201, 201], 1, 1], [array_column($answers, 0), count(array_unique(array_map(static fn (array $a): string => $a[1]['checkout']['order_id'] ?? '', $answers))), count(array_unique(array_map(static fn (array $a): string => $a[1]['checkout']['payment_url'] ?? '', $answers)))], 'four clicks');
$order = ['order' => $answers[0][1]['checkout']['order_id'], 'token' => $body['public_token']];
$expect(1, count($states($order['order'])), 'one page');
$letTimePass($order['order'], 70);
$answers = run_together(array_fill(0, 4, ['POST', "$counts/api/zero-commerce/?action=pay_again", ['order' => $order['order'], 'token' => $order['token']], []]));
$expect([[200, 200, 200, 200], ['expired', 'open'], 1], [array_column($answers, 0), $states($order['order']), count(array_unique(array_map(static fn (array $a): string => $a[1]['checkout']['payment_url'] ?? '', $answers)))], 'four clicks on "pay again"');

$case('untidy text, the same product twice, and a discount that leaves parts of a rupiah');
zero_voucher_ensure_schema(jg_sku_db());
jg_sku_db()->prepare('REPLACE INTO zero_store_voucher (id, code_hash, code_hint, discount_percent, starts_at_utc, ends_at_utc, stacking_mode, is_enabled, created_at, updated_at) VALUES (1, ?, "R", 3.33, "2000-01-01", "2100-01-01", "compound", 1, NOW(), NOW())')
    ->execute([zero_voucher_code_hash('RUNTEST')]);
$cart = [['item_key' => $items[0]['item_key'], 'sku' => '', 'quantity' => 2], ['item_key' => $items[1]['item_key'], 'sku' => '', 'quantity' => 3], ['item_key' => $items[0]['item_key'], 'sku' => '', 'quantity' => 1]];
[, $rates] = $api($counts, 'POST', 'rates', ['voucher_code' => 'run test', 'items' => $cart, 'destination_area_id' => 'TESTAREA2', 'destination_area_name' => 'Gambir, Jakarta Pusat', 'destination_postal_code' => '10110']);
$body = [
    'idempotency_key' => 'run-' . bin2hex(random_bytes(12)), 'public_token' => bin2hex(random_bytes(20)), 'quote_token' => $rates['rates'][0]['quote_token'] ?? '', 'voucher_code' => ' run test', 'items' => $cart,
    'customer' => ['name' => "  Siti \t Nur  Contoh 🌸 ", 'phone' => ' +62 (812) 0000-0001 ', 'email' => ' Siti@Example.INVALID ', 'address' => "  Jalan Contoh 5\nRT 2 / RW 3  ", 'note' => "  Leave it at the door 🙏\n"],
];
$answers = run_together(array_fill(0, 2, ['POST', "$counts/api/zero-commerce/?action=checkout", $body, []]));
$expect([201, 201, true], [$answers[0][0], $answers[1][0], ($answers[0][1]['checkout'] ?? 1) === ($answers[1][1]['checkout'] ?? 2)], 'a double click gives one page');
$expect($answers[0][1]['checkout'] ?? '', $api($counts, 'POST', 'checkout', $body)[1]['checkout'] ?? null, 'and later the same page again');
$orderId = $answers[0][1]['checkout']['order_id'] ?? '';
$sent = json_decode((string) @file_get_contents("$home/stand-in/payments/$orderId.json"), true)['request'] ?? [];
$net = static fn (int $price): float => round($price - $price * 3.33 / 100, 2);
$expect((int) round(3 * $net(45000) + 3 * $net(39000)) + (int) ($rates['rates'][0]['shipping_price'] ?? 0), $sent['order']['amount'] ?? 0, 'the amount');
$expect([4, ['name' => 'Siti Nur Contoh', 'email' => 'siti@example.invalid', 'phone' => '6281200000001']], [count($sent['order']['line_items'] ?? []), $sent['customer'] ?? []], 'what DOKU gets');
$press($answers[0][1]['checkout']['payment_url'] ?? '', 'pay');
$expect(true, $isPaid($orderId), 'paid');

$case('DOKU answers late, not at all, with an error or with a refusal');
foreach (['late' => 'unsure', 'silent' => 'unsure', 'broken' => 'unsure', 'refuse' => 'error'] as $how => $state) {
    $behave(['create' => $how]);
    $body = $request($counts);
    [$code, $answer] = $api($counts, 'POST', 'checkout', $body);
    $expect([503, 'payment_unavailable'], [$code, $answer['code'] ?? ''], "$how: the customer is told");
    $behave([]);
    $orderId = (string) $one('SELECT order_id FROM website_orders WHERE idempotency_key = ?', [$body['idempotency_key']]);
    $expect([$state], $states($orderId), "$how: what we know about the page");
    [$code, $answer] = $api($counts, 'POST', 'checkout', $body);
    $expect([201, $orderId, [$state, 'open']], [$code, $answer['checkout']['order_id'] ?? '', $states($orderId)], "$how: the same checkout again, the same order, the next number");
    $press($answer['checkout']['payment_url'] ?? '', 'pay');
    $expect(true, $isPaid($orderId), "$how: paid in the end");
}

$case('DOKU cannot be asked about a page that may have been paid');
$order = $buy($counts);
$letTimePass($order['order'], 70);
$behave(['status' => 'broken']);
$expect(['cannot_check', ['open']], [$again($counts, $order)[1]['code'] ?? '', $states($order['order'])], 'no second page before we know');
$behave([]);
$expect(200, $again($counts, $order)[0], 'a moment later it works');

$case('the order is removed, then paid');
$order = $buy($counts);
jg_website_order_remove($pdo, $order['order']);
$expect('order_missing', $press($order['url'], 'pay')[0] === 303 ? implode($outcomes($order['order'])) : 'not accepted', 'the money is not lost from sight');
$expect([['paid'], 1, 0, 0], [$states($order['order']), (int) $one('SELECT needs_attention FROM zero_payment_events WHERE order_id = ?', [$order['order']]), (int) $one('SELECT COUNT(*) FROM website_orders WHERE order_id = ?', [$order['order']]), $courierCalls($order['order'])], 'a person has to look, no courier');

$case('marked as paid by a person, then paid at DOKU as well');
$order = $buy($counts);
jg_website_order_mark_paid($pdo, $order['order']);
$expect(['paid', '', ''], [$status($counts, $order)['state'], $status($counts, $order)['payment_url'], (string) $one('SELECT c.payment_held_by FROM zero_commerce_orders c JOIN website_orders o ON o.id = c.website_order_id WHERE o.order_id = ?', [$order['order']])], 'paid another way: nobody holds the money');
$press($order['url'], 'pay');
$expect([['paid_twice'], 'EZkart', 0], [$outcomes($order['order']), $one('SELECT c.payment_held_by FROM zero_commerce_orders c JOIN website_orders o ON o.id = c.website_order_id WHERE o.order_id = ?', [$order['order']]), $courierCalls($order['order'])], 'a person has to look; no courier by itself');

$case('sandbox on the real installation: a test payment does not count');
$order = $buy($tests);
$press($order['url'], 'pay');
$seen = $status($tests, $order);
$expect([false, ['test_paid'], ['test_paid'], 'test_paid', 'TEST_PAID', '', false], [$isPaid($order['order']), $outcomes($order['order']), $states($order['order']), $seen['state'], $seen['payment_status'], $seen['payment_url'], $seen['can_pay_again']], 'shown as a test');
$expect([0, null, ''], [(int) $one('SELECT COUNT(*) FROM website_metrics_outbox WHERE order_id = ?', [$order['order']]), ...array_values($row('SELECT c.paid_at, c.payment_held_by FROM zero_commerce_orders c JOIN website_orders o ON o.id = c.website_order_id WHERE o.order_id = ?', [$order['order']]))], 'nothing in the books');
$expect([false, 0], [$shipped($order['order'], false), $courierCalls($order['order'])], 'no courier');
$expect(['order_paid', "{$env['JG_ZERO_PUBLIC_SITE_URL']}/payment-status?order={$order['order']}&token={$order['token']}"], [$again($tests, $order)[1]['code'] ?? '', $api($tests, 'POST', 'checkout', $order['body'])[1]['checkout']['payment_url'] ?? ''], 'and no second page');

$case('a message signed with the test keys cannot pay a live page');
$order = $buy($tests);
$pdo->prepare('UPDATE zero_payment_attempts SET mode = "production" WHERE order_id = ?')->execute([$order['order']]);   // opened yesterday, when the shop was live
$expect([200, false, ['open'], ['ignored']], [$send($message($tests, $order['order'], 'SUCCESS', $order['total']))[0], $isPaid($order['order']), $states($order['order']), $outcomes($order['order'])], 'nothing changes');
$pdo->prepare('UPDATE zero_payment_attempts SET state = "expired" WHERE order_id = ?')->execute([$order['order']]);

$case('back to Duitku, or closed, while a DOKU page is open');
$order = $buy($counts);
$expect([201, $order['url']], [($answer = $api($duitku, 'POST', 'checkout', $order['body']))[0], $answer[1]['checkout']['payment_url'] ?? ''], 'the open page can still be used');
$expect('waiting', $status($duitku, $order)['state'], 'the status page still works');
$expect(200, $send($message($duitku, $order['order'], 'SUCCESS', $order['total']))[0], 'the payment is accepted');
$expect([true, true], [$isPaid($order['order']), $shipped($order['order'])], 'paid and sent');
$order = $buy($counts);
$letTimePass($order['order'], 70);
$expect(['expired', false], [($seen = $status($duitku, $order))['state'], $seen['can_pay_again']], 'no new page at DOKU');
$expect(['start_again', true], [$again($duitku, $order)[1]['code'] ?? '', $api($duitku, 'POST', 'checkout', $order['body'])[1]['start_again'] ?? null], 'the customer orders again');
$order = $buy($counts);
$press($order['url'], 'pay', ['quiet' => 1]);
$letTimePass($order['order'], 70);
$expect(['order_paid', true], [$again($duitku, $order)[1]['code'] ?? '', $isPaid($order['order'])], 'paid at DOKU before the change, and nobody knew: not "order again"');
$paidOrder = $order;
$expect([201, 'paid', "{$env['JG_ZERO_PUBLIC_SITE_URL']}/payment-status?order={$order['order']}&token={$order['token']}"], [($answer = $api($duitku, 'POST', 'checkout', $order['body']))[0], $answer[1]['checkout']['state'] ?? '', $answer[1]['checkout']['payment_url'] ?? ''], 'the same checkout again leads to the status page');
$order = $buy($counts);
$pdo->prepare('UPDATE zero_commerce_orders c JOIN website_orders o ON o.id = c.website_order_id SET c.payment_provider = "" WHERE o.order_id = ?')->execute([$order['order']]);
$expect('start_again', $again($counts, $order)[1]['code'] ?? '', 'an order of Duitku gets no page at DOKU by "pay again"');
jg_website_order_mark_paid($pdo, $order['order']);
$expect('order_paid', $again($counts, $order)[1]['code'] ?? '', 'and a paid one is not ordered again');
$expect([201, 'paid'], [($answer = $api($noKeys, 'POST', 'checkout', $paidOrder['body']))[0], $answer[1]['checkout']['state'] ?? ''], 'also after the DOKU keys were taken out');
$expect(['order_paid', 'paid'], [$again($noKeys, $paidOrder)[1]['code'] ?? '', $status($noKeys, $paidOrder)['state']], 'and "pay again" and the status page say so');
$order = $buy($counts);
$expect(['start_again', 'waiting', 404], [$api($noKeys, 'POST', 'checkout', $order['body'])[1]['code'] ?? '', $status($noKeys, $order)['state'], $send($message($noKeys, $order['order'], 'SUCCESS', $order['total']))[0]], 'without keys an open order starts again');
$order = $buy($counts);
$expect(409, $api($closedShop, 'POST', 'checkout', $request($counts))[0], 'closed: no new orders');
$expect([200, 'paid'], [$send($message($closedShop, $order['order'], 'SUCCESS', $order['total']))[0], $status($closedShop, $order)['state']], 'closed: an open page can be paid');

$case('the same checkout key with something else in it');
$order = $buy($counts);
foreach (['another address' => ['customer' => ['address' => 'Jalan Lain 9']], 'another product' => ['items' => [['item_key' => $items[0]['item_key'], 'sku' => '', 'quantity' => 5]]]] as $what => $change) {
    $changed = $request($counts, $change);
    if (isset($change['items'])) $changed['items'] = $change['items'];
    [$code, $answer] = $api($counts, 'POST', 'checkout', array_merge($changed, ['idempotency_key' => $order['body']['idempotency_key'], 'public_token' => $order['token']]));
    $expect([409, 'checkout_changed', true], [$code, $answer['code'] ?? '', $answer['start_again'] ?? null], $what);
}

$case('an old order');
$pdo->prepare('UPDATE website_orders SET created_at = created_at - INTERVAL 25 HOUR WHERE order_id = ?')->execute([$order['order']]);
$letTimePass($order['order'], 1500);
$expect(['expired', false, 'order_too_old'], [($seen = $status($counts, $order))['state'], $seen['can_pay_again'], $again($counts, $order)[1]['code'] ?? ''], 'its prices are no longer honoured');

$case('"Check with DOKU" by staff');
putenv('JG_ZERO_TEST_PAYMENTS_COUNT=true');
$order = $buy($counts);
$check = jg_zero_doku_check($pdo, $order['order']);
$expect(['unknown', '', 'open', 'The customer has not chosen how to pay yet.'], [$check['answer'], $check['outcome'], $check['state'], $check['message']], 'nothing happened yet');
$press($order['url'], 'start');
$expect('waiting', jg_zero_doku_check($pdo, $order['order'])['answer'], 'the customer has started');
$press($order['url'], 'pay', ['quiet' => 1]);
$check = jg_zero_doku_check($pdo, $order['order']);
$expect(['paid', 'paid', 'paid', true, 1], [$check['answer'], $check['outcome'], $check['state'], $isPaid($order['order']), $courierCalls($order['order'])], 'found the payment and booked the courier');
$expect('already_paid', jg_zero_doku_check($pdo, $order['order'])['outcome'], 'asking again changes nothing');
$expect(1, $courierCalls($order['order']), 'still one courier');

$case('the courier company is not available');
$behave(['courier' => 'broken']);
$order = $buy($counts);
$press($order['url'], 'pay');
for ($i = 0; $i < 50 && !$one('SELECT c.shipment_error FROM zero_commerce_orders c JOIN website_orders o ON o.id = c.website_order_id WHERE o.order_id = ?', [$order['order']]); $i++) usleep(100000);
$expect([true, 'Courier is not available right now'], [$isPaid($order['order']), $one('SELECT c.shipment_error FROM zero_commerce_orders c JOIN website_orders o ON o.id = c.website_order_id WHERE o.order_id = ?', [$order['order']])], 'paid, and the problem stays with the order');
$behave([]);
$calls = $courierCalls($order['order']);
$send($message($counts, $order['order'], 'SUCCESS', $order['total']));
usleep(700000);
$expect($calls, $courierCalls($order['order']), 'a repeated message does not try again by itself');

$errors = implode('', array_map(static fn (string $line): string => preg_match('/PHP (Fatal|Parse|Warning|Notice|Deprecated)/', $line) === 1 ? $line : '', array_merge(...array_map('file', glob("$home/log/*") ?: []))));
$expect('', mb_substr($errors, 0, 1500), 'no PHP warnings in the logs');

echo $failures === 0 ? "ZERO DOKU run test passed\n" : "$failures wrong\n";
if (in_array('--keep', $argv, true)) {
    $order = $buy($counts);
    echo "\nStill running, Ctrl+C stops it.\n  Executive     $counts/api/zero-commerce/\n  Payment page  {$order['url']}\n  Folder        $home\n";
    if (function_exists('pcntl_async_signals')) {
        pcntl_async_signals(true);
        foreach ([SIGINT, SIGTERM] as $signal) pcntl_signal($signal, static fn () => exit(0));
    }
    while (true) sleep(1);
}
exit($failures === 0 ? 0 : 1);
