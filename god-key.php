<?php
declare(strict_types=1);

/*
 * GOD key: one machine key with full rights on every dashboard API, locked to an IP allowlist.
 *
 * - One key at a time: god_keys has a single row (id = 1) that stores an HMAC of the key, never the key.
 * - A request uses it with "Authorization: Bearer god_..." and must come from an allowed IP.
 *   A wrong IP or a wrong secret is refused and logged in god_access_log; so is every accepted call.
 *   (Refusals are capped at 30 rows per IP and 300 in total per 10 minutes, so a flood cannot fill the table;
 *   one "refusals_capped" row then says that the rest of that flood was not stored.)
 * - A new key can only be made once the old one has deleted itself (POST api/god/?action=delete with
 *   the key) or Branch has run `php bin/god-key-delete.php --yes` on the server.
 * - Settings live on the server, never in code: an environment variable, or a key in the
 *   deployment-only config.runtime.php (ignored by git; the committed config.local.php is not read).
 *     JG_GOD_ALLOWED_IPS / god_allowed_ips          comma separated IPs or CIDRs (required)
 *     JG_GOD_KEY_PEPPER / god_key_pepper            32+ character secret used to hash the key (required)
 *     JG_GOD_CLIENT_IP_HEADER / god_client_ip_header optional, e.g. CF-Connecting-IP, only read when
 *     JG_GOD_TRUSTED_PROXIES / god_trusted_proxies   REMOTE_ADDR is one of these proxy IPs/CIDRs
 *   Without both required settings the key is switched off and every GOD request is refused.
 *
 * This file is loaded by auth.php, so the gate runs before any session or output on every endpoint
 * that includes auth.php. A valid GOD request never starts a PHP session or sets a cookie.
 */

const JG_GOD_KEY_PREFIX = 'god_';
const JG_GOD_KEY_PATTERN = '/^god_[A-Za-z0-9_-]{43}$/D';

/**
 * GOD settings come from the server only: an environment variable, or the deployment-only
 * config.runtime.php (ignored by git). config.local.php is committed to the repository, so a value
 * placed there is deliberately not read.
 */
function jg_god_runtime_config(): array
{
    static $config = null;
    if (is_array($config)) {
        return $config;
    }
    $config = [];
    foreach ([__DIR__ . '/config.runtime.php', '/public_html/config.runtime.php'] as $file) {
        if (is_file($file)) {
            $loaded = require $file;
            if (is_array($loaded)) {
                $config = array_merge($config, $loaded);
            }
        }
    }
    return $config;
}

function jg_god_setting(string $envKey, string $configKey): string
{
    foreach ([getenv($envKey), $_SERVER[$envKey] ?? null, $_ENV[$envKey] ?? null] as $value) {
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }
    }
    $value = jg_god_runtime_config()[$configKey] ?? '';
    if (is_array($value)) {
        $value = implode(',', array_map('strval', $value));
    }
    return is_string($value) ? trim($value) : '';
}

/** @return list<string> */
function jg_god_list_setting(string $envKey, string $configKey): array
{
    $parts = preg_split('/[\s,]+/', jg_god_setting($envKey, $configKey)) ?: [];
    return array_values(array_filter(array_map('trim', $parts), static fn (string $p): bool => $p !== ''));
}

/** @return list<string> */
function jg_god_allowed_ips(): array
{
    return jg_god_list_setting('JG_GOD_ALLOWED_IPS', 'god_allowed_ips');
}

function jg_god_pepper(): string
{
    return jg_god_setting('JG_GOD_KEY_PEPPER', 'god_key_pepper');
}

/** Both settings present and usable. */
function jg_god_configured(): bool
{
    return jg_god_allowed_ips() !== [] && strlen(jg_god_pepper()) >= 32;
}

function jg_god_ip_matches(string $ip, string $rule): bool
{
    $ipBin = @inet_pton($ip);
    if ($ipBin === false) {
        return false;
    }
    $rule = trim($rule);
    if (!str_contains($rule, '/')) {
        $ruleBin = @inet_pton(jg_god_plain_ip($rule));
        return $ruleBin !== false && hash_equals($ruleBin, $ipBin);
    }
    [$net, $bits] = explode('/', $rule, 2);
    $netBin = @inet_pton($net);
    if ($netBin === false || strlen($netBin) !== strlen($ipBin) || !ctype_digit($bits)) {
        return false;
    }
    $bits = (int) $bits;
    // A /0 rule would mean "any address", which is exactly what this allowlist exists to prevent.
    if ($bits < 1 || $bits > strlen($ipBin) * 8) {
        return false;
    }
    $whole = intdiv($bits, 8);
    if (substr($ipBin, 0, $whole) !== substr($netBin, 0, $whole)) {
        return false;
    }
    $rest = $bits % 8;
    if ($rest === 0) {
        return true;
    }
    $mask = (0xFF << (8 - $rest)) & 0xFF;
    return (ord($ipBin[$whole]) & $mask) === (ord($netBin[$whole]) & $mask);
}

/** @param list<string> $rules */
function jg_god_ip_in(string $ip, array $rules): bool
{
    foreach ($rules as $rule) {
        if (jg_god_ip_matches($ip, $rule)) {
            return true;
        }
    }
    return false;
}

/** An IPv4 address that arrives wrapped as IPv6 (::ffff:203.0.113.7) is compared as plain IPv4. */
function jg_god_plain_ip(string $ip): string
{
    return preg_match('/^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$/i', $ip, $m) === 1 ? $m[1] : $ip;
}

/**
 * The caller's IP. REMOTE_ADDR only, because forwarded headers can be typed by anyone. A proxy header
 * is read only when it is configured AND the connection comes from a configured trusted proxy.
 *
 * A proxy adds the address it saw to the END of the header, and whatever the caller typed stays at the
 * front. So the header is read from the right: the first address that is not one of our proxies is the
 * caller. Anything unreadable on the way ends the search and REMOTE_ADDR (the proxy) is used, which
 * is not on the allowlist, so the request is refused.
 */
function jg_god_client_ip(?array $server = null): string
{
    $server ??= $_SERVER;
    $remote = jg_god_plain_ip(trim((string) ($server['REMOTE_ADDR'] ?? '')));
    $header = jg_god_setting('JG_GOD_CLIENT_IP_HEADER', 'god_client_ip_header');
    $proxies = jg_god_list_setting('JG_GOD_TRUSTED_PROXIES', 'god_trusted_proxies');
    if ($header === '' || $proxies === [] || !jg_god_ip_in($remote, $proxies)) {
        return $remote;
    }
    $key = 'HTTP_' . strtoupper(str_replace('-', '_', $header));
    $chain = array_reverse(array_map('trim', explode(',', (string) ($server[$key] ?? ''))));
    foreach ($chain as $hop) {
        if ($hop === '' || @inet_pton($hop) === false) {
            return $remote;
        }
        $hop = jg_god_plain_ip($hop);
        if (!jg_god_ip_in($hop, $proxies)) {
            return $hop;
        }
    }
    return $remote;
}

function jg_god_bearer(?array $server = null): string
{
    $server ??= $_SERVER;
    $header = (string) ($server['HTTP_AUTHORIZATION'] ?? $server['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($header === '' && function_exists('getallheaders')) {
        foreach ((array) getallheaders() as $name => $value) {
            if (strcasecmp((string) $name, 'Authorization') === 0) {
                $header = (string) $value;
            }
        }
    }
    return preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $header, $m) === 1 ? $m[1] : '';
}

function jg_god_request_has_key(?array $server = null): bool
{
    return str_starts_with(jg_god_bearer($server), JG_GOD_KEY_PREFIX);
}

function jg_god_hash(string $key, ?string $pepper = null): string
{
    return hash_hmac('sha256', $key, $pepper ?? jg_god_pepper());
}

function jg_god_new_key(): string
{
    return JG_GOD_KEY_PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}

/**
 * The dashboard's main database, opened here without loading any other dashboard file: endpoints
 * load their own bootstraps with plain `require`, so this file must not load them first.
 */
function jg_god_database_settings(): array
{
    // Same files, keys and defaults as analyticsResolveDatabaseConfig() in analytics-bootstrap.php.
    $local = [];
    foreach ([
        __DIR__ . '/config.local.php',
        '/public_html/config.local.php',
        __DIR__ . '/whatsapp-config.local.php',
        '/public_html/whatsapp-config.local.php',
    ] as $file) {
        if (is_file($file)) {
            $loaded = require $file;
            if (is_array($loaded)) {
                $local = array_merge($local, $loaded);
            }
        }
    }
    $pick = static function (string $envKey, string $configKey, string $default = '') use ($local): string {
        foreach ([getenv($envKey), $_SERVER[$envKey] ?? null, $_ENV[$envKey] ?? null] as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }
        $value = $local[$configKey] ?? '';
        return is_string($value) && trim($value) !== '' ? trim($value) : $default;
    };
    return [
        'host' => $pick('JG_DB_HOST', 'db_host'),
        'port' => $pick('JG_DB_PORT', 'db_port', '3306'),
        'name' => $pick('JG_DB_NAME', 'db_name', 'u558678012_Bign'),
        'user' => $pick('JG_DB_USER', 'db_user'),
        'pass' => $pick('JG_DB_PASSWORD', 'db_password') ?: (string) ($local['db_password'] ?? ''),
        'charset' => $pick('JG_DB_CHARSET', 'db_charset', 'utf8mb4'),
    ];
}

function jg_god_db(): PDO
{
    if (($GLOBALS['jg_god_test_pdo'] ?? null) instanceof PDO) {
        $pdo = $GLOBALS['jg_god_test_pdo'];
    } else {
        static $live = null;
        if (!$live instanceof PDO) {
            $db = jg_god_database_settings();
            if ($db['host'] === '' || $db['name'] === '' || $db['user'] === '') {
                throw new RuntimeException('The dashboard database settings are missing.');
            }
            $live = new PDO(
                sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $db['host'], $db['port'], $db['name'], $db['charset']),
                $db['user'],
                $db['pass'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_TIMEOUT => 5,
                ]
            );
        }
        $pdo = $live;
    }
    jg_god_ensure_schema($pdo);
    return $pdo;
}

function jg_god_ensure_schema(PDO $pdo): void
{
    static $done = [];
    $id = spl_object_id($pdo);
    if (isset($done[$id])) {
        return;
    }
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $auto = $mysql ? 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $tail = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    // id is always 1, so the primary key itself guarantees one key at a time.
    $pdo->exec('CREATE TABLE IF NOT EXISTS god_keys (
        id TINYINT NOT NULL PRIMARY KEY,
        key_hash CHAR(64) NOT NULL,
        key_hint VARCHAR(16) NOT NULL,
        created_at VARCHAR(32) NOT NULL,
        created_by VARCHAR(120) NOT NULL,
        created_ip VARCHAR(64) NOT NULL,
        last_used_at VARCHAR(32) NULL,
        last_used_ip VARCHAR(64) NULL,
        use_count INT NOT NULL DEFAULT 0
    )' . $tail);
    $pdo->exec("CREATE TABLE IF NOT EXISTS god_access_log (
        id {$auto},
        occurred_at VARCHAR(32) NOT NULL,
        outcome VARCHAR(24) NOT NULL,
        ip VARCHAR(64) NOT NULL,
        method VARCHAR(10) NOT NULL,
        path VARCHAR(255) NOT NULL,
        action VARCHAR(80) NOT NULL,
        key_hint VARCHAR(16) NOT NULL,
        detail VARCHAR(255) NOT NULL" . ($mysql ? ',
        KEY god_access_log_time (occurred_at)' : '') . "
    )" . $tail);
    if (!$mysql) {
        $pdo->exec('CREATE INDEX IF NOT EXISTS god_access_log_time ON god_access_log (occurred_at)');
    }
    $done[$id] = true;
}

function jg_god_now(): string
{
    return gmdate('Y-m-d\TH:i:s\Z');
}

/** The stored key's public details, or null when no key exists. */
function jg_god_key_row(?PDO $pdo = null): ?array
{
    $pdo ??= jg_god_db();
    $row = $pdo->query('SELECT id, key_hash, key_hint, created_at, created_by, created_ip, last_used_at, last_used_ip, use_count FROM god_keys WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function jg_god_public_status(?PDO $pdo = null): array
{
    $row = jg_god_key_row($pdo);
    return [
        'configured' => jg_god_configured(),
        'allowed_ip_count' => count(jg_god_allowed_ips()),
        'exists' => $row !== null,
        'key' => $row === null ? null : [
            'hint' => $row['key_hint'],
            'created_at' => $row['created_at'],
            'created_by' => $row['created_by'],
            'last_used_at' => $row['last_used_at'],
            'last_used_ip' => $row['last_used_ip'],
            'use_count' => (int) $row['use_count'],
        ],
    ];
}

/**
 * Make the one key. Returns the plain key, which is never stored and never shown again.
 * Throws when a key already exists: the old one must delete itself first.
 */
function jg_god_create_key(string $createdBy, string $ip, ?PDO $pdo = null): string
{
    if (!jg_god_configured()) {
        throw new RuntimeException('Set JG_GOD_ALLOWED_IPS and a JG_GOD_KEY_PEPPER of at least 32 characters in the server settings first.');
    }
    $pdo ??= jg_god_db();
    if (jg_god_key_row($pdo) !== null) {
        throw new RuntimeException('A GOD key already exists. It has to delete itself before a new one can be made.');
    }
    $key = jg_god_new_key();
    try {
        $stmt = $pdo->prepare('INSERT INTO god_keys (id, key_hash, key_hint, created_at, created_by, created_ip, use_count) VALUES (1, ?, ?, ?, ?, ?, 0)');
        $stmt->execute([jg_god_hash($key), substr($key, 0, 8) . '…' . substr($key, -4), jg_god_now(), mb_substr($createdBy, 0, 120), mb_substr($ip, 0, 64)]);
    } catch (PDOException) {
        throw new RuntimeException('A GOD key already exists. It has to delete itself before a new one can be made.');
    }
    jg_god_log('created', $ip, 'key created by ' . $createdBy, $pdo);
    return $key;
}

const JG_GOD_CREATE_MAX_FAILURES = 5;       // wrong Branch passwords allowed per 15 minutes

/** Too many wrong Branch passwords lately: creating a key is paused for everyone. */
function jg_god_create_locked(?PDO $pdo = null): bool
{
    $pdo ??= jg_god_db();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM god_access_log WHERE outcome = 'create_denied' AND occurred_at >= ?");
    $stmt->execute([gmdate('Y-m-d\TH:i:s\Z', time() - 900)]);
    return (int) $stmt->fetchColumn() >= JG_GOD_CREATE_MAX_FAILURES;
}

/** Delete the stored key if, and only if, $key is that key. */
function jg_god_delete_with_key(string $key, ?PDO $pdo = null): bool
{
    $pdo ??= jg_god_db();
    $stmt = $pdo->prepare('DELETE FROM god_keys WHERE id = 1 AND key_hash = ?');
    $stmt->execute([jg_god_hash($key)]);
    return $stmt->rowCount() === 1;
}

/** Server-side recovery: delete whatever key exists. Only bin/god-key-delete.php calls this. */
function jg_god_force_delete(string $reason, ?PDO $pdo = null): bool
{
    $pdo ??= jg_god_db();
    $deleted = $pdo->exec('DELETE FROM god_keys WHERE id = 1') === 1;
    jg_god_log($deleted ? 'force_deleted' : 'force_delete_none', 'cli', $reason, $pdo);
    return $deleted;
}

const JG_GOD_LOG_REFUSED_PER_IP = 30;      // refused rows kept per IP per 10 minutes
const JG_GOD_LOG_REFUSED_TOTAL = 300;      // refused rows kept in total per 10 minutes
const JG_GOD_LOG_KEEP_DAYS = 180;

/**
 * Outcomes written when a request is turned away at the gate. Anyone on the internet can cause these,
 * so a flood of them must not be able to fill the table. (create_denied is not in the list: it needs a
 * signed-in dashboard session and stops by itself after JG_GOD_CREATE_MAX_FAILURES.)
 */
function jg_god_refused_outcomes(): array
{
    return ['wrong_ip', 'wrong_key', 'not_configured', 'error'];
}

function jg_god_recent_refusals(PDO $pdo, string $ip = '', int $seconds = 600): int
{
    $marks = implode(',', array_fill(0, count(jg_god_refused_outcomes()), '?'));
    $sql = 'SELECT COUNT(*) FROM god_access_log WHERE occurred_at >= ? AND outcome IN (' . $marks . ')';
    $args = [gmdate('Y-m-d\TH:i:s\Z', time() - $seconds), ...jg_god_refused_outcomes()];
    if ($ip !== '') {
        $sql .= ' AND ip = ?';
        $args[] = $ip;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($args);
    return (int) $stmt->fetchColumn();
}

/**
 * Records, once per 10 minutes for one address (or '*' for everyone together), that refused calls
 * went past the cap and the rest were not stored. At most 300 / 30 + 1 such rows fit in 10 minutes.
 */
function jg_god_note_flood(PDO $pdo, string $ip): void
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM god_access_log WHERE outcome = 'refusals_capped' AND ip = ? AND occurred_at >= ?");
    $stmt->execute([$ip, gmdate('Y-m-d\TH:i:s\Z', time() - 600)]);
    if ((int) $stmt->fetchColumn() > 0) {
        return;
    }
    $detail = $ip === '*'
        ? 'More than ' . JG_GOD_LOG_REFUSED_TOTAL . ' refused calls in 10 minutes. Further refusals in this window are not stored.'
        : 'More than ' . JG_GOD_LOG_REFUSED_PER_IP . ' refused calls from this address in 10 minutes. Further ones in this window are not stored.';
    $pdo->prepare('INSERT INTO god_access_log (occurred_at, outcome, ip, method, path, action, key_hint, detail) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([jg_god_now(), 'refusals_capped', substr($ip, 0, 64), '', '', '', '', $detail]);
}

/** Query string of the call without secrets, for the audit trail. */
function jg_god_request_summary(): string
{
    $query = $_GET;
    unset($query['action']);
    foreach ($query as $name => $value) {
        if (preg_match('/token|key|secret|password|pin/i', (string) $name) === 1) {
            $query[$name] = '[hidden]';
        }
    }
    return $query === [] ? '' : http_build_query($query);
}

function jg_god_log(string $outcome, string $ip, string $detail = '', ?PDO $pdo = null, string $keyHint = ''): void
{
    $method = PHP_SAPI === 'cli' ? 'CLI' : strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $path = PHP_SAPI === 'cli' ? 'bin/god-key-delete.php' : (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $action = is_string($_GET['action'] ?? null) ? $_GET['action'] : '';
    try {
        $pdo ??= jg_god_db();
        if (in_array($outcome, jg_god_refused_outcomes(), true)) {
            // Every refusal is logged until one address (or everyone together) floods the log. Past
            // that the row is dropped and one "refusals_capped" row per 10 minutes says so.
            $overIp = jg_god_recent_refusals($pdo, $ip) >= JG_GOD_LOG_REFUSED_PER_IP;
            if ($overIp || jg_god_recent_refusals($pdo) >= JG_GOD_LOG_REFUSED_TOTAL) {
                jg_god_note_flood($pdo, $overIp ? $ip : '*');
                return;
            }
        }
        $stmt = $pdo->prepare('INSERT INTO god_access_log (occurred_at, outcome, ip, method, path, action, key_hint, detail) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([jg_god_now(), substr($outcome, 0, 24), substr($ip, 0, 64), substr($method, 0, 10), substr($path, 0, 255), substr($action, 0, 80), substr($keyHint, 0, 16), mb_substr($detail, 0, 255)]);
        if (random_int(1, 200) === 1) {
            $pdo->prepare('DELETE FROM god_access_log WHERE occurred_at < ?')
                ->execute([gmdate('Y-m-d\TH:i:s\Z', time() - JG_GOD_LOG_KEEP_DAYS * 86400)]);
        }
    } catch (Throwable $error) {
        error_log('[god-key] ' . $outcome . ' ip=' . $ip . ' path=' . $path . ' action=' . $action . ' ' . $detail . ' (log table unavailable: ' . $error->getMessage() . ')');
    }
}

/** @return list<array<string,mixed>> */
function jg_god_recent_log(int $limit = 50, ?PDO $pdo = null): array
{
    $pdo ??= jg_god_db();
    $limit = max(1, min(500, $limit));
    return $pdo->query('SELECT occurred_at, outcome, ip, method, path, action, detail FROM god_access_log ORDER BY id DESC LIMIT ' . $limit)->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/**
 * Decide a GOD request. Pure apart from the database read, so tests can call it directly.
 * @return array{ok:bool,status:int,outcome:string,error:string,hint:string}
 */
function jg_god_evaluate(string $key, string $ip, ?PDO $pdo = null): array
{
    $deny = static fn (int $status, string $outcome, string $error): array => ['ok' => false, 'status' => $status, 'outcome' => $outcome, 'error' => $error, 'hint' => ''];
    if (!jg_god_configured()) {
        return $deny(403, 'not_configured', 'The GOD key is switched off on this server.');
    }
    if ($ip === '' || !jg_god_ip_in($ip, jg_god_allowed_ips())) {
        return $deny(403, 'wrong_ip', 'This IP address may not use the GOD key.');
    }
    if (preg_match(JG_GOD_KEY_PATTERN, $key) !== 1) {
        return $deny(401, 'wrong_key', 'The GOD key is not valid.');
    }
    $row = jg_god_key_row($pdo);
    if ($row === null || !hash_equals((string) $row['key_hash'], jg_god_hash($key))) {
        return $deny(401, 'wrong_key', 'The GOD key is not valid.');
    }
    return ['ok' => true, 'status' => 200, 'outcome' => 'allowed', 'error' => '', 'hint' => (string) $row['key_hint']];
}

function jg_god_is_request(): bool
{
    return !empty($GLOBALS['jg_god_request_ok']);
}

/** The plain key of the current, already accepted request. */
function jg_god_request_key(): string
{
    return jg_god_is_request() ? jg_god_bearer() : '';
}

/**
 * Runs once per request when auth.php loads. No Bearer god_ header: does nothing. Otherwise the
 * request either becomes a GOD request or is refused here, logged, before any endpoint code runs.
 */
function jg_god_gate(): void
{
    static $ran = false;
    if ($ran || PHP_SAPI === 'cli') {
        return;
    }
    $ran = true;
    if (!jg_god_request_has_key()) {
        return;
    }
    $ip = jg_god_client_ip();
    try {
        $result = jg_god_evaluate(jg_god_bearer(), $ip);
    } catch (Throwable $error) {
        $result = ['ok' => false, 'status' => 503, 'outcome' => 'error', 'error' => 'The GOD key could not be checked right now.', 'hint' => ''];
        error_log('[god-key] check failed: ' . $error->getMessage());
    }
    if (!$result['ok']) {
        jg_god_log($result['outcome'], $ip, $result['error']);
        http_response_code($result['status']);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['ok' => false, 'error' => $result['error']], JSON_UNESCAPED_SLASHES);
        exit;
    }
    $GLOBALS['jg_god_request_ok'] = true;
    // A GOD call works on fresh state: no cookie session is read or written.
    $_COOKIE = [];
    $_SESSION = [];
    try {
        $pdo = jg_god_db();
        $pdo->prepare('UPDATE god_keys SET last_used_at = ?, last_used_ip = ?, use_count = use_count + 1 WHERE id = 1')->execute([jg_god_now(), $ip]);
        jg_god_log('allowed', $ip, jg_god_request_summary(), $pdo, $result['hint']);
    } catch (Throwable $error) {
        error_log('[god-key] could not record use: ' . $error->getMessage());
    }
    header('Cache-Control: no-store');
    header('X-JG-God: 1');
}
