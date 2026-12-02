<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/?view=overview');
    exit;
}

$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$apiHealthJsVersion = (string) @filemtime(dirname(__DIR__) . '/api-health.js');
$dashboardPrefetchYear = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y');
?>
<!DOCTYPE html>
<html lang="id" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>API Health | Jenang Gemi Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('api'); ?>
    <?php ed4_head([], ['ed4/pages-growth.css']); ?>
    <link rel="prefetch" href="../api/sales/?year=<?php echo urlencode($dashboardPrefetchYear); ?>" as="fetch">
</head>
<body class="admin-body is-dashboard ed-growth">
    <div class="admin-app admin-app-suite" data-api-health data-api-health-endpoint="../api/api-health/">
        <div class="admin-shell">
            <?php render_admin_sidebar('api'); ?>

            <div class="admin-shell-main">
                <header class="admin-topbar">
                    <div class="admin-topbar-left g-titletab">
                        <div class="admin-topbar-brand"><h1>API health</h1></div>
                        <span class="ed-pill" data-api-health-status>Checking</span>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <div class="g-top-actions">
                            <button type="button" class="ed-frame-btn is-primary" data-api-health-refresh><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12a7 7 0 1 1-2-4.9M19 5v3.5h-3.5"/></svg><span>Run checks</span></button>
                        </div>
                        <?php render_admin_topbar_action_buttons(); ?>
                    </div>
                </header>

                <main class="admin-layout">
                    <section class="ed-kpis" aria-label="Health totals">
                        <article class="ed-kpi"><span class="ed-kpi-label">Checks</span><strong class="ed-kpi-value" data-health-total>–</strong><span class="ed-kpi-meta">Configured probes</span></article>
                        <article class="ed-kpi g-kpi-alert" data-health-failing-card><span class="ed-kpi-label">Failing now</span><strong class="ed-kpi-value" data-health-failing>–</strong><span class="ed-kpi-meta" data-health-failing-names>&nbsp;</span></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Logged failures</span><strong class="ed-kpi-value" data-health-logged>–</strong><span class="ed-kpi-meta">Last 24 hours</span></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Slowest passing</span><strong class="ed-kpi-value" data-health-slowest>–</strong><span class="ed-kpi-meta" data-health-slowest-name>&nbsp;</span></article>
                    </section>

                    <section class="g-table-card">
                        <div class="g-table-head">
                            <div><h2>Checks</h2><p data-api-health-summary>Ingest, Store Ops and dashboard databases · refreshes every minute while this page is open</p></div>
                            <div class="ed-seg g-tabs" role="group" aria-label="Filter checks">
                                <button type="button" class="is-active" aria-pressed="true" data-health-filter="all">All <b data-health-count="all">0</b></button>
                                <button type="button" aria-pressed="false" data-health-filter="failing">Failing <b data-health-count="failing">0</b></button>
                                <button type="button" aria-pressed="false" data-health-filter="passing">Passing <b data-health-count="passing">0</b></button>
                            </div>
                            <span class="g-grow"></span>
                        </div>
                        <div class="g-table-scroll">
                            <table class="g-table is-stack admin-health-table">
                                <thead><tr><th scope="col" class="g-col-status">Status</th><th scope="col">Check</th><th scope="col" class="g-col-http">HTTP</th><th scope="col" class="g-col-latency">Latency</th><th scope="col">Details</th></tr></thead>
                                <tbody data-api-health-checks>
                                    <tr class="g-skel-row"><td colspan="5"><span class="ed-skel"></span></td></tr>
                                    <tr class="g-skel-row"><td colspan="5"><span class="ed-skel"></span></td></tr>
                                    <tr class="g-skel-row"><td colspan="5"><span class="ed-skel"></span></td></tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="g-table-foot"><span data-api-health-updated>Waiting for the first run</span></div>
                    </section>

                    <section class="g-card g-failed-calls">
                        <div class="g-card-head"><div><h2>Failed calls</h2></div><small>Newest first · URLs are redacted</small></div>
                        <div class="admin-api-log" data-api-health-failures><span class="ed-skel g-skel-line"></span></div>
                    </section>
                </main>
            </div>
        </div>
    </div>
    <script>
        window.addEventListener('load', () => {
            window.fetch('../api/sales/?year=<?php echo urlencode($dashboardPrefetchYear); ?>', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            }).catch(() => {});
        }, { once: true });
    </script>
    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <script type="module" src="../api-health.js?v=<?php echo urlencode($apiHealthJsVersion ?: '1'); ?>"></script>
</body>
</html>
