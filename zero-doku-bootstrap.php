<?php
declare(strict_types=1);

/*
 * Takes the payment of a ZERO website order on DOKU's own payment page (DOKU Checkout, "Non-SNAP" signature).
 *
 * An order can have several payment pages, one after the other: each is a row in zero_payment_attempts with its own invoice number
 * (the order number, then <order>-2, <order>-3 ...). An order is paid only when DOKU says so: with a signed notification, or in its
 * answer to our question about the status. Never because the customer came back to our website.
 *
 * What other files can rely on
 *
 *   zero_payment_attempts.state
 *     creating        DOKU was asked to open the page and has not answered yet
 *     unsure          DOKU did not answer in time, nobody has the address of this page
 *     error           DOKU refused, there is no page
 *     open            the customer can pay until expires_at
 *     failed          a payment did not work; the page may still be open until expires_at
 *     expired         ran out without a payment
 *     paid            the money is with zero_payment_attempts.held_by
 *     test_paid       paid in the sandbox while test payments do not count
 *     amount_differs  DOKU received another amount than we asked for; a person has to look at it
 *     settled         that person is done with it, so the customer can open a new page
 *
 *   zero_commerce_orders
 *     payment_provider, payment_mode, payment_expires_at   from the moment the first page is opened
 *     payment_held_by, payment_channel, paid_at            from the moment DOKU reports the money, never before. An order that a person marked
 *                                                          as paid by hand has website_orders.paid_at but none of these three: that money
 *                                                          came another way and was never with the holder.
 *     payment_status                                       PENDING, PAID, or TEST_PAID (a test that does not count: paid_at stays empty)
 *
 *   zero_payment_events.outcome: see JG_ZERO_DOKU_OUTCOMES. needs_attention = 1 waits for a person until resolved_at is filled. With the
 *                                outcome "paid" it means that the order itself still has to be marked as paid (jg_zero_doku_finish_payments).
 *
 *   jg_zero_doku_check($pdo, $invoiceNumber) asks DOKU now and applies the answer.
 */

require_once __DIR__ . '/zero-payments-schema.php';

const JG_ZERO_DOKU_SANDBOX_URL = 'https://api-sandbox.doku.com';
const JG_ZERO_DOKU_PRODUCTION_URL = 'https://api.doku.com';
const JG_ZERO_DOKU_PAYMENT_PATH = '/checkout/v1/payment';
const JG_ZERO_DOKU_STATUS_PATH = '/orders/v1/status/';

/** DOKU takes at most 30 characters when a card is used. */
const JG_ZERO_DOKU_INVOICE_LENGTH = 30;
/** Pages per order. Far more than a customer needs; it only stops somebody who asks for new pages all day. */
const JG_ZERO_DOKU_MAX_ATTEMPTS = 20;
/** Prices and shipping of an unpaid order are honoured this long. */
const JG_ZERO_DOKU_PRICE_HOURS = 24;
/** DOKU asks not to be questioned more often. */
const JG_ZERO_DOKU_CHECK_SECONDS = 60;
/** So long after its closing time a page is really closed: DOKU may still be booking a payment of the last second. */
const JG_ZERO_DOKU_CLOSED_SECONDS = 300;

/** What we did with a message. true = a person has to look at it. */
const JG_ZERO_DOKU_OUTCOMES = [
    'paid' => false,             // the order is paid now
    'already_paid' => false,     // the same payment once more
    'test_paid' => false,        // paid in the sandbox while test payments do not count: the order stays unpaid
    'failed' => false,           // a payment did not work or the page ran out: the order keeps waiting
    'amount_differs' => true,    // money came in, but not the amount of the order: the order stays unpaid
    'order_missing' => true,     // money came in for an order that was removed or that we do not know
    'paid_twice' => true,        // the order was already paid: with another payment page, or marked as paid by a person
    'refund_reported' => true,   // DOKU gave money back or cancelled a card payment
    'not_ours' => false,         // not a number of our orders: a payment of EZkart itself reached our address
    'ignored' => false,          // nothing to do, for example "failed" after the order was paid
];

// ------------------------------------------------------------------------------------------------------------------ settings

function jg_zero_doku_configured(): bool
{
    return jg_zero_commerce_config('JG_DOKU_CLIENT_ID', 'doku_client_id') !== ''
        && jg_zero_commerce_config('JG_DOKU_SECRET_KEY', 'doku_secret_key') !== '';
}

function jg_zero_doku_credentials(): array
{
    if (!jg_zero_doku_configured()) {
        throw new JGZeroSettingException('The DOKU Client ID and Secret Key are not set.');
    }
    return [
        'client_id' => jg_zero_commerce_config('JG_DOKU_CLIENT_ID', 'doku_client_id'),
        'secret_key' => jg_zero_commerce_config('JG_DOKU_SECRET_KEY', 'doku_secret_key'),
    ];
}

/** Who receives the money first. The buyer reads this name before paying, so it is never made up from other settings. */
function jg_zero_payment_held_by(): string
{
    return mb_substr(jg_zero_commerce_config('JG_ZERO_PAYMENT_HELD_BY', 'zero_payment_held_by', 'DOKU'), 0, 80);
}

/** @return array<int,string> empty = every method that is active on the DOKU account */
function jg_zero_doku_payment_methods(): array
{
    $configured = strtoupper(jg_zero_commerce_config('JG_DOKU_PAYMENT_METHODS', 'doku_payment_methods'));
    $methods = array_values(array_unique(array_filter(array_map('trim', explode(',', $configured)))));
    foreach ($methods as $method) {
        if (preg_match('/^[A-Z][A-Z0-9_]{1,59}$/D', $method) !== 1) {
            throw new JGZeroSettingException('The DOKU payment methods must be names such as QRIS, separated by commas.');
        }
    }
    return $methods;
}

/** How long a payment page stays open. */
function jg_zero_doku_payment_minutes(): int
{
    $configured = jg_zero_commerce_config('JG_DOKU_PAYMENT_MINUTES', 'doku_payment_minutes', '60');
    if (preg_match('/^\d{1,5}$/D', $configured) !== 1 || (int) $configured < 10 || (int) $configured > 1440) {
        throw new JGZeroSettingException('The DOKU payment time must be 10 to 1440 minutes.');
    }
    return (int) $configured;
}

/** Test payments reach orders, books and courier only on a test installation with a database of its own. */
function jg_zero_test_payments_count(): bool
{
    return in_array(
        strtolower(jg_zero_commerce_config('JG_ZERO_TEST_PAYMENTS_COUNT', 'zero_test_payments_count', 'false')),
        ['1', 'true', 'yes', 'on'],
        true
    );
}

function jg_zero_doku_base_url(): string
{
    $standIn = jg_zero_stand_in_url('JG_DOKU_TEST_URL');
    if ($standIn !== '') {
        return $standIn;
    }
    return jg_zero_commerce_mode() === 'production' ? JG_ZERO_DOKU_PRODUCTION_URL : JG_ZERO_DOKU_SANDBOX_URL;
}

/** DOKU reports the payments of our orders here, and not at the address that EZkart uses for its own payments. */
function jg_zero_doku_notification_url(): string
{
    $api = jg_zero_commerce_config('JG_ZERO_COMMERCE_API_URL', 'zero_commerce_api_url', 'https://admin.jenanggemi.com/api/zero-commerce/');
    return jg_zero_doku_web_address($api, 'commerce API') . '/doku/';
}

function jg_zero_doku_site_url(): string
{
    return jg_zero_doku_web_address(
        jg_zero_commerce_config('JG_ZERO_PUBLIC_SITE_URL', 'zero_public_site_url', 'https://zerofoods.id'),
        'public website'
    );
}

function jg_zero_doku_web_address(string $url, string $name): string
{
    $parts = parse_url($url);
    $scheme = is_array($parts) ? (string) ($parts['scheme'] ?? '') : '';
    $safe = $scheme === 'https' || ($scheme === 'http' && jg_zero_commerce_mode() === 'sandbox');
    if (!$safe || (string) ($parts['host'] ?? '') === '' || isset($parts['query']) || isset($parts['fragment'])) {
        throw new JGZeroSettingException('The address of the ' . $name . ' must be a full https address without a question mark.');
    }
    return rtrim($url, '/');
}

/** Everything a payment page needs, checked in one go, so that no order is made that cannot be paid. */
function jg_zero_doku_settings(): array
{
    jg_zero_doku_credentials();
    jg_zero_doku_base_url();
    return [
        'mode' => jg_zero_commerce_mode(),
        'held_by' => jg_zero_payment_held_by(),
        'methods' => jg_zero_doku_payment_methods(),
        'minutes' => jg_zero_doku_payment_minutes(),
        'notification_url' => jg_zero_doku_notification_url(),
        'site_url' => jg_zero_doku_site_url(),
    ];
}

/** What the website asks before it shows the payment button. A wrong setting closes the checkout instead of failing at the last step. */
function jg_zero_payment_options(): array
{
    $enabled = jg_zero_commerce_enabled();
    $provider = '';
    try {
        $provider = jg_zero_payment_provider();
        if ($provider === 'doku') {
            jg_zero_doku_settings();
        }
    } catch (JGZeroSettingException $error) {
        if ($enabled) {
            error_log('ZERO online payment is switched on but cannot be used: ' . $error->getMessage());
        }
        $enabled = false;
    }
    return [
        'provider' => $provider,
        'paid_through' => $provider === 'doku' ? jg_zero_payment_held_by() : '',
        'mode' => jg_zero_commerce_mode(),
        'enabled' => $enabled,
    ];
}

// ----------------------------------------------------------------------------------------------------------------- signature

/**
 * DOKU's signature. $body is the exact text that was sent; null for a request without a body, which has no Digest line.
 */
function jg_zero_doku_signature(
    string $clientId,
    string $secretKey,
    string $requestId,
    string $timestamp,
    string $target,
    ?string $body
): string {
    $lines = [
        'Client-Id:' . $clientId,
        'Request-Id:' . $requestId,
        'Request-Timestamp:' . $timestamp,
        'Request-Target:' . $target,
    ];
    if ($body !== null) {
        $lines[] = 'Digest:' . base64_encode(hash('sha256', $body, true));
    }
    return 'HMACSHA256=' . base64_encode(hash_hmac('sha256', implode("\n", $lines), $secretKey, true));
}

/**
 * Is this message really from DOKU? $server is $_SERVER, $paths are the addresses it may have been signed for.
 * All paths are always compared, so the time it takes tells nothing.
 */
function jg_zero_doku_signature_is_valid(array $server, string $body, array $paths): bool
{
    $credentials = jg_zero_doku_credentials();
    $header = static fn (string $name): string => trim((string) ($server['HTTP_' . $name] ?? ''));
    $valid = false;
    foreach (array_unique(array_filter($paths)) as $path) {
        $expected = jg_zero_doku_signature(
            $credentials['client_id'],
            $credentials['secret_key'],
            $header('REQUEST_ID'),
            $header('REQUEST_TIMESTAMP'),
            $path,
            $body
        );
        $valid = hash_equals($expected, $header('SIGNATURE')) || $valid;
    }
    $isOurs = hash_equals($credentials['client_id'], $header('CLIENT_ID'));
    return $valid && $isOurs && $header('REQUEST_ID') !== '' && $header('REQUEST_TIMESTAMP') !== '';
}

function jg_zero_doku_request_id(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

/**
 * One signed request. Never throws for what DOKU answers; the caller decides what it means.
 *
 * @return array{status:int,body:?array,reached:bool,error:string} reached = false: DOKU certainly did not get the request
 */
function jg_zero_doku_send(string $method, string $path, ?array $payload, string $requestId, int $seconds = 20): array
{
    $credentials = jg_zero_doku_credentials();
    $body = $payload === null ? null : json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $timestamp = gmdate('Y-m-d\TH:i:s\Z');
    $isStandIn = jg_zero_stand_in_url('JG_DOKU_TEST_URL') !== '';
    if ($isStandIn) {
        $seconds = min($seconds, 4);
    }
    $curl = curl_init(jg_zero_doku_base_url() . $path);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => min(8, $seconds),
        CURLOPT_TIMEOUT => $seconds,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/json',
            'Client-Id: ' . $credentials['client_id'],
            'Request-Id: ' . $requestId,
            'Request-Timestamp: ' . $timestamp,
            'Signature: ' . jg_zero_doku_signature($credentials['client_id'], $credentials['secret_key'], $requestId, $timestamp, $path, $body),
        ],
    ]);
    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
    }
    if ($isStandIn) {
        curl_setopt($curl, CURLOPT_NOPROXY, '*');
    }
    $raw = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $problem = curl_errno($curl);
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    $decoded = is_array($decoded) ? $decoded : null;
    $error = $problem !== 0 ? curl_error($curl) : jg_zero_doku_error_text($decoded);
    curl_close($curl);
    return [
        'status' => $problem === 0 ? $status : 0,
        'body' => $problem === 0 ? $decoded : null,
        'reached' => !in_array($problem, [CURLE_COULDNT_RESOLVE_PROXY, CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT], true),
        'error' => $error,
    ];
}

/** DOKU writes errors as "message" (text or list) or as "error" (text or object). Kept short and without addresses or phone numbers. */
function jg_zero_doku_error_text(?array $body): string
{
    $texts = [];
    foreach (['message', 'error', 'error_messages'] as $key) {
        if (isset($body[$key])) {
            $found = is_array($body[$key]) ? $body[$key] : [$body[$key]];
            array_walk_recursive($found, static function (mixed $value) use (&$texts): void {
                if (is_scalar($value) && trim((string) $value) !== '') {
                    $texts[] = trim((string) $value);
                }
            });
        }
    }
    $text = implode(', ', array_unique($texts));
    return mb_substr(preg_replace(['/[^\s@]+@[^\s@]+/u', '/\+?\d{8,}/'], '…', $text) ?? '', 0, 300);
}

// ------------------------------------------------------------------------------------------------- what is sent to DOKU

function jg_zero_doku_invoice_number(string $orderId, int $attemptNo): string
{
    $invoice = $attemptNo <= 1 ? $orderId : $orderId . '-' . $attemptNo;
    if (strlen($invoice) > JG_ZERO_DOKU_INVOICE_LENGTH || jg_zero_doku_invoice_order($invoice) !== $orderId) {
        throw new RuntimeException('This order number cannot be used for a payment page.');
    }
    return $invoice;
}

/** The order an invoice number belongs to, or null when it is not a number of ours (EZkart has its own numbers). */
function jg_zero_doku_invoice_order(string $invoice): ?string
{
    return preg_match('/^(ZEROWEB-\d{8}-\d{6})(?:-(?:[2-9]|[1-9]\d{1,3}))?$/D', $invoice, $match) === 1 ? $match[1] : null;
}

/** The banks behind DOKU take plain letters only: "é" becomes "e" and an emoji disappears. */
function jg_zero_doku_plain_text(string $value, int $length, string $fallback = ''): string
{
    if (function_exists('transliterator_transliterate')) {
        $value = (string) (transliterator_transliterate('Any-Latin; Latin-ASCII', $value) ?: $value);
    }
    $value = preg_replace('/[^A-Za-z0-9 .,\-\/+=_:\'@%]/', ' ', $value) ?? '';
    $value = trim(substr(trim(preg_replace('/\s+/', ' ', $value) ?? ''), 0, $length));
    return $value !== '' ? $value : $fallback;
}

/** 0812… and +62 812… both become 62812…, the form DOKU asks for. */
function jg_zero_doku_phone(string $phone): string
{
    $digits = preg_replace('/\D/', '', $phone) ?? '';
    if (str_starts_with($digits, '00')) {
        $digits = substr($digits, 2);
    } elseif (!str_starts_with(trim($phone), '+') && preg_match('/^0|^8/', $digits) === 1) {
        $digits = '62' . ltrim($digits, '0');
    }
    if (str_starts_with($digits, '620')) {
        $digits = '62' . substr($digits, 3);
    }
    return substr($digits, 0, 16);
}

/**
 * The products and one line for shipping. DOKU refuses the payment when price x quantity does not add up to the amount, and takes whole
 * rupiah only. A discount can leave parts of a rupiah: such a line is sent as one piece with its total, and the rupiah that rounding leaves
 * over go to the lines that lost the most, so that the lines always add up to what the customer saw.
 */
function jg_zero_doku_line_items(array $items, array $commerce): array
{
    $amount = (int) round((float) $commerce['payment_total']);
    $shipping = (int) round((float) $commerce['shipping_price']);
    $lines = [];
    foreach (array_values($items) as $item) {
        $quantity = max(1, (int) $item['quantity']);
        $cents = (int) round((float) $item['unit_net_price'] * 100) * $quantity;
        $lines[] = ['item' => $item, 'quantity' => $quantity, 'total' => intdiv($cents, 100), 'rest' => $cents % 100];
    }
    $left = $amount - $shipping - array_sum(array_column($lines, 'total'));
    if ($left < 0 || $left > count($lines)) {
        throw new JGZeroCheckoutException('checkout_changed', 'The prices of this order changed. Please start the checkout again.', true);
    }
    $byRest = array_keys($lines);
    usort($byRest, static fn (int $a, int $b): int => $lines[$b]['rest'] <=> $lines[$a]['rest'] ?: $a <=> $b);
    foreach (array_slice($byRest, 0, $left) as $index) {
        $lines[$index]['total']++;
    }
    $result = [];
    foreach ($lines as $line) {
        if ($line['total'] <= 0) {
            continue;
        }
        $item = $line['item'];
        $name = trim($item['product_name'] . ' ' . $item['option_name'] . ' ' . $item['size_label']);
        $whole = $line['total'] % $line['quantity'] === 0;
        $result[] = [
            'id' => jg_zero_doku_plain_text((string) $item['sku'], 64, 'ITEM'),
            'name' => jg_zero_doku_plain_text($whole ? $name : $line['quantity'] . ' x ' . $name, 120, 'ZERO product'),
            'price' => $whole ? intdiv($line['total'], $line['quantity']) : $line['total'],
            'quantity' => $whole ? $line['quantity'] : 1,
            'sku' => jg_zero_doku_plain_text((string) $item['sku'], 64, 'ITEM'),
        ];
    }
    if ($shipping > 0) {
        $result[] = [
            'id' => 'SHIPPING',
            'name' => jg_zero_doku_plain_text('Shipping ' . $commerce['courier_name'] . ' ' . $commerce['courier_service_name'], 120, 'Shipping'),
            'price' => $shipping,
            'quantity' => 1,
            'sku' => 'SHIPPING',
        ];
    }
    return $result;
}

/** The page a customer comes back to. It asks our server for the state; coming back proves nothing. */
function jg_zero_doku_return_url(string $siteUrl, string $orderId, string $publicToken): string
{
    return $siteUrl . '/payment-status?order=' . rawurlencode($orderId) . '&token=' . rawurlencode($publicToken);
}

function jg_zero_doku_payment_request(array $order, array $commerce, string $invoice, string $returnUrl, array $settings): array
{
    $amount = (int) round((float) $commerce['payment_total']);
    if ($amount <= 0 || $amount > 999999999999) {
        throw new RuntimeException('The amount of this order cannot be paid online.');
    }
    $payment = ['payment_due_date' => $settings['minutes']];
    if ($settings['methods'] !== []) {
        $payment['payment_method_types'] = $settings['methods'];
    }
    return [
        'order' => [
            'amount' => $amount,
            'invoice_number' => $invoice,
            'currency' => 'IDR',
            'callback_url' => $returnUrl,
            'callback_url_result' => $returnUrl,
            'auto_redirect' => true,
            'language' => 'ID',
            'line_items' => jg_zero_doku_line_items($order['items'], $commerce),
        ],
        'payment' => $payment,
        // Name, email and phone are for the receipt. The delivery address is not DOKU's business.
        'customer' => [
            'name' => jg_zero_doku_plain_text((string) $order['customer']['name'], 100, 'Customer'),
            'email' => mb_substr((string) $commerce['customer_email'], 0, 128),
            'phone' => jg_zero_doku_phone((string) $order['customer']['phone']),
        ],
        'additional_info' => ['override_notification_url' => $settings['notification_url']],
    ];
}

/** When the page closes. DOKU answers in Jakarta time; a value that does not fit to the minutes we asked for is not trusted. */
function jg_zero_doku_expiry(mixed $expiredDate, int $minutes, int $now): string
{
    $expected = $now + $minutes * 60;
    $text = is_scalar($expiredDate) ? trim((string) $expiredDate) : '';
    $date = DateTimeImmutable::createFromFormat('!YmdHis', $text, new DateTimeZone('Asia/Jakarta'));
    $time = $date !== false && abs($date->getTimestamp() - $expected) <= 600 ? $date->getTimestamp() : $expected;
    return gmdate('Y-m-d H:i:s', $time) . '.000000';
}

// ------------------------------------------------------------------------------------------------- what DOKU tells us

/** "60000", 60000 and "60000.00" are the same amount. null = not readable, which never counts as the right amount. */
function jg_zero_doku_amount(mixed $value): ?string
{
    if (is_string($value)) {
        $value = trim($value);
        return preg_match('/^\d{1,14}(?:\.\d{1,4})?$/D', $value) === 1 ? number_format((float) $value, 2, '.', '') : null;
    }
    return (is_int($value) || is_float($value)) && $value >= 0 ? number_format((float) $value, 2, '.', '') : null;
}

/** Notification and status answer have the same shape. Only the parts we may keep are read; no names, no account numbers. */
function jg_zero_doku_read(array $body): array
{
    $part = static fn (string $name): array => is_array($body[$name] ?? null) ? $body[$name] : [];
    $text = static fn (mixed $value, int $length): string => is_scalar($value) ? mb_substr(trim((string) $value), 0, $length) : '';
    $status = strtoupper($text($part('transaction')['status'] ?? '', 40));
    if (in_array($status, ['', 'PENDING'], true) && strtoupper($text($part('order')['status'] ?? '', 40)) === 'ORDER_EXPIRED') {
        $status = 'EXPIRED';
    }
    return [
        'invoice_number' => $text($part('order')['invoice_number'] ?? '', 64),
        'status' => $status,
        'amount' => jg_zero_doku_amount($part('order')['amount'] ?? null),
        'service' => $text($part('service')['id'] ?? '', 80),
        'channel' => $text($part('channel')['id'] ?? '', 80),
        'acquirer' => $text($part('acquirer')['id'] ?? '', 80),
        'date' => $text($part('transaction')['date'] ?? '', 40),
    ];
}

/**
 * What a message means for the order. Without database, so that every case can be tested.
 *
 * $facts: known (we opened this page), order (the order still exists), amount (what we asked for), state (of the page),
 *         paid_otherwise (paid with another page, or marked as paid by a person), test (sandbox payment that does not count),
 *         other_mode (the page belongs to the live DOKU and our keys to the test DOKU, or the other way round)
 */
function jg_zero_doku_outcome(array $message, array $facts): string
{
    // The signature fits the keys that are set now. Test keys say nothing about a live page: test money would pay a real order.
    if ($facts['other_mode']) {
        return 'ignored';
    }
    $status = $message['status'];
    $done = in_array($facts['state'], ['paid', 'test_paid'], true);
    if (in_array($status, ['REFUNDED', 'VOIDED'], true)) {
        return 'refund_reported';
    }
    if (in_array($status, ['FAILED', 'EXPIRED'], true)) {
        return $facts['known'] && $facts['order'] && !$done && !in_array($facts['state'], ['amount_differs', 'settled'], true) ? 'failed' : 'ignored';
    }
    if ($status !== 'SUCCESS') {
        return 'ignored';
    }
    if (!$facts['known'] || !$facts['order']) {
        return 'order_missing';
    }
    if ($message['amount'] === null || $message['amount'] !== jg_zero_doku_amount((string) $facts['amount'])) {
        return $facts['state'] === 'settled' ? 'ignored' : 'amount_differs';
    }
    if ($facts['state'] === 'paid') {
        return 'already_paid';
    }
    if ($facts['test']) {
        return 'test_paid';
    }
    return $facts['paid_otherwise'] ? 'paid_twice' : 'paid';
}

/** One row per distinct message. A repeat adds nothing, unless it now has the effect that it did not have the first time. */
function jg_zero_doku_record_event(PDO $pdo, array $message, string $source, string $requestId, string $orderId, string $outcome): void
{
    $pdo->prepare(
        'INSERT INTO zero_payment_events
            (event_key, provider, source, invoice_number, order_id, status, channel, amount, outcome, needs_attention, payload_json, received_at)
         VALUES
            (:event_key, "doku", :source, :invoice_number, :order_id, :status, :channel, :amount, :outcome, :needs_attention, :payload_json, :received_at)
         ON DUPLICATE KEY UPDATE
            needs_attention = IF(VALUES(outcome) = "paid", 1, needs_attention),
            outcome = IF(VALUES(outcome) = "paid", VALUES(outcome), outcome)'
    )->execute([
        ':event_key' => jg_zero_doku_event_key($message, $requestId),
        ':source' => $source,
        ':invoice_number' => $message['invoice_number'],
        ':order_id' => $orderId,
        ':status' => $message['status'],
        ':channel' => $message['channel'],
        ':amount' => $message['amount'],
        ':outcome' => $outcome,
        // "paid" stays open until the order itself is marked as well. If the server stops in between, somebody or something still finds it.
        ':needs_attention' => $outcome === 'paid' || (JG_ZERO_DOKU_OUTCOMES[$outcome] ?? true) ? 1 : 0,
        ':payload_json' => json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        ':received_at' => jg_website_now(),
    ]);
}

function jg_zero_doku_event_key(array $message, string $requestId): string
{
    return hash('sha256', implode("\n", ['doku', $message['invoice_number'], $message['status'], (string) $message['amount'], $requestId]));
}

/**
 * The one place where a payment changes something. Notifications and answers to our own question both come through here.
 *
 * The order row is locked first: when two messages arrive at the same moment, the second one waits and then sees what the first one did.
 *
 * @return array{outcome:string,order_id:string,invoice_number:string,needs_attention:bool,ship:bool} ship = the courier can be booked now
 */
function jg_zero_doku_apply(PDO $pdo, array $message, string $source, string $requestId): array
{
    $invoice = $message['invoice_number'];
    $orderId = jg_zero_doku_invoice_order($invoice);
    if ($orderId === null) {
        $outcome = $invoice === '' ? 'ignored' : 'not_ours';
        jg_zero_doku_record_event($pdo, $message, $source, $requestId, '', $outcome);
        return ['outcome' => $outcome, 'order_id' => '', 'invoice_number' => $invoice, 'needs_attention' => false, 'ship' => false];
    }
    for ($try = 1; ; $try++) {
        try {
            [$outcome, $isPaid, $ship] = jg_zero_doku_apply_locked($pdo, $message, $source, $requestId, $orderId);
            break;
        } catch (PDOException $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // 1213 = two messages blocked each other, 1205 = waited too long. Nothing was saved, so it can simply be done again.
            if ($try >= 3 || !in_array((int) ($error->errorInfo[1] ?? 0), [1205, 1213], true)) {
                throw $error;
            }
            usleep(random_int(50, 250) * 1000);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }
    // The money is saved. If the server stops right here, jg_zero_doku_finish_payments() does the rest later.
    if ($isPaid && !jg_zero_doku_mark_order_paid($pdo, $orderId)) {
        $outcome = 'order_missing';
        $ship = false;
    }
    return [
        'outcome' => $outcome,
        'order_id' => $orderId,
        'invoice_number' => $invoice,
        'needs_attention' => JG_ZERO_DOKU_OUTCOMES[$outcome],
        'ship' => $ship,
    ];
}

/**
 * The second half of a payment: the order itself, with the function that Executive uses for every website order. It works in a transaction
 * of its own, so it cannot be a part of ours.
 *
 * @return bool false = somebody removed the order in the meantime. The money then waits for a person.
 */
function jg_zero_doku_mark_order_paid(PDO $pdo, string $orderId): bool
{
    $close = static fn (string $change): bool => $pdo->prepare(
        'UPDATE zero_payment_events SET ' . $change . ' WHERE order_id = :order_id AND outcome = "paid" AND needs_attention = 1'
    )->execute([':order_id' => $orderId]);
    try {
        jg_website_order_mark_paid($pdo, $orderId);
    } catch (PDOException $error) {
        throw $error;
    } catch (RuntimeException) {
        $close('outcome = "order_missing"');
        return false;
    }
    $close('needs_attention = 0');
    return true;
}

/**
 * Finishes payments that were saved just before the server stopped, so that their order still looks unpaid. Usually there are none. The
 * last ten seconds are left out, because somebody else is still busy with those.
 *
 * $orderId = '' looks at all orders. Their couriers are booked after the answer, see jg_zero_courier_queue().
 */
function jg_zero_doku_finish_payments(PDO $pdo, string $orderId = ''): void
{
    $find = $pdo->prepare(
        'SELECT DISTINCT order_id FROM zero_payment_events
         WHERE outcome = "paid" AND needs_attention = 1 AND resolved_at IS NULL AND received_at < :before' . ($orderId !== '' ? ' AND order_id = :order_id' : '')
    );
    $find->execute([':before' => gmdate('Y-m-d H:i:s', time() - 10)] + ($orderId !== '' ? [':order_id' => $orderId] : []));
    foreach ($find->fetchAll(PDO::FETCH_COLUMN) as $unfinished) {
        try {
            if (jg_zero_doku_mark_order_paid($pdo, (string) $unfinished)) {
                jg_zero_courier_queue((string) $unfinished);
            }
        } catch (Throwable $error) {
            // This one stays under "Needs attention". The others do not have to wait for it.
            error_log('Paid ZERO order could not be marked as paid: ' . $unfinished . ' - ' . $error->getMessage());
        }
    }
}

/** @return array{0:string,1:bool,2:bool} outcome, the order must be marked as paid, the courier can be booked */
function jg_zero_doku_apply_locked(PDO $pdo, array $message, string $source, string $requestId, string $orderId): array
{
    $pdo->beginTransaction();
    $select = $pdo->prepare('SELECT id, paid_at FROM website_orders WHERE order_id = :order_id FOR UPDATE');
    $select->execute([':order_id' => $orderId]);
    $order = $select->fetch() ?: null;
    // The pages are locked as well: they are all that is left when the order was removed.
    $select = $pdo->prepare('SELECT * FROM zero_payment_attempts WHERE order_id = :order_id AND provider = "doku" ORDER BY attempt_no FOR UPDATE');
    $select->execute([':order_id' => $orderId]);
    $attempt = null;
    $paidWithOtherPage = false;
    foreach ($select->fetchAll() as $row) {
        if ($row['invoice_number'] === $message['invoice_number']) {
            $attempt = $row;
        } elseif ($row['state'] === 'paid') {
            $paidWithOtherPage = true;
        }
    }
    $commerce = null;
    if ($order !== null) {
        $select = $pdo->prepare('SELECT * FROM zero_commerce_orders WHERE website_order_id = :id FOR UPDATE');
        $select->execute([':id' => $order['id']]);
        $commerce = $select->fetch() ?: null;
    }
    $removed = $commerce === null || (empty($order['paid_at']) && jg_zero_order_is_removed($pdo, $orderId));
    $isTest = $attempt !== null && $attempt['mode'] !== 'production' && !jg_zero_test_payments_count();
    $markedByHand = !empty($order['paid_at']) && ($commerce['payment_status'] ?? '') !== 'PAID';
    $outcome = jg_zero_doku_outcome($message, [
        'known' => $attempt !== null,
        'order' => !$removed,
        'amount' => $attempt['amount'] ?? null,
        'state' => (string) ($attempt['state'] ?? ''),
        'paid_otherwise' => $paidWithOtherPage || !empty($order['paid_at']),
        'test' => $isTest,
        'other_mode' => $attempt !== null && $attempt['mode'] !== jg_zero_commerce_mode(),
    ]);

    $now = jg_website_now();
    $state = match ($outcome) {
        'paid', 'paid_twice' => 'paid',
        'order_missing' => $attempt !== null && !$isTest ? 'paid' : ($attempt !== null ? 'test_paid' : null),
        'test_paid' => 'test_paid',
        'amount_differs' => $attempt['state'] === 'paid' ? null : 'amount_differs',
        'failed' => $message['status'] === 'EXPIRED' ? 'expired' : 'failed',
        default => null,
    };
    if ($attempt !== null && $state !== null) {
        $gotMoney = in_array($state, ['paid', 'test_paid'], true);
        $pdo->prepare(
            'UPDATE zero_payment_attempts
             SET state = :state, channel = IF(:channel = "", channel, :channel_again), paid_at = IF(:got_money = 1, COALESCE(paid_at, :paid_at), paid_at),
                 updated_at = :updated_at
             WHERE id = :id'
        )->execute([
            ':state' => $state,
            ':channel' => $message['channel'],
            ':channel_again' => $message['channel'],
            ':got_money' => $gotMoney ? 1 : 0,
            ':paid_at' => $now,
            ':updated_at' => $now,
            ':id' => $attempt['id'],
        ]);
    }
    if ($outcome === 'paid' || ($outcome === 'paid_twice' && $markedByHand && !$paidWithOtherPage)) {
        // From here on the books know that this money is with the holder.
        $pdo->prepare(
            'UPDATE zero_commerce_orders
             SET payment_status = "PAID", payment_provider = "doku", payment_mode = :mode, payment_held_by = :held_by,
                 payment_channel = :channel, paid_at = :paid_at, updated_at = :updated_at
             WHERE website_order_id = :id'
        )->execute([
            ':mode' => $attempt['mode'],
            ':held_by' => $attempt['held_by'],
            ':channel' => $message['channel'],
            ':paid_at' => $now,
            ':updated_at' => $now,
            ':id' => $order['id'],
        ]);
    } elseif ($outcome === 'test_paid') {
        $pdo->prepare('UPDATE zero_commerce_orders SET payment_status = "TEST_PAID", payment_channel = :channel, updated_at = :updated_at WHERE website_order_id = :id')
            ->execute([':channel' => $message['channel'], ':updated_at' => $now, ':id' => $order['id']]);
    }
    jg_zero_doku_record_event($pdo, $message, $source, $requestId, $orderId, $outcome);
    $pdo->commit();

    // A repeated message books the courier only when that was never tried. After a failed booking, and for an order that a person had marked
    // as paid before the money came in, a person decides.
    $neverBooked = (string) ($commerce['biteship_order_id'] ?? '') === '' && (string) ($commerce['shipment_error'] ?? '') === ''
        && (empty($order['paid_at']) || (string) $order['paid_at'] >= (string) ($commerce['paid_at'] ?? ''));
    return [
        $outcome,
        in_array($outcome, ['paid', 'already_paid'], true),
        $outcome === 'paid' || ($outcome === 'already_paid' && $neverBooked),
    ];
}

/** Executive removes unpaid orders. Sometimes the row is still there for a while; the note about the removal is what counts. */
function jg_zero_order_is_removed(PDO $pdo, string $orderId): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM website_order_dismissals WHERE order_id = :order_id LIMIT 1');
    $stmt->execute([':order_id' => $orderId]);
    return $stmt->fetchColumn() !== false;
}

// ------------------------------------------------------------------------------------------------- asking DOKU ourselves

/**
 * DOKU's answer about one page.
 *
 * @return array{answer:string,message:?array,error:string} answer: paid, waiting, failed, expired, refunded, unknown (nobody chose a way to
 *         pay yet) or silent (no usable answer)
 */
function jg_zero_doku_ask(string $invoice, int $seconds = 15): array
{
    $reply = jg_zero_doku_send('GET', JG_ZERO_DOKU_STATUS_PATH . $invoice, null, jg_zero_doku_request_id(), $seconds);
    if ($reply['status'] === 404) {
        return ['answer' => 'unknown', 'message' => null, 'error' => ''];
    }
    if ($reply['status'] < 200 || $reply['status'] >= 300 || $reply['body'] === null) {
        return ['answer' => 'silent', 'message' => null, 'error' => $reply['error'] ?: 'HTTP ' . $reply['status']];
    }
    $message = jg_zero_doku_read($reply['body']);
    if ($message['invoice_number'] !== $invoice) {
        return ['answer' => 'silent', 'message' => null, 'error' => 'The answer was about another payment.'];
    }
    $answer = match ($message['status']) {
        'SUCCESS' => 'paid',
        'FAILED' => 'failed',
        'EXPIRED' => 'expired',
        'REFUNDED', 'VOIDED' => 'refunded',
        default => 'waiting',
    };
    return ['answer' => $answer, 'message' => $message, 'error' => ''];
}

/**
 * Asks DOKU about one payment page now and applies the answer exactly like a notification.
 *
 * @return array{invoice_number:string,order_id:string,answer:string,outcome:string,state:string,needs_attention:bool,ship:bool,message:string}
 *         answer: see jg_zero_doku_ask(), or other_mode. outcome: '' when nothing had to be applied. message: one sentence for staff.
 */
function jg_zero_doku_check(PDO $pdo, string $invoiceNumber, bool $bookCourier = true, int $seconds = 15): array
{
    jg_zero_payments_ensure_schema($pdo);
    $attempt = jg_zero_doku_attempt($pdo, $invoiceNumber);
    if ($attempt === null) {
        throw new InvalidArgumentException('This payment is not known here.');
    }
    $result = [
        'invoice_number' => (string) $attempt['invoice_number'],
        'order_id' => (string) $attempt['order_id'],
        'answer' => 'other_mode',
        'outcome' => '',
        'state' => (string) $attempt['state'],
        'needs_attention' => false,
        'ship' => false,
        'message' => 'This payment was made in the other mode (' . ($attempt['mode'] === 'production' ? 'live' : 'test') . '), so DOKU cannot be asked about it now.',
    ];
    if ($attempt['mode'] !== jg_zero_commerce_mode()) {
        return $result;
    }
    $now = jg_website_now();
    $pdo->prepare('UPDATE zero_payment_attempts SET last_checked_at = :checked_at WHERE id = :id')->execute([':checked_at' => $now, ':id' => $attempt['id']]);
    $reply = jg_zero_doku_ask((string) $attempt['invoice_number'], $seconds);
    $pdo = analyticsEnsureLiveDb($pdo);
    $result['answer'] = $reply['answer'];
    if ($reply['message'] !== null && $reply['answer'] !== 'waiting') {
        $result = array_merge($result, jg_zero_doku_apply($pdo, $reply['message'], 'status', 'status'));
        if ($bookCourier && $result['ship']) {
            jg_zero_ship_paid_order($pdo, $result['order_id']);
        }
    }
    if (in_array($reply['answer'], ['unknown', 'waiting', 'failed'], true) && jg_zero_doku_is_over($attempt, $reply['answer'] === 'unknown' ? 0 : JG_ZERO_DOKU_CLOSED_SECONDS)) {
        // Nobody paid before the page closed.
        $pdo->prepare('UPDATE zero_payment_attempts SET state = "expired", updated_at = :updated_at WHERE id = :id AND state IN ("creating", "unsure", "open", "failed")')
            ->execute([':updated_at' => $now, ':id' => $attempt['id']]);
        $result['answer'] = 'expired';
    }
    $result['state'] = (string) (jg_zero_doku_attempt($pdo, $invoiceNumber)['state'] ?? $result['state']);
    $result['message'] = jg_zero_doku_check_text($result['answer'], $result['outcome']);
    return $result;
}

/** One sentence for the person who pressed "Check with DOKU". */
function jg_zero_doku_check_text(string $answer, string $outcome): string
{
    return match (true) {
        $outcome === 'paid' => 'DOKU received the money. The order is marked as paid.',
        $outcome === 'already_paid' => 'This payment was already recorded. Nothing changed.',
        $outcome === 'test_paid' => 'This test payment worked. It does not count.',
        $outcome === 'amount_differs' => 'DOKU received another amount than the order costs. The order is not marked as paid.',
        $outcome === 'order_missing' => 'DOKU received the money, but the order was removed.',
        $outcome === 'paid_twice' => 'DOKU received the money, but this order was already paid.',
        $outcome === 'refund_reported' => 'DOKU says that this payment was given back or cancelled.',
        $answer === 'failed' => 'The payment did not work. The customer can try again.',
        $answer === 'expired' => 'The payment page ran out. The customer can open a new one.',
        $answer === 'waiting' => 'The customer has started to pay, but DOKU has not received the money yet.',
        $answer === 'unknown' => 'The customer has not chosen how to pay yet.',
        $answer === 'silent' => 'DOKU did not answer. Please try again in a few minutes.',
        default => 'Nothing changed.',
    };
}

function jg_zero_doku_attempt(PDO $pdo, string $invoiceNumber): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM zero_payment_attempts WHERE provider = "doku" AND invoice_number = :invoice_number LIMIT 1');
    $stmt->execute([':invoice_number' => trim($invoiceNumber)]);
    return $stmt->fetch() ?: null;
}

/** @return list<array<string,mixed>> all payment pages of an order, the newest first */
function jg_zero_doku_attempts(PDO $pdo, string $orderId): array
{
    $stmt = $pdo->prepare('SELECT * FROM zero_payment_attempts WHERE provider = "doku" AND order_id = :order_id ORDER BY attempt_no DESC');
    $stmt->execute([':order_id' => $orderId]);
    return $stmt->fetchAll();
}

/** Can somebody still pay on this page, or just have paid there? After a failed payment that is possible until the page closes. */
function jg_zero_doku_can_bring_money(array $attempt): bool
{
    return $attempt['state'] === 'open' || ($attempt['state'] === 'failed' && !jg_zero_doku_is_over($attempt, JG_ZERO_DOKU_CLOSED_SECONDS));
}

/** Has the time of this page run out (and the given number of seconds on top)? */
function jg_zero_doku_is_over(array $attempt, int $grace = 0, ?int $now = null): bool
{
    $closesAt = !empty($attempt['expires_at'])
        ? jg_zero_doku_time((string) $attempt['expires_at'])
        : jg_zero_doku_time((string) $attempt['created_at']) + 3600;
    return $closesAt + $grace <= ($now ?? time());
}

function jg_zero_doku_time(string $utcDate): int
{
    return (new DateTimeImmutable($utcDate, new DateTimeZone('UTC')))->getTimestamp();
}

// ------------------------------------------------------------------------------------------------- after the money is in

/** Books the courier of a paid order. A failure stays with the order (shipment_error) and shows up in Executive; the payment is not touched. */
function jg_zero_ship_paid_order(PDO $pdo, string $orderId): bool
{
    try {
        return (string) (jg_zero_create_biteship_shipment($pdo, $orderId)['biteship_order_id'] ?? '') !== '';
    } catch (Throwable $error) {
        error_log('Paid ZERO order needs Biteship retry: ' . $orderId . ' - ' . $error->getMessage());
        return false;
    }
}

/** Orders whose courier is booked after the answer was sent, so that neither DOKU nor the customer waits for the courier company. */
function jg_zero_courier_queue(string $orderId = ''): array
{
    static $queue = [];
    if ($orderId !== '') {
        $queue[$orderId] = $orderId;
    }
    return array_values($queue);
}

/**
 * Payment pages that closed without any news: DOKU's message did not arrive and the customer did not come back to the status page. DOKU is
 * asked about them, two at a time and each at most once an hour, for a week.
 *
 * With a database it looks for them now, without one it tells what was found.
 *
 * @return list<string> invoice numbers
 */
function jg_zero_doku_forgotten_pages(?PDO $pdo = null): array
{
    static $found = [];
    if ($pdo !== null && jg_zero_doku_configured()) {
        $ago = static fn (int $seconds): string => gmdate('Y-m-d H:i:s', time() - $seconds);
        $find = $pdo->prepare(
            'SELECT invoice_number FROM zero_payment_attempts
             WHERE provider = "doku" AND mode = :mode AND state IN ("creating", "unsure", "open", "failed")
               AND created_at > :oldest AND expires_at < :closed AND (last_checked_at IS NULL OR last_checked_at <= :asked)
             ORDER BY last_checked_at, id LIMIT 2'
        );
        $find->execute([':mode' => jg_zero_commerce_mode(), ':oldest' => $ago(7 * 86400), ':closed' => $ago(JG_ZERO_DOKU_CLOSED_SECONDS), ':asked' => $ago(3600)]);
        $found = array_map('strval', $find->fetchAll(PDO::FETCH_COLUMN));
    }
    return $found;
}

/**
 * Looks for what was left behind. Executive has no clock of its own, so every visit does a little of it: a customer in the checkout, a
 * message of DOKU, or staff who open the page Online payments. A problem here never disturbs that visit.
 */
function jg_zero_doku_look_for_work(PDO $pdo): void
{
    try {
        jg_zero_doku_finish_payments($pdo);
        jg_zero_doku_forgotten_pages($pdo);
    } catch (Throwable $error) {
        error_log('Looking for forgotten DOKU payments failed: ' . $error->getMessage());
    }
}

function jg_zero_has_work_left(): bool
{
    return jg_zero_courier_queue() !== [] || jg_zero_doku_forgotten_pages() !== [];
}

/** Does everything that nobody has to wait for. Called after the answer was sent. */
function jg_zero_do_work_left(PDO $pdo): void
{
    foreach (jg_zero_courier_queue() as $orderId) {
        jg_zero_ship_paid_order($pdo, $orderId);
    }
    $pages = jg_zero_doku_forgotten_pages();
    if ($pages === []) {
        return;
    }
    try {
        // One visit at a time does this. A slow DOKU then never keeps more than one process of the server busy.
        jg_zero_with_lock($pdo, 'forgotten pages', static function () use ($pdo, $pages): void {
            foreach ($pages as $invoice) {
                $pdo = analyticsEnsureLiveDb($pdo);
                $attempt = jg_zero_doku_attempt($pdo, $invoice);
                if ($attempt !== null && jg_zero_doku_take_turn($pdo, $attempt, 3600)) {
                    jg_zero_doku_check($pdo, $invoice, true, 8);
                }
            }
        }, 0);
    } catch (JGZeroCheckoutException) {
        // Another visit is busy with it.
    } catch (Throwable $error) {
        error_log('DOKU could not be asked about closed payment pages: ' . $error->getMessage());
    }
}

/** Sends the answer now. PHP goes on working, but the other side already has everything it waits for. */
function jg_zero_answer_and_continue(array $payload, int $status): void
{
    $body = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    ignore_user_abort(true);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (function_exists('litespeed_finish_request')) {
        echo $body;
        litespeed_finish_request();
        return;
    }
    if (function_exists('fastcgi_finish_request')) {
        echo $body;
        fastcgi_finish_request();
        return;
    }
    if (!ini_get('zlib.output_compression')) {
        header('Content-Length: ' . strlen($body));
        header('Connection: close');
    }
    echo $body;
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
}

// ------------------------------------------------------------------------------------------------- the notification address

/**
 * A message at our notification address. Returns the HTTP status and what was done (null = refused).
 *
 * It works as long as the DOKU keys are set, also when the checkout is switched off or another provider was chosen: payment pages that are
 * already open can still be paid. The signature is checked before anything else, on the exact text that arrived.
 *
 * @return array{0:int,1:?array}
 */
function jg_zero_doku_receive(callable $database, array $server, string $body): array
{
    if (!jg_zero_doku_configured()) {
        return [404, null];
    }
    if (strtoupper((string) ($server['REQUEST_METHOD'] ?? '')) !== 'POST') {
        return [405, null];
    }
    $paths = [
        (string) parse_url(jg_zero_doku_notification_url(), PHP_URL_PATH),
        (string) parse_url((string) ($server['REQUEST_URI'] ?? ''), PHP_URL_PATH),
    ];
    if (!jg_zero_doku_signature_is_valid($server, $body, $paths)) {
        return [401, null];
    }
    $decoded = json_decode($body, true);
    $message = jg_zero_doku_read(is_array($decoded) ? $decoded : []);
    $pdo = $database();
    jg_zero_payments_ensure_schema($pdo);
    return [200, jg_zero_doku_apply($pdo, $message, 'notification', mb_substr(trim((string) $server['HTTP_REQUEST_ID']), 0, 128))];
}

// ------------------------------------------------------------------------------------------------- payment pages for the customer

/**
 * What happens with the newest payment page when the customer wants to pay: "reuse" it, open the "next" one, "paid" (no new page),
 * "wait" (it may have been paid, we cannot tell) or "help" (a person has to look).
 *
 * $answer is DOKU's answer about that page, or '' when it was not asked.
 */
function jg_zero_doku_next_step(string $state, bool $stillOpen, string $answer, bool $longOver): string
{
    return match (true) {
        in_array($state, ['paid', 'test_paid'], true) => 'paid',
        $state === 'amount_differs', in_array($answer, ['paid', 'refunded'], true) => 'help',
        // Nobody ever got the address of such a page, so nobody can have paid there. Or a person has dealt with the money.
        in_array($state, ['error', 'unsure', 'creating', 'settled'], true) => 'next',
        in_array($answer, ['failed', 'expired'], true) => 'next',
        $stillOpen => 'reuse',
        $answer === 'unknown', $state === 'expired' => 'next',
        $answer === 'waiting' && $longOver => 'next',
        default => 'wait',
    };
}

/**
 * The page where this order can be paid: the one that is still open, or a new one. The caller has the order, its zero_commerce_orders row and
 * the customer's own token (we only keep its hash, and DOKU needs it for the way back).
 *
 * $mayOpenNew = false: DOKU was switched off in the meantime. A page that is still open can be used, but there will be no new one.
 *
 * @return array{state:string,payment_url:string,expires_at:?string} state: open, or paid when there is nothing left to pay
 */
function jg_zero_doku_open_page(PDO $pdo, array $order, array $commerce, string $publicToken, bool $alwaysAsk, bool $mayOpenNew): array
{
    $orderId = (string) $order['order_id'];
    $nothingToPay = ['state' => 'paid', 'payment_url' => '', 'expires_at' => null];
    // Before everything else: whoever has paid may never read "please order again", whatever was changed in the settings since.
    if (jg_zero_doku_refusal($pdo, $orderId, time()) === 'paid') {
        return $nothingToPay;
    }
    try {
        $settings = jg_zero_doku_settings();
    } catch (JGZeroSettingException $error) {
        throw $mayOpenNew ? jg_zero_doku_unavailable($error->getMessage()) : jg_zero_doku_refused('other_provider');
    }
    return jg_zero_with_lock($pdo, 'payment ' . $orderId, static function () use ($pdo, $order, $orderId, $commerce, $publicToken, $alwaysAsk, $mayOpenNew, $settings, $nothingToPay): array {
        $pages = jg_zero_doku_attempts($pdo, $orderId);
        $last = $pages[0] ?? null;
        $answer = '';
        $cannotTell = false;
        $usable = $last !== null && $last['state'] === 'open' && !jg_zero_doku_is_over($last);
        foreach ($alwaysAsk || !$usable ? $pages : [] as $index => $page) {
            // An older page can still be paid as well, for example after a failed payment. Whoever paid there gets no other page.
            if ($index === 0 ? in_array($page['state'], ['error', 'paid', 'test_paid', 'amount_differs', 'settled'], true) : !jg_zero_doku_can_bring_money($page)) {
                continue;
            }
            $check = jg_zero_doku_check($pdo, (string) $page['invoice_number'], false);
            $pdo = analyticsEnsureLiveDb($pdo);
            if ($check['ship']) {
                jg_zero_courier_queue($orderId);
            }
            if ($index === 0) {
                $answer = $check['answer'];
            }
            if ($check['answer'] === 'silent') {
                // One question without an answer is enough waiting. The older pages stay unknown.
                $cannotTell = array_filter(array_slice($pages, max(1, $index)), 'jg_zero_doku_can_bring_money') !== [];
                break;
            }
        }
        $last = jg_zero_doku_attempts($pdo, $orderId)[0] ?? null;
        $refusal = jg_zero_doku_refusal($pdo, $orderId, time());
        if ($refusal === 'paid') {
            return $nothingToPay;
        }
        if ($refusal !== '' || $cannotTell) {
            throw jg_zero_doku_refused($refusal ?: 'wait');
        }
        if ($last !== null) {
            $step = jg_zero_doku_next_step((string) $last['state'], !jg_zero_doku_is_over($last), $answer, jg_zero_doku_is_over($last, JG_ZERO_DOKU_CLOSED_SECONDS));
            if ($step === 'reuse') {
                return ['state' => 'open', 'payment_url' => (string) $last['payment_url'], 'expires_at' => (string) $last['expires_at']];
            }
            if ($step === 'paid') {
                return $nothingToPay;
            }
            if ($step !== 'next') {
                throw jg_zero_doku_refused($step);
            }
        }
        if (!$mayOpenNew) {
            throw jg_zero_doku_refused('other_provider');
        }
        return jg_zero_doku_create_page($pdo, $order, $commerce, $publicToken, (int) ($last['attempt_no'] ?? 0) + 1, $settings);
    });
}

/** Why no new page may be opened for this order: paid, removed or too_old. '' = it may. */
function jg_zero_doku_refusal(PDO $pdo, string $orderId, int $now): string
{
    $stmt = $pdo->prepare('SELECT paid_at, created_at FROM website_orders WHERE order_id = :order_id LIMIT 1');
    $stmt->execute([':order_id' => $orderId]);
    $order = $stmt->fetch();
    return match (true) {
        is_array($order) && !empty($order['paid_at']) => 'paid',
        !is_array($order) || jg_zero_order_is_removed($pdo, $orderId) => 'removed',
        jg_zero_doku_time((string) $order['created_at']) + JG_ZERO_DOKU_PRICE_HOURS * 3600 < $now => 'too_old',
        default => '',
    };
}

function jg_zero_doku_refused(string $reason): JGZeroCheckoutException
{
    return match ($reason) {
        'paid' => new JGZeroCheckoutException('order_paid', 'This order is already paid.'),
        'removed' => new JGZeroCheckoutException('order_removed', 'This order is no longer available. Please order again.', true),
        'too_old' => new JGZeroCheckoutException('order_too_old', 'This order is more than a day old and prices may have changed. Please order again.', true),
        'too_many' => new JGZeroCheckoutException('too_many_tries', 'This order was tried too often. Please order again.', true),
        'other_provider' => new JGZeroCheckoutException('start_again', 'This order can no longer be paid here. Please order again.', true),
        'help' => new JGZeroCheckoutException('needs_help', 'We received a payment that does not match this order. Please contact us with your order number.'),
        default => new JGZeroCheckoutException('cannot_check', 'We cannot check your last payment right now. Please try again in a few minutes, so that you do not pay twice.'),
    };
}

/** The reason stays in the log. In sandbox mode it is also sent along, because the person testing cannot see the log. */
function jg_zero_doku_unavailable(string $reason): JGZeroCheckoutException
{
    error_log('ZERO payment page could not be opened: ' . $reason);
    return new JGZeroCheckoutException(
        'payment_unavailable',
        'The payment page could not be opened. Please try again in a moment.',
        false,
        jg_zero_commerce_mode() === 'sandbox' ? $reason : ''
    );
}

/** Opens one new page at DOKU. The row is written first, so that a page is never open without us knowing its number. */
function jg_zero_doku_create_page(PDO $pdo, array $order, array $commerce, string $publicToken, int $attemptNo, array $settings): array
{
    if ($attemptNo > JG_ZERO_DOKU_MAX_ATTEMPTS) {
        throw jg_zero_doku_refused('too_many');
    }
    $orderId = (string) $order['order_id'];
    $invoice = jg_zero_doku_invoice_number($orderId, $attemptNo);
    $request = jg_zero_doku_payment_request($order, $commerce, $invoice, jg_zero_doku_return_url($settings['site_url'], $orderId, $publicToken), $settings);
    $requestId = jg_zero_doku_request_id();
    $startedAt = time();
    $now = jg_website_now();
    $expiresAt = jg_zero_doku_expiry(null, $settings['minutes'], $startedAt);
    $pdo->prepare(
        'INSERT INTO zero_payment_attempts
            (order_id, attempt_no, provider, mode, invoice_number, request_id, amount, held_by, state, expires_at, created_at, updated_at)
         VALUES
            (:order_id, :attempt_no, "doku", :mode, :invoice_number, :request_id, :amount, :held_by, "creating", :expires_at, :created_at, :updated_at)'
    )->execute([
        ':order_id' => $orderId,
        ':attempt_no' => $attemptNo,
        ':mode' => $settings['mode'],
        ':invoice_number' => $invoice,
        ':request_id' => $requestId,
        ':amount' => number_format($request['order']['amount'], 2, '.', ''),
        ':held_by' => $settings['held_by'],
        ':expires_at' => $expiresAt,
        ':created_at' => $now,
        ':updated_at' => $now,
    ]);
    $attemptId = (int) $pdo->lastInsertId();
    $saveOrder = static fn (PDO $pdo, string $expiresAt): bool => $pdo->prepare(
        'UPDATE zero_commerce_orders
         SET payment_provider = "doku", payment_mode = :mode, payment_expires_at = :expires_at, updated_at = :updated_at
         WHERE website_order_id = :website_order_id AND payment_status <> "PAID"'
    )->execute([
        ':mode' => $settings['mode'],
        ':expires_at' => $expiresAt,
        ':updated_at' => jg_website_now(),
        ':website_order_id' => $order['id'],
    ]);
    $saveOrder($pdo, $expiresAt);

    $reply = jg_zero_doku_send('POST', JG_ZERO_DOKU_PAYMENT_PATH, $request, $requestId);
    $page = is_array($reply['body']['response']['payment'] ?? null) ? $reply['body']['response']['payment'] : [];
    $url = is_scalar($page['url'] ?? null) ? trim((string) $page['url']) : '';
    $answered = $reply['status'] >= 200 && $reply['status'] < 300;
    $isOpen = $answered && strlen($url) <= 500 && preg_match(jg_zero_commerce_mode() === 'sandbox' ? '~^https?://[^\s]+$~D' : '~^https://[^\s]+$~D', $url) === 1;
    // A clear "no", or no contact at all, means there is no page. After anything else there may be one that we do not know the address of.
    $state = match (true) {
        $isOpen => 'open',
        !$reply['reached'], $reply['status'] >= 400 && $reply['status'] < 500 && $reply['status'] !== 408 => 'error',
        default => 'unsure',
    };
    if ($isOpen) {
        $expiresAt = jg_zero_doku_expiry($page['expired_date'] ?? null, $settings['minutes'], $startedAt);
    }
    $error = $isOpen ? '' : ($reply['error'] !== '' ? $reply['error'] : 'DOKU answered without a payment page (HTTP ' . $reply['status'] . ').');
    // The database may have closed the connection while DOKU was thinking.
    $pdo = analyticsEnsureLiveDb($pdo);
    $pdo->prepare(
        'UPDATE zero_payment_attempts
         SET state = :state, payment_url = :payment_url, token_id = :token_id, error = :error, expires_at = :expires_at, updated_at = :updated_at
         WHERE id = :id AND state = "creating"'
    )->execute([
        ':state' => $state,
        ':payment_url' => $isOpen ? $url : '',
        ':token_id' => $isOpen && is_scalar($page['token_id'] ?? null) ? mb_substr((string) $page['token_id'], 0, 160) : '',
        ':error' => mb_substr($error, 0, 300),
        ':expires_at' => $expiresAt,
        ':updated_at' => jg_website_now(),
        ':id' => $attemptId,
    ]);
    if (!$isOpen) {
        throw jg_zero_doku_unavailable($error);
    }
    $saveOrder($pdo, $expiresAt);
    return ['state' => 'open', 'payment_url' => $url, 'expires_at' => $expiresAt];
}

/**
 * The last step of the checkout when DOKU takes the payment. $wanted is what the customer asks for now; $order may be an older order with the
 * same checkout key. When the two are not the same, the older one must not be paid by mistake.
 */
function jg_zero_doku_checkout(PDO $pdo, array $order, array $commerce, string $publicToken, array $wanted, string $provider): array
{
    if (jg_zero_doku_order_differs($order, $commerce, $wanted)) {
        throw new JGZeroCheckoutException('checkout_changed', 'Your order changed since the last try. Please start the checkout again.', true);
    }
    $page = jg_zero_doku_open_page($pdo, $order, $commerce, $publicToken, false, $provider === 'doku');
    return jg_zero_doku_checkout_answer($order['order_id'], $commerce, $publicToken, $page) + ['public_token' => $publicToken];
}

/** Compares everything that the customer pays for and where it goes. */
function jg_zero_doku_order_differs(array $order, array $commerce, array $wanted): bool
{
    $stored = [
        'cart' => jg_zero_cart_fingerprint($order['items']),
        'total' => (int) round((float) $commerce['payment_total']),
        'courier' => $commerce['courier_company'] . ' ' . $commerce['courier_type'],
        'area' => (string) $commerce['destination_area_id'],
        'email' => (string) $commerce['customer_email'],
        'note' => (string) $commerce['destination_note'],
        'name' => (string) $order['customer']['name'],
        'address' => (string) $order['customer']['address'],
        'phone' => (string) $order['customer']['phone'],
    ];
    ksort($stored);
    ksort($wanted);
    return $stored !== $wanted;
}

function jg_zero_doku_checkout_answer(string $orderId, array $commerce, string $publicToken, array $page): array
{
    return [
        'order_id' => $orderId,
        // Nothing left to pay: the customer sees that on our own page instead of a second payment page.
        'payment_url' => $page['state'] === 'paid' ? jg_zero_doku_return_url(jg_zero_doku_site_url(), $orderId, $publicToken) : $page['payment_url'],
        'payment_total' => (int) round((float) $commerce['payment_total']),
        'mode' => (string) ($commerce['payment_mode'] ?? '') ?: jg_zero_commerce_mode(),
        'expires_at' => $page['expires_at'] !== null ? jg_zero_iso((string) $page['expires_at']) : null,
        'provider' => 'doku',
        'paid_through' => jg_zero_payment_held_by(),
        'state' => $page['state'] === 'paid' ? 'paid' : 'waiting',
    ];
}

/** "Pay again" on the status page: after a page ran out or a payment failed. */
function jg_zero_doku_pay_again(PDO $pdo, string $orderId, string $publicToken): array
{
    $row = jg_zero_commerce_row_for_customer($pdo, $orderId, $publicToken);
    if (($row['payment_provider'] ?? '') !== 'doku') {
        throw jg_zero_doku_refused(empty($row['website_paid_at']) ? 'other_provider' : 'paid');
    }
    $order = jg_website_order_by_id($pdo, (int) $row['website_order_id']);
    $page = jg_zero_doku_open_page($pdo, $order, $row, $publicToken, true, jg_zero_payment_provider() === 'doku');
    if ($page['state'] === 'paid') {
        throw jg_zero_doku_refused('paid');
    }
    return array_intersect_key(
        jg_zero_doku_checkout_answer($orderId, $row, $publicToken, $page),
        array_flip(['order_id', 'payment_url', 'payment_total', 'mode', 'expires_at'])
    );
}

// ------------------------------------------------------------------------------------------------- the status page

/** What the customer is told: waiting, paid, test_paid, expired or failed. */
function jg_zero_doku_customer_state(bool $isPaid, ?array $attempt, int $now): string
{
    if ($isPaid) {
        return 'paid';
    }
    $state = (string) ($attempt['state'] ?? 'error');
    $isOver = $attempt === null || jg_zero_doku_is_over($attempt, 0, $now);
    return match (true) {
        $state === 'test_paid' => 'test_paid',
        // The money is there but does not fit. The customer must not pay again, so there is no button either.
        in_array($state, ['paid', 'amount_differs'], true) => 'waiting',
        $state === 'open' => $isOver ? 'expired' : 'waiting',
        in_array($state, ['expired', 'settled'], true) => 'expired',
        $state === 'creating' && jg_zero_doku_time((string) $attempt['created_at']) + 60 > $now => 'waiting',
        default => 'failed',
    };
}

/** The payment part of the customer's status page. Asks DOKU itself when no message has come, at most once a minute. */
function jg_zero_doku_status_fields(PDO $pdo, array $row): array
{
    $orderId = (string) $row['order_id'];
    if ($row['payment_status'] === 'PAID' && empty($row['website_paid_at'])) {
        jg_zero_doku_finish_payments($pdo, $orderId);
        $row = jg_zero_commerce_row($pdo, $orderId);
    }
    $pages = jg_zero_doku_attempts($pdo, $orderId);
    // An older page can still be paid as well, for example after a failed payment. One question per visit, so that nobody waits long: the
    // page that was not asked about for the longest time.
    $turns = empty($row['website_paid_at']) ? $pages : [];
    usort($turns, static fn (array $left, array $right): int => strcmp((string) $left['last_checked_at'], (string) $right['last_checked_at']));
    foreach ($turns as $page) {
        if (!jg_zero_doku_may_ask($pdo, $page)) {
            continue;
        }
        $check = jg_zero_doku_check($pdo, (string) $page['invoice_number'], false, 8);
        if ($check['ship']) {
            jg_zero_courier_queue($orderId);
        }
        $pdo = analyticsEnsureLiveDb($pdo);
        $row = jg_zero_commerce_row($pdo, $orderId);
        $pages = jg_zero_doku_attempts($pdo, $orderId);
        break;
    }
    $attempt = $pages[0] ?? null;
    $isPaid = !empty($row['website_paid_at']) || $row['payment_status'] === 'PAID';
    $state = jg_zero_doku_customer_state($isPaid, $attempt, time());
    $isOpen = in_array($state, ['waiting', 'failed'], true) && $attempt !== null && in_array($attempt['state'], ['open', 'failed'], true)
        && !jg_zero_doku_is_over($attempt);
    $options = jg_zero_payment_options();
    $paidAt = $state === 'test_paid' ? (string) ($attempt['paid_at'] ?? '') : (string) ($row['paid_at'] ?: $row['website_paid_at']);
    return [
        'state' => $state,
        'payment_url' => $isOpen ? (string) $attempt['payment_url'] : '',
        // Only for a page that was really there: not after a refusal of DOKU, and not when nothing is left to pay.
        'expires_at' => !$isPaid && in_array($attempt['state'] ?? '', ['open', 'failed', 'expired'], true) ? jg_zero_iso((string) $attempt['expires_at']) : null,
        'can_pay_again' => in_array($state, ['expired', 'failed'], true)
            && $options['enabled'] && $options['provider'] === 'doku'
            && (int) ($attempt['attempt_no'] ?? 0) < JG_ZERO_DOKU_MAX_ATTEMPTS
            && jg_zero_doku_refusal($pdo, $orderId, time()) === '',
        'needs_help' => ($attempt['state'] ?? '') === 'amount_differs' && !$isPaid,
        'paid_through' => (string) ($attempt['held_by'] ?? jg_zero_payment_held_by()),
        'provider' => 'doku',
        'paid_at' => in_array($state, ['paid', 'test_paid'], true) && $paidAt !== '' ? jg_zero_iso($paidAt) : null,
        'payment_status' => (string) $row['payment_status'],
        'mode' => (string) $row['payment_mode'] ?: jg_zero_commerce_mode(),
    ];
}

/** May the status page ask DOKU about this page now? Not in its first minute, and at most once a minute. */
function jg_zero_doku_may_ask(PDO $pdo, array $attempt): bool
{
    return jg_zero_doku_can_bring_money($attempt) && $attempt['mode'] === jg_zero_commerce_mode() && jg_zero_doku_configured()
        && jg_zero_doku_time((string) $attempt['created_at']) + JG_ZERO_DOKU_CHECK_SECONDS <= time()
        && jg_zero_doku_take_turn($pdo, $attempt, JG_ZERO_DOKU_CHECK_SECONDS);
}

/** Takes the turn to ask about a page. Of several requests at the same moment, for example ten open tabs, only one gets it. */
function jg_zero_doku_take_turn(PDO $pdo, array $attempt, int $seconds): bool
{
    $turn = $pdo->prepare('UPDATE zero_payment_attempts SET last_checked_at = :now WHERE id = :id AND (last_checked_at IS NULL OR last_checked_at <= :latest)');
    $turn->execute([':now' => jg_website_now(), ':id' => $attempt['id'], ':latest' => gmdate('Y-m-d H:i:s', time() - $seconds)]);
    return $turn->rowCount() === 1;
}

function jg_zero_iso(string $utcDate): string
{
    return gmdate('Y-m-d\TH:i:s\Z', jg_zero_doku_time($utcDate));
}
