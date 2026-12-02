<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/?view=overview');
    exit;
}

// One partner (?partner=CODE) or every partner (no parameter: the board's "All partners").
$partnerCode = strtoupper(trim((string) ($_GET['partner'] ?? '')));
if ($partnerCode !== '' && !preg_match('/^[A-Z0-9-]{3,64}$/', $partnerCode)) {
    header('Location: ../partner-stock-orders/');
    exit;
}

$pageJs = (string) @filemtime(dirname(__DIR__) . '/partner-stock-orders.js');
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <title>Partner Activity | Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
    <?php render_admin_initial_theme_script(); ?>
    <?php render_admin_favicons('partner-profiles'); ?>
    <?php ed4_head([], ['ed4/pages-growth.css']); ?>
</head>
<body class="admin-body is-dashboard ed-growth g-partner-page">
<div class="admin-app admin-app-suite ps-app" data-partner-stock data-endpoint="../api/partner-stock/" data-partner-code="<?php echo htmlspecialchars($partnerCode, ENT_QUOTES); ?>">
    <div class="admin-shell">
        <?php render_admin_sidebar('partner'); ?>
        <div class="admin-shell-main">
            <header class="admin-topbar">
                <div class="admin-topbar-left g-titletab">
                    <a class="g-back admin-back-icon-link" href="../partner-program/" aria-label="Back to partner program" title="Back to partner program"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></a>
                    <div class="admin-topbar-brand g-titlestack"><a class="g-crumb" href="../partner-program/">Partner program</a><h1>Orders &amp; balance</h1></div>
                </div>
                <div class="admin-topbar-actions" data-admin-home-chrome>
                    <div class="g-top-actions">
                        <label class="g-frame-select">
                            <span class="ed-sr">Partner</span>
                            <select data-partner-select aria-label="Partner"><option value="">All partners</option><?php if ($partnerCode !== '') { ?><option value="<?php echo htmlspecialchars($partnerCode, ENT_QUOTES); ?>" selected><?php echo htmlspecialchars($partnerCode, ENT_QUOTES); ?></option><?php } ?></select>
                        </label>
                    </div>
                    <?php render_admin_topbar_action_buttons(); ?>
                </div>
            </header>
            <main class="admin-layout ps-page">
                <div class="ps-grid">
                    <div class="ps-column">
                        <div class="g-control-row">
                            <div class="ed-seg admin-sliding-chart-toggle g-seg-104" role="group" aria-label="View">
                                <button type="button" class="is-active" data-tab="orders">Orders <b data-tab-order-count></b></button>
                                <button type="button" data-tab="deposits">Deposits <b data-tab-deposit-count></b></button>
                                <button type="button" data-tab="wallets">Balance</button>
                            </div>
                            <label class="g-search is-wide ps-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><input type="search" placeholder="Order, SKU or recipient" aria-label="Search orders" data-search></label>
                        </div>
                        <div class="ps-chips" role="group" aria-label="Status" data-order-filters></div>
                        <div class="ps-list" data-list aria-live="polite"><div class="g-card ps-skeleton"><span class="ed-skel"></span><span class="ed-skel"></span></div><div class="g-card ps-skeleton"><span class="ed-skel"></span><span class="ed-skel"></span></div></div>
                    </div>
                    <aside class="g-card ps-balances">
                        <h2>Balances</h2>
                        <div class="ps-balance-list" data-balances><span class="ed-skel g-skel-line"></span></div>
                        <p>Positive is a deposit they can spend; negative is what they owe</p>
                    </aside>
                </div>
            </main>
        </div>
    </div>
    <div class="g-modal" data-record-modal hidden>
        <div class="g-modal-scrim" data-close-record></div>
        <div class="g-modal-card ps-dialog" role="dialog" aria-modal="true" aria-labelledby="ps-dialog-title" data-record-dialog></div>
    </div>
    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
</div>
<script type="module" src="../partner-admin.js?v=<?php echo urlencode((string) @filemtime(dirname(__DIR__) . '/partner-admin.js')); ?>"></script>
<script type="module" src="../partner-stock-orders.js?v=<?php echo urlencode($pageJs ?: '1'); ?>"></script>
</body>
</html>
