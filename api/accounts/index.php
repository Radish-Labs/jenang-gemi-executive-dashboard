<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/staff-accounts-page.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function jg_accounts_answer(array $body, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $here = JgStaffPass::state();
    if ($here['status'] === 'unknown') JgStaffPass::wait();
    if ($here['status'] !== 'in') jg_accounts_answer(['error' => 'You are signed out. Sign in again.', 'signed_out' => true], 401);
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') jg_accounts_answer(['state' => jg_staff_page_state($here['person'])]);
    jg_admin_require_csrf_json();
    // Not from memory: somebody who was archived a moment ago does nothing here any more.
    $found = jg_staff_signin('executive', $here['person']['sid']);
    if (is_string($found)) jg_accounts_answer(['error' => 'You are signed out. Sign in again.', 'signed_out' => true], 401);
    $person = jg_staff_person($found['account']) + $here['person'];
    $ask = json_decode((string) file_get_contents('php://input'), true);
    $done = jg_staff_page_action($person, is_array($ask) ? $ask : []);
    jg_accounts_answer($done + ['state' => jg_staff_page_state($person)]);
} catch (JgStaffProblem $problem) {
    jg_accounts_answer(['error' => $problem->getMessage()], 422);
} catch (Throwable $error) {
    error_log('Accounts page: ' . $error->getMessage());
    jg_accounts_answer(['error' => 'The accounts cannot be reached right now. Try again in a minute.'], 503);
}
