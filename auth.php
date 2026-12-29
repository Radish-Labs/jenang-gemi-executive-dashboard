<?php
declare(strict_types=1);

const JG_ADMIN_CODE_HASH = 'ba7e42d060466c149e331452cc58339e64b62a3b61ed953e90f3ec274495f59d';

require_once __DIR__ . '/staff-accounts.php';

/*
 * Who is here comes from the personal accounts (staff-accounts.php). JG_ADMIN_CODE_HASH is the one shared code from
 * before. It only counts until the owner switches the accounts on, and never again after that.
 */
JgStaffPass::configure([
    'app' => 'executive',
    'service' => '',
    'fresh' => 15,
    'memory' => __DIR__ . '/data/staff-login.php',
    'session' => 'jg_admin_start_session',
    'switch' => (string) (jg_dashboard_load_local_config()['staff_accounts'] ?? ''),
    'ask' => 'jg_staff_service',
    'home' => '/accounts/',
    'door' => '/accounts/sign-in/',
]);

/** Whether this request belongs to the personal accounts, or still to the old login. */
function jg_staff_in_use(): bool
{
    return JgStaffPass::mode() === 'on' || JgStaffPass::person() !== null;
}

function jg_admin_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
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
    $mode = JgStaffPass::mode();
    $here = JgStaffPass::state();
    jg_admin_start_session();
    if ($here['status'] === 'in') {
        if (in_array('executive', $here['person']['apps'], true)) {
            jg_access_guard($here['person']);
            return true;
        }
        jg_admin_leave_page('/accounts/?closed=executive');
        return false;
    }
    // There is a pass, and nobody can say right now whether it counts. That never ends in a login page.
    if ($here['status'] === 'unknown' && $mode !== 'old') JgStaffPass::wait();
    if ($mode === 'on') {
        jg_admin_leave_page('/accounts/sign-in/?' . http_build_query(['next' => (string) ($_SERVER['REQUEST_URI'] ?? '/dashboard/')]));
        return false;
    }
    return !empty($_SESSION['jg_admin_authenticated']);
}

/** Somebody opened a page and has to go elsewhere first. An API gets its plain "no" instead. */
function jg_admin_leave_page(string $address): void
{
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if (PHP_SAPI === 'cli' || headers_sent() || !in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true) || str_contains($path, '/api/') || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')) {
        return;
    }
    JgStaffPass::go($address);
}

/*
 * A field that asks for the password once more. For the own password the browser offers the one it has saved, so the email stands
 * in front of it, unseen: Chrome needs it to know whose password this is. When a Master types theirs on somebody else's
 * screen, the browser must neither offer nor save anything, or it would keep that password under the wrong name.
 */
function jg_staff_password_kind(bool $own): string
{
    if ($own || !jg_staff_in_use()) return 'type="password" autocomplete="current-password"';
    return 'type="text" autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" data-lpignore="true" data-1p-ignore style="-webkit-text-security:disc"';
}

/** Stands in front of the label of that field, in the same form. */
function jg_staff_password_owner(bool $own): string
{
    $person = $own ? JgStaffPass::person() : null;
    $email = $person !== null ? (string) (jg_staff_account($person['id'])['email'] ?? '') : '';
    return $email === '' ? '' : '<input type="email" autocomplete="username" value="' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '" readonly tabindex="-1" aria-hidden="true" style="display:none">';
}

/** One more look at who is there before something is removed: their own password, or that of a Master. */
function jg_admin_code_matches(string $code): bool
{
    if (jg_staff_in_use()) {
        $person = JgStaffPass::person();
        return $person !== null && jg_staff_confirm([$person['id'], ...array_column(jg_staff_masters(), 'id')], $code, $person['sid']) === 'yes';
    }
    return hash_equals(JG_ADMIN_CODE_HASH, hash('sha256', trim($code)));
}

function jg_admin_attempt_login(string $code): bool
{
    jg_admin_start_session();

    // The shared code opens nothing once the accounts are on, and also not while nobody can say whether they are.
    if (JgStaffPass::mode() !== 'old' || !jg_admin_code_matches($code)) {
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
        // Tied to the sign-in, so a page that was open for hours still works after PHP has cleaned up its session.
        $pass = (string) ($_COOKIE[JgStaffPass::cookieName('jg_staff')] ?? '');
        $token = $pass !== '' && JgStaffPass::person() !== null ? hash_hmac('sha256', 'csrf', $pass) : bin2hex(random_bytes(32));
        $_SESSION['jg_admin_csrf_token'] = $token;
    }
    return $token;
}

function jg_admin_require_csrf_json(): void
{
    $expected = jg_admin_csrf_token();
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
    JgStaffPass::end();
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
