<?php
declare(strict_types=1);

/*
 * A stand-in for DOKU and for Biteship on this computer. No money, no courier, no internet.
 *
 *   FAKE_PAYMENT_HOME=/tmp/stand-in FAKE_DOKU_CLIENT_ID=TEST-SHOP FAKE_DOKU_SECRET=any-text PHP_CLI_SERVER_WORKERS=6 \
 *     php -S 127.0.0.1:4901 tests/fixtures/fake-payment-company.php
 *
 * Executive then gets JG_DOKU_TEST_URL and JG_BITESHIP_TEST_URL = http://127.0.0.1:4901, and the same Client ID and secret. Several workers
 * are needed, because Executive calls the stand-in while the stand-in is still talking to Executive.
 *
 * It checks our signature the way DOKU does, with code of its own, and it only ever sends messages to this computer.
 *
 * FAKE_PAYMENT_HOME holds everything it remembers: payments/<invoice>.json, courier-orders.json and requests.log (one line of JSON per
 * request). A test can write behaviour.json there to make something go wrong:
 *   {"create": "late" | "silent" | "refuse" | "broken", "status": "late" | "broken", "courier": "slow" | "broken", "channel": "QRIS"}
 */

// This folder may end up on a web server. Nothing here is for visitors.
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

const FAKE_SECONDS_TOO_LATE = 7;

$home = rtrim((string) getenv('FAKE_PAYMENT_HOME'), '/');
$clientId = (string) getenv('FAKE_DOKU_CLIENT_ID');
$secret = (string) getenv('FAKE_DOKU_SECRET');
if ($home === '' || $clientId === '' || $secret === '') {
    http_response_code(500);
    echo 'Set FAKE_PAYMENT_HOME, FAKE_DOKU_CLIENT_ID and FAKE_DOKU_SECRET.';
    return true;
}
if (!is_dir($home . '/payments')) {
    @mkdir($home . '/payments', 0775, true);
}
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = (string) $_SERVER['REQUEST_METHOD'];
$raw = (string) file_get_contents('php://input');
$behaviour = json_decode((string) @file_get_contents($home . '/behaviour.json'), true) ?: [];

$log = static function (string $note) use ($home, $method, $path, $raw): void {
    $line = json_encode(['at' => microtime(true), 'method' => $method, 'path' => $path, 'note' => $note, 'body' => json_decode($raw, true)], JSON_UNESCAPED_SLASHES);
    file_put_contents($home . '/requests.log', $line . "\n", FILE_APPEND | LOCK_EX);
};
$answer = static function (array $payload, int $status = 200): bool {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    return true;
};
$load = static fn (string $invoice): ?array => json_decode((string) @file_get_contents($home . '/payments/' . rawurlencode($invoice) . '.json'), true) ?: null;
$save = static function (array $payment) use ($home): void {
    file_put_contents($home . '/payments/' . rawurlencode($payment['invoice']) . '.json', json_encode($payment, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
};
$sign = static function (string $requestId, string $timestamp, string $target, ?string $body) use ($clientId, $secret): string {
    $text = "Client-Id:$clientId\nRequest-Id:$requestId\nRequest-Timestamp:$timestamp\nRequest-Target:$target";
    if ($body !== null) {
        $text .= "\nDigest:" . base64_encode(openssl_digest($body, 'sha256', true));
    }
    return 'HMACSHA256=' . base64_encode(hash_hmac('sha256', $text, $secret, true));
};
/** What DOKU would say about the headers of this request, or '' when they are right. */
$headerProblem = static function (?string $body) use ($clientId, $sign, $path): string {
    $time = (string) ($_SERVER['HTTP_REQUEST_TIMESTAMP'] ?? '');
    return match (true) {
        ($_SERVER['HTTP_CLIENT_ID'] ?? '') !== $clientId => 'INVALID CLIENT ID',
        strlen((string) ($_SERVER['HTTP_REQUEST_ID'] ?? '')) < 5 || strlen((string) $_SERVER['HTTP_REQUEST_ID']) > 128 => 'INVALID REQUEST ID',
        preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $time) !== 1 || abs(strtotime($time) - time()) > 300 => 'INVALID REQUEST TIMESTAMP',
        ($_SERVER['HTTP_SIGNATURE'] ?? '') !== $sign($_SERVER['HTTP_REQUEST_ID'], $time, $path, $body) => 'INVALID SIGNATURE',
        default => '',
    };
};
$isHere = static fn (string $url): bool => preg_match('~^http://(127\.0\.0\.1|localhost)(:\d+)?(/|$)~', $url) === 1;
$html = static fn (mixed $text): string => htmlspecialchars((string) $text, ENT_QUOTES);
$rupiah = static fn (int $amount): string => 'Rp ' . number_format($amount, 0, ',', '.');

// ------------------------------------------------------------------------------------------------------------------ DOKU

if ($path === '/checkout/v1/payment' && $method === 'POST') {
    $how = $behaviour['create'] ?? '';
    $log('create ' . $how);
    $problem = $headerProblem($raw);
    if ($problem !== '') {
        return $answer(['message' => [$problem]], 400);
    }
    if ($how === 'silent') {
        sleep(FAKE_SECONDS_TOO_LATE);
        return true;
    }
    if ($how === 'broken') {
        return $answer(['error' => ['code' => 'internal_server_error', 'message' => 'Internal Server Error', 'type' => 'api_error']], 500);
    }
    $request = json_decode($raw, true) ?: [];
    $order = $request['order'] ?? [];
    $minutes = $request['payment']['payment_due_date'] ?? 60;
    $invoice = (string) ($order['invoice_number'] ?? '');
    $lines = array_sum(array_map(static fn (array $line): int => $line['price'] * $line['quantity'], $order['line_items'] ?? []));
    $wrong = match (true) {
        $how === 'refuse' => 'MERCHANT IS NOT ACTIVE',
        !is_int($order['amount'] ?? null) || $order['amount'] <= 0 || $order['amount'] > 999999999999 => 'INVALID AMOUNT',
        preg_match('/^[A-Za-z0-9-]{1,30}$/', $invoice) !== 1 => 'INVALID INVOICE NUMBER',
        $load($invoice) !== null => 'INVOICE NUMBER ALREADY USED',
        ($order['line_items'] ?? []) !== [] && $lines !== $order['amount'] => 'LINE ITEMS DO NOT ADD UP TO THE AMOUNT',
        !is_int($minutes) || $minutes < 1 => 'INVALID PAYMENT DUE DATE',
        !filter_var($request['customer']['email'] ?? '', FILTER_VALIDATE_EMAIL) => 'INVALID EMAIL',
        preg_match('/^\d{8,16}$/', (string) ($request['customer']['phone'] ?? '')) !== 1 => 'INVALID PHONE',
        default => '',
    };
    if ($wrong !== '') {
        return $answer(['message' => [$wrong]], 400);
    }
    $token = bin2hex(random_bytes(16));
    $now = time();
    $save([
        'invoice' => $invoice, 'token' => $token, 'request_id' => $_SERVER['HTTP_REQUEST_ID'], 'amount' => $order['amount'], 'paid' => null,
        'status' => '', 'expires' => $now + $minutes * 60, 'request' => $request,
    ]);
    if ($how === 'late') {
        sleep(FAKE_SECONDS_TOO_LATE);
    }
    return $answer([
        'message' => ['SUCCESS'],
        'response' => [
            'order' => ['amount' => (string) $order['amount'], 'invoice_number' => $invoice, 'currency' => 'IDR', 'session_id' => bin2hex(random_bytes(8))],
            'payment' => [
                'payment_due_date' => $minutes,
                'token_id' => $token,
                'url' => 'http://' . $_SERVER['HTTP_HOST'] . '/pay/' . $token,
                'expired_date' => (new DateTimeImmutable('@' . ($now + $minutes * 60)))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('YmdHis'),
            ],
            'uuid' => random_int(1, PHP_INT_MAX),
        ],
    ]);
}

if (preg_match('~^/orders/v1/status/([A-Za-z0-9-]+)$~', $path, $match) && $method === 'GET') {
    $how = $behaviour['status'] ?? '';
    $log('status ' . $how);
    $problem = $headerProblem(null);
    if ($problem !== '') {
        return $answer(['message' => [$problem]], 400);
    }
    if ($how === 'late') {
        sleep(FAKE_SECONDS_TOO_LATE);
    }
    if ($how === 'broken') {
        return $answer(['message' => 'Internal Server Error'], 500);
    }
    $payment = $load($match[1]);
    if ($payment !== null && in_array($payment['status'], ['', 'PENDING'], true) && $payment['expires'] <= time()) {
        $payment['status'] = $payment['status'] === '' ? '' : 'EXPIRED';
    }
    // Before somebody chose how to pay, DOKU does not know the transaction.
    if ($payment === null || $payment['status'] === '') {
        return $answer(['error' => ['code' => 'data_not_found', 'message' => 'Transaction not found', 'type' => 'invalid_request_error']], 404);
    }
    return $answer([
        'order' => ['invoice_number' => $payment['invoice'], 'amount' => $payment['paid'] ?? $payment['amount'], 'status' => $payment['status'] === 'EXPIRED' ? 'ORDER_EXPIRED' : 'ORDER_GENERATED'],
        'transaction' => ['status' => $payment['status'], 'date' => gmdate('Y-m-d\TH:i:s\Z'), 'original_request_id' => $payment['request_id']],
        'service' => ['id' => 'VIRTUAL_ACCOUNT'], 'acquirer' => ['id' => 'BCA'], 'channel' => ['id' => 'VIRTUAL_ACCOUNT_BCA'],
    ]);
}

/** The signed message about a payment. The extra parts are there because real messages have them too: nothing of them may be kept. */
$notify = static function (array $payment, string $status, int $amount) use ($behaviour, $clientId, $sign, $isHere): array {
    $url = (string) ($payment['request']['additional_info']['override_notification_url'] ?? '');
    if (!$isHere($url)) {
        return [0, 'The message was not sent: its address is not on this computer.'];
    }
    $isQris = ($behaviour['channel'] ?? '') === 'QRIS';
    $body = json_encode([
        'service' => ['id' => $isQris ? 'EMONEY' : 'VIRTUAL_ACCOUNT'],
        'acquirer' => ['id' => $isQris ? 'DOKU' : 'BCA'],
        'channel' => ['id' => $isQris ? 'QRIS' : 'VIRTUAL_ACCOUNT_BCA'],
        'order' => ['invoice_number' => $payment['invoice'], 'amount' => $isQris ? number_format($amount, 2, '.', '') : $amount],
        'customer' => ['name' => $payment['request']['customer']['name'] ?? '', 'email' => $payment['request']['customer']['email'] ?? ''],
        'virtual_account_info' => ['virtual_account_number' => '1900800000112233'],
        'transaction' => ['status' => $status, 'date' => gmdate('Y-m-d\TH:i:s\Z')] + ($isQris ? [] : ['original_request_id' => $payment['request_id']]),
    ], JSON_UNESCAPED_SLASHES);
    $requestId = bin2hex(random_bytes(12));
    $time = gmdate('Y-m-d\TH:i:s\Z');
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_NOPROXY => '*',
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json', 'client-id: ' . $clientId, 'request-id: ' . $requestId, 'request-timestamp: ' . $time,
            'signature: ' . $sign($requestId, $time, (string) parse_url($url, PHP_URL_PATH), $body),
        ],
    ]);
    $reply = curl_exec($curl);
    return [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $reply === false ? curl_error($curl) : (string) $reply];
};

$page = static function (string $content) use ($html): bool {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Test payment page</title><style>
        body{margin:0;font:16px/1.5 system-ui,sans-serif;background:#f4f4f2;color:#161616}main{max-width:460px;margin:0 auto;padding:24px 20px 40px}
        .test{background:#ffd84d;padding:18px 20px;margin:0 0 24px;border-radius:10px}.test b{display:block;font-size:30px;line-height:1.15}
        table{width:100%;border-collapse:collapse;margin:16px 0 24px}td{padding:7px 0;border-bottom:1px solid #ddd;vertical-align:top}td:last-child{text-align:right;white-space:nowrap;padding-left:16px}
        h1{font-size:28px;margin:0}p{margin:6px 0}button,a.next{display:block;box-sizing:border-box;width:100%;min-height:48px;margin:0 0 10px;border-radius:10px;border:1px solid #161616;background:#fff;font:inherit;color:inherit;text-align:center;text-decoration:none;line-height:46px;cursor:pointer}
        button.main{background:#161616;color:#fff}</style></head><body><main><p class="test"><b>TEST PAGE</b>This is not DOKU. No real money is paid here.</p>' . $content . '</main></body></html>';
    return true;
};

if (str_starts_with($path, '/shop/')) {
    // Where customers come back to when no real website runs next to this. The run test uses it.
    return $page('<h1>Back at the shop</h1><p>The real website asks Executive here whether order ' . $html($_GET['order'] ?? '') . ' was paid.</p>');
}

if (preg_match('~^/pay/([a-f0-9]{32})$~', $path, $match)) {
    $payment = null;
    foreach (glob($home . '/payments/*.json') ?: [] as $file) {
        $found = json_decode((string) file_get_contents($file), true);
        if (($found['token'] ?? '') === $match[1]) {
            $payment = $found;
        }
    }
    if ($payment === null) {
        http_response_code(404);
        return $page('<h1>This payment does not exist</h1>');
    }
    $back = (string) ($payment['request']['order']['callback_url'] ?? '');
    $isOver = $payment['expires'] <= time() || in_array($payment['status'], ['SUCCESS', 'EXPIRED'], true);
    if ($method === 'POST') {
        $do = (string) ($_POST['do'] ?? '');
        $log('button ' . $do);
        if ($isOver) {
            http_response_code(409);
            return $page('<h1>This page is closed</h1><p>It was paid or it ran out.</p>');
        }
        if ($do === 'start') {
            // The customer chose a bank transfer and has not sent the money yet. Only for tests, DOKU sends no message about it.
            $save(['status' => 'PENDING'] + $payment);
            return $page('<h1>Waiting for the money</h1>');
        }
        [$status, $amount] = match ($do) {
            'pay' => ['SUCCESS', $payment['amount']],
            'pay_other' => ['SUCCESS', max(1, $payment['amount'] - 1000)],
            'fail' => ['FAILED', $payment['amount']],
            'expire' => ['EXPIRED', $payment['amount']],
            default => ['', 0],
        };
        if ($status === '') {
            http_response_code(422);
            return $page('<h1>Unknown button</h1>');
        }
        $save(['status' => $status, 'paid' => $status === 'SUCCESS' ? $amount : null] + $payment);
        // DOKU sends no message when a page runs out; the shop has to ask.
        [$code, $reply] = $status === 'EXPIRED' || !empty($_POST['quiet']) ? [200, ''] : $notify($payment, $status, $amount);
        if ($code === 200 && $isHere($back)) {
            http_response_code(303);
            header('Location: ' . $back);
            return true;
        }
        return $page('<h1>' . ($code === 200 ? 'Done' : 'The shop did not accept the message') . '</h1><p>Answer: ' . $code . ' ' . $html(mb_substr($reply, 0, 200)) . '</p><a class="next" href="' . $html($back) . '">Back to the shop</a>');
    }
    $rows = '';
    foreach ($payment['request']['order']['line_items'] ?? [] as $line) {
        $rows .= '<tr><td>' . $html($line['name']) . ($line['quantity'] > 1 ? ' × ' . (int) $line['quantity'] : '') . '</td><td>' . $rupiah($line['price'] * $line['quantity']) . '</td></tr>';
    }
    return $page('<h1>' . $rupiah($payment['amount']) . '</h1><p>Order ' . $html($payment['invoice']) . '</p><table>' . $rows . '</table>'
        . ($isOver ? '<h1>This page is closed</h1><p>It was paid or it ran out.</p><a class="next" href="' . $html($back) . '">Back to the shop</a>'
            : '<form method="post"><button class="main" name="do" value="pay">Pay</button><button name="do" value="pay_other">Pay a different amount</button>'
                . '<button name="do" value="fail">Fail</button><button name="do" value="expire">Let it run out</button></form>'));
}

// -------------------------------------------------------------------------------------------------------------- Biteship

if (str_starts_with($path, '/v1/')) {
    $how = $behaviour['courier'] ?? '';
    $log('courier ' . $how);
    $token = (string) base64_decode(substr((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''), 6), true);
    if (!str_starts_with((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''), 'Basic ') || !str_starts_with($token, 'biteship_test.')) {
        return $answer(['success' => false, 'error' => 'Authorization failed'], 401);
    }
    $request = json_decode($raw, true) ?: [];
    if ($path === '/v1/maps/areas' && $method === 'GET') {
        $areas = array_map(static fn (array $area): array => [
            'id' => $area[0], 'name' => $area[1] . ', ' . $area[2] . ', ' . $area[3] . '. ' . $area[4], 'country_code' => 'ID',
            'administrative_division_level_1_name' => $area[3], 'administrative_division_level_2_name' => $area[2], 'administrative_division_level_3_name' => $area[1],
            'postal_code' => $area[4],
        ], [
            ['TESTAREA1', 'Depok', 'Sleman', 'DI Yogyakarta', 55281], ['TESTAREA2', 'Gambir', 'Jakarta Pusat', 'DKI Jakarta', 10110],
            ['TESTAREA3', 'Coblong', 'Bandung', 'Jawa Barat', 40132], ['TESTAREA4', 'Denpasar Selatan', 'Denpasar', 'Bali', 80221],
        ]);
        $wanted = strtolower((string) ($_GET['input'] ?? ''));
        return $answer(['success' => true, 'areas' => array_values(array_filter($areas, static fn (array $area): bool => $wanted === '' || str_contains(strtolower($area['name']), $wanted)))]);
    }
    if ($path === '/v1/rates/couriers' && $method === 'POST') {
        $kilos = max(1, (int) ceil(array_sum(array_map(static fn (array $item): int => $item['weight'] * $item['quantity'], $request['items'] ?? [])) / 1000));
        $rate = static fn (string $code, string $service, string $name, string $label, int $price, string $days): array => [
            'courier_code' => $code, 'courier_service_code' => $service, 'courier_name' => $name, 'courier_service_name' => $label, 'price' => $price,
            'duration' => $days, 'available_collection_method' => ['pickup'],
        ];
        return $answer(['success' => true, 'pricing' => [
            $rate('jne', 'reg', 'JNE', 'Reguler', 9000 + 6000 * $kilos, '2 - 3 days'), $rate('sicepat', 'best', 'SiCepat', 'BEST', 16000 + 8000 * $kilos, '1 day'),
        ]]);
    }
    if ($path === '/v1/orders' && $method === 'POST') {
        if ($how === 'broken') {
            return $answer(['success' => false, 'error' => 'Courier is not available right now', 'code' => 50000001], 500);
        }
        $file = fopen($home . '/courier-orders.json', 'c+');
        flock($file, LOCK_EX);
        $orders = json_decode((string) stream_get_contents($file), true) ?: [];
        $reference = (string) ($request['reference_id'] ?? '');
        if (isset($orders[$reference])) {
            $old = $orders[$reference];
            return $answer(['success' => false, 'error' => 'Reference id already exists', 'code' => 40002060, 'details' => [
                'order_id' => $old['id'], 'status' => 'confirmed', 'tracking_id' => $old['tracking_id'], 'waybill_id' => $old['waybill_id'],
            ]], 400);
        }
        $new = ['id' => 'TESTCOURIER' . (count($orders) + 1), 'tracking_id' => 'TRACK' . (count($orders) + 1), 'waybill_id' => 'WAYBILL' . (count($orders) + 1), 'metadata' => $request['metadata'] ?? []];
        $orders[$reference] = $new;
        rewind($file);
        ftruncate($file, 0);
        fwrite($file, (string) json_encode($orders, JSON_PRETTY_PRINT));
        flock($file, LOCK_UN);
        if ($how === 'slow') {
            sleep(3);
        }
        return $answer(['success' => true, 'id' => $new['id'], 'status' => 'confirmed', 'courier' => ['tracking_id' => $new['tracking_id'], 'waybill_id' => $new['waybill_id'], 'routing_code' => 'TEST-1']]);
    }
}

$log('unknown');
return $answer(['error' => 'not found'], 404);
