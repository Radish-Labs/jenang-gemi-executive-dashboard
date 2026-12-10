<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Unit tests for the GOD key, on SQLite. tests/god-key-http-test.php runs the same rules over HTTP.
putenv('JG_GOD_ALLOWED_IPS=');
putenv('JG_GOD_KEY_PEPPER=');
require_once dirname(__DIR__) . '/god-key.php';

function god_expect(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$GLOBALS['jg_god_test_pdo'] = $pdo;

// Switched off until both settings exist.
god_expect(false, jg_god_configured(), 'Without settings the key must be off.');
god_expect('not_configured', jg_god_evaluate('god_' . str_repeat('a', 43), '203.0.113.7')['outcome'], 'Unconfigured server must refuse.');
try {
    jg_god_create_key('Branch', '1.2.3.4');
    throw new LogicException('Creating without settings must fail.');
} catch (RuntimeException) {
}

putenv('JG_GOD_ALLOWED_IPS=203.0.113.7, 198.51.100.0/24 2001:db8::/32');
putenv('JG_GOD_KEY_PEPPER=short');
god_expect(false, jg_god_configured(), 'A short pepper must keep the key off.');
putenv('JG_GOD_KEY_PEPPER=test-pepper-that-is-at-least-thirty-two-characters');
god_expect(true, jg_god_configured(), 'Both settings switch the key on.');

// IP rules.
god_expect(true, jg_god_ip_in('203.0.113.7', jg_god_allowed_ips()), 'Exact IP must match.');
god_expect(false, jg_god_ip_in('203.0.113.8', jg_god_allowed_ips()), 'Neighbouring IP must not match.');
god_expect(true, jg_god_ip_in('198.51.100.200', jg_god_allowed_ips()), 'CIDR member must match.');
god_expect(false, jg_god_ip_in('198.51.101.1', jg_god_allowed_ips()), 'Outside the CIDR must not match.');
god_expect(true, jg_god_ip_in('2001:db8::1', jg_god_allowed_ips()), 'IPv6 CIDR must match.');
god_expect(false, jg_god_ip_in('not-an-ip', jg_god_allowed_ips()), 'Garbage must not match.');
god_expect(false, jg_god_ip_matches('203.0.113.7', '0.0.0.0/0'), 'A /0 rule must never open the key to every address.');
god_expect(false, jg_god_ip_matches('2001:db8::1', '::/0'), 'An IPv6 /0 rule must not match either.');
god_expect(true, jg_god_ip_matches('203.0.113.7', '203.0.113.7/32'), 'A /32 rule is one address.');
god_expect(false, jg_god_ip_matches('203.0.113.7', '203.0.113.0/33'), 'An impossible prefix must not match.');
god_expect(false, jg_god_ip_matches('203.0.113.7', '2001:db8::/32'), 'IPv4 must not match an IPv6 rule.');
god_expect(true, jg_god_ip_matches('203.0.113.7', '::ffff:203.0.113.7'), 'A rule typed in wrapped form still means the IPv4 address.');

// Forwarded headers are ignored unless the connection is from a trusted proxy.
$server = ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_CF_CONNECTING_IP' => '203.0.113.7'];
god_expect('10.0.0.5', jg_god_client_ip($server), 'Headers must be ignored by default.');
putenv('JG_GOD_CLIENT_IP_HEADER=CF-Connecting-IP');
god_expect('10.0.0.5', jg_god_client_ip($server), 'Header alone must not be trusted.');
putenv('JG_GOD_TRUSTED_PROXIES=10.0.0.0/8');
god_expect('203.0.113.7', jg_god_client_ip($server), 'Header is read when the proxy is trusted.');
god_expect('192.0.2.1', jg_god_client_ip(['REMOTE_ADDR' => '192.0.2.1', 'HTTP_CF_CONNECTING_IP' => '203.0.113.7']), 'Untrusted connection must not use the header.');
// A forwarded list is read from the right: what the caller typed at the front is never believed.
putenv('JG_GOD_CLIENT_IP_HEADER=X-Forwarded-For');
god_expect('198.51.100.4', jg_god_client_ip(['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '203.0.113.7, 198.51.100.4']), 'A typed-in first address must not win.');
god_expect('203.0.113.7', jg_god_client_ip(['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '203.0.113.7, 10.0.0.9']), 'Our own proxies at the end of the list are skipped.');
god_expect('10.0.0.5', jg_god_client_ip(['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '203.0.113.7, unknown']), 'An unreadable entry ends the search.');
god_expect('10.0.0.5', jg_god_client_ip(['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '']), 'An empty header falls back to the connection.');
god_expect('10.0.0.5', jg_god_client_ip(['REMOTE_ADDR' => '10.0.0.5']), 'A missing header falls back to the connection.');
god_expect('203.0.113.7', jg_god_client_ip(['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '::ffff:203.0.113.7']), 'A wrapped address in the header is compared as IPv4.');
putenv('JG_GOD_CLIENT_IP_HEADER=');
putenv('JG_GOD_TRUSTED_PROXIES=');
god_expect('203.0.113.7', jg_god_client_ip(['REMOTE_ADDR' => '::ffff:203.0.113.7']), 'IPv4 wrapped in IPv6 is compared as IPv4.');

// Bearer parsing.
god_expect('god_abc', jg_god_bearer(['HTTP_AUTHORIZATION' => 'Bearer god_abc']), 'Bearer must be read.');
god_expect(false, jg_god_request_has_key(['HTTP_AUTHORIZATION' => 'Bearer other-token']), 'Other bearer tokens are not GOD requests.');

// One key, stored as a hash, shown once.
$key = jg_god_create_key('Branch Vincent', '198.51.100.9');
god_expect(1, preg_match(JG_GOD_KEY_PATTERN, $key), 'Key must look like god_ + 43 characters.');
$row = jg_god_key_row();
god_expect(jg_god_hash($key), $row['key_hash'], 'Only the HMAC is stored.');
god_expect(false, str_contains(json_encode($pdo->query('SELECT * FROM god_keys')->fetchAll()), substr($key, 4)), 'The plain key must not be in the database.');
god_expect(1, (int) $pdo->query('SELECT COUNT(*) FROM god_keys')->fetchColumn(), 'Exactly one row.');
try {
    jg_god_create_key('Someone', '198.51.100.9');
    throw new LogicException('A second key must be refused.');
} catch (RuntimeException $error) {
    god_expect(true, str_contains($error->getMessage(), 'already exists'), 'Second key must explain why.');
}
try {
    $pdo->exec("INSERT INTO god_keys (id, key_hash, key_hint, created_at, created_by, created_ip) VALUES (1, 'x', 'x', 'x', 'x', 'x')");
    throw new LogicException('The table itself must refuse a second row.');
} catch (PDOException) {
}

// Both IP and key are needed.
god_expect(true, jg_god_evaluate($key, '203.0.113.7')['ok'], 'Right key from allowed IP must pass.');
god_expect('wrong_ip', jg_god_evaluate($key, '192.0.2.10')['outcome'], 'Right key from another IP must fail.');
god_expect(403, jg_god_evaluate($key, '192.0.2.10')['status'], 'Wrong IP is a 403.');
$wrong = 'god_' . str_repeat('B', 43);
god_expect('wrong_key', jg_god_evaluate($wrong, '203.0.113.7')['outcome'], 'Wrong key from allowed IP must fail.');
god_expect(401, jg_god_evaluate($wrong, '203.0.113.7')['status'], 'Wrong key is a 401.');
god_expect('wrong_key', jg_god_evaluate('god_short', '203.0.113.7')['outcome'], 'Malformed key must fail.');
putenv('JG_GOD_KEY_PEPPER=a-different-pepper-that-is-also-long-enough-123');
god_expect('wrong_key', jg_god_evaluate($key, '203.0.113.7')['outcome'], 'Changing the pepper must invalidate the key.');
putenv('JG_GOD_KEY_PEPPER=test-pepper-that-is-at-least-thirty-two-characters');

// Only the key can delete itself; then a new key can be made.
god_expect(false, jg_god_delete_with_key($wrong), 'Another key cannot delete it.');
god_expect(true, jg_god_key_row() !== null, 'Key must still exist.');
god_expect(true, jg_god_delete_with_key($key), 'The key deletes itself.');
god_expect(null, jg_god_key_row(), 'No key after self-delete.');
god_expect('wrong_key', jg_god_evaluate($key, '203.0.113.7')['outcome'], 'A deleted key must stop working.');
$second = jg_god_create_key('Branch Vincent', '198.51.100.9');
god_expect(true, $second !== $key, 'A new key is different.');

// Server-side recovery.
god_expect(true, jg_god_force_delete('test'), 'Force delete removes the key.');
god_expect(false, jg_god_force_delete('test'), 'Force delete with no key reports nothing deleted.');

// Logging.
jg_god_log('wrong_ip', '192.0.2.10', 'test');
$outcomes = array_column(jg_god_recent_log(50), 'outcome');
foreach (['created', 'force_deleted', 'force_delete_none', 'wrong_ip'] as $outcome) {
    god_expect(true, in_array($outcome, $outcomes, true), "Log must contain {$outcome}.");
}

// A flood of refusals cannot fill the log: 30 rows per address, 300 in total, one marker row each.
$count = static fn (string $where): int => (int) $pdo->query('SELECT COUNT(*) FROM god_access_log WHERE ' . $where)->fetchColumn();
for ($i = 0; $i < JG_GOD_LOG_REFUSED_PER_IP + 25; $i++) {
    jg_god_log('wrong_key', '192.0.2.77', 'flood');
}
god_expect(JG_GOD_LOG_REFUSED_PER_IP, $count("ip = '192.0.2.77' AND outcome = 'wrong_key'"), 'One address is capped.');
god_expect(1, $count("ip = '192.0.2.77' AND outcome = 'refusals_capped'"), 'The cap is noted once for that address.');
for ($i = 0; $i < JG_GOD_LOG_REFUSED_TOTAL + 50; $i++) {
    jg_god_log('wrong_ip', '198.18.' . intdiv($i, 250) . '.' . ($i % 250), 'flood');
}
god_expect(JG_GOD_LOG_REFUSED_TOTAL, $count("outcome IN ('wrong_ip', 'wrong_key', 'not_configured', 'error')"), 'All addresses together are capped.');
god_expect(1, $count("ip = '*' AND outcome = 'refusals_capped'"), 'The overall cap is noted once.');
$before = $count('1 = 1');
jg_god_log('allowed', '203.0.113.7', 'still recorded');
jg_god_log('create_denied', '203.0.113.7', 'still recorded');
god_expect($before + 2, $count('1 = 1'), 'Accepted calls and wrong passwords are always recorded, flood or not.');

god_expect(false, jg_god_is_request(), 'Nothing here is a GOD request.');

// The settings never live in the repository.
$root = dirname(__DIR__);
god_expect(false, stripos((string) file_get_contents($root . '/config.local.php'), 'god_') !== false, 'config.local.php is committed, so it must not hold GOD settings.');
god_expect(true, in_array('config.runtime.php', array_map('trim', file($root . '/.gitignore')), true), 'config.runtime.php must stay out of git.');
$settingSource = (string) file_get_contents($root . '/god-key.php');
$settingBody = substr($settingSource, (int) strpos($settingSource, 'function jg_god_setting('), 700);
god_expect(false, str_contains($settingBody, 'config.local'), 'jg_god_setting() must not read config.local.php.');
god_expect(true, str_contains((string) file_get_contents($root . '/.htaccess'), 'RewriteRule ^api/god/apis/?$ api/god/index.php?action=apis'), 'GET /api/god/apis must be routed.');

// Each extra prompt or token in the dashboard (beyond sign-in) has to keep recognising the GOD key,
// or "full rights" quietly stops being true for that API.
foreach ([
    'auth.php' => 'sign-in and CSRF',
    'sku-auth.php' => 'Branch tier and the Branch password',
    'api/accounting/index.php' => 'the accounting admin key',
    'api/daily-columns/index.php' => 'the column-removal PIN',
    'api/blogs/index.php' => 'the blog CSRF token',
    'api/partners/index.php' => 'the partner-password unlock token',
    'api/branch-tier/index.php' => 'the Branch tier unlock',
    'api/hard-set/index.php' => 'the Big Set unlock',
    'api/orders/index.php' => 'the order webhook token',
    'api/profit-share/index.php' => 'the profit-share token',
    'api/library-signal/index.php' => 'the library signal token',
    'website-commerce-bootstrap.php' => 'the Store Ops token',
] as $file => $what) {
    god_expect(true, str_contains((string) file_get_contents($root . '/' . $file), 'jg_god_is_request()'), "{$file} must let the GOD key past {$what}.");
}
echo "god-key-test: ok\n";
