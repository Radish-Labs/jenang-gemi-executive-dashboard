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
 * "branch", as it is called in the saved history) is for Masters and for people with the permission to approve SKUs. Somebody
 * else gets it for a working day when a Master types their password there. The pickup rules and the partner passwords have a
 * permission of their own, so each question here names its step. No step means: only for Masters. Until the accounts are switched on, the Branch login from before does the same.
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

/** Whether the person here has this trusted step for themselves. */
function jg_sku_own_step(string $step): bool
{
    $person = JgStaffPass::person();
    return $person !== null && ($person['master'] || isset($person['access'][$step]));
}

/** What stands at the field that asks for the password. */
function jg_sku_password_label(string $step = ''): string
{
    if (!jg_staff_in_use()) return 'Branch password';
    return jg_sku_own_step($step) ? 'Your password' : 'Password of a Master';
}

/** Asked for once more before a sensitive step: the own password, or that of a Master for somebody without this step. */
function jg_sku_password_confirmed(string $password, string $step = ''): bool
{
    if (!jg_staff_in_use()) return jg_sku_password_matches($password, jg_sku_branch_password_hash());
    $person = JgStaffPass::person();
    $answer = $person === null ? 'no' : jg_staff_confirm(jg_sku_own_step($step) ? [$person['id']] : array_column(jg_staff_masters(), 'id'), $password, $person['sid']);
    jg_sku_password_problem($step, $answer);
    return $answer === 'yes';
}

/** What to say after a password that did not count. */
function jg_sku_password_problem(string $step = '', string $answer = ''): string
{
    static $last = '';
    if ($answer !== '') $last = $answer;
    if ($last === 'wait') return 'Too many tries. Wait 15 minutes, then try again.';
    return 'That password is not right.' . (jg_staff_in_use() && jg_sku_own_step($step) ? ' Use the one you sign in with.' : '');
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
        return !$person['master'] && jg_sku_unlocked() ? $person['name'] . ' (Master access)' : $person['name'];
    }
    jg_admin_start_session();
    return trim((string) ($_SESSION['jg_sku_username'] ?? ''));
}

function jg_sku_session_role(string $step = 'products-approve'): string
{
    if (jg_staff_in_use()) {
        $person = JgStaffPass::person();
        if ($person === null) return '';
        jg_admin_start_session();
        // The button in the SKU database that switches it off for a while does not touch the other steps.
        $resting = in_array($step, ['products-approve', ''], true) && !empty($_SESSION['jg_sku_as_admin']);
        return jg_sku_unlocked() || (jg_sku_own_step($step) && !$resting) ? 'branch' : 'requester';
    }
    jg_admin_start_session();
    $role = (string) ($_SESSION['jg_sku_role'] ?? '');
    return in_array($role, ['branch', 'requester'], true) ? $role : '';
}

function jg_sku_is_branch(string $step = 'products-approve'): bool
{
    return jg_sku_is_authenticated() && jg_sku_session_role($step) === 'branch';
}

function jg_sku_attempt_login(string $username, string $password, string $step = 'products-approve'): bool
{
    if (jg_staff_in_use()) return jg_admin_is_authenticated() && jg_sku_unlock_branch_tier($password, $step);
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

function jg_sku_unlock_branch_tier(string $key, string $step = 'products-approve'): bool
{
    jg_admin_start_session();
    if (jg_staff_in_use()) {
        if (!jg_sku_password_confirmed($key, $step)) return false;
        unset($_SESSION['jg_sku_as_admin']);
        // The own password opens only what somebody has. That of a Master opens the rest too, for a while.
        if (!jg_sku_own_step($step)) $_SESSION['jg_sku_master'] = ['sid' => JgStaffPass::person()['sid'], 'until' => time() + JG_SKU_MASTER_SECONDS];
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
    echo json_encode(['error' => 'This needs the permission to approve SKUs.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

function jg_sku_require_branch_password_json(mixed $password): void
{
    jg_sku_require_branch_json();

    $passwordValue = is_string($password) ? $password : '';
    if (jg_sku_password_confirmed($passwordValue, 'products-approve')) {
        return;
    }

    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => jg_sku_password_problem('products-approve')], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}
