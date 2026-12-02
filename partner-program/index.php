<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/?view=overview');
    exit;
}

$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$adminJsVersion = (string) @filemtime(dirname(__DIR__) . '/partner-admin.js');
?>
<!DOCTYPE html>
<html lang="id" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Partner Program | Jenang Gemi Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('partners'); ?>
    <?php ed4_head([], ['ed4/pages-growth.css']); ?>
</head>
<body class="admin-body is-dashboard ed-growth g-partner-page">
    <div class="admin-app admin-app-suite" data-partner-dashboard data-partner-program data-partners-endpoint="../api/partners/" data-sales-endpoint="../api/partner-sales/" data-stock-endpoint="../api/partner-stock/" data-billing-endpoint="../api/partner-billing/">
        <div class="admin-shell">
            <?php render_admin_sidebar('partner'); ?>

            <div class="admin-shell-main">
                <header class="admin-topbar">
                    <div class="admin-topbar-left g-titletab">
                        <div class="admin-topbar-brand"><h1 id="partner-program-title">Partner program</h1></div>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <div class="g-top-actions">
                            <a class="ed-frame-btn" href="../partner-profiles/">Partner directory</a>
                            <a class="ed-frame-btn is-primary" href="../partner-profiles/#add"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg><span>Add partner</span></a>
                        </div>
                        <?php render_admin_topbar_action_buttons(); ?>
                    </div>
                </header>

                <main class="admin-layout" aria-labelledby="partner-program-title">
                    <section class="ed-kpis" aria-label="Partner program totals">
                        <article class="ed-kpi"><span class="ed-kpi-label">Partner sales this month</span><strong class="ed-kpi-value" data-program-month-sales>–</strong><span class="ed-kpi-meta"><span class="ed-kpi-tone" data-program-month-change></span><span data-program-month-meta>&nbsp;</span></span></article>
                        <a class="ed-kpi" href="../partner-profiles/"><span class="ed-kpi-label">Active partners</span><strong class="ed-kpi-value" data-program-partners>–</strong><span class="ed-kpi-meta" data-program-partners-meta>&nbsp;</span></a>
                        <a class="ed-kpi g-kpi-alert" href="#program-partners" data-program-unpaid-card><span class="ed-kpi-label">Unpaid bills</span><strong class="ed-kpi-value" data-program-unpaid>–</strong><span class="ed-kpi-meta" data-program-unpaid-meta>&nbsp;</span></a>
                        <a class="ed-kpi" href="#program-needs"><span class="ed-kpi-label">Stock orders waiting</span><strong class="ed-kpi-value" data-program-orders>–</strong><span class="ed-kpi-meta">To arrange in Store Ops</span></a>
                    </section>

                    <div class="ed-row g-row-5-7 g-row-start">
                        <section class="g-table-card" id="program-needs">
                            <div class="g-table-head g-needs-head"><h2>Needs you</h2><span class="g-grow"></span><span class="g-caption" data-program-needs-count></span></div>
                            <div class="g-needs-list" data-program-needs-list><span class="ed-skel g-skel-line"></span><span class="ed-skel g-skel-line"></span><span class="ed-skel g-skel-line"></span></div>
                        </section>
                        <section class="g-card g-chart-card">
                            <div class="g-card-head"><div><h2>Partner sales by month</h2><p data-program-chart-meta>Order value from partner shops</p></div></div>
                            <div class="g-legend is-bars" aria-hidden="true">
                                <span class="g-legend-item"><i style="background:var(--ed-p1)"></i>Stock partners</span>
                                <span class="g-legend-item"><i style="background:var(--ed-p2)"></i>Dropshippers</span>
                            </div>
                            <div class="admin-chart-surface g-chart-surface">
                                <canvas class="admin-chart-canvas" data-program-chart role="img" aria-label="Partner sales by month"></canvas>
                                <p class="g-chart-state" data-program-chart-state hidden></p>
                            </div>
                        </section>
                    </div>

                    <section class="g-table-card" id="program-partners">
                        <div class="g-table-head">
                            <h2>Partners this month</h2>
                            <span class="g-grow"></span>
                            <label class="g-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><input type="search" placeholder="Partner or code" aria-label="Partner or code" data-program-search></label>
                            <button type="button" class="g-head-btn" data-program-export><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7.5 10.5 12 15l4.5-4.5M5 19.5h14"/></svg>Export CSV</button>
                        </div>
                        <div class="g-table-scroll">
                            <table class="g-table is-stack">
                                <thead data-program-head><tr><th scope="col" aria-sort="none"><button type="button" class="g-th" data-sort="name">Partner</button></th><th scope="col" aria-sort="none"><button type="button" class="g-th" data-sort="partnerClass">Class</button></th><th scope="col" class="is-num" aria-sort="none"><button type="button" class="g-th" data-sort="orders">Orders</button></th><th scope="col" class="is-num" aria-sort="none"><button type="button" class="g-th" data-sort="value">Order value</button></th><th scope="col" class="is-num" aria-sort="none"><button type="button" class="g-th" data-sort="unpaid">Unpaid</button></th><th scope="col" aria-sort="none"><button type="button" class="g-th" data-sort="billing">Billing</button></th></tr></thead>
                                <tbody data-program-partners-table><tr class="g-skel-row"><td colspan="6"><span class="ed-skel"></span></td></tr></tbody>
                            </table>
                        </div>
                        <div class="g-table-foot"><span data-program-foot></span><span class="g-grow"></span><div class="g-pager" data-program-pager hidden><button type="button" class="g-page-btn" data-program-page="-1" aria-label="Previous page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button><span data-program-page-text>1 / 1</span><button type="button" class="g-page-btn" data-program-page="1" aria-label="Next page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button></div></div>
                    </section>
                </main>
            </div>
        </div>
    </div>

    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <script type="module" src="../partner-admin.js?v=<?php echo urlencode($adminJsVersion ?: '1'); ?>"></script>
    <script defer src="../growth-charts.js?v=<?php echo urlencode((string) @filemtime(dirname(__DIR__) . '/growth-charts.js')); ?>"></script>
    <script type="module" src="../partner-program.js?v=<?php echo urlencode((string) @filemtime(dirname(__DIR__) . '/partner-program.js')); ?>"></script>
</body>
</html>
