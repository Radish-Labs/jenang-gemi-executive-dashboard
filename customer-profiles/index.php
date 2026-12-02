<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/?view=overview');
    exit;
}

$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$pageCssVersion = (string) @filemtime(__DIR__ . '/customer-profiles.css');
$pageJsVersion = (string) @filemtime(__DIR__ . '/customer-profiles.js');
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Repeat Customers | Jenang Gemi Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('customers'); ?>
    <?php ed4_head([], ['ed4/pages-sales.css']); ?>
</head>
<body class="admin-body is-dashboard is-customer-profiles-page ed-sales ed-sales-customers">
    <div class="admin-build-badge" aria-label="Dashboard build version">Build exec3.93.1</div>
    <div class="admin-app admin-app-suite" data-customer-profiles data-endpoint="../api/customer-profiles/">
        <div class="admin-shell">
            <?php render_admin_sidebar('customers'); ?>
            <div class="admin-shell-main customer-profiles-page">
                <header class="admin-topbar customer-profiles-topbar">
                    <div class="admin-topbar-left">
                        <div class="admin-topbar-brand"><h1>Customer profiles</h1></div>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <div class="customer-profiles-toolbar">
                            <button type="button" class="ed-frame-btn" data-profile-refresh title="Loading order history…"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12a7 7 0 1 1-2-4.9M19 5v3.5h-3.5"/></svg>Refresh</button>
                            <span class="ed-sr admin-sr-only" data-profile-freshness role="status">Loading order history…</span>
                        </div>
                        <?php render_admin_topbar_action_buttons('customers'); ?>
                    </div>
                </header>

                <main class="customer-profiles-layout">
                    <section class="customer-kpi-grid ed-kpis" aria-label="Customers by number of orders">
                        <article class="ed-kpi"><span class="ed-kpi-label">New</span><strong class="ed-kpi-value" data-profile-segment-kpi="new">—</strong><small class="ed-kpi-meta" data-profile-segment-meta="new">&nbsp;</small></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Returning</span><strong class="ed-kpi-value" data-profile-segment-kpi="returning">—</strong><small class="ed-kpi-meta" data-profile-segment-meta="returning">&nbsp;</small></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Loyal</span><strong class="ed-kpi-value" data-profile-segment-kpi="loyal">—</strong><small class="ed-kpi-meta" data-profile-segment-meta="loyal">&nbsp;</small></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Champion</span><strong class="ed-kpi-value" data-profile-segment-kpi="champion">—</strong><small class="ed-kpi-meta" data-profile-segment-meta="champion">&nbsp;</small></article>
                    </section>

                    <section class="customer-profile-grid ed-sales-customers-row">
                        <article class="customer-profile-panel customer-channel-panel ed-sales-card">
                            <div class="ed-sales-card-head"><div><h2>Where customers come back</h2><p>Share of repeat customers by channel</p></div></div>
                            <div class="customer-channel-list" data-profile-channels><span class="ed-skel ed-sales-skel-block"></span></div>
                        </article>
                        <article class="customer-profile-panel customer-trend-panel ed-sales-card">
                            <div class="ed-sales-card-head"><div><h2>New and returning customers</h2><p data-profile-trend-sub>Orders each month from new and returning customers</p></div></div>
                            <div class="ed-sales-legend" aria-hidden="true"><span><i class="is-new"></i>New</span><span><i class="is-repeat"></i>Returning</span></div>
                            <div class="customer-trend-chart" data-profile-trend><span class="ed-skel ed-sales-skel-block"></span></div>
                        </article>
                    </section>

                    <section class="customer-profile-panel customer-directory-panel ed-sales-table-card" aria-labelledby="customer-directory-title">
                        <div class="customer-directory-head ed-sales-toolbar">
                            <h2 id="customer-directory-title">Directory</h2>
                            <label class="ed-sales-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><span class="ed-sr admin-sr-only">Search</span><input type="search" data-profile-search placeholder="Name, phone, product, channel"></label>
                            <label class="ed-sales-filter"><span>Segment</span><select data-profile-segment-filter><option value="">All</option><option value="new">New</option><option value="returning">Returning</option><option value="loyal">Loyal</option><option value="champion">Champion</option></select></label>
                            <label class="ed-sales-filter"><span>Channel</span><select data-profile-channel-filter><option value="">All</option></select></label>
                            <button type="button" class="ed-sales-filter ed-sales-toggle-filter customer-repeat-toggle" aria-pressed="false" data-profile-repeat-only title="Only customers with 2 or more orders"><span>Repeat only</span><b data-profile-repeat-value>Off</b></button>
                            <button type="button" class="ed-btn ed-sales-export" data-profile-export title="Download every customer that matches these filters" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m0 0-4-4m4 4 4-4M5 19h14"/></svg><span>Export CSV</span></button>
                        </div>
                        <div class="customer-profile-table-wrap">
                            <table class="customer-profile-table">
                                <thead><tr><th>Customer</th><th>Profile</th><th class="is-num">Orders</th><th class="is-num">Revenue</th><th class="is-num">AOV</th><th>Channels</th><th>Favourite product</th><th>Last order</th></tr></thead>
                                <tbody data-profile-table>
                                    <?php for ($row = 0; $row < 6; $row++): ?>
                                    <tr class="ed-sales-skeleton-row" aria-hidden="true"><td colspan="8"><span class="ed-skel"></span></td></tr>
                                    <?php endfor; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="ed-sales-foot">
                            <span data-profile-page-status></span>
                            <span class="ed-sales-pager">
                                <button type="button" class="ed-sales-page-btn" data-profile-previous aria-label="Previous page" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
                                <span data-profile-page>1 / 1</span>
                                <button type="button" class="ed-sales-page-btn" data-profile-next aria-label="Next page" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
                            </span>
                        </div>
                    </section>

                </main>
            </div>
        </div>
    </div>
    <?php render_admin_notification_drawer(); ?>
    <script src="../admin-chrome.js?v=<?php echo urlencode((string) @filemtime(dirname(__DIR__) . '/admin-chrome.js')); ?>"></script>
    <script src="./customer-profiles.js?v=<?php echo urlencode($pageJsVersion ?: '1'); ?>"></script>
</body>
</html>
