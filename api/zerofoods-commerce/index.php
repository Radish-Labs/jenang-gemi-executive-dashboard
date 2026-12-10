<?php
declare(strict_types=1);

/*
 * Zero Foods hub commerce API (zerofoods.id and the brand sites).
 *
 *   Public, called by the sites:   catalog, areas, voucher, rates, checkout, track, reseller
 *   Providers:                     duitku_callback, biteship_webhook
 *   Dashboard (sign-in or GOD key): admin_overview, admin_checkouts, admin_product_save,
 *                                  admin_vouchers, admin_voucher_save, admin_resellers,
 *                                  admin_reseller_update, admin_retry_shipment, label
 *
 * Prices, discounts, vouchers, weights and totals are always worked out here, never taken from
 * the browser. See ZEROFOODS_COMMERCE_SETUP.md.
 */

require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/zerofoods-commerce-bootstrap.php';

$origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
$originAllowed = jg_zf_allowed_origin($origin);
if ($originAllowed) {
    header('Access-Control-Allow-Origin: ' . $origin);
}
header('Vary: Origin');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, X-Idempotency-Key');
header('Access-Control-Max-Age: 600');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function jg_zf_api_json(array $payload, int $status = 200): never
{
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function jg_zf_api_raw_body(): string
{
    static $raw = null;
    if (!is_string($raw)) {
        // Nothing the sites send is large; refuse anything that is.
        $value = file_get_contents('php://input', false, null, 0, 262145);
        $raw = is_string($value) ? $value : '';
        if (strlen($raw) > 262144) {
            jg_zf_api_json(['ok' => false, 'error' => 'The request is too large.'], 413);
        }
    }
    return $raw;
}

function jg_zf_api_body(): array
{
    $decoded = json_decode(jg_zf_api_raw_body(), true);
    return is_array($decoded) ? $decoded : [];
}

/** A browser on another website may not call the public routes. (No Origin: a server or an app.) */
function jg_zf_api_require_site(string $origin, bool $originAllowed): void
{
    if ($origin !== '' && !$originAllowed) {
        jg_zf_api_json(['ok' => false, 'error' => 'Origin is not allowed.'], 403);
    }
}

function jg_zf_api_method(string $method, string ...$allowed): void
{
    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        jg_zf_api_json(['ok' => false, 'error' => 'Use ' . implode(' or ', $allowed) . '.'], 405);
    }
}

/** Dashboard routes: a signed-in dashboard session (plus its CSRF token on changes) or the GOD key. */
function jg_zf_api_require_dashboard(bool $changes): string
{
    jg_admin_require_auth_json();
    if ($changes) {
        jg_admin_require_csrf_json();
    }
    $name = function_exists('jg_sku_session_username') ? jg_sku_session_username() : '';
    return $name !== '' ? $name : 'Dashboard';
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = strtolower(trim((string) ($_GET['action'] ?? 'catalog')));
$isDashboardAction = str_starts_with($action, 'admin_') || $action === 'label';

try {
    /* ------------------------------------------------------------ providers */

    if ($action === 'duitku_callback') {
        jg_zf_api_method($method, 'POST');
        if (!jg_zero_duitku_callback_ip_allowed((string) ($_SERVER['REMOTE_ADDR'] ?? ''))) {
            jg_zf_api_json(['ok' => false, 'error' => 'Duitku callback source is not allowed.'], 403);
        }
        $pdo = analyticsDb();
        jg_zf_ensure_schema($pdo);
        jg_zf_api_json(['ok' => true] + jg_zf_duitku_callback($pdo, jg_sku_db(), $_POST));
    }

    if ($action === 'biteship_webhook') {
        jg_zf_api_method($method, 'POST');
        if (jg_zero_biteship_installation_probe(jg_zf_api_raw_body())) {
            jg_zf_api_json(['ok' => true, 'validation' => true]);
        }
        if (!jg_zero_biteship_webhook_authorized($_SERVER)) {
            jg_zf_api_json(['ok' => false, 'error' => 'Biteship webhook authentication failed.'], 403);
        }
        $pdo = analyticsDb();
        jg_zf_api_json(['ok' => true] + jg_zf_biteship_webhook_any($pdo, jg_zf_api_body()));
    }

    /* ------------------------------------------------------------ dashboard */

    if ($isDashboardAction) {
        $reads = ['admin_overview', 'admin_checkouts', 'admin_vouchers', 'admin_resellers', 'label'];
        $writes = ['admin_product_save', 'admin_voucher_save', 'admin_reseller_update', 'admin_retry_shipment'];
        if (!in_array($action, $reads, true) && !in_array($action, $writes, true)) {
            jg_admin_require_auth_json();
            jg_zf_api_json(['ok' => false, 'error' => 'Unknown Zero Foods commerce action.'], 404);
        }
        $isWrite = in_array($action, $writes, true);
        jg_zf_api_method($method, $isWrite ? 'POST' : 'GET');
        $actor = jg_zf_api_require_dashboard($isWrite);
        $pdo = analyticsDb();
        jg_zf_ensure_schema($pdo);
        $body = $isWrite ? jg_zf_api_body() : [];

        if ($action === 'admin_overview') {
            jg_zf_api_json(['ok' => true] + jg_zf_admin_overview($pdo, jg_sku_db()));
        }
        if ($action === 'admin_checkouts') {
            jg_zf_api_json(['ok' => true, 'checkouts' => jg_zf_admin_checkouts($pdo, (string) ($_GET['filter'] ?? ''), (int) ($_GET['limit'] ?? 50))]);
        }
        if ($action === 'admin_vouchers') {
            jg_zf_api_json(['ok' => true, 'vouchers' => jg_zf_vouchers_list(jg_sku_db())]);
        }
        if ($action === 'admin_resellers') {
            jg_zf_api_json(['ok' => true, 'resellers' => jg_zf_resellers_list($pdo, (string) ($_GET['status'] ?? ''))]);
        }
        if ($action === 'label') {
            $html = jg_zf_shipping_label_html($pdo, (string) ($_GET['order'] ?? ''));
            header('Content-Type: text/html; charset=utf-8');
            header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:");
            echo $html;
            exit;
        }
        if ($action === 'admin_product_save') {
            $product = jg_zf_product_save(jg_sku_db(), is_array($body['product'] ?? null) ? $body['product'] : $body, $actor);
            analyticsTouchLiveState('zerofoods_product');
            jg_zf_api_json(['ok' => true, 'product' => $product]);
        }
        if ($action === 'admin_voucher_save') {
            jg_zf_api_json(['ok' => true, 'voucher' => jg_zf_voucher_save(jg_sku_db(), is_array($body['voucher'] ?? null) ? $body['voucher'] : $body)]);
        }
        if ($action === 'admin_reseller_update') {
            jg_zf_api_json(['ok' => true] + jg_zf_reseller_update($pdo, $body));
        }
        if ($action === 'admin_retry_shipment') {
            try {
                $row = jg_zf_create_shipment($pdo, (string) ($body['order_id'] ?? ''));
            } catch (JGZeroProviderException $error) {
                // Staff need the courier's own words to fix the booking.
                jg_zf_api_json(['ok' => false, 'error' => 'The courier did not accept the booking: ' . $error->getMessage()], 502);
            }
            jg_zf_api_json(['ok' => true, 'shipment' => [
                'order_id' => (string) $row['checkout_id'],
                'biteship_order_id' => (string) $row['biteship_order_id'],
                'waybill_id' => (string) $row['biteship_waybill_id'],
                'status' => (string) $row['biteship_status'],
            ]]);
        }
    }

    /* ------------------------------------------------------------ public */

    jg_zf_api_require_site($origin, $originAllowed);
    $ipHash = jg_zf_ip_hash((string) ($_SERVER['REMOTE_ADDR'] ?? ''));

    if ($action === 'catalog') {
        jg_zf_api_method($method, 'GET');
        $enabled = jg_zf_enabled();
        // "preview" tells the sites to show the range without taking payments. Browsers may keep the
        // list for a minute; every price is checked again here when rates and checkout are asked for.
        header('Cache-Control: public, max-age=60');
        jg_zf_api_json(['ok' => true] + jg_zf_catalog(jg_sku_db()) + ['checkout_enabled' => $enabled, 'preview' => !$enabled]);
    }

    if ($action === 'track') {
        jg_zf_api_method($method, 'GET');
        $pdo = analyticsDb();
        jg_zf_ensure_schema($pdo);
        jg_zf_rate_limit($pdo, 'track-any|' . $ipHash, 240, 900);
        jg_zf_api_json(['ok' => true, 'order' => jg_zf_track(
            $pdo,
            (string) ($_GET['order'] ?? ''),
            trim((string) ($_GET['token'] ?? '')),
            trim((string) ($_GET['phone'] ?? '')),
            $ipHash
        )]);
    }

    if ($action === 'reseller') {
        jg_zf_api_method($method, 'POST');
        jg_zf_api_json(['ok' => true] + jg_zf_reseller_submit(analyticsDb(), jg_zf_api_body(), $ipHash));
    }

    if (in_array($action, ['areas', 'voucher', 'rates', 'checkout'], true)) {
        jg_zf_api_method($method, $action === 'areas' ? 'GET' : 'POST');
        jg_zf_require_enabled();
        $pdo = analyticsDb();
        jg_zf_ensure_schema($pdo);

        if ($action === 'areas') {
            jg_zf_rate_limit($pdo, 'areas|' . $ipHash, 150, 900);
            jg_zf_api_json(['ok' => true, 'areas' => jg_zero_biteship_search_areas((string) ($_GET['q'] ?? ''))]);
        }
        if ($action === 'voucher') {
            // Few tries: a voucher code must not be guessable by asking again and again.
            jg_zf_rate_limit($pdo, 'voucher|' . $ipHash, 20, 900);
            jg_zf_api_json(['ok' => true] + jg_zf_voucher_preview(jg_sku_db(), jg_zf_api_body()));
        }
        if ($action === 'rates') {
            jg_zf_rate_limit($pdo, 'rates|' . $ipHash, 40, 900);
            jg_zf_api_json(['ok' => true] + jg_zf_shipping_rates(jg_sku_db(), jg_zf_api_body()));
        }
        if ($action === 'checkout') {
            jg_zf_rate_limit($pdo, 'checkout|' . $ipHash, 12, 900);
            $body = jg_zf_api_body();
            $headerKey = trim((string) ($_SERVER['HTTP_X_IDEMPOTENCY_KEY'] ?? ''));
            if ($headerKey !== '') {
                $body['idempotency_key'] = $headerKey;
            }
            jg_zf_api_json(['ok' => true, 'checkout' => jg_zf_checkout($pdo, jg_sku_db(), $body)], 201);
        }
    }

    jg_zf_api_json(['ok' => false, 'error' => 'Unknown Zero Foods commerce action.'], 404);
} catch (InvalidArgumentException $error) {
    jg_zf_api_json(['ok' => false, 'error' => $error->getMessage()], 422);
} catch (JGZfRateLimitException $error) {
    header('Retry-After: 300');
    jg_zf_api_json(['ok' => false, 'error' => $error->getMessage()], 429);
} catch (JGZfNotFoundException $error) {
    jg_zf_api_json(['ok' => false, 'error' => $error->getMessage()], 404);
} catch (JGZfClosedException $error) {
    jg_zf_api_json(['ok' => false, 'error' => $error->getMessage(), 'closed' => true], 410);
} catch (JGZeroProviderException $error) {
    // Courier and payment providers' own error text stays in the server log.
    error_log('Zero Foods commerce provider error (' . $action . ', HTTP ' . $error->httpStatus . '): ' . $error->getMessage());
    jg_zf_api_json(['ok' => false, 'error' => 'Our courier or payment partner did not answer. Please try again in a moment.'], 502);
} catch (RuntimeException $error) {
    jg_zf_api_json(['ok' => false, 'error' => $error->getMessage()], 409);
} catch (Throwable $error) {
    error_log('Zero Foods commerce API failed (' . $action . '): ' . $error->getMessage());
    jg_zf_api_json(['ok' => false, 'error' => 'The Zero Foods store is unavailable right now. Please try again shortly.'], 500);
}
