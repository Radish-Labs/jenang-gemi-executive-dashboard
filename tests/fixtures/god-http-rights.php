<?php
declare(strict_types=1);

/*
 * Test-only endpoint for tests/god-key-http-test.php. It runs one of the dashboard's own access
 * checks and reports who the dashboard thinks the caller is. Answers 404 anywhere but PHP's
 * built-in test server.
 */
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/sku-auth.php';

$check = (string) ($_GET['check'] ?? '');
$passed = true;
switch ($check) {
    case 'signed_in':
        jg_admin_require_auth_json();
        break;
    case 'csrf':
        jg_admin_require_auth_json();
        jg_admin_require_csrf_json();
        break;
    case 'sku':
        jg_sku_require_auth_json();
        break;
    case 'branch':
        jg_sku_require_branch_json();
        break;
    case 'branch_password':
        jg_sku_require_branch_password_json('');
        break;
    case 'store_ops_token':
        require_once dirname(__DIR__, 2) . '/website-commerce-bootstrap.php';
        $passed = jg_website_token_matches('a-store-ops-token-the-caller-does-not-have');
        break;
    default:
        $passed = false;
}

header('Content-Type: application/json; charset=utf-8');
http_response_code($passed ? 200 : 403);
echo json_encode([
    'ok' => $passed,
    'check' => $check,
    'god' => jg_god_is_request(),
    'username' => jg_sku_session_username(),
    'role' => jg_sku_session_role(),
    'cookies_seen' => count($_COOKIE),
    'session_started' => session_status() === PHP_SESSION_ACTIVE,
]);
