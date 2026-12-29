<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/sku-auth.php';
require_once dirname(__DIR__, 2) . '/website-commerce-bootstrap.php';

jg_admin_require_auth_json();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function jg_shipment_arrangement_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function jg_shipment_arrangement_request(string $method, string $path, ?array $payload = null): array
{
    $token = jg_website_store_ops_token();
    if ($token === '') {
        throw new RuntimeException('Shipment arrangement API token is not configured.');
    }
    $headers = "Accept: application/json\r\nAuthorization: Bearer {$token}\r\n";
    $options = [
        'method' => $method,
        'header' => $headers,
        'timeout' => 20,
        'ignore_errors' => true,
    ];
    if ($payload !== null) {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($body)) {
            throw new RuntimeException('Unable to encode shipment arrangement request.');
        }
        $options['header'] .= "Content-Type: application/json\r\n";
        $options['content'] = $body;
    }
    $raw = @file_get_contents(
        jg_dashboard_marketplace_api_base_url() . $path,
        false,
        stream_context_create(['http' => $options])
    );
    $response = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($response) || empty($response['ok'])) {
        throw new RuntimeException((string) ($response['error'] ?? 'Shipment arrangement service is unavailable.'));
    }
    return $response;
}

try {
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $access = [
        'branch' => jg_sku_is_branch('sales-rules'),
        'username' => jg_sku_is_branch('sales-rules') ? jg_sku_session_username() : '',
    ];

    if ($method === 'GET') {
        $action = trim((string) ($_GET['action'] ?? ''));
        if ($action === 'pickup-options') {
            if (!jg_sku_is_branch('sales-rules')) {
                jg_shipment_arrangement_json([
                    'ok' => false,
                    'error' => 'Changing a booked pickup needs the permission for pickup rules.',
                    'access' => $access,
                ], 403);
            }
            $query = http_build_query([
                'platform' => (string) ($_GET['platform'] ?? ''),
                'account_key' => (string) ($_GET['account_key'] ?? ''),
                'order_id' => (string) ($_GET['order_id'] ?? ''),
                'package_id' => (string) ($_GET['package_id'] ?? ''),
            ], '', '&', PHP_QUERY_RFC3986);
            $result = jg_shipment_arrangement_request('GET', '/fulfillment/pickup-options?' . $query);
            $result['access'] = $access;
            jg_shipment_arrangement_json($result);
        }
        if ($action === 'order-detail') {
            $query = http_build_query([
                'platform' => (string) ($_GET['platform'] ?? ''),
                'account_key' => (string) ($_GET['account_key'] ?? ''),
                'order_id' => (string) ($_GET['order_id'] ?? ''),
                'package_id' => (string) ($_GET['package_id'] ?? ''),
            ], '', '&', PHP_QUERY_RFC3986);
            $result = jg_shipment_arrangement_request('GET', '/fulfillment/order-detail?' . $query);
            $result['access'] = $access;
            jg_shipment_arrangement_json($result);
        }
        $limit = max(25, min(500, (int) ($_GET['limit'] ?? 300)));
        $query = http_build_query([
            'limit' => $limit,
            'after_id' => max(0, (int) ($_GET['after_id'] ?? 0)),
            'through_id' => max(0, (int) ($_GET['through_id'] ?? 0)),
        ]);
        $result = jg_shipment_arrangement_request('GET', '/fulfillment/arrangement-map?' . $query);
        $result['access'] = $access;
        jg_shipment_arrangement_json($result);
    }

    if ($method === 'POST') {
        if (!jg_sku_is_branch('sales-rules')) {
            jg_shipment_arrangement_json([
                'ok' => false,
                'error' => 'Changing these rules needs the permission for pickup rules.',
                'access' => $access,
            ], 403);
        }
        $body = json_decode((string) file_get_contents('php://input'), true);
        $body = is_array($body) ? $body : [];
        if ((string) ($body['action'] ?? '') === 'pickup-reschedule') {
            $result = jg_shipment_arrangement_request('POST', '/fulfillment/pickup-reschedule', [
                'platform' => (string) ($body['platform'] ?? ''),
                'account_key' => (string) ($body['account_key'] ?? ''),
                'order_id' => (string) ($body['order_id'] ?? ''),
                'package_id' => (string) ($body['package_id'] ?? ''),
                'address_id' => (string) ($body['address_id'] ?? ''),
                'pickup_time_id' => (string) ($body['pickup_time_id'] ?? ''),
                'updated_by' => jg_sku_session_username(),
            ]);
            $result['access'] = $access;
            jg_shipment_arrangement_json($result);
        }
        $result = jg_shipment_arrangement_request('POST', '/fulfillment/arrangement-policy', [
            'policy' => is_array($body['policy'] ?? null) ? $body['policy'] : [],
            'expected_revision' => (int) ($body['expected_revision'] ?? 0),
            'updated_by' => jg_sku_session_username(),
        ]);
        $result['access'] = $access;
        jg_shipment_arrangement_json($result);
    }

    jg_shipment_arrangement_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
} catch (Throwable $error) {
    jg_shipment_arrangement_json(['ok' => false, 'error' => $error->getMessage()], 502);
}
