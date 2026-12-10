<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * The Zero Foods hub checkout, end to end, over real HTTP on a real MySQL or MariaDB server:
 * catalog, voucher, shipping rates, checkout, Duitku callback, Biteship booking and webhook,
 * tracking until 24 hours after delivery, reseller requests, the dashboard routes and the GOD key.
 *
 * Duitku and Biteship are replaced by tests/fixtures/zerofoods-http-prepend.php, so nothing is
 * charged or shipped and no outside service is called.
 *
 * It needs a throwaway database server whose user may create and drop databases named zf_test_*:
 *
 *   JG_TEST_MYSQL_HOST=127.0.0.1 JG_TEST_MYSQL_PORT=3306 JG_TEST_MYSQL_USER=... JG_TEST_MYSQL_PASSWORD=... \
 *     php tests/zerofoods-commerce-http-test.php
 *
 * Without JG_TEST_MYSQL_HOST it says so and is skipped. It only ever touches the two databases it
 * creates (random names) and drops them at the end. Never point it at the live server.
 */

$root = dirname(__DIR__);
$dbHost = (string) getenv('JG_TEST_MYSQL_HOST');
if ($dbHost === '') {
    echo "zerofoods-commerce-http-test: SKIPPED (set JG_TEST_MYSQL_HOST, _PORT, _USER and _PASSWORD to a throwaway MySQL server to run it)\n";
    exit(0);
}
$dbPort = (string) (getenv('JG_TEST_MYSQL_PORT') ?: '3306');
$dbUser = (string) getenv('JG_TEST_MYSQL_USER');
$dbPass = (string) getenv('JG_TEST_MYSQL_PASSWORD');

$run = bin2hex(random_bytes(4));
$mainDb = 'zf_test_' . $run . '_main';
$skuDb = 'zf_test_' . $run . '_sku';
$tmp = sys_get_temp_dir() . '/zf-http-' . $run;
mkdir($tmp . '/sessions', 0700, true);
$providerLog = $tmp . '/providers.jsonl';

$connect = static fn (string $db = ''): PDO => new PDO(
    'mysql:host=' . $dbHost . ';port=' . $dbPort . ($db !== '' ? ';dbname=' . $db : '') . ';charset=utf8mb4',
    $dbUser,
    $dbPass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$admin = $connect();
$admin->exec("CREATE DATABASE `{$mainDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$admin->exec("CREATE DATABASE `{$skuDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

$servers = [];
$failures = 0;
$checks = 0;

register_shutdown_function(static function () use (&$servers, $tmp, $admin, $mainDb, $skuDb): void {
    foreach ($servers as $process) {
        proc_terminate($process);
        proc_close($process);
    }
    try {
        $admin->exec("DROP DATABASE IF EXISTS `{$mainDb}`");
        $admin->exec("DROP DATABASE IF EXISTS `{$skuDb}`");
    } catch (Throwable $error) {
        fwrite(STDERR, 'Could not drop the test databases: ' . $error->getMessage() . "\n");
    }
    if (getenv('JG_ZF_TEST_KEEP') === '1') {
        fwrite(STDERR, "Kept {$tmp}\n");
        return;
    }
    exec('rm -rf ' . escapeshellarg($tmp));
});

function zf_check(bool $condition, string $message): void
{
    global $failures, $checks;
    $checks++;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "  FAIL: {$message}\n");
    }
}

function zf_start(array $env): string
{
    global $servers, $root, $tmp;
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
    fclose($probe);
    $command = [
        PHP_BINARY,
        '-d', 'auto_prepend_file=' . $root . '/tests/fixtures/zerofoods-http-prepend.php',
        '-d', 'session.save_path=' . $tmp . '/sessions',
        '-d', 'display_errors=0',
        '-d', 'log_errors=1',
        '-d', 'error_log=' . $tmp . '/php-error.log',
        '-S', '127.0.0.1:' . $port,
        '-t', $root,
    ];
    $log = $tmp . '/server-' . $port . '.log';
    $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, $root, array_merge(getenv(), $env));
    $servers[] = $process;
    $deadline = microtime(true) + 8;
    while (microtime(true) < $deadline) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if ($socket) {
            fclose($socket);
            return 'http://127.0.0.1:' . $port;
        }
        usleep(50000);
    }
    throw new RuntimeException('The test server did not start. See ' . $log);
}

/**
 * @param array<string,mixed>|string|null $body array: sent as JSON; string: sent as a form post
 * @return array{status:int,headers:string,body:string,json:mixed}
 */
function zf_http(string $method, string $url, array $headers = [], array|string|null $body = null): array
{
    $curl = curl_init($url);
    $send = $headers;
    if (is_array($body)) {
        $send[] = 'Content-Type: application/json';
    }
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 40,
        CURLOPT_HTTPHEADER => $send,
    ]);
    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, is_array($body) ? json_encode($body) : $body);
    }
    $raw = (string) curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $headerSize = (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    curl_close($curl);
    $text = substr($raw, $headerSize);
    return ['status' => $status, 'headers' => substr($raw, 0, $headerSize), 'body' => $text, 'json' => json_decode($text, true)];
}

/** Provider calls made since the last call to this function. */
/**
 * Sends several requests at the same moment.
 * @param list<array{0:string,1:string,2:list<string>,3:array<string,mixed>|string|null}> $requests method, url, headers, body
 * @return list<array{status:int,json:mixed}>
 */
function zf_http_together(array $requests): array
{
    $multi = curl_multi_init();
    $handles = [];
    foreach ($requests as [$method, $url, $headers, $body]) {
        $curl = curl_init($url);
        if (is_array($body)) {
            $headers[] = 'Content-Type: application/json';
        }
        curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => $headers]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, is_array($body) ? json_encode($body) : $body);
        }
        curl_multi_add_handle($multi, $curl);
        $handles[] = $curl;
    }
    do {
        $state = curl_multi_exec($multi, $running);
        if ($running) {
            curl_multi_select($multi, 0.2);
        }
    } while ($running && $state === CURLM_OK);
    $answers = [];
    foreach ($handles as $curl) {
        $answers[] = ['status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'json' => json_decode((string) curl_multi_getcontent($curl), true)];
        curl_multi_remove_handle($multi, $curl);
        curl_close($curl);
    }
    curl_multi_close($multi);
    return $answers;
}

function zf_provider_calls(): array
{
    global $providerLog;
    static $seen = 0;
    $lines = is_file($providerLog) ? file($providerLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
    $new = array_map(static fn (string $line): array => (array) json_decode($line, true), array_slice($lines, $seen));
    $seen = count($lines);
    return $new;
}

function zf_error(array $response): string
{
    return $response['status'] . ' ' . (is_array($response['json']) ? (string) ($response['json']['error'] ?? '') : substr(trim($response['body']), 0, 200));
}

/* ------------------------------------------------------------------ servers */

$signingSecret = 'zf-http-test-signing-secret-that-is-long-enough';
$merchantCode = 'DS99999';
$merchantKey = 'zf-http-test-merchant-key';
$webhookSecret = 'zf-http-test-webhook-secret';
$branchPassword = 'zf-http-test-branch-password';
$env = [
    'JG_DB_HOST' => $dbHost, 'JG_DB_PORT' => $dbPort, 'JG_DB_NAME' => $mainDb, 'JG_DB_USER' => $dbUser, 'JG_DB_PASSWORD' => $dbPass,
    'JG_SKU_DB_HOST' => $dbHost, 'JG_SKU_DB_PORT' => $dbPort, 'JG_SKU_DB_NAME' => $skuDb, 'JG_SKU_DB_USER' => $dbUser, 'JG_SKU_DB_PASSWORD' => $dbPass,
    'JG_ZERO_COMMERCE_MODE' => 'sandbox',
    'JG_ZERO_COMMERCE_ENABLED' => 'true',
    'JG_ZERO_COMMERCE_SIGNING_SECRET' => $signingSecret,
    'JG_ZEROFOODS_COMMERCE_ENABLED' => 'true',
    'JG_ZEROFOODS_PUBLIC_SITE_URL' => 'https://zerofoods.id',
    'JG_BITESHIP_API_TOKEN' => 'biteship_test.zf-http-test',
    'JG_BITESHIP_ORIGIN_AREA_ID' => 'IDNP5IDNC148IDND836IDZ55285',
    'JG_BITESHIP_ORIGIN_CONTACT_NAME' => 'Zero Foods Fulfilment',
    'JG_BITESHIP_ORIGIN_CONTACT_PHONE' => '081200000000',
    'JG_BITESHIP_ORIGIN_ADDRESS' => 'Jl. Jombor Tegal No.124 A, Sleman, Yogyakarta',
    'JG_BITESHIP_WEBHOOK_SECRET' => $webhookSecret,
    'JG_DUITKU_MERCHANT_CODE' => $merchantCode,
    'JG_DUITKU_MERCHANT_KEY' => $merchantKey,
    'JG_DUITKU_CALLBACK_IP_ALLOWLIST' => '127.0.0.1',
    'JG_ZERO_SHIPPING_WEIGHTS_JSON' => '{"250ml":480,"550ml":900}',
    'JG_ZEROFOODS_SHIPPING_WEIGHTS_JSON' => '{"jenanggemi:bubur:original:10sachet":350}',
    'JG_GOD_ALLOWED_IPS' => '127.0.0.1',
    'JG_GOD_KEY_PEPPER' => 'zf-http-test-pepper-that-is-at-least-32-characters',
    'JG_SKU_BRANCH_PASSWORD_HASH' => hash('sha256', $branchPassword),
    'JG_ZF_TEST_PROVIDER_LOG' => $providerLog,
];
$site = zf_start($env);
$api = $site . '/api/zerofoods-commerce/';

// A signed-in dashboard browser: a session file the server will read.
$sessionId = bin2hex(random_bytes(16));
$csrf = bin2hex(random_bytes(32));
file_put_contents($tmp . '/sessions/sess_' . $sessionId, 'jg_admin_authenticated|b:1;jg_admin_csrf_token|s:64:"' . $csrf . '";');
$dashboard = ['Cookie: jg_admin_session=' . $sessionId, 'X-JG-CSRF-TOKEN: ' . $csrf];
$fromSite = ['Origin: https://zerofoods.id'];

/* ------------------------------------------------------------------ fixture data */

echo "0. Preparing the SKU database and the two store catalogs\n";
require_once $root . '/storefront-catalog-read.php';
// Any call that opens the SKU database makes the dashboard create its SKU tables.
zf_http('GET', $site . '/api/jenang-gemi-store/?action=catalog');
$sku = $connect($skuDb);
$main = $connect($mainDb);
$now = gmdate('Y-m-d H:i:s');
foreach ([['zero', 'ZERO', 'ZR'], ['zfit', 'ZFIT', 'ZF'], ['jenang-gemi', 'Jenang Gemi', 'JG']] as [$id, $name, $code]) {
    $sku->prepare('INSERT INTO sku_brands (id, name, code, created_at) VALUES (?, ?, ?, ?)')->execute([$id, $name, $code, $now]);
}
foreach ([['ml', 'ml', 'ML'], ['sachet', 'Sachet', 'SC']] as [$id, $name, $code]) {
    $sku->prepare('INSERT INTO sku_units (id, name, code, created_at) VALUES (?, ?, ?, ?)')->execute([$id, $name, $code, $now]);
}
foreach ([['zero-any', 'zero', 'Syrup', 'SY'], ['jg-bubur', 'jenang-gemi', 'Bubur', 'BB']] as [$id, $brand, $name, $code]) {
    $sku->prepare('INSERT INTO sku_products (id, brand_id, name, code, created_at) VALUES (?, ?, ?, ?, ?)')->execute([$id, $brand, $name, $code, $now]);
}
foreach ([['jg-original', 'jenang-gemi', 'Original', 'OR']] as [$id, $brand, $name, $code]) {
    $sku->prepare('INSERT INTO sku_flavors (id, brand_id, name, code, created_at) VALUES (?, ?, ?, ?, ?)')->execute([$id, $brand, $name, $code, $now]);
}
$insertSku = $sku->prepare(
    'INSERT INTO sku_skus (sku, tag, brand_id, unit_id, volume, astra, flavor_id, product_id, starting_stock, current_stock, stock_trigger, cogs, sale_price, created_at, updated_at)
     VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, ?, 5, ?, ?, ?, ?)'
);
// The ZERO store links its website items to fixed SKU codes, so every one of them has to exist.
// They all start with no stock; the four this test sells get stock, a cost and a price below.
// (One flavour each, because the dashboard shares stock between SKUs of the same product and flavour.)
$links = zero_store_explicit_sku_links();
$n = 0;
foreach ($links as $itemKey => $code) {
    $flavor = 'f-' . $code;
    $sku->prepare('INSERT INTO sku_flavors (id, brand_id, name, code, created_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$flavor, 'zero', 'Flavour ' . $code, strtoupper(str_pad(base_convert((string) (++$n + 100), 10, 36), 2, '0', STR_PAD_LEFT)), $now]);
    $insertSku->execute([$code, 'tag-' . $code, 'zero', 'ml', 1, $flavor, 'zero-any', 0, 0, 10000, 0, $now, $now]);
}
$stock = $sku->prepare('UPDATE sku_skus SET current_stock = ?, starting_stock = ?, cogs = ? WHERE sku = ?');
foreach ([['syrup:plain:250ml', 40, 12000], ['syrup:plain:550ml', 25, 21000], ['fiber-syrup:unflavored:250ml', 30, 45000]] as [$itemKey, $units, $cogs]) {
    $stock->execute([$units, $units, $cogs, $links[$itemKey]]);
}
$insertSku->execute(['JGBBOR010001', 'jg-bubur-original-10', 'jenang-gemi', 'sachet', 10, 'jg-original', 'jg-bubur', 60, 60, 9000, 0, $now, $now]);

// The dashboard's own code creates and fills both store catalogs from the SKU database.
$r = zf_http('GET', $site . '/api/zero-store/?action=catalog');
zf_check($r['status'] === 200, 'The ZERO store catalog must load: ' . zf_error($r));
$r = zf_http('GET', $site . '/api/jenang-gemi-store/?action=catalog');
zf_check($r['status'] === 200, 'The Jenang Gemi store catalog must load: ' . zf_error($r));
// Jenang Gemi items start hidden with no price; the dashboard sets both.
$r = zf_http('POST', $site . '/api/jenang-gemi-store/?action=save_item', $dashboard, ['item_key' => 'bubur:original:10sachet', 'sku' => 'JGBBOR010001', 'site_price' => 55000, 'price' => 55000, 'is_active' => true]);
zf_check($r['status'] === 200, 'A Jenang Gemi item can be priced and switched on: ' . zf_error($r));

// A running store discount: 10% off ZERO Syrup Plain 250ml.
$wib = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
$r = zf_http('POST', $site . '/api/zero-store/?action=save_discount', $dashboard, [
    'id' => 0, 'name' => 'Syrup promo', 'discount_type' => 'percent', 'amount' => 10,
    'starts_on' => $wib->modify('-1 day')->format('Y-m-d'), 'ends_on' => $wib->modify('+1 day')->format('Y-m-d'),
    'item_keys' => ['syrup:plain:250ml'], 'is_active' => true,
]);
zf_check($r['status'] === 200, 'A store discount can be saved: ' . zf_error($r));

$cart = [
    ['store' => 'zero', 'item_key' => 'syrup:plain:250ml', 'quantity' => 2],
    ['store' => 'zero', 'item_key' => 'fiber-syrup:unflavored:250ml', 'quantity' => 1],
    ['store' => 'jenanggemi', 'item_key' => 'bubur:original:10sachet', 'quantity' => 1],
];
// 2 x 35,100 (39,000 less the 10% promo) + 129,000 + 55,000
$subtotal = 254200;
$area = ['destination_area_id' => 'IDNP5IDNC148IDND836IDZ55284', 'destination_area_name' => 'Mlati, Sleman, DI Yogyakarta', 'destination_postal_code' => '55284'];

echo "1. Catalog\n";
$r = zf_http('GET', $api . '?action=catalog', $fromSite);
zf_check($r['status'] === 200 && ($r['json']['ok'] ?? null) === true, 'The hub catalog must load: ' . zf_error($r));
zf_check((bool) preg_match('/^access-control-allow-origin: https:\/\/zerofoods\.id\s*$/mi', $r['headers']), 'The hub site may read the API.');
zf_check(($r['json']['checkout_enabled'] ?? null) === true && ($r['json']['preview'] ?? null) === false, 'The catalog says checkout is open.');
$products = array_column($r['json']['products'] ?? [], null, 'id');
zf_check(array_keys($products) === ['zero-syrup', 'zfit-fiber-syrup', 'jg-bubur'], 'Only products with something to sell are listed, in order: ' . implode(', ', array_keys($products)));
$syrup = $products['zero-syrup'] ?? ['options' => []];
$plain = array_column($syrup['options'], null, 'id')['plain'] ?? [];
zf_check(($plain['prices'] ?? null) === ['250ml' => 35100, '550ml' => 69000], 'Syrup prices come from the store, with the running discount: ' . json_encode($plain['prices'] ?? null));
zf_check(($plain['compare'] ?? null) === ['250ml' => 39000], 'A discounted size shows its price before the discount.');
zf_check(($plain['keys']['250ml'] ?? '') === 'syrup:plain:250ml', 'Each size carries the key the cart sends back.');
zf_check(!isset(array_column($syrup['options'], null, 'id')['hazelnut']), 'A flavour with no stock is not offered.');
zf_check(($products['zfit-fiber-syrup']['brand'] ?? '') === 'zfit' && ($products['zfit-fiber-syrup']['store'] ?? '') === 'zero', 'ZFIT is its own brand, sold through the ZERO store.');
zf_check(($products['jg-bubur']['options'][0]['prices'] ?? null) === ['10sachet' => 55000], 'Jenang Gemi prices come from its own store.');
zf_check((is_array($syrup['ingredients'] ?? null) || ($syrup['ingredientsNote'] ?? '') !== '') && isset(($r['json']['labs'] ?? [])[$syrup['lab'] ?? '']), 'Products carry their ingredients (or an honest note that the list is coming) and their lab test.');
zf_check(str_starts_with((string) ($plain['img'] ?? ''), 'https://'), 'Photos are full links: ' . ($plain['img'] ?? ''));
$r = zf_http('GET', $api . '?action=catalog', ['Origin: https://evil.example']);
zf_check($r['status'] === 403 && !preg_match('/^access-control-allow-origin:/mi', $r['headers']), 'Another website may not call the API from a browser, got ' . $r['status']);
$r = zf_http('GET', $api . '?action=catalog', ['Origin: https://zfit.zerofoods.id']);
zf_check($r['status'] === 200 && (bool) preg_match('/^access-control-allow-origin: https:\/\/zfit\.zerofoods\.id/mi', $r['headers']), 'Brand sites on zerofoods.id subdomains may call it.');
$r = zf_http('GET', $api . '?action=catalog', ['Origin: https://zerofoods.id.evil.example']);
zf_check($r['status'] === 403, 'A lookalike domain is refused, got ' . $r['status']);
$r = zf_http('OPTIONS', $api . '?action=checkout', ['Origin: https://zerofoods.id', 'Access-Control-Request-Method: POST', 'Access-Control-Request-Headers: content-type, x-idempotency-key']);
zf_check($r['status'] === 204 && stripos($r['headers'], 'X-Idempotency-Key') !== false, 'The browser preflight is answered, got ' . $r['status']);
$r = zf_http('GET', $api . '?action=nope', $fromSite);
zf_check($r['status'] === 404, 'An unknown action is 404, got ' . $r['status']);
$r = zf_http('GET', $api . '?action=checkout', $fromSite);
zf_check($r['status'] === 405, 'Checkout by GET is refused, got ' . $r['status']);

echo "2. Areas and vouchers\n";
zf_provider_calls();
$r = zf_http('GET', $api . '?action=areas&q=mlati', $fromSite);
zf_check($r['status'] === 200 && ($r['json']['areas'][0]['id'] ?? '') === $area['destination_area_id'] && ($r['json']['areas'][0]['postal_code'] ?? '') === '55284', 'Area search answers: ' . zf_error($r));
$calls = zf_provider_calls();
zf_check(count($calls) === 1 && str_contains($calls[0]['url'], 'api.biteship.com/v1/maps/areas') && str_contains(implode(' ', $calls[0]['headers']), 'Authorization: Basic '), 'Area search asks Biteship with the server token.');
$r = zf_http('GET', $api . '?action=areas&q=ml', $fromSite);
zf_check($r['status'] === 422 && zf_provider_calls() === [], 'A two-letter search is refused without calling Biteship, got ' . $r['status']);

$in = static fn (int $days): string => (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify($days . ' day')->format('Y-m-d\TH:i');
$voucher = static function (array $fields) use ($api, $dashboard, $in): array {
    return zf_http('POST', $api . '?action=admin_voucher_save', $dashboard, $fields + ['stacking_mode' => 'compound', 'store_scope' => 'all', 'starts_at' => $in(-1), 'ends_at' => $in(7), 'is_enabled' => true]);
};
$r = $voucher(['code' => 'hub10', 'label' => 'Launch', 'discount_percent' => 10, 'max_uses' => 1]);
zf_check($r['status'] === 200 && ($r['json']['voucher']['code_hint'] ?? '') !== 'HUB10' && !str_contains($r['body'], 'HUB10'), 'A voucher is saved and its code is not echoed back: ' . zf_error($r));
$hub10Id = (int) ($r['json']['voucher']['id'] ?? 0);
zf_check((int) $sku->query('SELECT COUNT(*) FROM zerofoods_vouchers WHERE code_hint LIKE "%HUB10%" OR code_hash = "HUB10"')->fetchColumn() === 0, 'The voucher code is stored only as a hash.');
$r = $voucher(['code' => 'HUB10', 'discount_percent' => 5]);
zf_check($r['status'] === 422, 'Two vouchers cannot share a code, got ' . $r['status']);
zf_check($voucher(['code' => 'ZEROONLY', 'discount_percent' => 20, 'store_scope' => 'zero', 'min_subtotal' => 100000])['status'] === 200, 'A ZERO-only voucher is saved.');
zf_check($voucher(['code' => 'JGMIN', 'discount_percent' => 15, 'store_scope' => 'jenanggemi', 'min_subtotal' => 100000])['status'] === 200, 'A Jenang Gemi voucher with a minimum spend is saved.');
zf_check($voucher(['code' => 'OVERRIDE15', 'discount_percent' => 15, 'stacking_mode' => 'override'])['status'] === 200, 'A voucher that replaces running discounts is saved.');
zf_check($voucher(['code' => 'ENDED', 'discount_percent' => 50, 'starts_at' => $in(-9), 'ends_at' => $in(-2)])['status'] === 200, 'An ended voucher is saved.');
zf_check($voucher(['code' => 'SWITCHEDOFF', 'discount_percent' => 50, 'is_enabled' => false])['status'] === 200, 'A switched-off voucher is saved.');
zf_check($voucher(['code' => 'TOOMUCH', 'discount_percent' => 95])['status'] === 422, 'A voucher above 90% is refused.');
zf_check(zf_http('POST', $api . '?action=admin_voucher_save', ['Cookie: jg_admin_session=' . $sessionId], ['code' => 'NOCSRF', 'discount_percent' => 10, 'starts_at' => $in(-1), 'ends_at' => $in(1)])['status'] === 403, 'Saving a voucher needs the dashboard CSRF token.');
zf_check(zf_http('POST', $api . '?action=admin_voucher_save', [], ['code' => 'NOLOGIN', 'discount_percent' => 10, 'starts_at' => $in(-1), 'ends_at' => $in(1)])['status'] === 401, 'Saving a voucher needs a dashboard sign-in.');

$preview = static fn (string $code, array $items): array => zf_http('POST', $api . '?action=voucher', $fromSite, ['voucher_code' => $code, 'items' => $items]);
$r = $preview('hub10', $cart);
// 2 x 31,590 + 116,100 + 49,500 = 228,780
zf_check($r['status'] === 200 && ($r['json']['discount'] ?? null) === 25420 && ($r['json']['subtotal'] ?? null) === 228780, 'A 10% voucher stacks on the running discount: ' . json_encode($r['json']));
$r = $preview('ZEROONLY', $cart);
// ZERO and ZFIT only: 2 x 28,080 + 103,200, Jenang Gemi stays 55,000
zf_check($r['status'] === 200 && ($r['json']['discount'] ?? null) === 39840 && ($r['json']['subtotal'] ?? null) === 214360, 'A ZERO-only voucher leaves Jenang Gemi at full price: ' . json_encode($r['json']));
$r = $preview('OVERRIDE15', $cart);
// from the price before the promo: 2 x 33,150 + 109,650 + 46,750 = 222,700
zf_check($r['status'] === 200 && ($r['json']['subtotal'] ?? null) === 222700, 'A replacing voucher is worked out from the full price: ' . json_encode($r['json']));
$r = $preview('JGMIN', $cart);
zf_check($r['status'] === 422 && str_contains((string) ($r['json']['error'] ?? ''), 'minimum spend'), 'A minimum spend is checked on the products the voucher covers: ' . zf_error($r));
$r = $preview('JGMIN', [$cart[0]]);
zf_check($r['status'] === 422 && str_contains((string) ($r['json']['error'] ?? ''), 'Jenang Gemi products only'), 'A voucher for another brand says so: ' . zf_error($r));
foreach (['ENDED', 'SWITCHEDOFF', 'NOSUCHCODE'] as $code) {
    $r = $preview($code, $cart);
    zf_check($r['status'] === 422 && ($r['json']['error'] ?? '') === 'That voucher code is not valid right now.', "{$code} gets the same plain refusal: " . zf_error($r));
}
$r = $preview('HUB10', [['store' => 'zero', 'item_key' => 'syrup:hazelnut:250ml', 'quantity' => 1]]);
zf_check($r['status'] === 422, 'An item without stock cannot be priced, got ' . zf_error($r));
$r = $preview('HUB10', [['store' => 'nowhere', 'item_key' => 'syrup:plain:250ml', 'quantity' => 1]]);
zf_check($r['status'] === 422, 'An unknown store is refused, got ' . zf_error($r));
$r = $preview('HUB10', [['store' => 'jenanggemi', 'item_key' => 'syrup:plain:250ml', 'quantity' => 1]]);
zf_check($r['status'] === 422, 'An item cannot be bought through the wrong store, got ' . zf_error($r));

echo "3. Shipping rates\n";
zf_provider_calls();
$r = zf_http('POST', $api . '?action=rates', $fromSite, ['items' => $cart, 'voucher_code' => 'HUB10'] + $area);
zf_check($r['status'] === 200 && count($r['json']['rates'] ?? []) === 2, 'Rates come back for the cart: ' . zf_error($r));
$rates = array_column($r['json']['rates'] ?? [], null, 'id');
zf_check(array_keys($rates) === ['sicepat-reg', 'jne-reg'], 'Cheapest courier first, and a courier with no price is left out: ' . implode(', ', array_keys($rates)));
zf_check(($r['json']['items_subtotal'] ?? null) === 228780 && ($r['json']['voucher_discount'] ?? null) === 25420, 'Rates repeat the server subtotal and discount.');
// 2 x 480 g + 480 g + 350 g
zf_check(($r['json']['total_weight_grams'] ?? null) === 1790, 'Parcel weight uses the packed weights: ' . json_encode($r['json']['total_weight_grams'] ?? null));
zf_check(($rates['sicepat-reg']['payment_total'] ?? null) === 243780, 'The amount to pay is the subtotal plus shipping.');
$calls = zf_provider_calls();
$sent = $calls[0]['payload'] ?? [];
zf_check(count($calls) === 1 && ($sent['destination_area_id'] ?? '') === $area['destination_area_id'] && ($sent['origin_area_id'] ?? '') === 'IDNP5IDNC148IDND836IDZ55285', 'Biteship is asked once with the origin and destination.');
zf_check(array_sum(array_map(static fn (array $i): int => $i['weight'] * $i['quantity'], $sent['items'] ?? [])) === 1790 && ($sent['items'][0]['value'] ?? 0) === 31590, 'Biteship gets server weights and server prices.');
$quoteToken = (string) ($rates['sicepat-reg']['quote_token'] ?? '');
$r = zf_http('POST', $api . '?action=rates', $fromSite, ['items' => $cart, 'destination_area_id' => $area['destination_area_id']]);
zf_check($r['status'] === 422, 'Rates need the area picked from the list, got ' . $r['status']);
$r = zf_http('POST', $api . '?action=rates', $fromSite, ['items' => [], 'voucher_code' => ''] + $area);
zf_check($r['status'] === 422, 'Rates need a cart, got ' . $r['status']);

echo "4. Checkout\n";
$customer = ['name' => 'Sari Wulandari', 'phone' => '+62 812-3456-7890', 'email' => 'sari@example.com', 'address' => 'Jl. Kaliurang Km 5 No. 12', 'note' => 'Pagar hitam'];
$publicToken = bin2hex(random_bytes(32));
$attempt = bin2hex(random_bytes(16));
$checkoutBody = ['items' => $cart, 'voucher_code' => 'HUB10', 'quote_token' => $quoteToken, 'public_token' => $publicToken, 'customer' => $customer];
$post = static fn (array $body, string $key): array => zf_http('POST', $api . '?action=checkout', array_merge($fromSite, ['X-Idempotency-Key: ' . $key]), $body);
zf_provider_calls();

$r = $post(['quote_token' => $quoteToken . 'x'] + $checkoutBody, bin2hex(random_bytes(8)));
zf_check($r['status'] === 422, 'A tampered shipping quote is refused, got ' . zf_error($r));
[$quotePayload] = explode('.', $quoteToken);
$forged = json_decode(base64_decode(strtr($quotePayload, '-_', '+/')), true);
$forged['shipping_price'] = 1;
$forged['payment_total'] = 228781;
$forgedToken = rtrim(strtr(base64_encode(json_encode($forged)), '+/', '-_'), '=') . '.' . explode('.', $quoteToken)[1];
$r = $post(['quote_token' => $forgedToken] + $checkoutBody, bin2hex(random_bytes(8)));
zf_check($r['status'] === 422, 'A quote edited to cost Rp1 is refused, got ' . zf_error($r));
$more = $cart;
$more[0]['quantity'] = 5;
$r = $post(['items' => $more] + $checkoutBody, bin2hex(random_bytes(8)));
zf_check($r['status'] === 422 && str_contains((string) ($r['json']['error'] ?? ''), 'changed'), 'A cart changed after the quote is refused: ' . zf_error($r));
$r = $post(['voucher_code' => 'OVERRIDE15'] + $checkoutBody, bin2hex(random_bytes(8)));
zf_check($r['status'] === 422, 'A different voucher than the quote was made for is refused, got ' . zf_error($r));
$r = $post(['voucher_code' => ''] + $checkoutBody, bin2hex(random_bytes(8)));
zf_check($r['status'] === 422, 'Dropping the voucher after the quote is refused, got ' . zf_error($r));
$r = $post(['customer' => ['email' => 'not-an-email'] + $customer] + $checkoutBody, bin2hex(random_bytes(8)));
zf_check($r['status'] === 422, 'A bad email is refused, got ' . zf_error($r));
$r = $post(['public_token' => 'short'] + $checkoutBody, bin2hex(random_bytes(8)));
zf_check($r['status'] === 422, 'A short status token is refused, got ' . zf_error($r));
zf_check((int) $main->query('SELECT COUNT(*) FROM zerofoods_checkouts')->fetchColumn() === 0 && (int) $main->query('SELECT COUNT(*) FROM website_orders')->fetchColumn() === 0 && zf_provider_calls() === [], 'Refused checkouts leave nothing behind and never reach Duitku.');

$r = $post($checkoutBody, $attempt);
zf_check($r['status'] === 201 && ($r['json']['checkout']['payment_total'] ?? null) === 243780, 'Checkout is accepted: ' . zf_error($r));
$orderId = (string) ($r['json']['checkout']['order_id'] ?? '');
zf_check((bool) preg_match('/^ZF-\d{8}-\d{6}$/', $orderId), 'The order number looks like ZF-YYYYMMDD-123456: ' . $orderId);
zf_check(($r['json']['checkout']['payment_url'] ?? '') === 'https://sandbox.duitku.example/pay/' . $orderId, 'The shopper is sent to the Duitku payment page.');
$calls = zf_provider_calls();
$invoice = $calls[0]['payload'] ?? [];
zf_check(count($calls) === 1 && str_contains($calls[0]['url'], 'api-sandbox.duitku.com/api/merchant/createInvoice'), 'One Duitku invoice is made, on the sandbox.');
zf_check(($invoice['paymentAmount'] ?? null) === 243780 && ($invoice['merchantOrderId'] ?? '') === $orderId, 'Duitku is asked for the server total.');
zf_check(array_sum(array_column($invoice['itemDetails'] ?? [], 'price')) === 243780, 'The Duitku line items add up to the amount exactly.');
zf_check(str_ends_with((string) ($invoice['callbackUrl'] ?? ''), '/api/zerofoods-commerce/?action=duitku_callback'), 'Duitku is told where to report the payment: ' . ($invoice['callbackUrl'] ?? ''));
zf_check(str_starts_with((string) ($invoice['returnUrl'] ?? ''), 'https://zerofoods.id/track.html?order=' . $orderId . '&token='), 'After paying, the shopper lands on the tracking page.');
$headers = implode("\n", $calls[0]['headers'] ?? []);
zf_check((bool) preg_match('/x-duitku-timestamp: (\d{13})/', $headers, $ts) && str_contains($headers, 'x-duitku-signature: ' . hash_hmac('sha256', $merchantCode . ($ts[1] ?? ''), $merchantKey)), 'The invoice request is signed the way Duitku documents.');

$row = $main->query('SELECT * FROM zerofoods_checkouts')->fetch();
zf_check(($row['checkout_id'] ?? '') === $orderId && $row['payment_status'] === 'PENDING' && (float) $row['payment_total'] === 243780.0 && (float) $row['voucher_discount'] === 25420.0 && (float) $row['shipping_price'] === 15000.0, 'The checkout is stored with its totals.');
zf_check($row['customer_phone'] === '081234567890' && str_contains($row['customer_address'], 'Mlati, Sleman') && str_ends_with($row['customer_address'], '55284') && $row['courier_company'] === 'sicepat' && $row['collection_method'] === 'drop_off', 'The address, phone and courier are stored: ' . $row['customer_address']);
zf_check(!str_contains(json_encode($row), $publicToken), 'The shopper status token is stored only as a hash.');
$orders = $main->query('SELECT o.* FROM website_orders o INNER JOIN zerofoods_checkout_orders m ON m.website_order_id = o.id ORDER BY o.platform')->fetchAll();
zf_check(array_column($orders, 'platform') === ['jenang_gemi_website', 'zero_website'], 'One website order per brand store.');
zf_check((float) ($orders[0]['net_revenue'] ?? 0) === 49500.0 && (float) ($orders[1]['net_revenue'] ?? 0) === 179280.0, 'Each brand order holds its own share of the sale: ' . json_encode(array_column($orders, 'net_revenue')));
zf_check(array_unique(array_column($orders, 'status')) === ['PENDING_PAYMENT'], 'Brand orders wait for payment.');
zf_check((float) ($orders[1]['cogs'] ?? 0) === 69000.0 && (float) ($orders[0]['cogs'] ?? 0) === 9000.0, 'Cost of goods is taken from the SKU database: ' . json_encode(array_column($orders, 'cogs')));

// The same attempt again (double click, retry after a timeout) is the same order, not a second one.
$r = $post($checkoutBody, $attempt);
zf_check($r['status'] === 201 && ($r['json']['checkout']['order_id'] ?? '') === $orderId && zf_provider_calls() === [], 'Repeating the attempt returns the same order without a second invoice: ' . zf_error($r));
$r = $post(['public_token' => bin2hex(random_bytes(32))] + $checkoutBody, $attempt);
zf_check($r['status'] === 409, 'Someone else cannot take over an attempt, got ' . zf_error($r));
zf_check((int) $main->query('SELECT COUNT(*) FROM zerofoods_checkouts')->fetchColumn() === 1 && (int) $main->query('SELECT COUNT(*) FROM website_orders')->fetchColumn() === 2, 'Still exactly one checkout and two brand orders.');

echo "5. Tracking before payment\n";
$track = static fn (array $query, array $headers = []): array => zf_http('GET', $api . '?action=track&' . http_build_query($query), $headers ?: ['Origin: https://zerofoods.id']);
$r = $track(['order' => $orderId, 'token' => $publicToken]);
zf_check($r['status'] === 200 && ($r['json']['order']['payment_status'] ?? '') === 'PENDING' && ($r['json']['order']['payment_url'] ?? '') !== '', 'The shopper can see the unpaid order and the payment link: ' . zf_error($r));
zf_check(count($r['json']['order']['items'] ?? []) === 3 && !str_contains($r['body'], 'Kaliurang') && !str_contains($r['body'], 'sari@example.com') && !str_contains($r['body'], '3456'), 'Tracking shows the items but not the street address, email or phone.');
$viewToken = (string) ($r['json']['order']['view_token'] ?? '');
zf_check($track(['order' => $orderId, 'token' => $viewToken])['status'] === 200, 'The link token from the tracking page works.');
zf_check($track(['order' => strtolower($orderId), 'phone' => '081234567890'])['status'] === 200, 'Order number plus the checkout phone works.');
zf_check($track(['order' => $orderId, 'phone' => '6281234567890'])['status'] === 200, 'The phone may be typed with the country code.');
$r = $track(['order' => $orderId, 'phone' => '081234567891']);
zf_check($r['status'] === 404, 'Another phone number finds nothing, got ' . $r['status']);
$r2 = $track(['order' => 'ZF-20200101-000000', 'phone' => '081234567890']);
zf_check($r2['status'] === 404 && ($r2['json']['error'] ?? '') === ($r['json']['error'] ?? null), 'A wrong order number and a wrong phone give the same answer.');
zf_check($track(['order' => $orderId, 'token' => str_repeat('a', 40)])['status'] === 404, 'A wrong token finds nothing.');
zf_check($track(['order' => $orderId])['status'] === 404, 'An order number alone is not enough.');


echo "6. Payment\n";
$callback = static function (string $server, string $order, string $amount, string $result, ?string $signature = null) use ($merchantCode, $merchantKey): array {
    return zf_http('POST', $server . '/api/zerofoods-commerce/?action=duitku_callback', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
        'merchantCode' => $merchantCode, 'amount' => $amount, 'merchantOrderId' => $order, 'resultCode' => $result,
        'reference' => 'DREF-' . $order, 'paymentCode' => 'VC',
        'signature' => $signature ?? hash_hmac('sha256', $merchantCode . $amount . $order, $merchantKey),
    ]));
};
$status = static fn (): array => (array) $main->query('SELECT payment_status, biteship_order_id, biteship_status, biteship_waybill_id, biteship_routing_code, shipment_error, delivered_at, biteship_actual_price FROM zerofoods_checkouts ORDER BY id LIMIT 1')->fetch();
$strictEnv = $env;
unset($strictEnv['JG_DUITKU_CALLBACK_IP_ALLOWLIST']);
$strict = zf_start($strictEnv);
$r = $callback($strict, $orderId, '243780', '00');
zf_check($r['status'] === 403 && $status()['payment_status'] === 'PENDING', 'A payment notice from an address that is not Duitku is refused, got ' . $r['status']);
$r = $callback($site, $orderId, '243780', '00', str_repeat('0', 64));
zf_check($r['status'] === 422 && $status()['payment_status'] === 'PENDING', 'A payment notice with a wrong signature is refused, got ' . $r['status']);
$r = $callback($site, $orderId, '1000', '00');
zf_check($r['status'] === 422 && $status()['payment_status'] === 'PENDING', 'A correctly signed notice for the wrong amount is refused, got ' . $r['status']);
$r = $callback($site, 'ZF-20200101-000000', '243780', '00');
zf_check($r['status'] === 404, 'A notice for an unknown order is refused, got ' . $r['status']);
$r = $callback($site, $orderId, '243780', '02');
zf_check($r['status'] === 200 && ($r['json']['paid'] ?? null) === false && $status()['payment_status'] === 'FAILED', 'A failed payment is recorded as failed: ' . zf_error($r));

// Paid, while the courier cannot be booked: the payment must still be recorded.
touch($tmp . '/fail-orders');
zf_provider_calls();
$r = $callback($site, $orderId, '243780', '00');
zf_check($r['status'] === 200 && ($r['json']['paid'] ?? null) === true && ($r['json']['shipment_created'] ?? null) === false, 'A paid notice is accepted even when the courier booking fails: ' . zf_error($r));
$now = $status();
zf_check($now['payment_status'] === 'PAID' && $now['biteship_order_id'] === '' && str_contains($now['shipment_error'], 'not available'), 'The order is paid and remembers why the courier was not booked: ' . $now['shipment_error']);
$paidOrders = $main->query('SELECT platform, status, paid_at FROM website_orders ORDER BY platform')->fetchAll();
zf_check(count(array_filter($paidOrders, static fn (array $o): bool => $o['status'] !== 'PENDING_PAYMENT' && $o['paid_at'] !== null)) === 2, 'Both brand orders are marked paid: ' . json_encode(array_column($paidOrders, 'status')));
zf_check((int) $main->query('SELECT COUNT(*) FROM website_metrics_outbox')->fetchColumn() === 2, 'Each brand order is queued for the sales figures once.');
zf_check((int) $sku->query('SELECT uses_count FROM zerofoods_vouchers WHERE id = ' . $hub10Id)->fetchColumn() === 1 && (int) $sku->query('SELECT COUNT(*) FROM zerofoods_voucher_redemptions')->fetchColumn() === 1, 'The voucher use is counted once.');
$r = $preview('HUB10', $cart);
zf_check($r['status'] === 422, 'A single-use voucher stops working once an order with it is paid, got ' . $r['status']);
$r = $track(['order' => $orderId, 'token' => $publicToken]);
zf_check(($r['json']['order']['payment_status'] ?? '') === 'PAID' && ($r['json']['order']['payment_url'] ?? 'x') === '' && in_array('Payment confirmed.', array_column($r['json']['order']['events'] ?? [], 'note'), true), 'Tracking shows the payment and hides the payment link.');

$r = zf_http('GET', $api . '?action=admin_checkouts&filter=to_ship', $dashboard);
zf_check($r['status'] === 200 && ($r['json']['checkouts'][0]['checkout_id'] ?? '') === $orderId && str_contains((string) ($r['json']['checkouts'][0]['shipment_error'] ?? ''), 'not available'), 'The dashboard lists the paid order that still needs a courier: ' . zf_error($r));
zf_check(count($r['json']['checkouts'][0]['brand_orders'] ?? []) === 2 && str_contains((string) ($r['json']['checkouts'][0]['tracking_url'] ?? ''), 'https://zerofoods.id/track.html?order=' . $orderId . '&token=' . $viewToken), 'It shows both brand orders and a tracking link staff can send.');
zf_check(zf_http('GET', $api . '?action=admin_checkouts')['status'] === 401, 'The order list needs a dashboard sign-in.');
$r = zf_http('POST', $api . '?action=admin_retry_shipment', $dashboard, ['order_id' => $orderId]);
zf_check($r['status'] === 502 && str_contains((string) ($r['json']['error'] ?? ''), 'not available'), 'Staff see the courier\'s own reason when a retry fails: ' . zf_error($r));
unlink($tmp . '/fail-orders');
zf_provider_calls();
$r = zf_http('POST', $api . '?action=admin_retry_shipment', $dashboard, ['order_id' => $orderId]);
zf_check($r['status'] === 200 && ($r['json']['shipment']['biteship_order_id'] ?? '') === 'BS-' . $orderId, 'The retry books the courier: ' . zf_error($r));
$calls = zf_provider_calls();
$booking = $calls[0]['payload'] ?? [];
zf_check(count($calls) === 1 && str_ends_with((string) parse_url($calls[0]['url'], PHP_URL_PATH), '/v1/orders') && ($booking['reference_id'] ?? '') === $orderId, 'One Biteship order is made for the checkout.');
zf_check(($booking['courier_company'] ?? '') === 'sicepat' && ($booking['courier_type'] ?? '') === 'reg' && ($booking['origin_collection_method'] ?? '') === 'drop_off' && ($booking['destination_area_id'] ?? '') === $area['destination_area_id'], 'The courier the shopper chose is the one booked.');
zf_check(count($booking['items'] ?? []) === 3 && ($booking['destination_contact_phone'] ?? '') === '081234567890' && ($booking['destination_note'] ?? '') === 'Pagar hitam' && str_contains((string) ($booking['destination_address'] ?? ''), 'Kaliurang'), 'All three products from both stores go in one parcel to the shopper.');
$now = $status();
zf_check($now['biteship_order_id'] === 'BS-' . $orderId && $now['biteship_status'] === 'confirmed' && $now['shipment_error'] === '' && $now['biteship_routing_code'] === 'YOG-55', 'The booking is stored and the earlier error is cleared.');
$r = zf_http('POST', $api . '?action=admin_retry_shipment', $dashboard, ['order_id' => $orderId]);
zf_check($r['status'] === 200 && zf_provider_calls() === [], 'Retrying an order that already has a courier books nothing twice.');

// Duitku repeats its notice: nothing may happen twice.
$r = $callback($site, $orderId, '243780', '00');
zf_check($r['status'] === 200 && ($r['json']['shipment_created'] ?? null) === true && zf_provider_calls() === [], 'A repeated paid notice changes nothing: ' . zf_error($r));
zf_check((int) $sku->query('SELECT uses_count FROM zerofoods_vouchers WHERE id = ' . $hub10Id)->fetchColumn() === 1 && (int) $main->query('SELECT COUNT(*) FROM website_metrics_outbox')->fetchColumn() === 2, 'The voucher and the sales figures are still counted once.');
$r = $callback($site, $orderId, '243780', '02');
zf_check($r['status'] === 200 && $status()['payment_status'] === 'PAID', 'A late "failed" notice cannot undo a paid order.');

echo "7. A second order: Duitku down, then the straight path\n";
$main->exec('DELETE FROM zerofoods_rate_limits');
$cart2 = [['store' => 'zero', 'item_key' => 'syrup:plain:550ml', 'quantity' => 2], ['store' => 'jenanggemi', 'item_key' => 'bubur:original:10sachet', 'quantity' => 3]];
$r = zf_http('POST', $api . '?action=rates', $fromSite, ['items' => $cart2, 'voucher_code' => 'ZEROONLY'] + $area);
// ZERO-only 20%: 2 x 55,200 = 110,400; Jenang Gemi 3 x 55,000 = 165,000; JNE 18,000
$quote2 = (string) (array_column($r['json']['rates'] ?? [], null, 'id')['jne-reg']['quote_token'] ?? '');
zf_check($r['status'] === 200 && ($r['json']['items_subtotal'] ?? null) === 275400, 'Rates for the second cart: ' . json_encode($r['json']['items_subtotal'] ?? $r['json']));
$token2 = bin2hex(random_bytes(32));
$attempt2 = bin2hex(random_bytes(16));
$body2 = ['items' => $cart2, 'voucher_code' => 'ZEROONLY', 'quote_token' => $quote2, 'public_token' => $token2, 'customer' => ['name' => 'Budi Santoso', 'phone' => '0857 1111 2222', 'email' => 'budi@example.com', 'address' => 'Perum Griya Asri Blok C3']];
touch($tmp . '/fail-duitku');
$r = $post($body2, $attempt2);
zf_check($r['status'] === 502 && !isset($r['json']['checkout']) && !str_contains((string) ($r['json']['error'] ?? ''), 'Merchant') && str_contains((string) ($r['json']['error'] ?? ''), 'try again'), 'When Duitku cannot make a payment page the shopper is asked to try again, without Duitku\'s own wording: ' . zf_error($r));
unlink($tmp . '/fail-duitku');
$r = $post($body2, $attempt2);
$order2 = (string) ($r['json']['checkout']['order_id'] ?? '');
zf_check($r['status'] === 201 && ($r['json']['checkout']['payment_total'] ?? null) === 293400 && (int) $main->query('SELECT COUNT(*) FROM zerofoods_checkouts')->fetchColumn() === 2 && (int) $main->query('SELECT COUNT(*) FROM website_orders')->fetchColumn() === 4, 'Trying again finishes the same checkout instead of making another: ' . zf_error($r));
zf_provider_calls();
$r = $callback($site, $order2, '293400', '00');
$calls = zf_provider_calls();
zf_check($r['status'] === 200 && ($r['json']['shipment_created'] ?? null) === true && count($calls) === 1 && ($calls[0]['payload']['courier_company'] ?? '') === 'jne' && ($calls[0]['payload']['origin_collection_method'] ?? '') === 'pickup', 'Payment books the courier straight away: ' . zf_error($r));
zf_check((int) $sku->query('SELECT uses_count FROM zerofoods_vouchers WHERE code_hint <> "" AND store_scope = "zero"')->fetchColumn() === 1, 'The second voucher is counted too.');

echo "8. Courier updates and the tracking page\n";
$hook = static fn (string $url, array $payload, array $headers = []): array => zf_http('POST', $url . '?action=biteship_webhook', $headers, $payload);
$secret = ['X-Zero-Webhook-Secret: ' . $webhookSecret];
$r = zf_http('POST', $api . '?action=biteship_webhook', ['Content-Type: application/json'], '');
zf_check($r['status'] === 200 && ($r['json']['validation'] ?? null) === true, 'Biteship\'s empty test request when the webhook is added is answered: ' . zf_error($r));
$update = ['event' => 'order.status', 'order_id' => 'BS-' . $orderId, 'courier_tracking_id' => 'TRK-' . $orderId, 'courier_waybill_id' => 'SCP000111222', 'status' => 'picked'];
zf_check($hook($api, $update)['status'] === 403 && $hook($api, $update, ['X-Zero-Webhook-Secret: wrong'])['status'] === 403 && $status()['biteship_status'] === 'confirmed', 'Courier updates without the shared secret are refused.');
$r = $hook($api, $update, $secret);
zf_check($r['status'] === 200 && ($r['json']['checkout_id'] ?? '') === $orderId && $status()['biteship_status'] === 'picked' && $status()['biteship_waybill_id'] === 'SCP000111222', 'A signed courier update is stored: ' . zf_error($r));
$r = $hook($api, ['event' => 'order.price', 'order_id' => 'BS-' . $orderId, 'price' => 16500, 'status' => 'picked'], $secret);
zf_check($r['status'] === 200 && (float) $status()['biteship_actual_price'] === 16500.0, 'A price correction from the courier is stored.');
$r = $hook($api, ['event' => 'order.waybill_id', 'order_id' => 'BS-' . $orderId, 'courier_waybill_id' => 'SCP000999888', 'status' => 'picked'], $secret);
zf_check($r['status'] === 200 && $status()['biteship_waybill_id'] === 'SCP000999888', 'A new waybill number is stored.');
zf_check($hook($api, ['event' => 'order.unknown', 'order_id' => 'BS-' . $orderId], $secret)['status'] === 422, 'An unknown kind of update is refused.');
zf_check($hook($api, ['event' => 'order.status', 'order_id' => 'BS-NOT-OURS', 'status' => 'picked'], $secret)['status'] === 409, 'An update for a shipment nobody knows is refused.');
// The older ZERO checkout address receives hub updates too, so Biteship needs only one webhook.
$r = $hook($site . '/api/zero-commerce/', ['event' => 'order.status', 'order_id' => 'BS-' . $orderId, 'status' => 'dropping_off'], $secret);
zf_check($r['status'] === 200 && ($r['json']['checkout_id'] ?? '') === $orderId && $status()['biteship_status'] === 'dropping_off', 'The older ZERO webhook address passes hub updates on: ' . zf_error($r));

zf_provider_calls();
$r = $track(['order' => $orderId, 'token' => $viewToken]);
$notes = array_column($r['json']['order']['events'] ?? [], 'note');
zf_check($r['status'] === 200 && ($r['json']['order']['shipment_status'] ?? '') === 'dropping_off' && ($r['json']['order']['waybill_id'] ?? '') === 'SCP000999888' && array_key_exists('closes_at', $r['json']['order'] ?? []) && $r['json']['order']['closes_at'] === null, 'Tracking shows where the parcel is: ' . zf_error($r));
zf_check(in_array('Parcel is out for delivery', $notes, true) && in_array('Picked up from Zero Foods.', $notes, true) && in_array('Payment confirmed.', $notes, true), 'The timeline joins courier scans with our own steps: ' . json_encode($notes));
$times = array_map(static fn (array $e): int => (int) strtotime((string) $e['at']), $r['json']['order']['events'] ?? []);
$sorted = $times;
rsort($sorted);
zf_check($times === $sorted && !in_array(0, $times, true), 'Newest first, every entry dated.');
$track(['order' => $orderId, 'token' => $viewToken]);
zf_check(count(zf_provider_calls()) === 1, 'Courier history is asked for once and then remembered for a while.');

$r = $hook($api, ['event' => 'order.status', 'order_id' => 'BS-' . $orderId, 'status' => 'delivered'], $secret);
$deliveredAt = (string) $status()['delivered_at'];
zf_check($r['status'] === 200 && $deliveredAt !== '', 'Delivery is recorded with its time.');
$hook($api, ['event' => 'order.status', 'order_id' => 'BS-' . $orderId, 'status' => 'delivered'], $secret);
zf_check((string) $status()['delivered_at'] === $deliveredAt, 'A repeated "delivered" does not move the delivery time.');
$r = $track(['order' => $orderId, 'token' => $viewToken]);
$closes = strtotime((string) ($r['json']['order']['closes_at'] ?? ''));
zf_check($r['status'] === 200 && $closes === strtotime($deliveredAt . ' UTC') + 86400, 'After delivery the page says it stays open for 24 more hours: ' . json_encode($r['json']['order']['closes_at'] ?? null));
$main->exec('UPDATE zerofoods_checkouts SET delivered_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 23 HOUR) WHERE checkout_id = ' . $main->quote($orderId));
zf_check($track(['order' => $orderId, 'token' => $viewToken])['status'] === 200, 'Twenty-three hours after delivery the page is still open.');
$main->exec('UPDATE zerofoods_checkouts SET delivered_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 25 HOUR) WHERE checkout_id = ' . $main->quote($orderId));
foreach ([['token' => $viewToken], ['token' => $publicToken], ['phone' => '081234567890']] as $way) {
    $r = $track(['order' => $orderId] + $way);
    zf_check($r['status'] === 410 && ($r['json']['closed'] ?? null) === true && !isset($r['json']['order']), 'Twenty-five hours after delivery the page is closed (' . key($way) . '), got ' . $r['status']);
}
zf_check($track(['order' => $orderId, 'token' => str_repeat('b', 40)])['status'] === 404, 'A closed order still tells strangers nothing.');
$r = zf_http('GET', $api . '?action=admin_checkouts&filter=delivered', $dashboard);
zf_check(array_column($r['json']['checkouts'] ?? [], 'checkout_id') === [$orderId], 'The dashboard still has the delivered order.');
$r = zf_http('GET', $api . '?action=admin_checkouts&filter=in_transit', $dashboard);
zf_check(array_column($r['json']['checkouts'] ?? [], 'checkout_id') === [$order2], 'The second order is on its way.');

echo "9. Shipping label\n";
zf_check(zf_http('GET', $api . '?action=label&order=' . $orderId)['status'] === 401, 'The label needs a dashboard sign-in.');
$r = zf_http('GET', $api . '?action=label&order=' . $orderId, $dashboard);
zf_check($r['status'] === 200 && str_contains($r['headers'], 'text/html') && str_contains($r['body'], $orderId) && str_contains($r['body'], 'SCP000999888') && str_contains($r['body'], 'Sari Wulandari') && str_contains($r['body'], 'Kaliurang'), 'The label has the order, waybill and address.');
zf_check(substr_count($r['body'], '<li>') === 3 && str_contains($r['body'], 'Jenang Gemi') && str_contains($r['body'], 'ZERO / ZFIT') && str_contains($r['body'], '<svg'), 'It lists every product from both stores and draws the barcode.');
zf_check(stripos($r['headers'], "content-security-policy: default-src 'none'") !== false, 'The label page can load nothing from outside.');
zf_check(zf_http('GET', $api . '?action=label&order=ZF-20200101-000000', $dashboard)['status'] === 404, 'A label for an unknown order is 404.');

echo "10. Reseller and drop-ship requests\n";
$main->exec('DELETE FROM zerofoods_rate_limits');
$request = ['name' => 'Rina Kartika', 'business' => 'Kopi Senja', 'phone' => '+62 813 9999 0000', 'email' => 'rina@example.com', 'city' => 'Bandung', 'type' => 'cafe', 'volume' => '50 bottles a month', 'brands' => ['ZERO', 'Jenang Gemi', 'Something else'], 'channels' => ['Cafe'], 'message' => "We run two cafes.\nCan we get a price list?", 'website' => ''];
$r = zf_http('POST', $api . '?action=reseller', $fromSite, $request);
zf_check($r['status'] === 200 && ($r['json']['received'] ?? null) === true, 'A reseller request is received: ' . zf_error($r));
$saved = $main->query('SELECT * FROM zerofoods_reseller_inquiries')->fetchAll();
zf_check(count($saved) === 1 && $saved[0]['phone'] === '081399990000' && $saved[0]['brands'] === 'ZERO, Jenang Gemi' && $saved[0]['status'] === 'new' && str_contains($saved[0]['message'], "\n"), 'It is stored cleanly, and only real brands are kept: ' . json_encode($saved[0]['brands'] ?? null));
$r = zf_http('POST', $api . '?action=reseller', $fromSite, ['website' => 'http://spam.example'] + $request);
zf_check($r['status'] === 200 && (int) $main->query('SELECT COUNT(*) FROM zerofoods_reseller_inquiries')->fetchColumn() === 1, 'A form filled in by a spam robot is dropped quietly.');
$r = zf_http('POST', $api . '?action=reseller', $fromSite, ['type' => 'hacker'] + $request);
zf_check($r['status'] === 422, 'An unknown request type is refused, got ' . $r['status']);
for ($i = 0; $i < 3; $i++) {
    zf_http('POST', $api . '?action=reseller', $fromSite, ['name' => 'Rina ' . $i] + $request);
}
$r = zf_http('POST', $api . '?action=reseller', $fromSite, ['name' => 'Rina six'] + $request);
zf_check($r['status'] === 429 && stripos($r['headers'], 'retry-after:') !== false && (int) $main->query('SELECT COUNT(*) FROM zerofoods_reseller_inquiries')->fetchColumn() === 4, 'More than five requests an hour from one address are held back, got ' . $r['status']);
zf_check(zf_http('GET', $api . '?action=admin_resellers')['status'] === 401, 'Reseller requests are only visible to the dashboard.');
$r = zf_http('GET', $api . '?action=admin_resellers&status=new', $dashboard);
zf_check($r['status'] === 200 && count($r['json']['resellers'] ?? []) === 4, 'The dashboard lists new requests: ' . zf_error($r));
$firstId = (int) min(array_column($r['json']['resellers'] ?? [['id' => 0]], 'id'));
$r = zf_http('POST', $api . '?action=admin_reseller_update', $dashboard, ['id' => $firstId, 'status' => 'contacted', 'staff_note' => 'Sent the price list.']);
zf_check($r['status'] === 200, 'A request can be marked as contacted: ' . zf_error($r));
$r = zf_http('GET', $api . '?action=admin_resellers&status=contacted', $dashboard);
zf_check(count($r['json']['resellers'] ?? []) === 1 && ($r['json']['resellers'][0]['staff_note'] ?? '') === 'Sent the price list.', 'The note is kept with it.');
zf_check(zf_http('POST', $api . '?action=admin_reseller_update', $dashboard, ['id' => $firstId, 'status' => 'deleted'])['status'] === 422, 'An unknown status is refused.');

echo "11. Dashboard: overview and product pages\n";
$r = zf_http('GET', $api . '?action=admin_overview', $dashboard);
$overview = $r['json'] ?? [];
zf_check($r['status'] === 200 && array_column($overview['sites'] ?? [], 'id') === ['zerofoods', 'zero', 'zfit', 'jenanggemi'], 'The overview lists the hub and the three brand sites: ' . zf_error($r));
zf_check(($overview['counts']['paid_7d'] ?? null) === 2 && ($overview['counts']['revenue_7d'] ?? null) === 228780 + 275400 && ($overview['counts']['to_ship'] ?? null) === 0 && ($overview['counts']['in_transit'] ?? null) === 1 && ($overview['counts']['resellers_new'] ?? null) === 3, 'Its counts match what happened: ' . json_encode($overview['counts'] ?? null));
$steps = array_column($overview['readiness']['steps'] ?? [], 'ok', 'id');
zf_check(($overview['readiness']['ready'] ?? null) === true && ($overview['readiness']['live'] ?? null) === false && count($steps) === 6 && !in_array(false, $steps, true), 'The overview says what checkout still needs (nothing here, and that it is a sandbox): ' . json_encode($overview['readiness'] ?? null));
zf_check(!str_contains($r['body'], $merchantKey) && !str_contains($r['body'], $webhookSecret) && !str_contains($r['body'], $signingSecret) && !str_contains($r['body'], 'biteship_test.'), 'The overview never carries a secret.');
$byId = array_column($overview['products'] ?? [], null, 'id');
zf_check(count($byId) === 7 && ($byId['zero-syrup']['live'] ?? null) === true && ($byId['zero-drops']['live'] ?? null) === false, 'Every product page is listed, with whether it is on sale right now.');
zf_check(($overview['enabled'] ?? null) === true && ($overview['mode'] ?? '') === 'sandbox', 'It says checkout is open and in sandbox mode.');
$edit = $byId['zero-syrup'] ?? [];
$edit['ingredients'] = ['Water', 'Sucralose', '<b>Natural flavour</b>'];
$edit['tagline'] = 'Sugar-free syrup, tested by an independent lab.';
$r = zf_http('POST', $api . '?action=admin_product_save', $dashboard, ['product' => $edit]);
zf_check($r['status'] === 200, 'A product page can be edited: ' . zf_error($r));
$r = zf_http('GET', $api . '?action=catalog', $fromSite);
$live = array_column($r['json']['products'] ?? [], null, 'id');
zf_check(($live['zero-syrup']['ingredients'] ?? null) === ['Water', 'Sucralose', '<b>Natural flavour</b>'] && ($live['zero-syrup']['tagline'] ?? '') === 'Sugar-free syrup, tested by an independent lab.', 'The edit shows on the site, and markup stays plain text for the site to escape.');
$hide = $byId['zfit-fiber-syrup'] ?? [];
$hide['visible'] = false;
zf_check(zf_http('POST', $api . '?action=admin_product_save', $dashboard, ['product' => $hide])['status'] === 200, 'A product can be hidden.');
$r = zf_http('GET', $api . '?action=catalog', $fromSite);
zf_check(!in_array('zfit-fiber-syrup', array_column($r['json']['products'] ?? [], 'id'), true), 'A hidden product leaves the site.');
$r = zf_http('POST', $api . '?action=rates', $fromSite, ['items' => [$cart[1]]] + $area);
zf_check($r['status'] === 200, 'Hiding a page does not block its store item (the store switch does that): ' . zf_error($r));
$bad = $edit;
$bad['gallery'] = ['javascript:alert(1)'];
zf_check(zf_http('POST', $api . '?action=admin_product_save', $dashboard, ['product' => $bad])['status'] === 422, 'A photo link that is not HTTPS or a site path is refused.');
$bad = $edit;
$bad['brand'] = 'other';
zf_check(zf_http('POST', $api . '?action=admin_product_save', $dashboard, ['product' => $bad])['status'] === 422, 'A product must belong to one of the three brands.');
zf_check(zf_http('POST', $api . '?action=admin_product_save', ['Cookie: jg_admin_session=' . $sessionId], ['product' => $edit])['status'] === 403, 'Editing needs the dashboard CSRF token.');
zf_check(zf_http('GET', $api . '?action=admin_overview')['status'] === 401 && zf_http('GET', $api . '?action=admin_nope', $dashboard)['status'] === 404 && zf_http('GET', $api . '?action=admin_nope')['status'] === 401, 'Dashboard routes need a sign-in before they say anything.');
$r = zf_http('GET', $api . '?action=admin_vouchers', $dashboard);
zf_check($r['status'] === 200 && count($r['json']['vouchers'] ?? []) === 6 && !preg_match('/HUB10|ZEROONLY|OVERRIDE15/', $r['body']), 'Vouchers are listed without their codes: ' . zf_error($r));

echo "12. The GOD key on a real database\n";
$r = zf_http('POST', $site . '/api/god/?action=create', $dashboard, ['password' => $branchPassword]);
$godKey = (string) ($r['json']['key'] ?? '');
zf_check($r['status'] === 201 && preg_match('/^god_[A-Za-z0-9_-]{43}$/', $godKey) === 1, 'The GOD key can be made: ' . zf_error($r));
$god = ['Authorization: Bearer ' . $godKey];
$keyRow = $main->query('SELECT * FROM god_keys')->fetchAll();
zf_check(count($keyRow) === 1 && strlen($keyRow[0]['key_hash']) === 64 && !str_contains(json_encode($keyRow), substr($godKey, 4)), 'It is one row holding only a hash.');
zf_check(zf_http('POST', $site . '/api/god/?action=create', $dashboard, ['password' => $branchPassword])['status'] === 409, 'A second key is refused.');
$r = zf_http('GET', $api . '?action=admin_overview', $god);
zf_check($r['status'] === 200 && !preg_match('/^set-cookie:/mi', $r['headers']), 'The key reads the dashboard routes without a session: ' . zf_error($r));
$r = zf_http('POST', $api . '?action=admin_voucher_save', $god, ['code' => 'GODMADE', 'discount_percent' => 5, 'stacking_mode' => 'compound', 'store_scope' => 'all', 'starts_at' => $in(-1), 'ends_at' => $in(3)]);
zf_check($r['status'] === 200, 'The key makes changes without the CSRF token: ' . zf_error($r));
$r = zf_http('POST', $api . '?action=admin_product_save', $god, ['product' => ['visible' => true] + $hide]);
zf_check($r['status'] === 200 && (string) $sku->query('SELECT updated_by FROM zerofoods_products WHERE id = "zfit-fiber-syrup"')->fetchColumn() === 'GOD key', 'Changes made with the key are signed "GOD key": ' . zf_error($r));
zf_check(zf_http('GET', $api . '?action=admin_overview', ['Authorization: Bearer god_' . str_repeat('A', 43)])['status'] === 401, 'A wrong key is refused.');
$r = zf_http('POST', $api . '?action=duitku_callback', array_merge($god, ['Content-Type: application/x-www-form-urlencoded']), http_build_query(['merchantCode' => $merchantCode, 'amount' => '293400', 'merchantOrderId' => $order2, 'resultCode' => '00', 'signature' => 'forged']));
zf_check($r['status'] === 422, 'Even the GOD key cannot fake a payment, got ' . $r['status']);
$r = zf_http('GET', $site . '/api/god/apis', $god);
zf_check($r['status'] === 200 || $r['status'] === 404, 'The route list is reachable (404 only because the test server has no rewrite rule).');
$r = zf_http('GET', $site . '/api/god/?action=apis', $god);
$listed = array_filter($r['json']['routes'] ?? [], static fn (array $route): bool => $route['path'] === '/api/zerofoods-commerce/');
zf_check($r['status'] === 200 && count($listed) >= 16, 'The route list includes the hub commerce routes (' . count($listed) . ').');
$outcomes = $main->query('SELECT outcome, COUNT(*) AS n FROM god_access_log GROUP BY outcome')->fetchAll(PDO::FETCH_KEY_PAIR);
zf_check(($outcomes['created'] ?? 0) === 1 && ($outcomes['allowed'] ?? 0) >= 5 && ($outcomes['wrong_key'] ?? 0) === 1, 'Every use and refusal is in the log: ' . json_encode($outcomes));
$r = zf_http('POST', $site . '/api/god/?action=delete', $god);
zf_check($r['status'] === 200 && (int) $main->query('SELECT COUNT(*) FROM god_keys')->fetchColumn() === 0 && zf_http('GET', $api . '?action=admin_overview', $god)['status'] === 401, 'The key deletes itself and stops working.');

echo "13. Checkout switched off\n";
$closed = zf_start(['JG_ZEROFOODS_COMMERCE_ENABLED' => 'false'] + $env);
$closedApi = $closed . '/api/zerofoods-commerce/';
$r = zf_http('GET', $closedApi . '?action=catalog', $fromSite);
zf_check($r['status'] === 200 && ($r['json']['checkout_enabled'] ?? null) === false && ($r['json']['preview'] ?? null) === true && count($r['json']['products'] ?? []) === 3, 'With checkout off the range still shows, marked as not taking orders.');
foreach ([['GET', 'areas&q=mlati', null], ['POST', 'voucher', ['voucher_code' => 'ZEROONLY', 'items' => $cart]], ['POST', 'rates', ['items' => $cart] + $area], ['POST', 'checkout', $body2]] as [$verb, $what, $payload]) {
    $r = zf_http($verb, $closedApi . '?action=' . $what, $fromSite, $payload);
    zf_check($r['status'] === 409 && str_contains((string) ($r['json']['error'] ?? ''), 'not open yet'), "With checkout off, {$what} is refused, got " . zf_error($r));
}
zf_check(zf_http('GET', $closedApi . '?action=track&order=' . $order2 . '&token=' . $token2, $fromSite)['status'] === 200, 'People who already ordered can still track.');
zf_check($callback($closed, $order2, '293400', '00')['status'] === 200, 'Payments for orders already placed are still recorded.');
zf_check(zf_http('POST', $closedApi . '?action=reseller', $fromSite, ['website' => 'x'] + $request)['status'] === 200, 'The reseller form still works.');

echo "14. Guessing voucher codes\n";
$main->exec('DELETE FROM zerofoods_rate_limits');
$tries = 0;
do {
    $r = $preview('GUESS' . $tries, $cart);
    $tries++;
} while ($r['status'] === 422 && $tries < 60);
zf_check($r['status'] === 429 && $tries >= 21 && $tries <= 42, "Voucher guessing is stopped after about twenty tries (stopped at {$tries}), got " . $r['status']);
zf_check($preview('ZEROONLY', $cart)['status'] === 429, 'While held back, even a real code is not confirmed.');

$errors = is_file($tmp . '/php-error.log') ? trim((string) file_get_contents($tmp . '/php-error.log')) : '';
echo "15. The same payment notice arriving several times at once\n";
// Duitku repeats a notice until it is answered, and staff can press "book the courier again" meanwhile.
// Whatever arrives together, an order is marked paid once, its voucher counted once, one courier booked.
$main->exec('DELETE FROM zerofoods_rate_limits');
// PHP's test server answers one request at a time, so six of them stand in for a busy web server.
$six = [$site, zf_start($env), zf_start($env), zf_start($env), zf_start($env), zf_start($env)];
$r = zf_http('POST', $api . '?action=rates', $fromSite, ['items' => $cart2, 'voucher_code' => 'ZEROONLY'] + $area);
$token3 = bin2hex(random_bytes(32));
$body3 = ['quote_token' => (string) (array_column($r['json']['rates'] ?? [], null, 'id')['jne-reg']['quote_token'] ?? ''), 'public_token' => $token3] + $body2;
$r = $post($body3, bin2hex(random_bytes(16)));
$order3 = (string) ($r['json']['checkout']['order_id'] ?? '');
zf_check($r['status'] === 201 && $order3 !== '' && $order3 !== $order2, 'A third order is placed: ' . zf_error($r));
$usesBefore = (int) $sku->query('SELECT uses_count FROM zerofoods_vouchers WHERE store_scope = "zero" AND code_hint <> ""')->fetchColumn();
touch($tmp . '/slow-providers');
zf_provider_calls();
$started = microtime(true);
zf_http_together(array_map(static fn (string $server): array => ['GET', $server . '/api/zerofoods-commerce/?action=areas&q=mlati', $fromSite, null], $six));
$elapsed = microtime(true) - $started;
$workers = count(array_unique(array_column(zf_provider_calls(), 'pid')));
zf_check($workers === 6 && $elapsed < 1.5, sprintf('Six requests really run at the same time (%d servers answered in %.2fs); without that this section proves nothing.', $workers, $elapsed));
$notice = http_build_query([
    'merchantCode' => $merchantCode, 'amount' => '293400', 'merchantOrderId' => $order3, 'resultCode' => '00', 'reference' => 'DREF-' . $order3, 'paymentCode' => 'VC',
    'signature' => hash_hmac('sha256', $merchantCode . '293400' . $order3, $merchantKey),
]);
$together = array_map(static fn (string $server): array => ['POST', $server . '/api/zerofoods-commerce/?action=duitku_callback', ['Content-Type: application/x-www-form-urlencoded'], $notice], array_slice($six, 0, 5));
$together[] = ['POST', $six[5] . '/api/zerofoods-commerce/?action=admin_retry_shipment', $dashboard, ['order_id' => $order3]];
$answers = zf_http_together($together);
unlink($tmp . '/slow-providers');
$bookings = array_values(array_filter(zf_provider_calls(), static fn (array $call): bool => str_ends_with((string) parse_url((string) $call['url'], PHP_URL_PATH), '/v1/orders')));
$statuses = array_column($answers, 'status');
zf_check(count($bookings) === 1, 'Six requests at once book the courier exactly once (booked ' . count($bookings) . ' times; answers ' . implode(', ', $statuses) . ').');
zf_check(array_slice($statuses, 0, 5) === [200, 200, 200, 200, 200], 'Every copy of the payment notice is answered 200, so Duitku stops repeating it: ' . implode(', ', $statuses));
// The staff retry either finds the courier booked, or got its turn before the payment was recorded.
$retry = $answers[5];
zf_check($retry['status'] === 200 || ($retry['status'] === 409 && str_contains((string) ($retry['json']['error'] ?? ''), 'Only paid orders')), 'The staff retry gets a straight answer: ' . $retry['status'] . ' ' . json_encode($retry['json']));
$row3 = (array) $main->query('SELECT id, payment_status, biteship_order_id FROM zerofoods_checkouts WHERE checkout_id = ' . $main->quote($order3))->fetch();
zf_check(($row3['payment_status'] ?? '') === 'PAID' && ($row3['biteship_order_id'] ?? '') === 'BS-' . $order3, 'The order ends up paid with its one booking.');
zf_check((int) $sku->query('SELECT uses_count FROM zerofoods_vouchers WHERE store_scope = "zero" AND code_hint <> ""')->fetchColumn() === $usesBefore + 1, 'The voucher is counted once.');
zf_check((int) $main->query('SELECT COUNT(*) FROM zerofoods_shipment_events WHERE note = "Payment confirmed." AND checkout_row_id = ' . (int) ($row3['id'] ?? 0))->fetchColumn() === 1, 'The timeline says "Payment confirmed." once.');

// Two lines are meant to be there: this run made the courier fail once and Duitku fail once on purpose,
// and the server log is where staff read why.
$expected = [
    'the courier failure' => '/Paid Zero Foods order needs Biteship retry: ' . preg_quote($orderId, '/') . ' - Courier is not available for this route$/',
    'the Duitku failure' => '/Zero Foods commerce provider error \(checkout, HTTP 502\): Duitku did not create a payment page: Merchant is not active$/',
];
$lines = array_values(array_filter(explode("\n", $errors), static fn (string $line): bool => $line !== ''));
$unexpected = $lines;
foreach ($expected as $what => $pattern) {
    $hits = preg_grep($pattern, $lines);
    zf_check(count($hits) === 1, "The server log records {$what} once (found " . count($hits) . ').');
    $unexpected = array_diff($unexpected, $hits);
}
zf_check($unexpected === [], "PHP reported errors during the run:\n" . implode("\n", array_slice($unexpected, 0, 12)));

if ($failures > 0) {
    fwrite(STDERR, "zerofoods-commerce-http-test: {$failures} failure(s) in {$checks} checks\n");
    exit(1);
}
echo "zerofoods-commerce-http-test: ok ({$checks} checks)\n";
