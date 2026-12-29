<?php
declare(strict_types=1);

/* Master and Admins look after the accounts here. Staff find their own access, password, devices and dashboards. */

require_once __DIR__ . '/frame.php';
require_once dirname(__DIR__) . '/staff-accounts-page.php';

try {
    $installed = jg_staff_installed() && jg_staff_account(JG_STAFF_MASTER) !== null;
    if (!$installed) {
        jg_staff_card_start('Accounts | Zero Foods Dashboards', 'Zero Foods<br>Dashboards', 'Personal accounts: one for every person, for all dashboards.');
        ?>
            <div class="ed-signin-form">
                <h2>Not set up yet</h2>
                <p class="ac-text">The owner sets them up once. Until then everybody signs in as before.</p>
                <a class="ed-btn is-primary ac-wide" href="/accounts/setup/">Set up the accounts</a>
                <a class="ed-btn is-quiet ac-wide" href="/dashboard/">Back to the dashboard</a>
            </div>
        <?php
        jg_staff_card_end();
    }
    $here = JgStaffPass::state();
    if ($here['status'] === 'unknown') JgStaffPass::wait();
    if ($here['status'] !== 'in') JgStaffPass::go('/accounts/sign-in/?next=/accounts/');
    $person = $here['person'];
    $state = jg_staff_page_state($person);
} catch (PDOException | RuntimeException $error) {
    jg_staff_card_closed($error);
}

$executive = in_array('executive', $person['apps'], true);
$manager = jg_staff_manages($person);
$csrf = jg_admin_csrf_token();
jg_admin_release_session();
jg_staff_page_headers();
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?php echo $manager ? 'Accounts' : 'My account'; ?> | Zero Foods Dashboards</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('dashboard'); ?>
    <?php ed4_head([], ['ed4/pages-growth.css', 'ed4/pages-accounts.css'], $executive); ?>
</head>
<body class="admin-body is-dashboard ed-growth ac-page<?php echo $executive ? '' : ' is-alone'; ?>">
    <div class="admin-app admin-app-suite">
        <div class="admin-shell">
            <?php if ($executive) render_admin_sidebar('accounts'); ?>
            <div class="admin-shell-main">
                <header class="admin-topbar">
                    <div class="admin-topbar-left g-titletab">
                        <div class="admin-topbar-brand"><h1><?php echo $manager ? 'Accounts' : 'My account'; ?></h1></div>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <div class="g-top-actions">
                            <?php if ($manager): ?><button type="button" class="ed-frame-btn is-primary" data-ac="new"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><span>Invite</span></button><?php endif; ?>
                            <?php if (!$executive): ?><a class="ed-frame-btn" href="/logout/"><span>Sign out</span></a><?php endif; ?>
                        </div>
                        <?php if ($executive) render_admin_topbar_action_buttons(); ?>
                    </div>
                </header>
                <main class="admin-layout ac-layout" data-accounts></main>
            </div>
        </div>
    </div>
    <div class="ed-toasts" data-ac-toasts role="status" aria-live="polite"></div>
    <script type="application/json" id="accounts-state"><?php echo json_encode(['csrf' => $csrf, 'state' => $state, 'closed' => isset(jg_staff_apps()[$_GET['closed'] ?? '']) ? $_GET['closed'] : '', 'welcome' => isset($_GET['welcome'])], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
    <?php if ($executive): ?>
    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <?php endif; ?>
    <script type="module" src="/accounts/accounts.js?v=<?php echo urlencode((string) @filemtime(__DIR__ . '/accounts.js')); ?>"></script>
</body>
</html>
