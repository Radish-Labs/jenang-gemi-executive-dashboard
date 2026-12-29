<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';

function jg_sku_config_value(string $envKey, string $configKey, string $default = ''): string
{
    $envValue = jg_dashboard_env_value($envKey);
    if ($envValue !== '') {
        return $envValue;
    }

    $config = jg_dashboard_load_local_config();
    $configValue = $config[$configKey] ?? null;
    if (is_string($configValue) && trim($configValue) !== '') {
        return trim($configValue);
    }

    return $default;
}

/*
 * The SKU database has two steps. Everybody with Executive is on the first one (role "requester"). The second one (role
 * "branch", as it is called in the saved history) belongs to the Master account. Somebody else gets it for a working
 * day with the Master passcode. Until the accounts are switched on, the Branch login from before does the same.
 */
const JG_SKU_MASTER_SECONDS = 12 * 3600;

function jg_sku_branch_username(): string
{
    if (jg_staff_in_use()) return 'Master';

    return jg_sku_config_value('JG_SKU_BRANCH_USERNAME', 'sku_branch_username', 'Branch Vincent');
}

function jg_sku_branch_password_hash(): string
{
    return jg_sku_config_value('JG_SKU_BRANCH_PASSWORD_HASH', 'sku_branch_password_hash');
}

function jg_sku_password_matches(string $password, string $storedHash): bool
{
    $candidate = trim($password);
    $stored = trim($storedHash);

    if ($candidate === '' || $stored === '') {
        return false;
    }

    if (preg_match('/^[a-f0-9]{64}$/i', $stored) === 1) {
        return hash_equals(strtolower($stored), hash('sha256', $candidate));
    }

    $info = password_get_info($stored);
    if (($info['algo'] ?? null) !== null) {
        return password_verify($candidate, $stored);
    }

    return hash_equals($stored, $candidate);
}

/** The Master passcode, asked for once more before a sensitive step. */
function jg_sku_master_confirmed(string $password): bool
{
    if (!jg_staff_in_use()) return jg_sku_password_matches($password, jg_sku_branch_password_hash());
    $person = JgStaffPass::person();
    return $person !== null && jg_staff_confirm([JG_STAFF_MASTER], $password, $person['sid']) === 'yes';
}

function jg_sku_unlocked(): bool
{
    jg_admin_start_session();
    $unlocked = $_SESSION['jg_sku_master'] ?? null;
    return is_array($unlocked) && ($unlocked['sid'] ?? '') === (JgStaffPass::person()['sid'] ?? null) && ($unlocked['until'] ?? 0) > time();
}

function jg_sku_is_authenticated(): bool
{
    if (jg_staff_in_use()) return jg_admin_is_authenticated();
    jg_admin_start_session();
    return !empty($_SESSION['jg_sku_authenticated']) && is_string($_SESSION['jg_sku_username'] ?? null);
}

function jg_sku_session_username(): string
{
    if (jg_staff_in_use()) {
        $person = JgStaffPass::person();
        if ($person === null) return '';
        return !$person['master'] && jg_sku_unlocked() ? $person['name'] . ' (Master passcode)' : $person['name'];
    }
    jg_admin_start_session();
    return trim((string) ($_SESSION['jg_sku_username'] ?? ''));
}

function jg_sku_session_role(): string
{
    if (jg_staff_in_use()) {
        $person = JgStaffPass::person();
        if ($person === null) return '';
        jg_admin_start_session();
        return jg_sku_unlocked() || ($person['master'] && empty($_SESSION['jg_sku_as_admin'])) ? 'branch' : 'requester';
    }
    jg_admin_start_session();
    $role = (string) ($_SESSION['jg_sku_role'] ?? '');
    return in_array($role, ['branch', 'requester'], true) ? $role : '';
}

function jg_sku_is_branch(): bool
{
    return jg_sku_is_authenticated() && jg_sku_session_role() === 'branch';
}

function jg_sku_attempt_login(string $username, string $password): bool
{
    if (jg_staff_in_use()) return jg_admin_is_authenticated() && jg_sku_unlock_branch_tier($password);
    // Not now: nobody can say whether the old login still counts.
    if (JgStaffPass::mode() !== 'old') return false;
    jg_admin_start_session();

    $normalizedUsername = trim(preg_replace('/\s+/', ' ', $username) ?? '');
    $normalizedPassword = trim($password);
    $branchUsername = jg_sku_branch_username();
    $branchHash = jg_sku_branch_password_hash();

    if ($normalizedUsername === '' || $normalizedPassword === '') {
        $_SESSION['jg_sku_authenticated'] = false;
        return false;
    }

    $role = '';
    if (strcasecmp($normalizedUsername, $branchUsername) === 0) {
        if (!jg_sku_password_matches($normalizedPassword, $branchHash)) {
            $_SESSION['jg_sku_authenticated'] = false;
            return false;
        }

        $role = 'branch';
        $normalizedUsername = $branchUsername;
    } elseif (hash_equals(JG_ADMIN_CODE_HASH, hash('sha256', $normalizedPassword))) {
        $role = 'requester';
        $_SESSION['jg_admin_authenticated'] = true;
        $_SESSION['jg_admin_login_at'] = gmdate(DATE_ATOM);
    }

    if ($role === '') {
        $_SESSION['jg_sku_authenticated'] = false;
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['jg_sku_authenticated'] = true;
    $_SESSION['jg_sku_role'] = $role;
    $_SESSION['jg_sku_username'] = $normalizedUsername;
    $_SESSION['jg_sku_login_at'] = gmdate(DATE_ATOM);

    return true;
}

function jg_sku_switch_to_admin_version(): void
{
    jg_admin_start_session();
    if (jg_staff_in_use()) {
        unset($_SESSION['jg_sku_master']);
        $_SESSION['jg_sku_as_admin'] = true;
        return;
    }
    if (empty($_SESSION['jg_sku_authenticated'])) {
        return;
    }

    $_SESSION['jg_sku_authenticated'] = true;
    $_SESSION['jg_sku_role'] = 'requester';
    $_SESSION['jg_sku_username'] = 'Admin';
    $_SESSION['jg_sku_login_at'] = gmdate(DATE_ATOM);
}

function jg_sku_unlock_branch_tier(string $key): bool
{
    jg_admin_start_session();
    if (jg_staff_in_use()) {
        if (!jg_sku_master_confirmed($key)) return false;
        unset($_SESSION['jg_sku_as_admin']);
        $_SESSION['jg_sku_master'] = ['sid' => JgStaffPass::person()['sid'], 'until' => time() + JG_SKU_MASTER_SECONDS];
        return true;
    }
    if (empty($_SESSION['jg_sku_authenticated'])) {
        return false;
    }

    if (!jg_sku_password_matches($key, jg_sku_branch_password_hash())) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['jg_sku_authenticated'] = true;
    $_SESSION['jg_sku_role'] = 'branch';
    $_SESSION['jg_sku_username'] = jg_sku_branch_username();
    $_SESSION['jg_sku_login_at'] = gmdate(DATE_ATOM);

    return true;
}

function jg_sku_logout(): void
{
    jg_admin_start_session();
    unset(
        $_SESSION['jg_sku_master'],
        $_SESSION['jg_sku_authenticated'],
        $_SESSION['jg_sku_role'],
        $_SESSION['jg_sku_username'],
        $_SESSION['jg_sku_login_at']
    );
}

function jg_sku_require_auth_json(): void
{
    if (jg_sku_is_authenticated()) {
        return;
    }

    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Unauthorized'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

function jg_sku_require_branch_json(): void
{
    jg_sku_require_auth_json();
    if (jg_sku_is_branch()) {
        return;
    }

    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Only the Master account can do this.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

function jg_sku_require_branch_password_json(mixed $password): void
{
    jg_sku_require_branch_json();

    $passwordValue = is_string($password) ? $password : '';
    if (jg_sku_master_confirmed($passwordValue)) {
        return;
    }

    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'The Master passcode is not right.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}
