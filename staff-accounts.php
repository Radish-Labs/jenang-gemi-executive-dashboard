<?php
declare(strict_types=1);

/*
 * The accounts of everybody who works with the Zero Foods Dashboards.
 *
 * Executive is the only place that knows them. The other dashboards hold a signed pass (staff-pass.php) and ask here
 * whether it still counts. An account belongs to one email address, and people come in by invitation only: a login link
 * for the first time, then email and password. What somebody may do is the tier and the levels of that one account
 * (staff-access.php), so nobody ever needs a second one. docs/STAFF-ACCOUNTS.md explains the whole of it.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/staff-pass.php';
require_once __DIR__ . '/staff-access.php';

/** What the owner did in Store Ops before the accounts is saved under this id, so the history goes on. */
const JG_STAFF_OWNER_EMPLOYEE = 'branch-vincent';
const JG_STAFF_LINK_SECONDS = 7 * 86400;

/** The dashboards that use these accounts. One more dashboard is one more entry here. */
function jg_staff_apps(): array
{
    static $apps = null;
    if ($apps !== null) return $apps;
    $apps = [
        'executive' => ['name' => 'Executive', 'what' => 'Sales, stock, money and growth', 'url' => 'https://admin.jenanggemi.com/dashboard/', 'return' => ''],
        'store' => ['name' => 'Store Ops', 'what' => 'Orders, packing and shipments', 'url' => 'https://store.jenanggemi.com/', 'return' => 'https://store.jenanggemi.com/staff/'],
        'marketing' => ['name' => 'Marketing', 'what' => 'Posts, campaigns and profit', 'url' => 'https://marketing.zerofoods.id/', 'return' => 'https://marketing.zerofoods.id/api/staff/return'],
        'website' => ['name' => 'Website admin', 'what' => 'Visits and affiliates of jenanggemi.com', 'url' => 'https://jenanggemi.com/admin/dashboard/', 'return' => 'https://jenanggemi.com/admin/staff/', 'shown' => false],
    ];
    // 'shown' => false: the accounts page leaves it out. The admin pages of the website are not online, only its addresses for Executive.
    // Another address, for a test copy: 'staff_apps' => ['store' => ['url' => …, 'return' => …]] in config.runtime.php.
    foreach ((array) (jg_dashboard_load_local_config()['staff_apps'] ?? []) as $id => $change) {
        if (isset($apps[$id]) && is_array($change)) $apps[$id] = $change + $apps[$id];
    }
    return $apps;
}

/** The names of the dashboards that an account opens. */
function jg_staff_app_names(array $account): string
{
    $apps = array_filter(jg_staff_apps(), static fn (array $app): bool => $app['shown'] ?? true);
    return implode(', ', array_column(array_intersect_key($apps, array_flip(jg_staff_app_list($account))), 'name'));
}

final class JgStaffProblem extends RuntimeException
{
}

/* ---- Database ---- */

function jg_staff_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    if (($GLOBALS['jg_staff_test_db'] ?? null) instanceof PDO) return $GLOBALS['jg_staff_test_db'];
    $config = jg_dashboard_load_local_config();
    // The same database as Store Ops, so the people who work there can be taken over with their name and id.
    $read = static function (string $name, string $default = '') use ($config): string {
        foreach (['accounts_db_', 'sku_db_'] as $group) {
            $value = jg_dashboard_env_value('JG_' . strtoupper($group . $name)) ?: trim((string) ($config[$group . $name] ?? ''));
            if ($value !== '') return $value;
        }
        return $default;
    };
    return $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $read('host', 'localhost'), $read('port', '3306'), $read('name')),
        $read('user'),
        $read('password'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 5]
    );
}

function jg_staff_schema(PDO $pdo): void
{
    $end = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    foreach ([
        // employee is the id in the order history of Store Ops. It never changes.
        'jg_staff_accounts (id VARCHAR(64) NOT NULL PRIMARY KEY, email VARCHAR(190) NOT NULL UNIQUE, name VARCHAR(80) NOT NULL, employee VARCHAR(64) NOT NULL,
            tier VARCHAR(16) NOT NULL DEFAULT \'staff\', access TEXT NOT NULL, password VARCHAR(255) NULL,
            created_at BIGINT NOT NULL, seen_at BIGINT NULL, archived_at BIGINT NULL)',
        'jg_staff_signins (id CHAR(64) NOT NULL PRIMARY KEY, account_id VARCHAR(64) NOT NULL, device VARCHAR(80) NOT NULL, created_at BIGINT NOT NULL,
            seen_at BIGINT NOT NULL, expires_at BIGINT NOT NULL, ended_at BIGINT NULL)',
        'jg_staff_codes (id CHAR(64) NOT NULL PRIMARY KEY, signin_id CHAR(64) NOT NULL, app VARCHAR(32) NOT NULL, challenge CHAR(64) NOT NULL, expires_at BIGINT NOT NULL)',
        'jg_staff_links (id CHAR(64) NOT NULL PRIMARY KEY, account_id VARCHAR(64) NOT NULL, created_at BIGINT NOT NULL, expires_at BIGINT NOT NULL)',
        'jg_staff_limits (id CHAR(64) NOT NULL PRIMARY KEY, tries INT NOT NULL, until_at BIGINT NOT NULL)',
        'jg_staff_settings (name VARCHAR(64) NOT NULL PRIMARY KEY, value TEXT NOT NULL)',
        'jg_staff_log (at BIGINT NOT NULL, who VARCHAR(80) NOT NULL, what VARCHAR(40) NOT NULL, account_id VARCHAR(64) NOT NULL, detail VARCHAR(255) NOT NULL DEFAULT \'\')',
    ] as $table) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS ' . $table . $end);
    }
    foreach (['jg_staff_signins_account ON jg_staff_signins (account_id)', 'jg_staff_log_at ON jg_staff_log (at)'] as $index) {
        try {
            $pdo->exec('CREATE INDEX ' . $index);
        } catch (Throwable) {
            // It is there already.
        }
    }
}

function jg_staff_run(string $sql, array $values = []): PDOStatement
{
    $statement = jg_staff_db()->prepare($sql);
    $statement->execute($values);
    return $statement;
}

function jg_staff_row(string $sql, array $values = []): ?array
{
    return jg_staff_run($sql, $values)->fetch() ?: null;
}

function jg_staff_setting(string $name, ?string $value = null): string
{
    if ($value !== null) {
        jg_staff_run('DELETE FROM jg_staff_settings WHERE name=?', [$name]);
        jg_staff_run('INSERT INTO jg_staff_settings (name, value) VALUES (?, ?)', [$name, $value]);
        return $value;
    }
    return (string) (jg_staff_row('SELECT value FROM jg_staff_settings WHERE name=?', [$name])['value'] ?? '');
}

/** Before the first set-up there are no tables. That is no fault: the old login is in use. */
function jg_staff_installed(): bool
{
    try {
        jg_staff_run('SELECT 1 FROM jg_staff_settings LIMIT 1');
        return true;
    } catch (PDOException $error) {
        if (in_array((string) $error->getCode(), ['42S02', 'HY000'], true) && preg_match('/no such table|doesn.t exist/i', $error->getMessage()) === 1) return false;
        throw $error;
    }
}

function jg_staff_log(string $what, string $account, string $detail = '', ?string $who = null): void
{
    $who ??= (string) (JgStaffPass::person()['name'] ?? 'Setup');
    jg_staff_run('INSERT INTO jg_staff_log (at, who, what, account_id, detail) VALUES (?, ?, ?, ?, ?)', [JgStaffPass::now(), mb_substr($who, 0, 80), $what, $account, mb_substr($detail, 0, 250)]);
}

/* ---- The key that signs the passes ---- */

function jg_staff_new_key(): void
{
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    if ($key === false || !openssl_pkey_export($key, $private)) throw new RuntimeException('The signing key could not be made.');
    jg_staff_setting('key', $private);
    jg_staff_setting('public-key', openssl_pkey_get_details($key)['key']);
}

function jg_staff_sign(array $claims): string
{
    $body = JgStaffPass::encode((string) json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    if (!openssl_sign('jg-staff.' . $body, $signature, jg_staff_setting('key'), OPENSSL_ALGO_SHA256)) throw new RuntimeException('The pass could not be signed.');
    return $body . '.' . JgStaffPass::encode($signature);
}

/** Lets Executive open a machine address of another dashboard. Good for two minutes. */
function jg_staff_machine_pass(string $app): string
{
    try {
        return jg_staff_installed() ? jg_staff_sign(['kind' => 'machine', 'app' => $app, 'exp' => JgStaffPass::now() + 120]) : '';
    } catch (Throwable) {
        return '';
    }
}

/** A word that belongs to one account and one dashboard, for work that goes on without a browser. */
function jg_staff_watch(string $app, string $account): string
{
    return $account . '.' . hash_hmac('sha256', $app . '|' . $account, jg_staff_setting('key'));
}

/* ---- People ---- */

function jg_staff_account(string $id): ?array
{
    return jg_staff_row('SELECT * FROM jg_staff_accounts WHERE id=?', [$id]);
}

/** The levels that are ticked for an account. A Master keeps them for the day on which they are Admin or Staff again. */
function jg_staff_levels(array $account): array
{
    return jg_access_clean(json_decode((string) $account['access'], true), jg_staff_tier($account));
}

/** 'master', 'admin' or 'staff'. What an account may do hangs on this and on its levels, never on who it is. */
function jg_staff_tier(array $account): string
{
    return in_array($account['tier'], ['master', 'admin'], true) ? $account['tier'] : 'staff';
}

/** Everybody with the Master tier who can sign in. */
function jg_staff_masters(): array
{
    return jg_staff_run("SELECT * FROM jg_staff_accounts WHERE tier='master' AND archived_at IS NULL ORDER BY created_at")->fetchAll();
}

/** The accounts are set up as soon as somebody is a Master. */
function jg_staff_ready(): bool
{
    return jg_staff_installed() && jg_staff_masters() !== [];
}

function jg_staff_app_list(array $account): array
{
    $known = array_keys(jg_staff_apps());
    return jg_staff_tier($account) === 'master' ? $known : array_values(array_intersect($known, jg_access_apps(jg_staff_levels($account))));
}

function jg_staff_person(array $account): array
{
    $tier = jg_staff_tier($account);
    $access = $tier === 'master' ? jg_access_full() : jg_staff_levels($account);
    return [
        'id' => $account['id'],
        'employee' => $account['employee'],
        'name' => $account['name'],
        'master' => $tier === 'master',
        'admin' => $tier === 'admin',
        'lead' => ($access['store'] ?? '') === 'lead',
        'apps' => jg_staff_app_list($account),
        'access' => $access,
    ];
}

function jg_staff_find(string $email): ?array
{
    return jg_staff_row('SELECT * FROM jg_staff_accounts WHERE email=?', [mb_strtolower(trim($email))]);
}

function jg_staff_read_email(mixed $value, string $except = ''): string
{
    $email = is_string($value) ? mb_strtolower(trim($value)) : '';
    if (strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) throw new JgStaffProblem($email === '' ? 'Type the email address.' : 'This email address is not complete: ' . mb_substr($email, 0, 80));
    $other = jg_staff_installed() ? jg_staff_find($email) : null;
    if ($other !== null && $other['id'] !== $except) throw new JgStaffProblem($email . ' belongs to ' . $other['name'] . ' already.' . ($other['archived_at'] !== null ? ' Look under Archived.' : ''));
    return $email;
}

function jg_staff_read_name(mixed $value): string
{
    $name = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';
    if (mb_strlen($name) < 2 || mb_strlen($name) > 60 || preg_match('/[<>\x00-\x1f]/', $name) === 1) throw new JgStaffProblem('Type a name with 2 to 60 letters.');
    return $name;
}

function jg_staff_name_is_free(string $name, string $except = ''): void
{
    foreach (jg_staff_run('SELECT id, name FROM jg_staff_accounts')->fetchAll() as $other) {
        if ($other['id'] !== $except && in_array(mb_strtolower($name), [mb_strtolower($other['name']), mb_strtolower($other['id'])], true)) {
            throw new JgStaffProblem('There is already an account with the name ' . $other['name'] . '. Look under Archived too.');
        }
    }
}

/** The levels as they are saved. Only a Master can do something without any. */
function jg_staff_read_access(mixed $value, string $tier): string
{
    $access = jg_access_clean($value, $tier);
    if ($access === [] && $tier !== 'master') throw new JgStaffProblem('Give at least one access level.');
    return (string) json_encode((object) $access);
}

function jg_staff_new_id(string $name): string
{
    $base = trim(substr(trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) (iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: ''))), '-'), 0, 48), '-') ?: 'person';
    // An id that Store Ops has used stays with its person, also when that person is gone.
    $taken = array_map('strtolower', array_merge(array_column(jg_staff_run('SELECT id FROM jg_staff_accounts')->fetchAll(), 'id'), array_column(jg_staff_store_people(true), 'id'), ['master', 'admin', 'shared-admin', JG_STAFF_OWNER_EMPLOYEE]));
    for ($id = $base, $n = 2; in_array($id, $taken, true); $n++) $id = $base . '-' . $n;
    return $id;
}

function jg_staff_create(mixed $name, mixed $email, string $tier, mixed $access, string $id = ''): array
{
    $name = jg_staff_read_name($name);
    $email = jg_staff_read_email($email);
    $access = jg_staff_read_access($access, $tier);
    jg_staff_name_is_free($name);
    $fromStore = $id !== '';
    if (!$fromStore) $id = jg_staff_new_id($name);
    jg_staff_run('INSERT INTO jg_staff_accounts (id, email, name, employee, tier, access, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)', [$id, $email, $name, $id, jg_staff_tier(['tier' => $tier]), $access, JgStaffPass::now()]);
    jg_staff_log($fromStore ? 'brought-in' : 'created', $id, $name);
    jg_staff_store_follow($id);
    return jg_staff_account($id) ?? throw new RuntimeException('The account was not saved.');
}

/* ---- The people of Store Ops ---- */

/** Everybody in the list of Store Ops. Without that table there is nobody to bring in. */
function jg_staff_store_people(bool $all = false): array
{
    try {
        $rows = jg_staff_run('SELECT id, display_name, active FROM store_ops_employees_v2 ORDER BY display_name')->fetchAll();
    } catch (Throwable) {
        return [];
    }
    if ($all) return $rows;
    $here = array_map('strtolower', array_column(jg_staff_run('SELECT employee FROM jg_staff_accounts')->fetchAll(), 'employee'));
    return array_values(array_filter($rows, static fn (array $row): bool => (int) $row['active'] === 1 && !in_array(strtolower($row['id']), $here, true)));
}

/** Several people use such a login. It works until the owner switches the accounts on, and gets no account of its own. */
function jg_staff_looks_shared(string $id, string $name): bool
{
    return preg_match('/^(shared[ -]?)?admin([ -]?(all|semua))?$/i', trim($id)) === 1 || preg_match('/^(shared )?admin([ -]?(all|semua))?$/i', trim($name)) === 1;
}

/** Somebody from the list of Store Ops gets an account: with the same name and id, so the history goes on. */
function jg_staff_bring_in(string $id, mixed $email): array
{
    foreach (jg_staff_store_people() as $row) {
        if ($row['id'] !== $id) continue;
        if (jg_staff_looks_shared($row['id'], $row['display_name'])) throw new JgStaffProblem($row['display_name'] . ' is a shared login. Give each person an account of their own.');
        // The person can do what the person could before: Store Ops, and nothing more.
        return jg_staff_create($row['display_name'], $email, 'staff', ['store' => 'pack'], $row['id']);
    }
    throw new JgStaffProblem('This person is not in the list of Store Ops any more.');
}

/** Store Ops writes names into its history from its own list, and its old login reads that list. Keep both right. */
function jg_staff_store_follow(string $id): void
{
    $account = jg_staff_account($id);
    if ($account === null) return;
    // Until the switch the owner goes on with the old login, under the old name.
    if ($account['employee'] === JG_STAFF_OWNER_EMPLOYEE && jg_staff_mode() !== 'on') return;
    try {
        $active = $account['archived_at'] === null && in_array('store', jg_staff_app_list($account), true) ? 1 : 0;
        jg_staff_run('UPDATE store_ops_employees_v2 SET display_name=?, active=? WHERE id=?', [$account['name'], $active, $account['employee']]);
        if (!$active) jg_staff_run('DELETE FROM store_ops_login_tokens_v1 WHERE employee_id=?', [$account['employee']]);
    } catch (Throwable) {
        // Store Ops has no such table yet. It adds the person at the first sign-in.
    }
}

/* ---- Passwords ---- */

/** The codes from before are in public files. They must not open anything any more. */
function jg_staff_code_is_public(string $password): bool
{
    $known = [defined('JG_ADMIN_CODE_HASH') ? JG_ADMIN_CODE_HASH : '', (string) (jg_dashboard_load_local_config()['sku_branch_password_hash'] ?? '')];
    foreach ($known as $hash) {
        if ($hash === '') continue;
        if (hash_equals(strtolower($hash), hash('sha256', trim($password))) || (str_starts_with($hash, '$') && password_verify(trim($password), $hash))) return true;
    }
    return false;
}

function jg_staff_check_password(mixed $value, array $account): string
{
    $password = is_string($value) ? trim($value) : '';
    if (mb_strlen($password) < 8) throw new JgStaffProblem('Use at least 8 characters.');
    if (strlen($password) > 72) throw new JgStaffProblem('That is too long. Use at most 72 characters.');
    $flat = (string) preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($password));
    $easy = preg_match('/^(.{1,4})\1+$/u', $flat) === 1
        || preg_match('/^(password|passcode|qwerty|admin|master|rahasia|jenang|jenanggemi|gemi|zero|zerofoods|zfit|indonesia|bismillah|sayang|iloveyou|abc)\d*$/', $flat) === 1
        || preg_match('/^\d+$/', $flat) === 1 && (str_contains('01234567890123456789', $flat) || str_contains('98765432109876543210', $flat) || jg_staff_looks_like_date($flat))
        || rtrim($flat, '0123456789') !== '' && in_array(rtrim($flat, '0123456789'), array_map(static fn (string $v): string => (string) preg_replace('/[^\p{L}]/u', '', mb_strtolower($v)), [$account['name'], $account['id'], strstr((string) ($account['email'] ?? ''), '@', true) ?: '']), true);
    if ($easy) throw new JgStaffProblem('That is easy to guess. Do not use a name, a date or a simple row of numbers.');
    if (jg_staff_code_is_public($password)) throw new JgStaffProblem('This old code is known outside the company. Choose a new one.');
    return $password;
}

/** Birthdays are the first thing that people try. */
function jg_staff_looks_like_date(string $digits): bool
{
    if (strlen($digits) !== 8) return false;
    foreach ([[0, 2, 4], [2, 0, 4], [6, 4, 0]] as [$day, $month, $year]) {
        $y = (int) substr($digits, $year, 4);
        if ($y >= 1930 && $y <= 2035 && checkdate((int) substr($digits, $month, 2), (int) substr($digits, $day, 2), $y)) return true;
    }
    return false;
}

function jg_staff_set_password(array $account, mixed $value, ?string $who = null): void
{
    $password = jg_staff_check_password($value, $account);
    // Nobody is signed out by this. Whoever should be, is signed out with the button for that.
    jg_staff_run('UPDATE jg_staff_accounts SET password=? WHERE id=?', [password_hash($password, PASSWORD_DEFAULT, ['cost' => 11]), $account['id']]);
    jg_staff_run('DELETE FROM jg_staff_links WHERE account_id=?', [$account['id']]);
    jg_staff_log('password', $account['id'], '', $who);
}

function jg_staff_password_is(?array $account, string $password): bool
{
    $stored = (string) ($account['password'] ?? '');
    // The same work for an unknown name, so the answer does not tell who has an account.
    $right = password_verify(trim($password), $stored !== '' ? $stored : jg_staff_setting('nobody'));
    return $right && $stored !== '';
}

/* ---- Set-up, and a Master who forgot the password ---- */

const JG_STAFF_SETUP_FILE = __DIR__ . '/data/setup-code.txt';

/**
 * The owner proves that the server is theirs: with a code of their own in the file data/setup-code.txt (or as
 * accounts_setup_code in config.runtime.php). It works once. Nobody else has to know it, and none is made here.
 */
function jg_staff_setup_code(): string
{
    $code = trim((string) (jg_dashboard_load_local_config()['accounts_setup_code'] ?? '')) ?: trim((string) @file_get_contents(JG_STAFF_SETUP_FILE), " \t\r\n\0\x0B\xEF\xBB\xBF");
    if (mb_strlen($code) < 12) return '';
    return jg_staff_installed() && hash_equals(jg_staff_setting('used-setup-code'), hash('sha256', $code)) ? '' : $code;
}

/**
 * Makes the first account: a person with a name and an email address, and the Master tier. Later it gives an account that
 * exists a new password and the Master tier, for a Master who forgot the password. Nothing changes for anybody else.
 */
function jg_staff_set_up(mixed $code, mixed $name, mixed $email, mixed $password, mixed $again): array
{
    $expected = jg_staff_setup_code();
    if ($expected === '') throw new JgStaffProblem('There is no set-up code on the server, or it was used already. Make the file first.');
    if (!is_string($code) || !hash_equals(hash('sha256', $expected), hash('sha256', trim($code)))) {
        usleep(400000);
        throw new JgStaffProblem('This is not the code in the file.');
    }
    if ($password !== $again) throw new JgStaffProblem('The two passwords are not the same.');
    $account = jg_staff_installed() && is_string($email) ? jg_staff_find($email) : null;
    if ($account === null && jg_staff_ready()) {
        throw new JgStaffProblem('No account has this email address. Masters are: ' . implode(', ', array_map(static fn (array $one): string => $one['name'] . ' (' . $one['email'] . ')', jg_staff_masters())) . '.');
    }
    $email = jg_staff_read_email($email, $account['id'] ?? '');
    if ($account === null) {
        $name = jg_staff_read_name($name);
        if (jg_staff_installed()) jg_staff_name_is_free($name);
    }
    jg_staff_check_password($password, $account ?? ['id' => '', 'name' => $name, 'email' => $email]);
    jg_staff_schema(jg_staff_db());
    if (jg_staff_setting('public-key') === '') jg_staff_new_key();
    if (jg_staff_setting('nobody') === '') jg_staff_setting('nobody', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT, ['cost' => 11]));
    $id = $account['id'] ?? jg_staff_new_id($name);
    if ($account === null) {
        jg_staff_run('INSERT INTO jg_staff_accounts (id, email, name, employee, tier, access, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)', [$id, $email, $name, JG_STAFF_OWNER_EMPLOYEE, 'master', '{}', JgStaffPass::now()]);
    } elseif (jg_staff_tier($account) !== 'master' || $account['archived_at'] !== null) {
        jg_staff_run("UPDATE jg_staff_accounts SET tier='master', archived_at=NULL WHERE id=?", [$id]);
        jg_staff_log('tier', $id, 'Master', 'Set-up');
    }
    $master = jg_staff_account($id) ?? throw new RuntimeException('The account was not saved.');
    jg_staff_set_password($master, $password, 'Set-up');
    jg_staff_setting('used-setup-code', hash('sha256', $expected));
    @unlink(JG_STAFF_SETUP_FILE);
    return $master;
}

/* ---- Invitations: a login link for the first time, and for a forgotten password ---- */

function jg_staff_link(string $account): string
{
    $token = JgStaffPass::encode(random_bytes(24));
    jg_staff_run('DELETE FROM jg_staff_links WHERE account_id=? OR expires_at<?', [$account, JgStaffPass::now()]);
    jg_staff_run('INSERT INTO jg_staff_links (id, account_id, created_at, expires_at) VALUES (?, ?, ?, ?)', [hash('sha256', $token), $account, JgStaffPass::now(), JgStaffPass::now() + JG_STAFF_LINK_SECONDS]);
    return $token;
}

function jg_staff_link_account(mixed $token): ?array
{
    if (!is_string($token) || $token === '') return null;
    $row = jg_staff_row('SELECT account_id FROM jg_staff_links WHERE id=? AND expires_at>?', [hash('sha256', $token), JgStaffPass::now()]);
    $account = $row === null ? null : jg_staff_account($row['account_id']);
    return $account === null || $account['archived_at'] !== null ? null : $account;
}

/** The login link, by email. The link comes back too: an email can get lost, and then the owner sends it another way. */
function jg_staff_invite(array $account): array
{
    $first = $account['password'] === null;
    // Never from the Host header: a stranger could write that.
    $address = preg_replace('~^(https?://[^/]+).*$~', '$1', jg_staff_apps()['executive']['url']) . '/accounts/start/?k=' . jg_staff_link($account['id']);
    $names = jg_staff_app_names($account);
    $text = $first
        ? "Halo {$account['name']}!\n\nKamu diundang ke Zero Foods Dashboards ($names).\n\nBuka link ini dan buat kata sandi kamu sendiri:\n$address\n\nSetelah itu kamu masuk dengan email {$account['email']} dan kata sandi itu.\n\nLink ini berlaku 7 hari dan hanya untuk kamu. Jangan dibagikan ke orang lain."
        : "Halo {$account['name']}!\n\nIni link untuk membuat kata sandi baru di Zero Foods Dashboards:\n$address\n\nLink ini berlaku 7 hari dan hanya untuk kamu. Jangan dibagikan ke orang lain.";
    jg_staff_log('link', $account['id']);
    return ['id' => $account['id'], 'link' => $address, 'text' => $text, 'first' => $first, 'mailed' => jg_staff_mail($account['email'], $first ? 'Undangan: Zero Foods Dashboards' : 'Kata sandi baru: Zero Foods Dashboards', $text)];
}

/** True means that the mail server of the hosting took the email. It cannot say whether it arrives. */
function jg_staff_mail(string $to, string $subject, string $text): bool
{
    $from = trim((string) (jg_dashboard_load_local_config()['accounts_mail_from'] ?? '')) ?: 'no-reply@jenanggemi.com';
    if (PHP_SAPI === 'cli' || !function_exists('mail') || filter_var($from, FILTER_VALIDATE_EMAIL) === false) return false;
    return @mail($to, $subject, quoted_printable_encode(str_replace("\n", "\r\n", $text)), [
        'From' => 'Zero Foods Dashboards <' . $from . '>',
        'MIME-Version' => '1.0',
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => 'quoted-printable',
        'Auto-Submitted' => 'auto-generated',
    ]);
}

/* ---- Archive ---- */

/** Ends every sign-in at once. The account stays, so the history keeps the name. */
function jg_staff_archive(array $account): void
{
    if (jg_staff_tier($account) === 'master' && count(jg_staff_masters()) < 2) throw new JgStaffProblem('This is the only Master. Make somebody else a Master first.');
    jg_staff_run('UPDATE jg_staff_accounts SET archived_at=? WHERE id=?', [JgStaffPass::now(), $account['id']]);
    jg_staff_end_all($account['id']);
    jg_staff_run('DELETE FROM jg_staff_links WHERE account_id=?', [$account['id']]);
    jg_staff_store_follow($account['id']);
    jg_staff_log('archived', $account['id']);
}

function jg_staff_restore(array $account): void
{
    jg_staff_run('UPDATE jg_staff_accounts SET archived_at=NULL WHERE id=?', [$account['id']]);
    jg_staff_store_follow($account['id']);
    jg_staff_log('restored', $account['id']);
}

/* ---- Wrong tries ---- */

/** Counts a try before it is looked at, so many at the same moment do not slip through. Gives the seconds to wait, or 0. */
function jg_staff_try(string $what, string $key, int $most, int $seconds): int
{
    $id = hash('sha256', $what . '|' . $key);
    $now = JgStaffPass::now();
    if (jg_staff_run('UPDATE jg_staff_limits SET tries=tries+1 WHERE id=? AND until_at>? AND tries<?', [$id, $now, $most])->rowCount() === 1) return 0;
    $row = jg_staff_row('SELECT until_at FROM jg_staff_limits WHERE id=?', [$id]);
    if ($row !== null && (int) $row['until_at'] > $now) return (int) $row['until_at'] - $now;
    jg_staff_run('DELETE FROM jg_staff_limits WHERE until_at<=?', [$now]);
    try {
        jg_staff_run('INSERT INTO jg_staff_limits (id, tries, until_at) VALUES (?, 1, ?)', [$id, $now + $seconds]);
    } catch (PDOException) {
        return jg_staff_run('UPDATE jg_staff_limits SET tries=tries+1 WHERE id=? AND tries<?', [$id, $most])->rowCount() === 1 ? 0 : $seconds;
    }
    return 0;
}

function jg_staff_forget_tries(string $what, string $key, bool $all = true): void
{
    $id = hash('sha256', $what . '|' . $key);
    if ($all) jg_staff_run('DELETE FROM jg_staff_limits WHERE id=?', [$id]);
    else jg_staff_run('UPDATE jg_staff_limits SET tries=tries-1 WHERE id=? AND tries>0', [$id]);
}

/**
 * Strangers count against their own address and against a limit for everybody who is new here. A browser on which this
 * person has signed in before has a count of its own, so what strangers try never keeps our people out of their work.
 */
function jg_staff_check_login(string $email, string $password, string $address, array $known): array
{
    $email = mb_substr(mb_strtolower(trim($email)), 0, 190);
    $password = mb_substr($password, 0, 200);
    $account = jg_staff_find($email);
    $name = $account['id'] ?? $email;
    $limits = $account !== null && in_array($account['id'], $known['people'], true)
        ? [['known', $known['browser'] . '|' . $name, 10, 900]]
        : [['new', $address . '|' . $name, 10, 900], ['address', $address, 60, 900], ['name', $name, 100, 3600]];
    foreach ($limits as [$what, $key, $most, $seconds]) {
        $wait = jg_staff_try($what, $key, $most, $seconds);
        if ($wait > 0) throw new JgStaffProblem('Too many wrong tries. Wait ' . max(1, (int) ceil($wait / 60)) . ' min, or ask for a login link.');
    }
    if (!jg_staff_password_is($account, $password)) throw new JgStaffProblem('That email or password is not right.');
    foreach ($limits as $i => [$what, $key]) jg_staff_forget_tries($what, $key, $i === 0);
    if ($account['archived_at'] !== null) throw new JgStaffProblem('This account is archived and can no longer sign in.');
    return $account;
}

/** Asks somebody who is inside already for a password once more. 'yes', 'no' or 'wait'. */
function jg_staff_confirm(array $accounts, string $passcode, string $sid): string
{
    if (trim($passcode) === '') return 'no';
    if (jg_staff_try('confirm', $sid, 10, 900) > 0) return 'wait';
    foreach (array_unique($accounts) as $id) {
        $account = jg_staff_account($id);
        if ($account !== null && $account['archived_at'] === null && jg_staff_password_is($account, $passcode)) {
            jg_staff_forget_tries('confirm', $sid);
            return 'yes';
        }
    }
    return 'no';
}

/* ---- Signing in ---- */

function jg_staff_device(): string
{
    $agent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $pick = static function (array $names) use ($agent): string {
        foreach ($names as $pattern => $name) if (preg_match($pattern, $agent) === 1) return $name;
        return '';
    };
    $system = $pick(['/iPhone/' => 'iPhone', '/iPad/' => 'iPad', '/Android/' => 'Android', '/Windows/' => 'Windows', '/Mac OS/' => 'Mac', '/CrOS/' => 'Chromebook', '/Linux/' => 'Linux']);
    $browser = $pick(['/Edg/' => 'Edge', '/SamsungBrowser/' => 'Samsung Internet', '/Firefox|FxiOS/' => 'Firefox', '/OPR/' => 'Opera', '/Chrome|CriOS/' => 'Chrome', '/Safari/' => 'Safari']) ?: 'Browser';
    return $system !== '' ? $browser . ' on ' . $system : $browser;
}

/** One sign-in, on one browser, for all dashboards. It ends 90 days from now and nothing moves that moment. */
function jg_staff_sign_in(array $account): void
{
    $now = JgStaffPass::now();
    $sid = bin2hex(random_bytes(32));
    jg_staff_run('DELETE FROM jg_staff_signins WHERE expires_at<?', [$now - 30 * 86400]);
    jg_staff_run('INSERT INTO jg_staff_signins (id, account_id, device, created_at, seen_at, expires_at) VALUES (?, ?, ?, ?, ?, ?)', [$sid, $account['id'], jg_staff_device(), $now, $now, $now + JgStaffPass::LIFE]);
    jg_staff_run('UPDATE jg_staff_accounts SET seen_at=? WHERE id=?', [$now, $account['id']]);
    jg_staff_log('signed-in', $account['id'], jg_staff_device(), $account['name']);
    // The browser had somebody else in it. That sign-in is over, so nobody works under a wrong name.
    $before = JgStaffPass::person();
    if ($before !== null) jg_staff_end_signin($before['sid']);
    // Nothing of the old login or of the person before stays behind.
    jg_admin_start_session();
    session_regenerate_id(true);
    foreach (array_keys($_SESSION) as $key) if (str_starts_with((string) $key, 'jg_') && $key !== 'jg_mcp_intent') unset($_SESSION[$key]);
    $claims = jg_staff_claims('executive', $sid, $account, $now + JgStaffPass::LIFE);
    JgStaffPass::keep(jg_staff_sign($claims), $claims['exp']);
    jg_staff_remember_browser($account['id']);
}

function jg_staff_claims(string $app, string $sid, array $account, int $until): array
{
    return ['kind' => 'person', 'app' => $app, 'sid' => $sid, 'exp' => $until, 'person' => jg_staff_person($account)];
}

function jg_staff_end_signin(string $sid): void
{
    jg_staff_run('UPDATE jg_staff_signins SET ended_at=? WHERE id=? AND ended_at IS NULL', [JgStaffPass::now(), $sid]);
}

function jg_staff_end_all(string $account): int
{
    return jg_staff_run('UPDATE jg_staff_signins SET ended_at=? WHERE account_id=? AND ended_at IS NULL AND expires_at>?', [JgStaffPass::now(), $account, JgStaffPass::now()])->rowCount();
}

/** A note in the browser about who has signed in here. It opens nothing. */
function jg_staff_browser(): array
{
    $none = ['browser' => '', 'people' => []];
    $value = (string) ($_COOKIE[JgStaffPass::cookieName('jg_staff_known')] ?? '');
    [$body, $mark] = explode('.', $value, 2) + ['', ''];
    if ($body === '' || !hash_equals(hash_hmac('sha256', 'known|' . $body, jg_staff_setting('key')), $mark)) return $none;
    $note = json_decode(JgStaffPass::decode($body), true);
    return is_array($note) && is_string($note['b'] ?? null) && is_array($note['p'] ?? null) ? ['browser' => $note['b'], 'people' => array_values(array_filter($note['p'], 'is_string'))] : $none;
}

function jg_staff_remember_browser(string $account): void
{
    $known = jg_staff_browser();
    $people = array_slice(array_values(array_unique([$account, ...$known['people']])), 0, 8);
    $body = JgStaffPass::encode((string) json_encode(['b' => $known['browser'] ?: bin2hex(random_bytes(12)), 'p' => $people]));
    JgStaffPass::cookie('jg_staff_known', $body . '.' . hash_hmac('sha256', 'known|' . $body, jg_staff_setting('key')), JgStaffPass::now() + 390 * 86400);
}

/** The way from here to another dashboard: a code that works once, within a minute, only for the browser that asked. */
function jg_staff_code(string $app, string $sid, string $challenge): string
{
    $code = bin2hex(random_bytes(32));
    jg_staff_run('DELETE FROM jg_staff_codes WHERE expires_at<?', [JgStaffPass::now()]);
    jg_staff_run('INSERT INTO jg_staff_codes (id, signin_id, app, challenge, expires_at) VALUES (?, ?, ?, ?, ?)', [hash('sha256', $code), $sid, $app, $challenge, JgStaffPass::now() + 60]);
    return $code;
}

/* ---- What the dashboards ask ---- */

/** The sign-in with its account, or the reason why it does not count. */
function jg_staff_signin(string $app, string $sid): array|string
{
    $row = jg_staff_row('SELECT * FROM jg_staff_signins WHERE id=?', [$sid]);
    if ($row === null) return 'ended';
    $account = jg_staff_account($row['account_id']);
    if ($account === null || $account['archived_at'] !== null) return 'archived';
    if ($row['ended_at'] !== null) return 'ended';
    if ((int) $row['expires_at'] <= JgStaffPass::now()) return 'expired';
    // The sign-in itself lives in Executive, also for people who may not open Executive.
    if ($app !== 'executive' && !in_array($app, jg_staff_app_list($account), true)) return 'no-access';
    return ['signin' => $row, 'account' => $account];
}

function jg_staff_mode(): string
{
    return jg_staff_installed() && jg_staff_setting('mode') === 'on' ? 'on' : 'old';
}

/** @return array{status:int,body:array} */
function jg_staff_service(array $ask): array
{
    $say = static fn (array $body, int $status = 200): array => ['status' => $status, 'body' => ['staff' => 1] + $body];
    $app = (string) ($ask['app'] ?? '');
    if (!isset(jg_staff_apps()[$app])) return $say(['error' => 'This dashboard is not known here.'], 400);
    if (!jg_staff_installed()) return $say(['mode' => 'old']);
    $base = ['mode' => jg_staff_setting('mode') === 'on' ? 'on' : 'old', 'key' => jg_staff_setting('public-key')];
    $now = JgStaffPass::now();
    $op = (string) ($ask['op'] ?? '');
    if ($app !== 'executive' && (int) jg_staff_setting('asked-' . $app) + 60 < $now) jg_staff_setting('asked-' . $app, (string) $now);
    if ($op === 'status') return $say($base);

    if ($op === 'exchange') {
        $id = hash('sha256', (string) ($ask['code'] ?? ''));
        $row = jg_staff_row('SELECT * FROM jg_staff_codes WHERE id=? AND app=? AND expires_at>?', [$id, $app, $now]);
        // Whoever deletes it has it. A second try with the same code finds nothing.
        if ($row === null || jg_staff_run('DELETE FROM jg_staff_codes WHERE id=?', [$id])->rowCount() !== 1) return $say(['error' => 'This code is used or too old.'], 403);
        if (!hash_equals($row['challenge'], hash('sha256', (string) ($ask['verifier'] ?? '')))) return $say(['error' => 'This code belongs to another browser.'], 403);
        $found = jg_staff_signin($app, $row['signin_id']);
        if (is_string($found)) return $say(['error' => 'This sign-in has ended.'], 403);
        $claims = jg_staff_claims($app, $row['signin_id'], $found['account'], (int) $found['signin']['expires_at']);
        return $say($base + ['pass' => jg_staff_sign($claims), 'person' => $claims['person'], 'until' => $claims['exp'], 'watch' => jg_staff_watch($app, $found['account']['id']), 'email' => (string) $found['account']['email'],
            'owner' => $found['account']['employee'] === JG_STAFF_OWNER_EMPLOYEE]);
    }

    // Work without a browser, such as an assistant that somebody connected: does the person still belong here?
    if ($op === 'check' && isset($ask['watch'])) {
        $id = explode('.', (string) $ask['watch'])[0];
        if (!hash_equals(jg_staff_watch($app, $id), (string) $ask['watch'])) return $say(['error' => 'This is not known here.'], 403);
        $account = jg_staff_account($id);
        $reason = $account === null || $account['archived_at'] !== null ? 'archived' : (in_array($app, jg_staff_app_list($account), true) ? '' : 'no-access');
        return $say($base + ['active' => $reason === '', 'reason' => $reason] + ($reason === '' ? ['person' => jg_staff_person($account), 'email' => (string) $account['email']] : []));
    }

    $claims = JgStaffPass::read((string) ($ask['pass'] ?? '')) ?? jg_staff_read_own((string) ($ask['pass'] ?? ''));
    if ($claims === null || ($claims['kind'] ?? '') !== 'person' || $claims['app'] !== $app) return $say(['error' => 'This pass is not from here.'], 403);
    $sid = $claims['sid'];

    if ($op === 'end') {
        jg_staff_end_signin($sid);
        return $say($base + ['ended' => true]);
    }
    $found = jg_staff_signin($app, $sid);
    if ($op === 'check') {
        if (is_string($found)) return $say($base + ['sid' => $sid, 'active' => false, 'reason' => $found]);
        if ((int) $found['signin']['seen_at'] + 300 < $now) {
            jg_staff_run('UPDATE jg_staff_signins SET seen_at=? WHERE id=?', [$now, $sid]);
            jg_staff_run('UPDATE jg_staff_accounts SET seen_at=? WHERE id=?', [$now, $found['account']['id']]);
        }
        return $say($base + ['sid' => $sid, 'active' => true, 'person' => jg_staff_person($found['account']), 'until' => (int) $found['signin']['expires_at']]);
    }
    if ($op === 'confirm') {
        if (is_string($found)) return $say($base + ['confirmed' => 'no']);
        return $say($base + ['confirmed' => jg_staff_confirm([$found['account']['id']], (string) ($ask['passcode'] ?? ''), $sid)]);
    }
    return $say(['error' => 'Nothing is known about this.'], 400);
}

/** The same reading as in every dashboard, with the key straight from the database. */
function jg_staff_read_own(string $pass): ?array
{
    if (JgStaffPass::memoryKeyIs(jg_staff_setting('public-key'))) return null;
    JgStaffPass::remember(['key' => jg_staff_setting('public-key')]);
    return JgStaffPass::read($pass);
}

/* ---- Forms ---- */

/** A form that another site sends is not taken. The sign-in pages need no session for this and may stay open for days. */
function jg_staff_own_form(): bool
{
    $site = (string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
    if ($site !== '') return $site === 'same-origin';
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    return $origin === '' || strtolower((string) parse_url($origin, PHP_URL_HOST) . (parse_url($origin, PHP_URL_PORT) ? ':' . parse_url($origin, PHP_URL_PORT) : '')) === strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
}

function jg_staff_page_headers(): void
{
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: frame-ancestors 'none'; base-uri 'none'");
    // Not 'no-referrer': older Safaris then hide from our own form where it came from.
    header('Referrer-Policy: same-origin');
}
