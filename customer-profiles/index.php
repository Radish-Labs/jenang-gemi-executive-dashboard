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
                        <div class="customer-profiles-toolbar" aria-label="Customer profile data status">
                            <span class="customer-profiles-freshness" data-profile-freshness-wrap><strong data-profile-freshness role="status">Loading order history…</strong></span>
                            <button type="button" class="ed-frame-btn" data-profile-refresh><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.3 5.7M20 5v6h-6"/></svg>Refresh</button>
                        </div>
                        <?php render_admin_topbar_action_buttons('customers'); ?>
                    </div>
                </header>

                <main class="customer-profiles-layout">
                    <section class="customer-kpi-grid ed-kpis" aria-label="Repeat customer metrics">
                        <article class="ed-kpi"><span class="ed-kpi-label">Profiled customers</span><strong class="ed-kpi-value" data-profile-kpi="customers">—</strong><small class="ed-kpi-meta">With a usable identity</small></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Repeat customers</span><strong class="ed-kpi-value" data-profile-kpi="repeat_customers">—</strong><small class="ed-kpi-meta">2 or more recorded orders</small></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Repeat rate</span><strong class="ed-kpi-value" data-profile-kpi="repeat_rate">—</strong><small class="ed-kpi-meta">Repeat ÷ profiled customers</small></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Repeat revenue share</span><strong class="ed-kpi-value" data-profile-kpi="repeat_revenue_share">—</strong><small class="ed-kpi-meta">Revenue from returning customers</small></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Cross-channel</span><strong class="ed-kpi-value" data-profile-kpi="cross_channel_customers">—</strong><small class="ed-kpi-meta">Active in 2 or more channels</small></article>
                    </section>

                    <section class="customer-profile-grid ed-sales-customers-row">
                        <article class="customer-profile-panel customer-segment-panel ed-sales-card">
                            <div class="ed-sales-card-head"><div><h2>Customer segments</h2><p>By number of recorded orders</p></div></div>
                            <div class="customer-segment-list" data-profile-segments><span class="ed-skel ed-sales-skel-block"></span></div>
                        </article>
                        <article class="customer-profile-panel customer-channel-panel ed-sales-card">
                            <div class="ed-sales-card-head"><div><h2>Where customers come back</h2><p>Share of orders, with repeat customers and revenue</p></div></div>
                            <div class="customer-channel-list" data-profile-channels><span class="ed-skel ed-sales-skel-block"></span></div>
                        </article>
                        <article class="customer-profile-panel customer-trend-panel ed-sales-card">
                            <div class="ed-sales-card-head">
                                <div><h2>New and returning buyers</h2><p>Marketplace orders each month from first-time and returning buyers</p></div>
                                <div class="ed-sales-legend" aria-hidden="true"><span><i class="is-new"></i>New</span><span><i class="is-repeat"></i>Returning</span></div>
                            </div>
                            <div class="customer-trend-chart" data-profile-trend><span class="ed-skel ed-sales-skel-block"></span></div>
                        </article>
                    </section>

                    <section class="customer-profile-panel customer-directory-panel ed-sales-table-card" aria-labelledby="customer-directory-title">
                        <div class="customer-directory-head ed-sales-toolbar">
                            <div class="ed-sales-toolbar-title"><h2 id="customer-directory-title">Directory</h2><p data-profile-table-status>Loading profiles from all recorded channels…</p></div>
                            <label class="ed-sales-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><span class="ed-sr admin-sr-only">Search</span><input type="search" data-profile-search placeholder="Name, phone, product, channel"></label>
                            <label class="ed-sales-filter"><span>Segment</span><select data-profile-segment-filter><option value="">All</option><option value="new">New</option><option value="returning">Returning</option><option value="loyal">Loyal</option><option value="champion">Champion</option></select></label>
                            <label class="ed-sales-filter"><span>Channel</span><select data-profile-channel-filter><option value="">All</option></select></label>
                            <label class="ed-sales-switch-filter customer-repeat-toggle"><span>Repeat only</span><input type="checkbox" role="switch" data-profile-repeat-only></label>
                            <button type="button" class="ed-btn ed-sales-export" data-profile-export title="Download every customer that matches these filters" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m0 0-4-4m4 4 4-4M5 19h14"/></svg><span>Export CSV</span></button>
                        </div>
                        <div class="customer-profile-table-wrap">
                            <table class="customer-profile-table">
                                <thead><tr><th>Customer</th><th>Profile</th><th class="is-num">Orders</th><th class="is-num">Lifetime revenue</th><th class="is-num">AOV</th><th>Channels</th><th>Favourite product</th><th>Last order</th></tr></thead>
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

                    <section class="customer-definition-note ed-sales-note">
                        <i aria-hidden="true"></i>
                        <p><strong>How matching works.</strong> <span data-profile-definition>Phone number links customers across channels. Without a phone, a name or marketplace username only links orders inside the same channel to avoid false matches.</span> All recorded order history from Shopee, TikTok, website, WhatsApp and walk-in is included. <span data-profile-unattributed></span></p>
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
