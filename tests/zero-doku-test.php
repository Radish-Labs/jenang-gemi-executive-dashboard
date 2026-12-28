<?php
declare(strict_types=1);

// The parts of the DOKU payment that need no database and no server. The whole way is tested by zero-doku-run-test.php.

// This folder may end up on a web server. Nothing here is for visitors.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

foreach ([
    'JG_ZERO_COMMERCE_ENABLED=true',
    'JG_ZERO_COMMERCE_MODE=sandbox',
    'JG_ZERO_COMMERCE_SIGNING_SECRET=zero-doku-test-secret-that-is-long-enough',
    'JG_ZERO_SHIPPING_WEIGHTS_JSON={"250ml":480}',
    'JG_ZERO_COMMERCE_API_URL=https://dashboard.example/api/zero-commerce/',
    'JG_ZERO_PUBLIC_SITE_URL=https://shop.example',
    'JG_ZERO_PAYMENT_PROVIDER=doku',
    'JG_ZERO_PAYMENT_HELD_BY=EZkart',
    'JG_DOKU_CLIENT_ID=TEST-SHOP',
    'JG_DOKU_SECRET_KEY=made-up-secret',
    'JG_DOKU_PAYMENT_METHODS=',
    'JG_DOKU_PAYMENT_MINUTES=60',
    'JG_ZERO_TEST_PAYMENTS_COUNT=false',
    'JG_DOKU_TEST_URL=',
    'JG_BITESHIP_TEST_URL=',
] as $setting) {
    putenv($setting);
}

require_once dirname(__DIR__) . '/zero-doku-bootstrap.php';

function doku_expect(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

/** The text of the refusal, or "accepted". */
function doku_refusal(callable $work): string
{
    try {
        $work();
        return 'accepted';
    } catch (RuntimeException $error) {
        return $error::class . ': ' . $error->getMessage();
    }
}

/** Runs $work with other settings and puts the old ones back. */
function doku_with(array $settings, callable $work): mixed
{
    $before = [];
    foreach ($settings as $key => $value) {
        $before[$key] = (string) getenv($key);
        putenv("$key=$value");
    }
    try {
        return $work();
    } finally {
        foreach ($before as $key => $value) {
            putenv("$key=$value");
        }
    }
}

// ----- Signature. The expected values come from a second implementation in Node, so that a mistake cannot confirm itself.

$samples = [
    ['TEST-SHOP', 'made-up-secret', 'request-1', '2026-12-28T03:39:30Z', '/checkout/v1/payment', '{"order":{"amount":60000,"invoice_number":"ZEROWEB-20261228-096176"}}'],
    ['TEST-SHOP', 'made-up-secret', 'request-2', '2026-12-28T03:39:30Z', '/orders/v1/status/ZEROWEB-20261228-096176', null],
    ['Another Shop', 'ünïcode secret', 'request-3', '2027-01-01T00:00:00Z', '/api/zero-commerce/doku/', "{\"name\":\"Crème – 甘\",\n \"slash\":\"a/b\"}"],
    ['TEST-SHOP', 'made-up-secret', 'request-4', '2026-12-28T03:39:30Z', '/api/zero-commerce/doku/', ''],
];
$fromNode = [
    'HMACSHA256=2SUQ6zAguuXjJIZeYZtNgiDSa6t2U2jaGbpSbn7UzCQ=',
    'HMACSHA256=QPnS4NS1pap1Y2u765dLXVynpB9OyCfog0ETP4qWrfc=',
    'HMACSHA256=XXffEatY3XiGBQC4OAn4hzQAtfutWTIUeP2cmHQZzsk=',
    'HMACSHA256=H3667Tea0OiHY3zwzpBf7oXPPtyWM+uCurBnXdzfIZ4=',
];
foreach ($samples as $index => $sample) {
    doku_expect($fromNode[$index], jg_zero_doku_signature(...$sample), 'Signature ' . ($index + 1) . ' must equal the one made by Node.');
}
if (trim((string) shell_exec('command -v node')) !== '') {
    $script = 'const c=require("crypto");const out=JSON.parse(process.argv[1]).map(([id,secret,request,time,target,body])=>{'
        . 'const lines=["Client-Id:"+id,"Request-Id:"+request,"Request-Timestamp:"+time,"Request-Target:"+target];'
        . 'if(body!==null)lines.push("Digest:"+c.createHash("sha256").update(body,"utf8").digest("base64"));'
        . 'return "HMACSHA256="+c.createHmac("sha256",secret).update(lines.join("\n"),"utf8").digest("base64")});console.log(JSON.stringify(out))';
    $command = 'node -e ' . escapeshellarg($script) . ' ' . escapeshellarg((string) json_encode($samples));
    doku_expect($fromNode, json_decode((string) shell_exec($command), true), 'Node must still give the values written down here.');
}

$body = '{"order":{"invoice_number":"ZEROWEB-20261228-096176","amount":60000},"transaction":{"status":"SUCCESS"}}';
$ours = '/api/zero-commerce/doku/';
$headers = static fn (array $change = []): array => $change + [
    'HTTP_CLIENT_ID' => 'TEST-SHOP',
    'HTTP_REQUEST_ID' => 'request-9',
    'HTTP_REQUEST_TIMESTAMP' => '2026-12-28T03:39:30Z',
    'HTTP_SIGNATURE' => jg_zero_doku_signature('TEST-SHOP', 'made-up-secret', 'request-9', '2026-12-28T03:39:30Z', $ours, $body),
];
doku_expect(true, jg_zero_doku_signature_is_valid($headers(), $body, [$ours]), 'A signed message must be accepted.');
doku_expect(true, jg_zero_doku_signature_is_valid($headers(), $body, ['/moved/doku/', $ours]), 'The address that was really asked may also be the signed one.');
doku_expect(false, jg_zero_doku_signature_is_valid($headers(), $body, ['/moved/doku/']), 'Signed for another address.');
doku_expect(false, jg_zero_doku_signature_is_valid($headers(), $body . ' ', [$ours]), 'One more space is another message.');
doku_expect(false, jg_zero_doku_signature_is_valid($headers(['HTTP_CLIENT_ID' => 'OTHER']), $body, [$ours]), 'Another Client-Id.');
doku_expect(false, jg_zero_doku_signature_is_valid($headers(['HTTP_CLIENT_ID' => '']), $body, [$ours]), 'No Client-Id.');
doku_expect(false, jg_zero_doku_signature_is_valid($headers(['HTTP_REQUEST_ID' => 'request-10']), $body, [$ours]), 'Another Request-Id.');
doku_expect(false, jg_zero_doku_signature_is_valid($headers(['HTTP_REQUEST_TIMESTAMP' => '2026-12-29T03:39:30Z']), $body, [$ours]), 'Another time.');
doku_expect(false, jg_zero_doku_signature_is_valid($headers(['HTTP_SIGNATURE' => '']), $body, [$ours]), 'No signature.');
doku_expect(false, jg_zero_doku_signature_is_valid($headers(['HTTP_SIGNATURE' => 'HMACSHA256=']), $body, [$ours]), 'An empty signature.');
doku_expect(false, jg_zero_doku_signature_is_valid([], $body, [$ours]), 'No headers at all.');
doku_expect(false, doku_with(['JG_DOKU_SECRET_KEY' => 'other'], static fn (): bool => jg_zero_doku_signature_is_valid($headers(), $body, [$ours])), 'Another secret.');

$noDatabase = static fn (): PDO => throw new LogicException('The database must not be opened.');
$post = ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => $ours];
doku_expect([401, null], jg_zero_doku_receive($noDatabase, $post + ['HTTP_CLIENT_ID' => 'TEST-SHOP'], $body), 'An unsigned message is refused before the database is opened.');
doku_expect([405, null], jg_zero_doku_receive($noDatabase, ['REQUEST_METHOD' => 'GET'] + $headers(), $body), 'Only POST.');
doku_expect([404, null], doku_with(['JG_DOKU_SECRET_KEY' => ''], static fn (): array => jg_zero_doku_receive($noDatabase, $post + $headers(), $body)), 'Without keys there is no address.');

// ----- Settings

doku_expect(
    ['mode' => 'sandbox', 'held_by' => 'EZkart', 'methods' => [], 'minutes' => 60, 'notification_url' => 'https://dashboard.example/api/zero-commerce/doku/', 'site_url' => 'https://shop.example'],
    jg_zero_doku_settings(),
    'The settings of the shop.'
);
doku_expect('duitku', doku_with(['JG_ZERO_PAYMENT_PROVIDER' => ''], 'jg_zero_payment_provider'), 'Without a setting nothing changes.');
doku_expect('DOKU', doku_with(['JG_ZERO_PAYMENT_HELD_BY' => ''], 'jg_zero_payment_held_by'), 'Without a name it is DOKU.');
doku_expect(['QRIS', 'VIRTUAL_ACCOUNT_BCA'], doku_with(['JG_DOKU_PAYMENT_METHODS' => ' qris, VIRTUAL_ACCOUNT_BCA,,QRIS '], 'jg_zero_doku_payment_methods'), 'The list is tidied up.');
doku_expect(JG_ZERO_DOKU_SANDBOX_URL, jg_zero_doku_base_url(), 'Sandbox.');
doku_expect(JG_ZERO_DOKU_PRODUCTION_URL, doku_with(['JG_ZERO_COMMERCE_MODE' => 'production'], 'jg_zero_doku_base_url'), 'Production.');
doku_expect('http://127.0.0.1:4901', doku_with(['JG_DOKU_TEST_URL' => 'http://127.0.0.1:4901'], 'jg_zero_doku_base_url'), 'The stand-in.');
doku_expect('http://localhost:4901', doku_with(['JG_DOKU_TEST_URL' => 'http://localhost:4901'], 'jg_zero_doku_base_url'), 'The stand-in by name.');

foreach ([
    'an unknown provider' => [['JG_ZERO_PAYMENT_PROVIDER' => 'dokku'], 'jg_zero_payment_provider'],
    'no Client ID' => [['JG_DOKU_CLIENT_ID' => ''], 'jg_zero_doku_settings'],
    'no Secret Key' => [['JG_DOKU_SECRET_KEY' => ''], 'jg_zero_doku_settings'],
    '9 minutes' => [['JG_DOKU_PAYMENT_MINUTES' => '9'], 'jg_zero_doku_settings'],
    '1441 minutes' => [['JG_DOKU_PAYMENT_MINUTES' => '1441'], 'jg_zero_doku_settings'],
    'an hour in words' => [['JG_DOKU_PAYMENT_MINUTES' => 'one hour'], 'jg_zero_doku_settings'],
    'a payment method with a space' => [['JG_DOKU_PAYMENT_METHODS' => 'QRIS BCA'], 'jg_zero_doku_settings'],
    'a website without https in production' => [['JG_ZERO_COMMERCE_MODE' => 'production', 'JG_ZERO_PUBLIC_SITE_URL' => 'http://shop.example'], 'jg_zero_doku_settings'],
    'an API address with a query' => [['JG_ZERO_COMMERCE_API_URL' => 'https://dashboard.example/api/?a=b'], 'jg_zero_doku_settings'],
    'an API address without a host' => [['JG_ZERO_COMMERCE_API_URL' => '/api/zero-commerce/'], 'jg_zero_doku_settings'],
    'a stand-in in production' => [['JG_ZERO_COMMERCE_MODE' => 'production', 'JG_DOKU_TEST_URL' => 'http://127.0.0.1:4901'], 'jg_zero_doku_settings'],
    'a courier stand-in in production' => [['JG_ZERO_COMMERCE_MODE' => 'production', 'JG_BITESHIP_TEST_URL' => 'http://127.0.0.1:4901'], static fn (): string => jg_zero_stand_in_url('JG_BITESHIP_TEST_URL')],
] as $what => [$settings, $work]) {
    doku_expect(true, str_starts_with(doku_with($settings, static fn (): string => doku_refusal($work)), JGZeroSettingException::class), "Refused: $what.");
}
foreach ([
    'https://127.0.0.1:4901', 'http://127.0.0.1', 'http://127.0.0.1:4901/', 'http://127.0.0.1:4901/x', 'http://127.0.0.1:0', 'http://127.0.0.1:99999', 'http://127.0.0.1.example.com:80',
    'http://localhost.example.com:80', 'http://user@127.0.0.1:80', 'http://127.0.0.1:80@example.com', 'http://10.0.0.5:4901', 'http://example.com:4901', 'api-sandbox.doku.com', "http://127.0.0.1:4901\nx",
] as $address) {
    doku_expect(true, str_starts_with(doku_with(['JG_DOKU_TEST_URL' => $address], static fn (): string => doku_refusal('jg_zero_doku_base_url')), JGZeroSettingException::class), "Refused as a stand-in: $address");
}
doku_expect(['provider' => 'doku', 'paid_through' => 'EZkart', 'mode' => 'sandbox', 'enabled' => true], jg_zero_payment_options(), 'What the website is told.');
doku_expect(['provider' => 'duitku', 'paid_through' => '', 'mode' => 'sandbox', 'enabled' => true], doku_with(['JG_ZERO_PAYMENT_PROVIDER' => 'duitku'], 'jg_zero_payment_options'), 'With Duitku no name is made up.');
$errorLog = ini_set('error_log', '/dev/null');
doku_expect(false, doku_with(['JG_DOKU_CLIENT_ID' => ''], 'jg_zero_payment_options')['enabled'], 'A missing key closes the checkout.');
doku_expect(['provider' => '', 'enabled' => false], array_intersect_key(doku_with(['JG_ZERO_PAYMENT_PROVIDER' => 'x'], 'jg_zero_payment_options'), ['provider' => 1, 'enabled' => 1]), 'An unknown provider closes the checkout.');
ini_set('error_log', (string) $errorLog);

// ----- Invoice numbers

$order = 'ZEROWEB-20261228-096176';
doku_expect([$order, $order . '-2', $order . '-20'], array_map(static fn (int $no): string => jg_zero_doku_invoice_number($order, $no), [1, 2, 20]), 'The numbers of the pages.');
doku_expect(true, strlen(jg_zero_doku_invoice_number($order, 9999)) <= 30, 'At most 30 characters.');
foreach ([$order => $order, $order . '-2' => $order, $order . '-19' => $order, 'EZ-2026-000123' => null, $order . '-1' => null, $order . '-0' => null, $order . '-02' => null, $order . '-' => null,
    'JGWEB-20261228-096176' => null, 'zeroweb-20261228-096176' => null, ' ' . $order => null, $order . "\n" => null, '' => null, 'ZEROWEB-20261228-0961761' => null] as $invoice => $expected) {
    doku_expect($expected, jg_zero_doku_invoice_order((string) $invoice), 'Whose number is "' . $invoice . '"?');
}
doku_expect(false, doku_refusal(static fn () => jg_zero_doku_invoice_number('SOMETHING-ELSE', 1)) === 'accepted', 'Only order numbers of the ZERO website.');

// ----- Line items always add up to the amount, in whole rupiah

$item = static fn (float $price, int $quantity, string $name = 'Vanilla'): array => ['item_key' => 'k', 'sku' => '010125001601', 'product_name' => 'ZERO Syrup', 'option_name' => $name, 'size_label' => '250ml', 'quantity' => $quantity, 'unit_net_price' => $price];
$commerce = static fn (array $items, int $shipping): array => ['shipping_price' => $shipping, 'payment_total' => jg_zero_items_total($items) + $shipping, 'courier_name' => 'JNE', 'courier_service_name' => 'Reguler', 'customer_email' => 'siti@example.invalid'];
$sum = static fn (array $lines): int => array_sum(array_map(static fn (array $line): int => $line['price'] * $line['quantity'], $lines));

$items = [$item(45000, 2), $item(39000, 1, 'Hazelnut')];
doku_expect([
    ['id' => '010125001601', 'name' => 'ZERO Syrup Vanilla 250ml', 'price' => 45000, 'quantity' => 2, 'sku' => '010125001601'],
    ['id' => '010125001601', 'name' => 'ZERO Syrup Hazelnut 250ml', 'price' => 39000, 'quantity' => 1, 'sku' => '010125001601'],
    ['id' => 'SHIPPING', 'name' => 'Shipping JNE Reguler', 'price' => 15000, 'quantity' => 1, 'sku' => 'SHIPPING'],
], jg_zero_doku_line_items($items, $commerce($items, 15000)), 'The real products and the shipping.');

$items = [$item(33333.33, 3), $item(12345.67, 7, 'Hazelnut'), $item(10000, 1, 'Plain')];
$lines = jg_zero_doku_line_items($items, $commerce($items, 9000));
doku_expect(9000, end($lines)['price'], 'Rounding never ends up in the shipping price.');
doku_expect('3 x ZERO Syrup Vanilla 250ml', $lines[0]['name'], 'A line with parts of a rupiah is sent as one piece.');
doku_expect($commerce($items, 9000)['payment_total'], $sum($lines), 'Parts of a rupiah still add up.');
mt_srand(20261228);
for ($try = 0; $try < 4000; $try++) {
    $items = [];
    for ($line = mt_rand(1, 12); $line > 0; $line--) {
        $items[] = $item(mt_rand(0, 9) === 0 ? 0 : mt_rand(1, 30000000) / (mt_rand(0, 1) ? 100 : 1), mt_rand(1, 100));
    }
    $total = $commerce($items, mt_rand(1, 90000));
    $lines = jg_zero_doku_line_items($items, $total);
    doku_expect($total['payment_total'], $sum($lines), 'Random cart ' . $try . ' must add up.');
    doku_expect([], array_filter($lines, static fn (array $line): bool => !is_int($line['price']) || $line['price'] <= 0 || $line['quantity'] < 1), 'Random cart ' . $try . ' has whole positive prices.');
}
$items = [$item(45000, 2)];
doku_expect(true, str_contains(doku_refusal(static fn () => jg_zero_doku_line_items($items, ['payment_total' => 80000] + $commerce($items, 15000))), 'start the checkout again'), 'Prices that do not fit to the amount are refused, not hidden.');

// ----- The request

$request = jg_zero_doku_payment_request(
    ['order_id' => $order, 'items' => $items, 'customer' => ['name' => 'Ștefan 🌸 Contoh', 'phone' => '0812-0000-0001', 'address' => 'Jalan Contoh 5']],
    $commerce($items, 15000),
    $order,
    jg_zero_doku_return_url('https://shop.example', $order, 'token/with+signs'),
    ['methods' => ['QRIS']] + jg_zero_doku_settings()
);
doku_expect([105000, $order, 'IDR', 'ID', true], [$request['order']['amount'], $request['order']['invoice_number'], $request['order']['currency'], $request['order']['language'], $request['order']['auto_redirect']], 'The order.');
doku_expect('https://shop.example/payment-status?order=' . $order . '&token=token%2Fwith%2Bsigns', $request['order']['callback_url'], 'The way back.');
doku_expect($request['order']['callback_url'], $request['order']['callback_url_result'], 'Both ways back are the same.');
doku_expect(['payment_due_date' => 60, 'payment_method_types' => ['QRIS']], $request['payment'], 'Time and methods.');
// Without PHP's intl extension a letter that banks do not know is left out.
doku_expect(['name' => function_exists('transliterator_transliterate') ? 'Stefan Contoh' : 'tefan Contoh', 'email' => 'siti@example.invalid', 'phone' => '6281200000001'], $request['customer'], 'The customer.');
doku_expect(false, str_contains((string) json_encode($request), 'Jalan'), 'The delivery address is not sent.');
doku_expect('https://dashboard.example/api/zero-commerce/doku/', $request['additional_info']['override_notification_url'], 'Our own notification address.');
foreach (['0812 0000 0001' => '6281200000001', '+62 812-0000-0001' => '6281200000001', '62081200000001' => '6281200000001', '+62 0812 0000 0001' => '6281200000001', '81200000001' => '6281200000001', '+65 8123 4567' => '6581234567', '0065 8123 4567' => '6581234567'] as $phone => $expected) {
    doku_expect($expected, jg_zero_doku_phone((string) $phone), "Phone number $phone.");
}
doku_expect('Customer', jg_zero_doku_plain_text('🌸🌸', 50, 'Customer'), 'A name without letters.');

$now = gmmktime(3, 0, 0, 12, 28, 2026);
doku_expect('2026-12-28 04:00:20.000000', jg_zero_doku_expiry('20261228110020', 60, $now), 'DOKU answers in Jakarta time.');
foreach (['', null, 'soon', '20261228040020', '20990101000000', ['x']] as $strange) {
    doku_expect('2026-12-28 04:00:00.000000', jg_zero_doku_expiry($strange, 60, $now), 'A strange closing time is replaced by our own.');
}

// ----- What DOKU says

foreach ([[60000, '60000.00'], ['60000', '60000.00'], ['60000.00', '60000.00'], [60000.0, '60000.00'], [' 60000 ', '60000.00'], ['60,000', null], ['60.000,00', null], ['-60000', null], [-1, null], ['', null], [null, null], [['60000'], null], ['6e4', null], [true, null]] as [$value, $expected]) {
    doku_expect($expected, jg_zero_doku_amount($value), 'Amount ' . json_encode($value));
}
$message = jg_zero_doku_read([
    'service' => ['id' => 'VIRTUAL_ACCOUNT'], 'acquirer' => ['id' => 'BCA'], 'channel' => ['id' => 'VIRTUAL_ACCOUNT_BCA'],
    'order' => ['invoice_number' => $order, 'amount' => 60000], 'customer' => ['name' => 'Siti Contoh'], 'virtual_account_info' => ['virtual_account_number' => '19008000'],
    'transaction' => ['status' => 'success', 'date' => '2026-12-28T03:39:30Z', 'original_request_id' => 'x'],
]);
doku_expect(['invoice_number' => $order, 'status' => 'SUCCESS', 'amount' => '60000.00', 'service' => 'VIRTUAL_ACCOUNT', 'channel' => 'VIRTUAL_ACCOUNT_BCA', 'acquirer' => 'BCA', 'date' => '2026-12-28T03:39:30Z'], $message, 'Only these parts are read and kept.');
doku_expect('EXPIRED', jg_zero_doku_read(['order' => ['invoice_number' => $order, 'status' => 'ORDER_EXPIRED'], 'transaction' => ['status' => 'PENDING']])['status'], 'The order ran out before anybody paid.');
doku_expect('SUCCESS', jg_zero_doku_read(['order' => ['invoice_number' => $order, 'status' => 'ORDER_EXPIRED'], 'transaction' => ['status' => 'SUCCESS']])['status'], 'Paid stays paid.');
doku_expect(['invoice_number' => '', 'status' => '', 'amount' => null, 'service' => '', 'channel' => '', 'acquirer' => '', 'date' => ''], jg_zero_doku_read(['order' => 'x', 'transaction' => [['status' => 'SUCCESS']]]), 'A strange message is empty, not an error.');

$facts = ['known' => true, 'order' => true, 'amount' => '60000.00', 'state' => 'open', 'paid_otherwise' => false, 'test' => false, 'other_mode' => false];
$says = static fn (string $status, array $change = [], mixed $amount = 60000): string => jg_zero_doku_outcome(['status' => $status, 'amount' => jg_zero_doku_amount($amount)], $change + $facts);
foreach ([
    ['paid', $says('SUCCESS')],
    ['paid', $says('SUCCESS', ['state' => 'failed'])],
    ['paid', $says('SUCCESS', ['state' => 'expired'])],
    ['paid', $says('SUCCESS', ['state' => 'unsure'])],
    ['paid', $says('SUCCESS', ['state' => 'test_paid'])],
    ['already_paid', $says('SUCCESS', ['state' => 'paid', 'paid_otherwise' => true])],
    ['paid_twice', $says('SUCCESS', ['paid_otherwise' => true])],
    ['test_paid', $says('SUCCESS', ['test' => true])],
    ['amount_differs', $says('SUCCESS', [], 59999)],
    ['amount_differs', $says('SUCCESS', [], '60000.01')],
    ['amount_differs', $says('SUCCESS', [], null)],
    ['amount_differs', $says('SUCCESS', ['test' => true], 1)],
    ['amount_differs', $says('SUCCESS', ['state' => 'paid'], 1)],
    ['order_missing', $says('SUCCESS', ['order' => false])],
    ['order_missing', $says('SUCCESS', ['known' => false, 'amount' => null, 'state' => ''])],
    ['failed', $says('FAILED')],
    ['failed', $says('EXPIRED')],
    ['failed', $says('FAILED', [], null)],
    ['ignored', $says('FAILED', ['state' => 'paid'])],
    ['ignored', $says('EXPIRED', ['state' => 'paid'])],
    ['ignored', $says('EXPIRED', ['state' => 'test_paid'])],
    ['ignored', $says('FAILED', ['state' => 'amount_differs'])],
    ['ignored', $says('FAILED', ['order' => false])],
    ['ignored', $says('PENDING')],
    ['ignored', $says('')],
    ['ignored', $says('SOMETHING_NEW')],
    ['refund_reported', $says('REFUNDED', ['state' => 'paid'])],
    ['refund_reported', $says('VOIDED', ['state' => 'paid'], null)],
    ['ignored', $says('SUCCESS', ['state' => 'settled'], 59999)],
    ['ignored', $says('FAILED', ['state' => 'settled'])],
    ['paid', $says('SUCCESS', ['state' => 'settled'])],
    ['ignored', $says('SUCCESS', ['other_mode' => true])],
    ['ignored', $says('REFUNDED', ['other_mode' => true, 'state' => 'paid'])],
] as $index => [$expected, $actual]) {
    doku_expect($expected, $actual, 'Outcome ' . ($index + 1) . '.');
}
doku_expect(['amount_differs', 'order_missing', 'paid_twice', 'refund_reported'], array_keys(array_filter(JG_ZERO_DOKU_OUTCOMES)), 'What a person has to look at.');
doku_expect(true, jg_zero_doku_event_key($message, 'a') !== jg_zero_doku_event_key($message, 'b'), 'Another request is another message.');
doku_expect(64, strlen(jg_zero_doku_event_key($message, 'a')), 'The key fits its column.');

// ----- May a new page be opened? Never while the last one can still bring money.

foreach ([
    ['reuse', 'open', true, ''],
    ['reuse', 'open', true, 'unknown'],
    ['reuse', 'open', true, 'silent'],
    ['reuse', 'failed', true, 'waiting'],
    ['next', 'failed', true, 'failed'],
    ['next', 'expired', false, 'expired'],
    ['next', 'open', false, 'unknown'],
    ['next', 'unsure', true, 'silent'],
    ['next', 'error', true, ''],
    ['next', 'settled', true, ''],
    ['wait', 'open', false, 'silent'],
    ['wait', 'open', false, 'waiting'],
    ['next', 'open', false, 'waiting', true],
    ['paid', 'paid', true, ''],
    ['paid', 'test_paid', false, ''],
    ['help', 'amount_differs', true, ''],
] as [$expected, $state, $open, $answer]) {
    $longOver = $expected === 'next' && $answer === 'waiting';
    doku_expect($expected, jg_zero_doku_next_step($state, $open, $answer, $longOver), "Page $state, " . ($open ? 'open' : 'closed') . ", DOKU says \"$answer\".");
}

$attempt = static fn (string $state, string $expires, string $created = '2026-12-28 02:30:00'): array => ['state' => $state, 'expires_at' => $expires, 'created_at' => $created];
foreach ([
    ['waiting', false, $attempt('open', '2026-12-28 03:30:00')],
    ['expired', false, $attempt('open', '2026-12-28 02:59:59')],
    ['failed', false, $attempt('failed', '2026-12-28 03:30:00')],
    ['expired', false, $attempt('expired', '2026-12-28 02:00:00')],
    ['failed', false, $attempt('unsure', '2026-12-28 03:30:00')],
    ['waiting', false, $attempt('creating', '2026-12-28 03:59:30', '2026-12-28 02:59:30')],
    ['failed', false, null],
    ['test_paid', false, $attempt('test_paid', '2026-12-28 02:00:00')],
    ['waiting', false, $attempt('amount_differs', '2026-12-28 02:00:00')],
    ['expired', false, $attempt('settled', '2026-12-28 03:30:00')],
    ['paid', true, $attempt('open', '2026-12-28 03:30:00')],
    ['paid', true, null],
] as [$expected, $isPaid, $page]) {
    doku_expect($expected, jg_zero_doku_customer_state($isPaid, $page, $now), 'The customer sees ' . $expected . '.');
}

// ----- Errors of DOKU, without personal data

doku_expect('INVALID SIGNATURE', jg_zero_doku_error_text(['message' => ['INVALID SIGNATURE']]), 'A list.');
doku_expect('Internal Server Error', jg_zero_doku_error_text(['message' => 'Internal Server Error']), 'A text.');
doku_expect('data_not_found, Not found', jg_zero_doku_error_text(['error' => ['code' => 'data_not_found', 'message' => 'Not found']]), 'An object.');
doku_expect('Invalid … or …', jg_zero_doku_error_text(['message' => 'Invalid siti@example.invalid or +6281200000001']), 'No email address and no phone number.');
doku_expect('', jg_zero_doku_error_text(null), 'No answer.');

echo "ZERO DOKU tests passed\n";
