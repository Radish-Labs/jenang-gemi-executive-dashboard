<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * The GOD key over real HTTP: PHP's built-in server runs the dashboard with the GOD tables on a
 * throwaway SQLite file. No MySQL is needed, because every call here is answered by the gate or by
 * endpoints that do not open the dashboard databases.
 */

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/god-http-' . bin2hex(random_bytes(6));
mkdir($tmp . '/sessions', 0700, true);
$sqlite = $tmp . '/god.sqlite';
$pepper = 'http-test-pepper-that-is-at-least-thirty-two-chars';
$branchPassword = 'http-test-branch-password';

putenv('JG_GOD_KEY_PEPPER=' . $pepper);
putenv('JG_GOD_ALLOWED_IPS=127.0.0.1');
putenv('JG_GOD_TEST_SQLITE=' . $sqlite);
require $root . '/tests/fixtures/god-http-prepend.php';
require_once $root . '/god-key.php';
require_once $root . '/god-api-registry.php';

$servers = [];
$failures = 0;

function god_http_check(bool $condition, string $message): void
{
    global $failures;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "  FAIL: {$message}\n");
    }
}

function god_http_start(array $env): string
{
    global $servers, $root, $tmp;
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
    fclose($probe);
    $command = [
        PHP_BINARY,
        '-d', 'auto_prepend_file=' . $root . '/tests/fixtures/god-http-prepend.php',
        '-d', 'session.save_path=' . $tmp . '/sessions',
        '-d', 'display_errors=0',
        '-d', 'log_errors=1',
        '-d', 'error_log=' . $tmp . '/php-error.log',
        '-S', '127.0.0.1:' . $port,
        '-t', $root,
        $root . '/tests/fixtures/god-http-router.php',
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

/** @return array{status:int,headers:string,body:string,json:mixed} */
function god_http(string $method, string $url, array $headers = [], ?array $json = null): array
{
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => array_merge($headers, $json !== null ? ['Content-Type: application/json'] : []),
    ]);
    if ($json !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($json));
    }
    $raw = (string) curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $headerSize = (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    curl_close($curl);
    $body = substr($raw, $headerSize);
    return ['status' => $status, 'headers' => substr($raw, 0, $headerSize), 'body' => $body, 'json' => json_decode($body, true)];
}

function god_http_outcomes(): array
{
    return array_column(jg_god_recent_log(500), 'outcome');
}

register_shutdown_function(static function () use (&$servers, $tmp): void {
    foreach ($servers as $process) {
        proc_terminate($process);
        proc_close($process);
    }
    exec('rm -rf ' . escapeshellarg($tmp));
});

$baseEnv = [
    'JG_GOD_KEY_PEPPER' => $pepper,
    'JG_GOD_TEST_SQLITE' => $sqlite,
    'JG_SKU_BRANCH_PASSWORD_HASH' => hash('sha256', $branchPassword),
];
$allowed = god_http_start($baseEnv + ['JG_GOD_ALLOWED_IPS' => '127.0.0.1']);
$elsewhere = god_http_start($baseEnv + ['JG_GOD_ALLOWED_IPS' => '203.0.113.7']);
$proxied = god_http_start($baseEnv + [
    'JG_GOD_ALLOWED_IPS' => '203.0.113.7',
    'JG_GOD_CLIENT_IP_HEADER' => 'X-Forwarded-For',
    'JG_GOD_TRUSTED_PROXIES' => '127.0.0.1',
]);
$unconfigured = god_http_start(['JG_GOD_ALLOWED_IPS' => '', 'JG_GOD_KEY_PEPPER' => ''] + $baseEnv);

// A signed-in dashboard browser, without knowing the admin code: a session file the server will read.
$sessionId = bin2hex(random_bytes(16));
$csrf = bin2hex(random_bytes(32));
file_put_contents($tmp . '/sessions/sess_' . $sessionId, 'jg_admin_authenticated|b:1;jg_admin_csrf_token|s:64:"' . $csrf . '";');
$browser = ['Cookie: jg_admin_session=' . $sessionId, 'X-JG-CSRF-TOKEN: ' . $csrf];
$fakeKey = 'god_' . str_repeat('A', 43);
$bearer = static fn (string $key): array => ['Authorization: Bearer ' . $key];

echo "1. No key yet\n";
$r = god_http('GET', $allowed . '/api/god/apis', $bearer($fakeKey));
god_http_check($r['status'] === 401, 'A made-up key must be 401 when no key exists, got ' . $r['status']);
$r = god_http('GET', $allowed . '/api/god/apis');
god_http_check($r['status'] === 401, 'The route list needs a sign-in, got ' . $r['status']);
$r = god_http('GET', $allowed . '/api/god/?action=status', $browser);
god_http_check($r['status'] === 200 && ($r['json']['exists'] ?? null) === false && ($r['json']['can_create'] ?? null) === true, 'Status must say no key exists and one can be made.');
$r = god_http('GET', $unconfigured . '/api/god/apis', $bearer($fakeKey));
god_http_check($r['status'] === 403 && str_contains($r['body'], 'switched off'), 'Without server settings every GOD request is refused.');

echo "2. Making the key\n";
$r = god_http('POST', $allowed . '/api/god/?action=create', [], ['password' => $branchPassword]);
god_http_check($r['status'] === 401, 'Creating needs a dashboard session, got ' . $r['status']);
$r = god_http('POST', $allowed . '/api/god/?action=create', ['Cookie: jg_admin_session=' . $sessionId], ['password' => $branchPassword]);
god_http_check($r['status'] === 403, 'Creating needs the CSRF token, got ' . $r['status']);
$r = god_http('POST', $allowed . '/api/god/?action=create', $browser, ['password' => 'not-the-password']);
god_http_check($r['status'] === 403 && jg_god_key_row() === null, 'A wrong Branch password must not make a key.');
$r = god_http('POST', $unconfigured . '/api/god/?action=create', $browser, ['password' => $branchPassword]);
god_http_check($r['status'] === 409 && jg_god_key_row() === null, 'No key can be made while the server settings are missing, got ' . $r['status']);
$r = god_http('POST', $allowed . '/api/god/?action=create', $browser, ['password' => $branchPassword]);
$key = (string) ($r['json']['key'] ?? '');
god_http_check($r['status'] === 201 && preg_match(JG_GOD_KEY_PATTERN, $key) === 1, 'The right password makes the key and shows it once, got ' . $r['status']);
god_http_check(!str_contains((string) file_get_contents($sqlite), substr($key, 4)), 'The plain key must not be stored anywhere in the database.');
$r = god_http('POST', $allowed . '/api/god/?action=create', $browser, ['password' => $branchPassword]);
god_http_check($r['status'] === 409 && !isset($r['json']['key']), 'A second key is refused while one exists, got ' . $r['status']);
$r = god_http('GET', $allowed . '/api/god/?action=status', $browser);
god_http_check(!str_contains($r['body'], substr($key, 12, 20)) && !str_contains($r['body'], jg_god_hash($key)), 'Status must never show the key or its hash.');

echo "3. Using the key\n";
$r = god_http('GET', $allowed . '/api/god/apis', $bearer($key));
$routes = jg_god_api_routes();
god_http_check($r['status'] === 200 && ($r['json']['count'] ?? 0) === count($routes), 'GET /api/god/apis lists every route, got ' . $r['status']);
god_http_check(count(array_filter($r['json']['routes'] ?? [], static fn (array $route): bool => trim((string) $route['description']) === '' || $route['method'] === '')) === 0, 'Every listed route has a method and a description.');
god_http_check(!preg_match('/^set-cookie:/mi', $r['headers']), 'A GOD call must not set a cookie.');
god_http_check((bool) preg_match('/^x-jg-god: 1/mi', $r['headers']), 'A GOD call is marked in the answer.');
$r = god_http('GET', $allowed . '/api/god/apis/', $bearer($key));
god_http_check($r['status'] === 200, 'The route list also answers with a trailing slash.');
$r = god_http('GET', $allowed . '/api/god/?action=status', $bearer($key));
god_http_check($r['status'] === 200 && ($r['json']['you_are_god'] ?? null) === true && ($r['json']['can_create'] ?? null) === false, 'Status knows the caller is the GOD key.');
$r = god_http('GET', $allowed . '/api/branch-tier/');
god_http_check($r['status'] === 401, 'Without a key or session a dashboard API is 401.');
$r = god_http('GET', $allowed . '/api/branch-tier/', $bearer($key));
god_http_check($r['status'] === 200 && ($r['json']['ok'] ?? null) === true, 'The key passes the dashboard sign-in check, got ' . $r['status']);
$r = god_http('POST', $allowed . '/api/daily-columns/', $bearer($key), ['action' => 'verify_remove', 'pin' => '']);
god_http_check($r['status'] === 200 && ($r['json']['verified'] ?? null) === true, 'The key passes PIN prompts, got ' . $r['status']);
$r = god_http('POST', $allowed . '/api/daily-columns/', $browser, ['action' => 'verify_remove', 'pin' => 'wrong']);
god_http_check($r['status'] === 403, 'A browser session still needs the PIN, got ' . $r['status']);
$r = god_http('POST', $allowed . '/api/branch-tier/', $bearer($key), []);
god_http_check($r['status'] === 200 && ($r['json']['branch_unlocked'] ?? null) === true, 'The key counts as Branch tier without the Branch password, got ' . $r['status']);
$r = god_http('POST', $allowed . '/api/branch-tier/', $browser, ['password' => 'wrong']);
god_http_check($r['status'] === 403, 'A browser session still needs the Branch password, got ' . $r['status']);
// Every access check the dashboard has, asked directly.
$rights = '/tests/fixtures/god-http-rights.php?check=';
foreach (['signed_in', 'csrf', 'sku', 'branch', 'branch_password', 'store_ops_token'] as $check) {
    $r = god_http('POST', $allowed . $rights . $check, array_merge($bearer($key), ['Cookie: jg_admin_session=' . $sessionId]), []);
    god_http_check($r['status'] === 200 && ($r['json']['ok'] ?? null) === true && ($r['json']['role'] ?? '') === 'branch', "The key passes the \"{$check}\" check with Branch rights, got {$r['status']}");
    god_http_check(($r['json']['cookies_seen'] ?? 1) === 0 && ($r['json']['session_started'] ?? true) === false && !preg_match('/^set-cookie:/mi', $r['headers']), "A GOD call never reads or starts a cookie session ({$check}).");
    $r = god_http('POST', $allowed . $rights . $check, [], []);
    god_http_check(in_array($r['status'], [401, 403], true), "Without the key the \"{$check}\" check refuses, got {$r['status']}");
}
foreach (['sku', 'branch', 'branch_password', 'store_ops_token'] as $check) {
    $r = god_http('POST', $allowed . $rights . $check, $browser, []);
    god_http_check(in_array($r['status'], [401, 403], true), "A plain dashboard session does not pass the \"{$check}\" check, got {$r['status']}");
}
$r = god_http('POST', $elsewhere . $rights . 'branch', $bearer($key), []);
god_http_check($r['status'] === 403 && str_contains($r['body'], 'IP address'), 'From another IP the key has no rights at all, got ' . $r['status']);
$r = god_http('POST', $allowed . '/api/god/?action=create', $bearer($key), ['password' => $branchPassword]);
god_http_check($r['status'] === 403, 'The key cannot make keys, got ' . $r['status']);
$r = god_http('GET', $allowed . '/api/god/apis', array_merge($bearer($fakeKey), $browser));
god_http_check($r['status'] === 401, 'A wrong key is refused even with a signed-in browser cookie, got ' . $r['status']);

echo "4. Wrong IP\n";
$r = god_http('GET', $elsewhere . '/api/god/apis', $bearer($key));
god_http_check($r['status'] === 403 && str_contains($r['body'], 'IP address'), 'The right key from another IP is refused, got ' . $r['status']);
foreach (['X-Forwarded-For: 203.0.113.7', 'CF-Connecting-IP: 203.0.113.7', 'X-Real-IP: 203.0.113.7', 'Forwarded: for=203.0.113.7', 'True-Client-IP: 203.0.113.7'] as $spoof) {
    $r = god_http('GET', $elsewhere . '/api/god/apis', array_merge($bearer($key), [$spoof]));
    god_http_check($r['status'] === 403, 'A typed-in "' . $spoof . '" header must not change the IP, got ' . $r['status']);
}
$r = god_http('GET', $proxied . '/api/god/apis', array_merge($bearer($key), ['X-Forwarded-For: 203.0.113.7']));
god_http_check($r['status'] === 200, 'Behind a trusted proxy the configured header gives the IP, got ' . $r['status']);
$r = god_http('GET', $proxied . '/api/god/apis', array_merge($bearer($key), ['X-Forwarded-For: 198.51.100.4']));
god_http_check($r['status'] === 403, 'Behind a trusted proxy another client IP is refused, got ' . $r['status']);
$r = god_http('GET', $proxied . '/api/god/apis', array_merge($bearer($key), ['X-Forwarded-For: 203.0.113.7, 198.51.100.4']));
god_http_check($r['status'] === 403, 'A typed-in allowed address at the front of the forwarded list must not get in, got ' . $r['status']);

echo "5. Replacing the key\n";
$r = god_http('POST', $allowed . '/api/god/?action=delete', $browser);
god_http_check($r['status'] === 403 && jg_god_key_row() !== null, 'A dashboard session cannot delete the key, got ' . $r['status']);
$r = god_http('POST', $elsewhere . '/api/god/?action=delete', $bearer($key));
god_http_check($r['status'] === 403 && jg_god_key_row() !== null, 'The key cannot delete itself from another IP.');
$r = god_http('POST', $allowed . '/api/god/?action=delete', $bearer($key));
god_http_check($r['status'] === 200 && ($r['json']['deleted'] ?? null) === true && jg_god_key_row() === null, 'The key deletes itself, got ' . $r['status']);
$r = god_http('GET', $allowed . '/api/god/apis', $bearer($key));
god_http_check($r['status'] === 401, 'A deleted key stops working at once, got ' . $r['status']);
$r = god_http('POST', $allowed . '/api/god/?action=create', $browser, ['password' => $branchPassword]);
$secondKey = (string) ($r['json']['key'] ?? '');
god_http_check($r['status'] === 201 && $secondKey !== '' && $secondKey !== $key, 'After the old key is gone a new one can be made.');

echo "6. Lost key: server command\n";
$cli = static function (array $args) use ($root, $sqlite, $pepper): array {
    $command = 'JG_GOD_TEST_SQLITE=' . escapeshellarg($sqlite) . ' JG_GOD_KEY_PEPPER=' . escapeshellarg($pepper) . ' ' . escapeshellarg(PHP_BINARY)
        . ' -d auto_prepend_file=' . escapeshellarg($root . '/tests/fixtures/god-http-prepend.php') . ' ' . escapeshellarg($root . '/bin/god-key-delete.php')
        . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
    exec($command, $output, $code);
    return [$code, implode("\n", $output)];
};
[$code, $output] = $cli([]);
god_http_check($code === 1 && jg_god_key_row() !== null && str_contains($output, '--yes'), 'Without --yes the command only reports: ' . $output);
[$code, $output] = $cli(['--yes']);
god_http_check($code === 0 && jg_god_key_row() === null, 'With --yes the command deletes the key: ' . $output);
[$code, $output] = $cli(['--yes']);
god_http_check($code === 0 && str_contains($output, 'No GOD key exists'), 'With no key the command says so: ' . $output);
$r = god_http('GET', $allowed . '/bin/god-key-delete.php?yes=1');
god_http_check($r['status'] === 404 || trim($r['body']) === '', 'The delete command does nothing when opened in a browser.');
$r = god_http('POST', $allowed . '/api/god/?action=create', $browser, ['password' => $branchPassword]);
$key = (string) ($r['json']['key'] ?? '');
god_http_check($r['status'] === 201, 'A new key can be made after the server command.');

echo "7. The log\n";
$outcomes = god_http_outcomes();
foreach (['wrong_key', 'wrong_ip', 'not_configured', 'create_denied', 'created', 'allowed', 'deleted', 'force_deleted'] as $outcome) {
    god_http_check(in_array($outcome, $outcomes, true), "The log must have a \"{$outcome}\" entry.");
}
$rows = jg_god_recent_log(500);
god_http_check(!str_contains(json_encode($rows), substr($key, 4)) && !str_contains(json_encode($rows), substr($secondKey, 4)), 'The log never holds a key.');

echo "8. Every API file checks the key before anything else\n";
$files = jg_god_api_code_files($root);
foreach ($files as $file) {
    $url = '/' . dirname($file) . '/';
    $r = god_http('GET', $allowed . $url, $bearer($fakeKey));
    god_http_check($r['status'] === 401 && ($r['json']['error'] ?? '') === 'The GOD key is not valid.', "{$url} must refuse a wrong key at the gate (got {$r['status']}: " . substr(trim($r['body']), 0, 80) . ')');
    $r = god_http('POST', $elsewhere . $url, $bearer($key), []);
    god_http_check($r['status'] === 403 && str_contains($r['body'], 'IP address'), "{$url} must refuse the right key from the wrong IP (got {$r['status']})");
}
$stored = (int) jg_god_db()->query("SELECT COUNT(*) FROM god_access_log WHERE ip = '127.0.0.1' AND outcome IN ('wrong_key', 'wrong_ip', 'not_configured', 'error')")->fetchColumn();
god_http_check($stored <= JG_GOD_LOG_REFUSED_PER_IP, "A flood of refusals is capped in the log ({$stored} rows stored).");
$markers = (int) jg_god_db()->query("SELECT COUNT(*) FROM god_access_log WHERE outcome = 'refusals_capped'")->fetchColumn();
god_http_check($markers === 1, "The log says once that refusals went past the cap ({$markers} marker rows).");
$r = god_http('GET', $allowed . '/api/god/apis', $bearer($key));
god_http_check($r['status'] === 200, 'The real key still works during a flood of refusals.');

echo "9. Wrong Branch passwords lock key creation\n";
[$code] = $cli(['--yes']);
for ($i = 0; $i < JG_GOD_CREATE_MAX_FAILURES; $i++) {
    $r = god_http('POST', $allowed . '/api/god/?action=create', $browser, ['password' => 'guess-' . $i]);
}
$r = god_http('POST', $allowed . '/api/god/?action=create', $browser, ['password' => $branchPassword]);
god_http_check($r['status'] === 429 && jg_god_key_row() === null, 'After repeated wrong passwords even the right one waits, got ' . $r['status']);

$errors = is_file($tmp . '/php-error.log') ? trim((string) file_get_contents($tmp . '/php-error.log')) : '';
$unexpected = array_filter(explode("\n", $errors), static fn (string $line): bool => $line !== '');
god_http_check($unexpected === [], "PHP reported errors during the run:\n" . implode("\n", array_slice($unexpected, 0, 10)));

if ($failures > 0) {
    fwrite(STDERR, "god-key-http-test: {$failures} failure(s)\n");
    exit(1);
}
echo 'god-key-http-test: ok (' . count($files) . " API files checked)\n";
