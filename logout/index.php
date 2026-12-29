<?php
declare(strict_types=1);

/* Signs out of every dashboard in this browser. The other dashboards send people here after they closed their own part. */

require_once dirname(__DIR__) . '/accounts/frame.php';

$person = JgStaffPass::person();
try {
    // Another dashboard ended this sign-in a moment ago and sent the browser on to here. Then there is nothing left to ask.
    if ($person !== null && is_string(jg_staff_signin('executive', $person['sid']))) $person = null;
} catch (Throwable) {
    // Without the database the question below is asked.
}
$site = (string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin');
$posted = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$app = isset(jg_staff_apps()[$_GET['app'] ?? '']) ? (string) $_GET['app'] : '';
// A link on a strange page must not be able to sign anybody out.
if ($person !== null && ($posted ? !jg_staff_own_form() : !in_array($site, ['same-origin', 'none'], true))) {
    jg_staff_card_start('Sign out | Zero Foods Dashboards', 'Sign out', 'This closes all Zero Foods Dashboards in this browser.');
    ?>
            <form method="post" class="ed-signin-form">
                <h2>You are signed in as <?php echo jg_staff_e($person['name']); ?></h2>
                <button type="submit" class="admin-primary-btn">Sign out</button>
                <a class="ed-btn is-quiet ac-wide" href="/accounts/">Stay signed in</a>
            </form>
    <?php
    jg_staff_card_end();
}

$accounts = JgStaffPass::person() !== null || JgStaffPass::mode() === 'on';
jg_admin_logout();
JgStaffPass::go($accounts ? '/accounts/sign-in/?' . http_build_query(array_filter(['out' => '1', 'to' => $app])) : '../dashboard/?view=overview');
