<?php
declare(strict_types=1);

const JG_ADMIN_CODE_HASH = 'ba7e42d060466c149e331452cc58339e64b62a3b61ed953e90f3ec274495f59d';

require_once __DIR__ . '/god-key.php';
// A request carrying "Bearer god_..." is accepted or refused here, before any session or output.
jg_god_gate();

function jg_admin_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    if (jg_god_is_request()) {
        // GOD calls never read or set the dashboard cookie.
        if (!isset($_SESSION) || !is_array($_SESSION)) {
            $_SESSION = [];
        }
        return;
    }

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Strict',
    ]);

    session_name('jg_admin_session');
    session_start();
}

function jg_admin_is_authenticated(): bool
{
    if (jg_god_is_request()) {
        return true;
    }
    jg_admin_start_session();
    return !empty($_SESSION['jg_admin_authenticated']);
}

function jg_admin_code_matches(string $code): bool
{
    return hash_equals(JG_ADMIN_CODE_HASH, hash('sha256', trim($code)));
}

function jg_admin_attempt_login(string $code): bool
{
    jg_admin_start_session();

    if (!jg_admin_code_matches($code)) {
        $_SESSION['jg_admin_authenticated'] = false;
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['jg_admin_authenticated'] = true;
    $_SESSION['jg_admin_login_at'] = gmdate(DATE_ATOM);
    return true;
}

function jg_admin_csrf_token(): string
{
    jg_admin_start_session();
    $token = trim((string) ($_SESSION['jg_admin_csrf_token'] ?? ''));
    if (preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
        $token = bin2hex(random_bytes(32));
        $_SESSION['jg_admin_csrf_token'] = $token;
    }
    return $token;
}

function jg_admin_require_csrf_json(): void
{
    if (jg_god_is_request()) {
        // A bearer key cannot be sent by another site's page, so CSRF does not apply.
        return;
    }
    jg_admin_start_session();
    $expected = trim((string) ($_SESSION['jg_admin_csrf_token'] ?? ''));
    $provided = trim((string) ($_SERVER['HTTP_X_JG_CSRF_TOKEN'] ?? ''));
    if ($expected !== '' && $provided !== '' && hash_equals($expected, $provided)) {
        jg_admin_release_session();
        return;
    }

    jg_admin_release_session();
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Invalid or expired dashboard request.'], JSON_UNESCAPED_SLASHES);
    exit;
}

function jg_admin_release_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}

function jg_admin_logout(): void
{
    if (jg_god_is_request()) {
        return;
    }
    jg_admin_start_session();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', $params['secure'], $params['httponly']);
    }

    session_destroy();
}

/*
 * Every signed-in API answer says how long PHP worked on it ("app") and how much of that went into
 * schema checks ("schema"), as a Server-Timing header that DevTools shows per request.
 */
function jg_server_timing_start(): void
{
    static $registered = false;
    if ($registered || headers_sent()) return;
    $registered = true;
    header_register_callback(static function (): void {
        $started = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
        $parts = ['app;dur=' . number_format(max(0.0, microtime(true) - $started) * 1000, 1, '.', '')];
        $schemaMs = (float) ($GLOBALS['jg_schema_check_ms'] ?? 0);
        if ($schemaMs > 0) $parts[] = 'schema;dur=' . number_format($schemaMs, 1, '.', '');
        header('Server-Timing: ' . implode(', ', $parts));
    });
}

function jg_admin_require_auth_json(): void
{
    if (jg_admin_is_authenticated()) {
        jg_server_timing_start();
        jg_admin_release_session();
        return;
    }

    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Unauthorized'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

function jg_admin_require_auth_page(): void
{
    if (jg_admin_is_authenticated()) {
        return;
    }

    header('Location: ./dashboard');
    exit;
}

function jg_admin_require_auth(): void
{
    $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $acceptHeader = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    $isApiRequest = str_contains($requestUri, '/api/')
        || str_contains($acceptHeader, 'application/json');

    if ($isApiRequest) {
        jg_admin_require_auth_json();
        return;
    }

    jg_admin_require_auth_page();
}
