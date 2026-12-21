<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/sku-auth.php';
require_once dirname(__DIR__, 2) . '/god-api-registry.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function jg_god_api_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = strtolower(trim((string) ($_GET['action'] ?? 'status')));
$raw = $method === 'GET' ? '' : (string) file_get_contents('php://input');
$body = $raw === '' ? [] : json_decode($raw, true);
if (!is_array($body)) {
    jg_god_api_json(['ok' => false, 'error' => 'Send a JSON object.'], 400);
}

try {
    if ($action === 'apis') {
        if ($method !== 'GET') {
            jg_god_api_json(['ok' => false, 'error' => 'Use GET.'], 405);
        }
        jg_admin_require_auth_json();
        $routes = jg_god_api_routes();
        jg_god_api_json([
            'ok' => true,
            'generated_at' => gmdate(DATE_ATOM),
            'base_url' => jg_god_api_base_url(),
            'auth' => 'Send "Authorization: Bearer god_..." from an allowed IP. GOD calls skip CSRF, the Branch password and admin-key prompts.',
            'count' => count($routes),
            'routes' => $routes,
        ]);
    }

    if ($action === 'status') {
        if ($method !== 'GET') {
            jg_god_api_json(['ok' => false, 'error' => 'Use GET.'], 405);
        }
        jg_admin_require_auth_json();
        $status = jg_god_public_status();
        $status['ok'] = true;
        $status['you_are_god'] = jg_god_is_request();
        $status['can_create'] = !$status['exists'] && $status['configured'] && !jg_god_is_request();
        $status['recent_log'] = jg_god_recent_log((int) ($_GET['limit'] ?? 50));
        jg_god_api_json($status);
    }

    if ($action === 'create') {
        if ($method !== 'POST') {
            jg_god_api_json(['ok' => false, 'error' => 'Use POST.'], 405);
        }
        if (jg_god_is_request()) {
            jg_god_api_json(['ok' => false, 'error' => 'A GOD key cannot make keys. Delete it first, then make the new one from the dashboard.'], 403);
        }
        jg_admin_require_auth_json();
        jg_admin_require_csrf_json();
        // Branch only: the Branch password is asked for every time, whatever tier the session is in.
        $ip = jg_god_client_ip();
        if (!jg_god_configured()) {
            jg_god_api_json(['ok' => false, 'error' => 'Set JG_GOD_ALLOWED_IPS and a JG_GOD_KEY_PEPPER of at least 32 characters in the server settings first.'], 409);
        }
        if (jg_god_key_row() !== null) {
            jg_god_api_json(['ok' => false, 'error' => 'A GOD key already exists. It has to delete itself before a new one can be made.'], 409);
        }
        if (jg_god_create_locked()) {
            jg_god_api_json(['ok' => false, 'error' => 'Too many wrong passwords. Try again in 15 minutes.'], 429);
        }
        $password = is_string($body['password'] ?? null) ? $body['password'] : '';
        if (!jg_sku_password_matches($password, jg_sku_branch_password_hash())) {
            jg_god_log('create_denied', $ip, 'wrong Branch password');
            jg_god_api_json(['ok' => false, 'error' => 'The Branch password is incorrect.'], 403);
        }
        $key = jg_god_create_key(jg_sku_branch_username(), $ip);
        jg_god_api_json([
            'ok' => true,
            'key' => $key,
            'shown_once' => true,
            'message' => 'Copy this key now. It is stored only as a hash and cannot be shown again.',
            'status' => jg_god_public_status(),
        ], 201);
    }

    if ($action === 'delete') {
        if ($method !== 'POST' && $method !== 'DELETE') {
            jg_god_api_json(['ok' => false, 'error' => 'Use POST or DELETE.'], 405);
        }
        if (!jg_god_is_request()) {
            jg_god_api_json(['ok' => false, 'error' => 'Only the GOD key itself can delete the GOD key. If it is lost, run php bin/god-key-delete.php --yes on the server.'], 403);
        }
        $deleted = jg_god_delete_with_key(jg_god_request_key());
        jg_god_log($deleted ? 'deleted' : 'delete_failed', jg_god_client_ip(), 'key deleted itself');
        jg_god_api_json(['ok' => $deleted, 'deleted' => $deleted], $deleted ? 200 : 409);
    }

    jg_god_api_json(['ok' => false, 'error' => 'Unknown action.'], 404);
} catch (RuntimeException $error) {
    jg_god_api_json(['ok' => false, 'error' => $error->getMessage()], 409);
}
