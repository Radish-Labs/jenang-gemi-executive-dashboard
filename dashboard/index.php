<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

function jg_dashboard_post_login_location(): string
{
    $view = strtolower(trim((string) ($_GET['view'] ?? '')));
    $result = strtolower(trim((string) ($_GET['shopee_auth'] ?? '')));
    if ($view !== 'settings' || !in_array($result, ['success', 'failed'], true)) {
        return './';
    }

    $params = ['view' => 'settings', 'shopee_auth' => $result];
    $account = strtolower(trim((string) ($_GET['account'] ?? '')));
    if (in_array($account, ['jenang-gemi-shopee', 'zero-shopee', 'zfit-shopee'], true)) {
        $params['account'] = $account;
    }
    $reason = strtolower(trim((string) ($_GET['reason'] ?? '')));
    if (preg_match('/^[a-z0-9_-]{1,80}$/D', $reason) === 1) {
        $params['reason'] = $reason;
    }

    return './?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

$hasError = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCode = (string) ($_POST['admin_code'] ?? '');
    if (jg_admin_attempt_login($submittedCode)) {
        header('Location: ' . jg_dashboard_post_login_location());
        exit;
    }
    $hasError = true;
}

$isAuthenticated = jg_admin_is_authenticated();
$marketplaceAuthCsrf = $isAuthenticated ? jg_admin_csrf_token() : '';
if ($isAuthenticated) {
    $requestedView = strtolower(trim((string) ($_GET['view'] ?? 'overview')));
    if (in_array($requestedView, ['accounting', 'cash-control', 'cash_control'], true)) {
        header('Location: ../profit-loss/', true, 302);
        exit;
    }
    if (in_array($requestedView, ['profit-loss', 'profit_loss', 'p&l'], true)) {
        header('Location: ../profit-and-loss/', true, 302);
        exit;
    }
}
$isAdView = $isAuthenticated && in_array($requestedView ?? '', ['ad-view', 'ads', 'ad_view', 'shopee-ads'], true);
$sidebarSection = match (true) {
    in_array($requestedView ?? '', ['inventory', 'inventory_recap', 'inventory-recap', 'purchase', 'purchase_order', 'purchase-order', 'po-history', 'po-detail'], true) => 'inventory-recap',
    in_array($requestedView ?? '', ['website', 'site', 'home', 'campaign', 'campaigns', 'landing', 'landing-pages'], true) => 'website',
    default => 'home',
};
$dashboardBuildVersion = 'exec4.0.0';
$adminCssVersion = $dashboardBuildVersion . '-' . (string) @filemtime(dirname(__DIR__) . '/admin.css');
$adminJsVersion = $dashboardBuildVersion . '-' . (string) @filemtime(dirname(__DIR__) . '/admin.js');
$storeOpsJsVersion = $dashboardBuildVersion . '-' . (string) @filemtime(dirname(__DIR__) . '/store-ops.js');
$shipmentScheduleJsVersion = $dashboardBuildVersion . '-' . (string) @filemtime(dirname(__DIR__) . '/shipment-schedule.js');
$shipmentArrangementCssVersion = $dashboardBuildVersion . '-' . (string) @filemtime(dirname(__DIR__) . '/shipment-arrangement.css');
$shipmentArrangementJsVersion = $dashboardBuildVersion . '-' . (string) @filemtime(dirname(__DIR__) . '/shipment-arrangement.js');
?>
<!DOCTYPE html>
<html lang="id" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <?php ed4_head(['ad-monitor.css', 'zero-catalog-editor.css', 'shipment-arrangement.css']); ?>
    <title><?php echo $isAdView ? 'AD VIEW' : 'Executive Dashboard'; ?></title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons(admin_dashboard_view_favicon_key()); ?>
</head>
<body class="admin-body<?php echo $isAuthenticated ? ' is-dashboard is-loading is-executive-dashboard' : ' is-login'; ?>">
<div class="admin-build-badge" aria-label="Dashboard build version">
    Build <?php echo htmlspecialchars($dashboardBuildVersion, ENT_QUOTES); ?>
</div>
<?php if (!$isAuthenticated): ?>
    <main class="admin-login-shell ed-signin">
        <canvas class="ed-signin-field" data-ed-signin-field aria-hidden="true"></canvas>
        <section class="ed-signin-card">
            <div class="ed-signin-intro">
                <span class="ed-signin-mark" aria-hidden="true"><img class="ed-mark-on-dark" src="/assets/admin-icons/executive-dashboard-favicon-dark.svg" alt="" width="26" height="26"><img class="ed-mark-on-light" src="/assets/admin-icons/executive-dashboard-favicon-light.svg" alt="" width="26" height="26"></span>
                <div>
                    <h1>Executive<br>Dashboard</h1>
                    <p>Sales, stock, money and growth for Jenang Gemi and ZERO.</p>
                </div>
                <a class="ed-signin-back" href="/"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>Launch Pad</a>
            </div>
            <form method="post" class="admin-login-form ed-signin-form" autocomplete="on">
                <h2>Sign in</h2>
                <label class="ed-signin-label" for="username">Account</label>
                <input id="username" name="username" type="text" autocomplete="username" value="Executive Admin" readonly>
                <label class="ed-signin-label" for="admin_code">Security code</label>
                <span class="ed-signin-code<?php echo $hasError ? ' is-invalid' : ''; ?>">
                    <input id="admin_code" name="admin_code" type="password" inputmode="numeric" pattern="[0-9]*" maxlength="6" placeholder="6 digits" autocomplete="current-password" required autofocus<?php echo $hasError ? ' aria-invalid="true" aria-describedby="admin-code-error"' : ''; ?>>
                    <button type="button" class="ed-signin-eye" data-ed-signin-eye aria-label="Show code" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.5 6.5-9.5 6.5S2.5 12 2.5 12zM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z"/></svg></button>
                </span>
                <p class="admin-login-error" id="admin-code-error" role="alert"><?php echo $hasError ? 'That security code is not right.' : ''; ?></p>
                <button type="submit" class="admin-primary-btn">Sign in</button>
            </form>
        </section>
        <span class="ed-signin-build">Build <?php echo htmlspecialchars($dashboardBuildVersion, ENT_QUOTES); ?></span>
        <script type="module" src="/ed4/signin.js?v=<?php echo urlencode(ed4_version('ed4/signin.js')); ?>"></script>
    </main>
<?php else: ?>
    <div class="admin-rotate-screen" aria-hidden="true">
        <div class="admin-rotate-card">
            <span class="admin-chip">Landscape Recommended</span>
            <h2>Putar ponsel ke samping</h2>
            <p>Dashboard ini dibuat untuk tampilan lebar agar grafik dan tabel tetap terbaca penuh.</p>
        </div>
    </div>
    <div class="admin-loader" data-admin-loader aria-live="polite">
        <div class="admin-loader-panel">
            <span class="admin-chip">Preparing Dashboard</span>
            <h2>Loading executive overview</h2>
            <p>Fetching analytics, rendering charts, and preparing the full interface before reveal.</p>
            <div class="admin-loader-worm" aria-hidden="true">
                <span></span>
                <span></span>
                <span></span>
                <span></span>
                <span></span>
            </div>
            <div class="admin-loader-bar">
                <span class="admin-loader-progress" data-admin-loader-progress></span>
            </div>
            <strong class="admin-loader-label" data-admin-loader-label>Initializing...</strong>
        </div>
    </div>
    <div class="admin-app admin-app-suite" data-admin-dashboard data-analytics-endpoint="../api/analytics/" data-live-endpoint="../api/live/" data-settings-endpoint="../api/settings/" data-sales-endpoint="../api/sales/" data-orders-endpoint="../api/orders/" data-customer-profiles-endpoint="../api/customer-profiles/?summary=1" data-wallet-endpoint="../api/wallet/" data-inventory-recap-endpoint="../api/inventory-recap/" data-ads-endpoint="../api/ads/" data-sku-catalog-endpoint="../api/sales/?action=sku_catalog" data-context-endpoint="../api/context/" data-zero-store-endpoint="../api/zero-store/" data-jenang-gemi-store-endpoint="../api/jenang-gemi-store/" data-website-orders-endpoint="../api/website-orders/" data-hard-set-endpoint="../api/hard-set/" data-daily-columns-endpoint="../api/daily-columns/" data-marketplace-auth-endpoint="../api/marketplace-auth/" data-marketplace-auth-csrf="<?php echo htmlspecialchars($marketplaceAuthCsrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" data-province-map-url="../assets/data/indonesia-38-provinces.geojson">
        <div class="admin-backdrop admin-backdrop-a"></div>
        <div class="admin-backdrop admin-backdrop-b"></div>
        <div class="admin-shell">
	            <?php render_admin_sidebar($sidebarSection); ?>

            <div class="admin-shell-main">
                <header class="admin-topbar">
                    <div class="admin-topbar-left">
                        <div class="admin-topbar-brand">
                            <h1 data-dashboard-title><?php echo $isAdView ? 'AD VIEW' : 'Executive Dashboard'; ?></h1>
                        </div>
                    </div>
                    <div class="admin-topbar-actions">
                        <div class="ed-view-actions" data-ed-view-actions="overview">
                            <span class="ed-live admin-live-pill" data-overview-freshness="checking" title="Live: changes arrive as they happen"><i class="admin-live-dot" aria-hidden="true"></i><span data-overview-freshness-label>Updating</span><span class="ed-live-clock" data-overview-clock aria-hidden="true"></span><small class="ed-sr" data-overview-last-updated>Updated after marketplace sync</small></span>
                            <label class="ed-year" data-overview-year-controls><span class="ed-sr">Year</span><select class="admin-overview-year-select" data-overview-year-select aria-label="Select sales year" disabled><option>Loading...</option></select></label>
                            <button type="button" class="ed-frame-btn" data-sales-recap-toggle aria-expanded="false">Sales recap</button>
                            <button type="button" class="ed-frame-btn is-icon" data-overview-refresh aria-label="Refresh dashboard view" title="Refresh view"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.34 5.66"/><path d="M20 4v7h-7"/></svg><span class="ed-sr" data-overview-refresh-label>Refresh view</span></button>
                        </div>
                        <div class="ed-view-actions" data-ed-view-actions="daily">
                            <span class="ed-live" data-daily-live data-overview-freshness="checking" title="Live: changes arrive as they happen"><i aria-hidden="true"></i><span data-live-label>Updating</span><span class="ed-live-clock" data-daily-clock></span></span>
                            <label class="ed-year ed-month" title="Opens on the current month in your timezone"><span class="ed-sr">Month</span><svg class="ed-month-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 5.5h12a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7.5a2 2 0 0 1 2-2zM4 10h16M8.5 3.5v4M15.5 3.5v4"/></svg><input type="month" data-daily-month><span class="ed-month-label" data-daily-month-label aria-hidden="true"></span><svg class="ed-month-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4"/></svg></label>
                            <button type="button" class="ed-frame-btn daily-export-btn" data-daily-export disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v11"/><path d="m7 10 5 5 5-5"/><path d="M5 19h14"/></svg><span>Export PDF</span></button>
                        </div>
                        <div class="ed-view-actions" data-ed-view-actions="orders">
                            <span class="ed-live" data-orders-live data-overview-freshness="checking" title="Live: new orders arrive as the marketplaces report them"><i aria-hidden="true"></i><span data-live-label>Updating</span><span class="ed-live-clock"></span></span>
                            <button type="button" class="ed-frame-btn admin-orders-ops-btn" data-view-switch="store-ops">Store operations</button>
                            <button type="button" class="ed-frame-btn admin-orders-arrangement-btn" data-view-switch="shipment-arrangement">Shipments</button>
                        </div>
                        <div class="ed-view-actions" data-ed-view-actions="wallet">
                            <span class="ed-live" data-wallet-live data-overview-freshness="checking" title="Live: wallets refresh as the marketplaces report"><i aria-hidden="true"></i><span data-live-label>Updating</span><span class="ed-live-clock" data-wallet-clock></span></span>
                            <button type="button" class="ed-frame-btn admin-wallet-backtrack" data-wallet-backtrack>Backtrack</button>
                            <button type="button" class="ed-frame-btn admin-wallet-backtrack admin-wallet-refresh" data-wallet-refresh><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12a7 7 0 1 1-2-4.9M19 5v3.5h-3.5"/></svg><span data-wallet-refresh-label>Hard refresh</span></button>
                        </div>
                        <div class="ed-view-actions admin-inventory-global-actions" data-ed-view-actions="inventory-recap">
	                                <button type="button" class="ed-frame-btn admin-inventory-overflow-action" data-view-switch="purchase-order" data-purchase-mode-open="overflow">Buy overflow</button>
	                                <button type="button" class="ed-frame-btn is-light admin-inventory-order-action" data-view-switch="purchase-order" data-purchase-mode-open="reorder">Order low stock</button>
	                            </div>
	                        <div class="ed-view-actions" data-ed-view-actions="store-ops">
                            <span class="ed-live" data-store-ops-live data-overview-freshness="checking" title="Live: refreshes every 30 seconds"><i aria-hidden="true"></i><span data-live-label>Updating</span><span class="ed-live-clock"></span></span>
                            <button type="button" class="ed-frame-btn" data-view-switch="shipment-arrangement">Shipments</button>
                            <button type="button" class="ed-frame-btn" data-store-ops-refresh><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12a7 7 0 1 1-2-4.9M19 5v3.5h-3.5"/></svg>Refresh</button>
                        </div>
                        <div class="ed-view-actions" data-ed-view-actions="shipment-arrangement">
                            <span class="ed-live" data-arrangement-live data-overview-freshness="checking" title="Live: shipments refresh every minute"><i aria-hidden="true"></i><span data-live-label>Updating</span><span class="ed-live-clock"></span></span>
                            <button type="button" class="ed-frame-btn" data-view-switch="orders" data-arrangement-schedule-action>All orders</button>
                            <button type="button" class="ed-frame-btn" data-arrangement-refresh data-arrangement-schedule-action><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12a7 7 0 1 1-2-4.9M19 5v3.5h-3.5"/></svg>Refresh</button>
                        </div>
                        <div class="ed-view-actions" data-ed-view-actions="purchase-order">
	                            <button type="button" class="ed-frame-btn" data-view-switch="po-history">Purchase history</button>
	                        </div>
	                        <div class="ed-view-actions" data-ed-view-actions="po-history">
	                            <a class="ed-frame-btn" href="../product-purchases/">Purchases by product</a>
	                            <button type="button" class="ed-frame-btn is-light" data-view-switch="purchase-order" data-purchase-mode-open="reorder"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg>New purchase</button>
	                        </div>
	                        <div class="ed-view-actions" data-ed-view-actions="po-detail">
	                            <span class="ed-pill ed-po-topbar-status" data-po-detail-tag hidden></span>
	                            <button type="button" class="ed-frame-btn" data-po-detail-copy>Copy text</button>
	                            <button type="button" class="ed-frame-btn" data-po-detail-print><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 9V5h10v4M7 17H6a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-1M8 14h8v6H8z"/></svg>Print</button>
	                        </div>
                        <div class="ed-view-actions" data-ed-view-actions="home">
                            <span class="ed-live" data-home-live data-overview-freshness="checking" title="Live: landing-page visits arrive as they happen"><i aria-hidden="true"></i><span data-live-label>Updating</span><span class="ed-live-clock"></span></span>
                            <a class="ed-frame-btn" href="./?view=website" data-view-switch="website">Websites</a>
                        </div>
                        <div class="ed-view-actions" data-ed-view-actions="context">
                            <button type="button" class="ed-frame-btn" data-chart-info="Use Activity &amp; signals when trusted spreadsheet or manual history needs to appear in the executive charts. Pick a period, enter only the values you know, and save. Blank fields leave that metric untouched. Monthly periods replace that month in Revenue by month and the year totals; the May 1–19 daily entries are added up into May. Revenue and gross profit are rupiah amounts; orders and items are whole numbers."><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 5h5v5M19 5l-8 8M17 14v4a1.5 1.5 0 0 1-1.5 1.5H6.5A1.5 1.5 0 0 1 5 18V8.5A1.5 1.5 0 0 1 6.5 7H10"/></svg>How it works</button>
                        </div>
                        <div class="ed-view-actions" data-ed-view-actions="website">
                            <span class="ed-live" data-website-live data-overview-freshness="checking" title="Live: website visits arrive as they happen"><i aria-hidden="true"></i><span data-live-label>Updating</span><span class="ed-live-clock" data-website-live-clock></span></span>
                            <a class="ed-frame-btn" href="https://jenanggemi.com/" target="_blank" rel="noopener noreferrer" data-website-visit><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 5h5v5M19 5l-8 8M17 14v4a1.5 1.5 0 0 1-1.5 1.5H6.5A1.5 1.5 0 0 1 5 18V8.5A1.5 1.5 0 0 1 6.5 7H10"/></svg>View website</a>
                            <a class="ed-frame-btn" href="./?view=hard-set" data-dashboard-view-link="hard-set">Order activation</a>
                        </div>
                        <div class="ed-view-actions" data-ed-view-actions="hard-set">
                            <span class="ed-title-tag" data-hard-set-tag><i aria-hidden="true"></i><span>Off</span></span>
                        </div>
                        <div class="ed-view-actions" data-ed-view-actions="ad-view">
                            <label class="ed-year"><span class="ed-sr">Account</span><select data-ad-view-account><option value="all">All Shopee accounts</option><option value="jenang-gemi-shopee">Jenang Gemi</option><option value="zero-shopee">ZERO</option><option value="zfit-shopee">ZFIT</option></select></label>
<span class="ed-live admin-ad-view-sync-status" data-ad-view-live data-overview-freshness="checking"><i aria-hidden="true"></i><span data-live-label>Updating</span><span class="ed-live-clock" data-ad-view-clock></span><span class="ed-sr" data-ad-view-status>Waiting for first load</span></span>
                        <button type="button" class="ed-frame-btn" data-ad-view-sync><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12a7 7 0 0 1 12-4.9M19 12a7 7 0 0 1-12 4.9M17 3.5v3.6h-3.6M7 20.5v-3.6h3.6"/></svg><span>Sync ads</span></button>
                        </div>
                        <div class="admin-search-shell admin-search-shell-topbar" data-dashboard-search-shell>
                            <div class="admin-search-surface" aria-hidden="true">
                                <div class="admin-search-surface-glow"></div>
                                <div class="admin-search-topline"></div>
                            </div>
                            <div class="admin-search-sweep" aria-hidden="true"></div>
                            <button type="button" class="admin-search-icon-button" data-dashboard-search-open aria-label="Open dashboard search" aria-expanded="false">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m16 16 4.5 4.5"/></svg>
                            </button>
                            <form class="admin-search-form" data-dashboard-search-form role="search" aria-label="Search Executive Dashboard">
                                <input type="search" class="admin-search-input" data-dashboard-search-input placeholder="Search" autocomplete="off">
                            </form>
                            <button type="button" class="admin-search-close-button" data-dashboard-search-close aria-label="Close dashboard search">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                            </button>
                            <div class="admin-search-focus-ring" aria-hidden="true"></div>
                            <div class="admin-search-results" data-dashboard-search-results hidden></div>
                        </div>
                        <button type="button" class="admin-notification-button" data-billing-notification-toggle data-billing-endpoint="/api/partner-billing/" aria-label="Open notifications" aria-expanded="false">
                            <span class="admin-notification-button-icon">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
                                <span data-billing-notification-count hidden>0</span>
                            </span>
                            <span class="admin-notification-button-copy"><strong>Notifications</strong><small data-billing-notification-summary>No notifications</small></span>
                        </button>
                        <?php render_admin_theme_button(); ?>
                    </div>
                </header>

                <main class="admin-layout">
                    <section class="admin-view is-active" data-view-panel="overview">
                <section class="ad-monitor" data-ad-monitor data-endpoint="../api/ad-monitor/" data-csrf="<?php echo htmlspecialchars($marketplaceAuthCsrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" aria-labelledby="ad-monitor-title">
                    <div data-monitor-compact hidden><button type="button" class="admin-ghost-btn" data-monitor-reopen aria-expanded="false" aria-controls="ad-monitor-body">Show Shopee ad status</button><span class="ad-monitor-dismissed-note">Hidden in this browser · monitoring stays on</span></div>
                    <div id="ad-monitor-body" data-monitor-body>
                    <div class="ad-monitor-header" role="status"><i class="ad-monitor-dot" aria-hidden="true"></i><h2 id="ad-monitor-title" aria-live="polite"><strong data-monitor-summary>Checking Shopee ad status…</strong> <span data-monitor-detail></span></h2><div class="ad-monitor-header-actions"><button type="button" class="ad-monitor-review" data-monitor-review aria-expanded="false" aria-controls="ad-monitor-review">Review ads</button><button type="button" class="ad-monitor-reload" data-monitor-refresh>Reload status</button><button type="button" class="ad-monitor-close" data-monitor-close aria-label="Hide in this browser" title="Hide in this browser · monitoring stays on"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div></div>
                    <div class="ad-monitor-review-panel" id="ad-monitor-review" data-monitor-review-panel hidden>
                    <p data-monitor-error hidden></p>
                    <ul data-monitor-account-status class="ad-monitor-account-status-list" aria-label="Monitoring status by account"></ul>
                    <div data-monitor-details></div>
                    <p class="ad-monitor-note">Pause alerts watch ads previously seen running or selected as expected running. Reload reads saved observations; it does not start a Shopee sync. Coverage: product-level ads returned by Shopee; Shop GMV Max coverage is not yet verified.</p>
                    <p class="ad-monitor-links"><a href="./?view=ad-view" data-dashboard-view-link="ad-view">Open Shopee ads</a><a href="https://seller.shopee.co.id/" target="_blank" rel="noopener noreferrer">Open Shopee Seller Centre</a><span>This dashboard does not resume ads.</span></p>
                    </div>
                    </div>
                </section>
                <div class="ed-kpis" data-ed-overview-kpis>
                    <a class="ed-kpi" href="#sales-recap" data-sales-recap-toggle-proxy><span class="ed-kpi-label">Revenue, year to date</span><strong class="ed-kpi-value" data-overview-summary-sales>Rp 0</strong><span class="ed-kpi-meta"><span class="ed-kpi-tone" data-ed-kpi-tone="revenue"></span><span data-ed-kpi-meta="revenue">Seller-received revenue</span><svg class="ed-kpi-spark" data-ed-kpi-spark="revenue" viewBox="0 0 86 30" aria-hidden="true"></svg></span></a>
                    <a class="ed-kpi" href="../profit-and-loss/"><span class="ed-kpi-label">Gross profit</span><strong class="ed-kpi-value" data-overview-summary-aov>Rp 0</strong><span class="ed-kpi-meta"><span data-ed-kpi-meta="gross_profit">After product cost</span><svg class="ed-kpi-spark" data-ed-kpi-spark="gross_profit" viewBox="0 0 86 30" aria-hidden="true"></svg></span></a>
                    <a class="ed-kpi" href="./?view=orders" data-dashboard-view-link="orders"><span class="ed-kpi-label">Orders</span><strong class="ed-kpi-value" data-overview-summary-best-month>0</strong><span class="ed-kpi-meta"><span data-overview-summary-best-month-meta>0 items</span><svg class="ed-kpi-spark" data-ed-kpi-spark="orders" viewBox="0 0 86 30" aria-hidden="true"></svg></span></a>
                    <a class="ed-kpi" href="./?view=wallet" data-dashboard-view-link="wallet"><span class="ed-kpi-label">Marketplace fees</span><strong class="ed-kpi-value" data-overview-summary-orders>Rp 0</strong><span class="ed-kpi-meta"><span data-ed-kpi-meta="fees">Platform deductions</span><svg class="ed-kpi-spark" data-ed-kpi-spark="fees" viewBox="0 0 86 30" aria-hidden="true"></svg></span></a>
                </div>

                <!-- PhoneOverview board: below 768px the overview has its own layout. The period tabs drive the
                     tiles, where the sales came from and the top products; the revenue and syrup flavour
                     cards further down are shared with the desktop layout. -->
                <div class="ed-ph-periods admin-sliding-chart-toggle" data-sliding-chart-toggle data-ph-periods role="group" aria-label="Period">
                    <button type="button" class="admin-toggle-pill is-active" data-ph-period="today">Today</button>
                    <button type="button" class="admin-toggle-pill" data-ph-period="month">This month</button>
                    <button type="button" class="admin-toggle-pill" data-ph-period="year">This year</button>
                </div>
                <div class="ed-ph-kpis" data-ph-kpis aria-live="polite">
                    <div class="ed-ph-kpi"><span>Revenue</span><strong data-ph-kpi="revenue">—</strong><small data-ph-kpi-meta="revenue"></small></div>
                    <div class="ed-ph-kpi"><span>Orders</span><strong data-ph-kpi="orders">—</strong><small data-ph-kpi-meta="orders"></small></div>
                    <div class="ed-ph-kpi"><span>Gross profit</span><strong data-ph-kpi="gross_profit">—</strong><small data-ph-kpi-meta="gross_profit"></small></div>
                    <div class="ed-ph-kpi"><span>Direct orders</span><strong data-ph-kpi="direct">—</strong><small data-ph-kpi-meta="direct"></small></div>
                </div>
                <section class="ed-ph-card ed-ph-sources" aria-labelledby="ph-sources-title">
                    <div class="ed-ph-head"><h2 id="ph-sources-title" data-ph-sources-title>Where today’s sales came from</h2><span data-ph-sources-total></span></div>
                    <div class="ed-ph-share" data-ph-sources-bar role="img" aria-label="Share by account"></div>
                    <div class="ed-ph-sources-list" data-ph-sources-list><p class="ed-ph-empty">Loading today’s sales…</p></div>
                </section>
                <section class="ed-ph-card ed-ph-top" aria-labelledby="ph-top-title">
                    <h2 id="ph-top-title" data-ph-top-title>Top products today</h2>
                    <p class="ed-ph-sub">Units</p>
                    <div class="ed-ph-rank" data-ph-top-list><p class="ed-ph-empty">Loading products…</p></div>
                </section>

                <dialog class="ed-recap ed-plain" data-sales-recap aria-labelledby="sales-recap-title">
                    <div class="ed-recap-head">
                        <div class="ed-recap-copy">
                            <h2 id="sales-recap-title" data-sales-recap-title>Sales recap</h2>
                            <p data-sales-recap-meta>Waiting for sales data</p>
                        </div>
                        <button type="button" class="ed-recap-btn" data-sales-recap-copy disabled>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 9h10v11H9zM5 15V4h10"/></svg><span data-sales-recap-label>Copy</span>
                        </button>
                        <button type="button" class="ed-recap-btn" data-sales-recap-download disabled>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7.5 10.5 12 15l4.5-4.5M5 19.5h14"/></svg><span data-sales-recap-label>Download CSV</span>
                        </button>
                        <button type="button" class="ed-recap-close" data-sales-recap-close aria-label="Close sales recap">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                        </button>
                    </div>
                    <div class="ed-recap-scroll">
                        <table class="ed-recap-table">
                            <thead data-sales-recap-head>
                                <tr><th scope="col">Metric</th><th scope="col" class="is-total">Total</th></tr>
                            </thead>
                            <tbody data-sales-recap-body>
                                <tr><td colspan="2" class="admin-empty">Loading the sales recap…</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="ed-recap-foot" data-sales-recap-foot>Copy pastes straight into a spreadsheet.</p>
                </dialog>

                <section class="admin-main-grid ed-overview-grid">
                    <div class="ed-row ed-row-8-4">
                    <article class="admin-panel admin-panel-chart admin-panel-wide admin-overview-primary-chart" data-chart-id="C1">
                        <div class="admin-panel-head">
                            <div>
                                <div class="admin-chart-title-row">
                                    <h3 data-overview-trend-title>Revenue by month</h3>
                                </div>
                                <span class="admin-panel-meta" data-overview-trend-meta>Solid is what came in · dotted is what this month is on pace for</span>
                            </div>
                            <div class="ed-chart-tools">
                            <div class="admin-panel-inline-toggles admin-sliding-chart-toggle" data-overview-metric-controls data-sliding-chart-toggle role="group" aria-label="Revenue chart metric">
                                <button type="button" class="admin-toggle-pill is-active" data-overview-metric="revenue"><span>Revenue</span></button>
                                <button type="button" class="admin-toggle-pill" data-overview-metric="gross_profit"><span>Gross profit</span></button>
                                <button type="button" class="admin-toggle-pill" data-overview-metric="orders"><span>Orders</span></button>
                                <button type="button" class="admin-toggle-pill" data-overview-metric="item_count"><span>Items</span></button>
                            </div>
                            <div class="admin-chart-range-control" data-overview-range-shell>
                                <button type="button" class="admin-chart-icon-btn" aria-label="Select custom chart date range" data-overview-range-toggle><span class="admin-chart-icon-calendar" aria-hidden="true"></span></button>
                                <button type="button" class="admin-chart-icon-btn admin-chart-reset-btn" aria-label="Reset custom chart date range" data-overview-range-reset hidden><span class="admin-chart-icon-restart" aria-hidden="true"></span></button>
                                <div class="admin-chart-range-popover" data-overview-range-popover hidden>
                                    <div class="admin-range-calendar">
                                        <div class="admin-range-calendar-head">
                                            <button type="button" class="admin-range-nav" aria-label="Previous month" data-overview-range-prev></button>
                                            <strong data-overview-range-month></strong>
                                            <button type="button" class="admin-range-nav admin-range-nav-next" aria-label="Next month" data-overview-range-next></button>
                                        </div>
                                        <div class="admin-range-weekdays" aria-hidden="true">
                                            <span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span><span>Su</span>
                                        </div>
                                        <div class="admin-range-grid" data-overview-range-grid></div>
                                    </div>
                                </div>
                            </div>
                            </div>
                        </div>
                        <div class="ed-chart-legend" data-overview-trend-legend aria-hidden="true"></div>
                        <div class="admin-chart-surface">
                            <canvas class="admin-chart-canvas admin-chart-canvas-lg" data-overview-trend-chart width="1200" height="300"></canvas>
                        </div>
                    </article>
                    <article class="admin-panel admin-panel-chart admin-overview-hourly-card" data-chart-id="C4">
                        <div class="admin-panel-head">
                            <div>
                                <div class="admin-chart-title-row">
                                    <h3 data-overview-hourly-title>Today by hour</h3>
                                </div>
                                <span class="admin-panel-meta" data-overview-hourly-meta>0 orders so far</span>
                            </div>
                            <div class="admin-panel-inline-toggles admin-sliding-chart-toggle" data-sliding-chart-toggle role="group" aria-label="Hourly chart metric">
                                <button type="button" class="admin-toggle-pill is-active" data-overview-hourly-metric="orders"><span>Orders</span></button>
                                <button type="button" class="admin-toggle-pill" data-overview-hourly-metric="gross_profit"><span>Gross profit</span></button>
                                <button type="button" class="admin-toggle-pill" data-overview-hourly-metric="revenue"><span>Revenue</span></button>
                                <button type="button" class="admin-toggle-pill" data-overview-hourly-metric="item_count"><span>Units</span></button>
                            </div>
                        </div>
                        <div class="ed-chart-legend" aria-hidden="true"><span><i class="is-box" style="background:var(--ed-ink)"></i>Today</span><span><i class="is-box" style="background:var(--ed-ghost)"></i>7-day average</span></div>
                        <div class="admin-chart-surface admin-chart-surface-tight">
                            <canvas class="admin-chart-canvas" data-overview-hourly-chart width="880" height="280"></canvas>
                        </div>
                    </article>
                    </div>
                    <div class="ed-row ed-row-6-3-3">
                    <article class="admin-panel admin-panel-chart admin-panel-wide" data-chart-id="C5">
                        <div class="admin-panel-head">
                            <div>
                                <div class="admin-chart-title-row">
                                    <h3>Units by account</h3>
                                </div>
                                <span class="admin-panel-meta">Monthly units sold, <span data-ed-overview-year>this year</span></span>
                            </div>
                        </div>
                        <div class="ed-chart-legend" data-overview-account-legend aria-hidden="true"></div>
                        <div class="admin-chart-surface">
                            <canvas class="admin-chart-canvas" data-overview-account-stack-chart width="1200" height="300"></canvas>
                        </div>
                    </article>
                    <section class="admin-panel admin-panel-chart admin-customer-lifecycle-card" data-chart-id="CL" data-customer-lifecycle data-customer-profiles-href="../customer-profiles/" aria-labelledby="overview-customers-title">
                        <div class="admin-panel-head">
                            <div>
                                <h3 id="overview-customers-title">Customers</h3>
                                <span class="admin-panel-meta"><span class="ed-mono-ink" data-customer-lifecycle-total>—</span> identified · by order count</span>
                            </div>
                        </div>
                        <div class="admin-customer-lifecycle-chart" data-customer-lifecycle-chart aria-live="polite">
                            <p class="admin-empty">Loading customers…</p>
                        </div>
                        <small class="ed-sr" data-customer-lifecycle-status>Customers grouped by their distinct order count; item rows are collapsed first</small>
                    </section>
                    <section class="admin-panel admin-panel-chart admin-repeat-orders-card" data-chart-id="RO" data-repeat-order-trend aria-labelledby="overview-repeat-title">
                        <div class="admin-panel-head">
                            <div>
                                <h3 id="overview-repeat-title">Repeat orders</h3>
                                <span class="admin-panel-meta">Share from returning customers</span>
                            </div>
                        </div>
                        <div class="admin-repeat-orders-summary">
                            <strong data-repeat-order-current>—</strong>
                            <span data-repeat-order-delta></span>
                        </div>
                        <div class="admin-repeat-orders-bars" data-repeat-order-chart role="img" aria-label="Repeat share by month"></div>
                        <small class="admin-repeat-orders-foot" data-repeat-order-status title="Identified Shopee, TikTok and Tokopedia orders after the buyer’s first recorded marketplace order; partner, website, WhatsApp and walk-in orders are excluded">Shopee, TikTok and Tokopedia orders with a known buyer</small>
                    </section>
                    </div>
                    <div class="ed-row ed-row-3" id="flavor-share">
                    <article class="admin-panel admin-panel-chart admin-flavor-chart-card" data-chart-id="C6">
                        <div class="admin-panel-head">
                            <div>
                                <h3>Syrup flavours</h3>
                                <span class="admin-panel-meta"><span data-overview-flavor-share-label>Share of units</span>, <span data-ed-overview-year>this year</span></span>
                            </div>
                            <div class="admin-panel-inline-toggles admin-sliding-chart-toggle" data-sliding-chart-toggle role="group" aria-label="Syrup flavour chart metric">
                                <button type="button" class="admin-toggle-pill is-active" data-overview-flavor-metric="quantity"><span>Units</span></button>
                                <button type="button" class="admin-toggle-pill" data-overview-flavor-metric="net_revenue"><span>Rp</span></button>
                            </div>
                        </div>
                        <div class="ed-donut">
                        <a class="admin-chart-surface admin-flavor-chart-link" href="./product-flavors/?product=syrup" aria-label="Open the Syrup flavour and size breakdown">
                            <canvas class="admin-chart-canvas" data-overview-syrup-flavor-chart width="272" height="272"></canvas>
                        </a>
                        <div class="admin-expandable-chart-legend" data-overview-chart-legend="syrup" aria-label="Syrup flavour legend"></div>
                        </div>
                    </article>
                    <article class="admin-panel admin-panel-chart admin-flavor-chart-card" data-chart-id="C7">
                        <div class="admin-panel-head">
                            <div>
                                <h3>Drops flavours</h3>
                                <span class="admin-panel-meta"><span data-overview-flavor-share-label>Share of units</span>, <span data-ed-overview-year>this year</span></span>
                            </div>
                            <div class="admin-panel-inline-toggles admin-sliding-chart-toggle" data-sliding-chart-toggle role="group" aria-label="Drops flavour chart metric">
                                <button type="button" class="admin-toggle-pill is-active" data-overview-flavor-metric="quantity"><span>Units</span></button>
                                <button type="button" class="admin-toggle-pill" data-overview-flavor-metric="net_revenue"><span>Rp</span></button>
                            </div>
                        </div>
                        <div class="ed-donut">
                        <a class="admin-chart-surface admin-flavor-chart-link" href="./product-flavors/?product=drops" aria-label="Open the Drops flavour and size breakdown">
                            <canvas class="admin-chart-canvas" data-overview-drops-flavor-chart width="272" height="272"></canvas>
                        </a>
                        <div class="admin-expandable-chart-legend" data-overview-chart-legend="drops" aria-label="Drops flavour legend"></div>
                        </div>
                    </article>
                    <article class="admin-panel admin-panel-chart admin-flavor-chart-card" data-chart-id="C8">
                        <div class="admin-panel-head">
                            <div>
                                <h3>Bubur flavours</h3>
                                <span class="admin-panel-meta"><span data-overview-flavor-share-label>Share of units</span>, <span data-ed-overview-year>this year</span></span>
                            </div>
                            <div class="admin-panel-inline-toggles admin-sliding-chart-toggle" data-sliding-chart-toggle role="group" aria-label="Bubur flavour chart metric">
                                <button type="button" class="admin-toggle-pill is-active" data-overview-flavor-metric="quantity"><span>Units</span></button>
                                <button type="button" class="admin-toggle-pill" data-overview-flavor-metric="net_revenue"><span>Rp</span></button>
                            </div>
                        </div>
                        <div class="ed-donut">
                        <a class="admin-chart-surface admin-flavor-chart-link" href="./product-flavors/?product=bubur" aria-label="Open the Bubur flavour and size breakdown">
                            <canvas class="admin-chart-canvas" data-overview-bubur-flavor-chart width="272" height="272"></canvas>
                        </a>
                        <div class="admin-expandable-chart-legend" data-overview-chart-legend="bubur" aria-label="Bubur flavour legend"></div>
                        </div>
                    </article>
                    </div>
                    <article class="admin-panel admin-panel-chart admin-panel-wide admin-location-heatmap-card" data-chart-id="C12">
                        <div class="admin-panel-head">
                            <div>
                                <h3>Orders by province</h3>
                                <span class="admin-panel-meta" data-overview-location-status>Loading order locations</span>
                            </div>
                            <div class="admin-location-legend" aria-hidden="true">
                                <span>Fewer</span>
                                <i class="admin-location-steps" data-overview-location-steps><b></b><b></b><b></b><b></b><b></b><b></b><b></b></i>
                                <span>More</span>
                            </div>
                        </div>
                        <div class="admin-location-heatmap-shell">
                            <div class="admin-location-map" data-overview-location-map aria-label="Indonesia orders by province heat map"></div>
                            <aside class="admin-location-summary" aria-label="Top provinces by order count">
                                <div class="admin-location-list" data-overview-location-list></div>
                            </aside>
                        </div>
                    </article>
                    <div class="ed-row ed-row-8-4">
                    <article class="admin-panel admin-panel-chart admin-product-mix-card admin-sku-product-card" data-chart-id="C13">
                        <div class="admin-panel-head">
                            <div>
                                <h3>Sales by product</h3>
                                <span class="admin-panel-meta"><span data-overview-product-unit-label>Units</span> per month, <span data-ed-overview-year>this year</span></span>
                            </div>
                            <div class="admin-panel-inline-toggles admin-sliding-chart-toggle" data-sliding-chart-toggle role="group" aria-label="Product chart metric">
                                <button type="button" class="admin-toggle-pill is-active" data-overview-product-metric="quantity"><span>Units</span></button>
                                <button type="button" class="admin-toggle-pill" data-overview-product-metric="net_revenue"><span>Rp</span></button>
                            </div>
                        </div>
                        <div class="admin-expandable-chart-legend ed-chart-legend" data-overview-chart-legend="sku-product" aria-label="Product legend"></div>
                        <div class="admin-chart-surface">
                            <canvas class="admin-chart-canvas" data-overview-product-stack-chart width="760" height="300"></canvas>
                        </div>
                    </article>
                    <article class="admin-panel admin-panel-chart ed-volume-card" data-chart-id="C14">
                        <div class="admin-panel-head">
                            <div>
                                <h3>Volume mix</h3>
                                <span class="admin-panel-meta"><span data-overview-volume-unit-label>Units</span> by size, <span data-ed-overview-year>this year</span></span>
                            </div>
                            <div class="admin-panel-inline-toggles admin-sliding-chart-toggle" data-ed-volume-seg data-sliding-chart-toggle role="group" aria-label="Volume mix product">
                                <button type="button" class="admin-toggle-pill is-active" aria-pressed="true" data-ed-volume="syrup">Syrup</button>
                                <button type="button" class="admin-toggle-pill" aria-pressed="false" data-ed-volume="drops">Drops</button>
                            </div>
                        </div>
                        <div class="ed-donut" data-ed-volume-pane="syrup" aria-label="Syrup volume mix"><span class="ed-sr ed-volume-sizes">550ml, 250ml, 60ml, 50ml</span><div class="admin-chart-surface"><canvas class="admin-chart-canvas" data-overview-syrup-volume-chart width="272" height="272"></canvas></div><div class="admin-expandable-chart-legend" data-overview-chart-legend="volume-syrup" aria-label="Syrup size legend"></div></div>
                        <div class="ed-donut" data-ed-volume-pane="drops" aria-label="Drops volume mix" hidden><span class="ed-sr ed-volume-sizes">30ml, 10ml, 5ml</span><div class="admin-chart-surface"><canvas class="admin-chart-canvas" data-overview-drops-volume-chart width="272" height="272"></canvas></div><div class="admin-expandable-chart-legend" data-overview-chart-legend="volume-drops" aria-label="Drops size legend"></div></div>
                    </article>
                    </div>
                    <article class="admin-panel admin-panel-chart ed-order-volume-card" data-chart-id="C2">
                        <div class="admin-panel-head">
                            <div>
                                <h3>Order volume</h3>
                                <span class="admin-panel-meta" data-overview-volume-meta>Orders per month, <span data-ed-overview-year>this year</span></span>
                            </div>
                            <div class="admin-panel-inline-toggles admin-sliding-chart-toggle" data-sliding-chart-toggle role="group" aria-label="Order volume chart metric">
                                <button type="button" class="admin-toggle-pill is-active" data-overview-volume-metric="orders"><span>Orders</span></button>
                                <button type="button" class="admin-toggle-pill" data-overview-volume-metric="item_count"><span>Items</span></button>
                                <button type="button" class="admin-toggle-pill" data-overview-volume-metric="average_order_value"><span>AOV</span></button>
                            </div>
                        </div>
                        <div class="admin-chart-surface">
                            <canvas class="admin-chart-canvas" data-overview-orders-chart width="880" height="280"></canvas>
                        </div>
                    </article>
                </section>
                    </section>

                    <section class="admin-view admin-context-view" data-view-panel="context">
                        <section class="admin-context-toolbar">
                            <div class="admin-context-intro"><h2>Manual history</h2><p>Enter trusted spreadsheet figures so they appear in the overview charts. Blank fields leave a metric untouched.</p></div>
                            <div class="admin-context-segments admin-sliding-chart-toggle" data-sliding-chart-toggle role="group" aria-label="Context period">
                                <button type="button" class="admin-context-segment admin-toggle-pill is-active" data-context-group="2025">2025</button>
                                <button type="button" class="admin-context-segment admin-toggle-pill" data-context-group="2026-months">2026 Jan–Apr</button>
                                <button type="button" class="admin-context-segment admin-toggle-pill" data-context-group="2026-may">May 1–19</button>
                            </div>
                            <span class="admin-context-status" data-context-status aria-live="polite">Ready</span>
                            <button type="button" class="admin-primary-btn admin-context-save" data-context-save>Save changes</button>
                        </section>
                        <section class="admin-context-workspace">
                            <nav class="admin-context-periods" data-context-periods aria-label="Editable periods"></nav>
                            <article class="admin-context-editor">
                                <div class="admin-context-period-mark">
                                    <strong data-context-period-title>January 2025</strong><span class="admin-context-period-note" data-context-period-note>Replaces this month in the charts</span>
                                </div>
                                <form class="admin-context-form" data-context-form autocomplete="off">
                                    <label class="admin-context-field" title="Money the business actually receives for the period after marketplace deductions, not the customer-paid checkout total">
                                        <span class="admin-context-field-label"><span class="admin-context-field-icon" aria-hidden="true">Rp</span><span class="admin-context-field-name">Revenue</span></span>
                                        <input type="text" inputmode="numeric" data-context-field="revenue" aria-label="Revenue" placeholder="Leave blank to keep"><small class="admin-context-field-help">Seller revenue after marketplace deductions</small>
                                    </label>
                                    <label class="admin-context-field" title="Revenue left after product cost for the same period, before administration, marketing, loan or other operating expenses">
                                        <span class="admin-context-field-label"><span class="admin-context-field-icon" aria-hidden="true">Rp</span><span class="admin-context-field-name">Gross profit</span></span>
                                        <input type="text" inputmode="numeric" data-context-field="gross_profit" aria-label="Gross Profit" placeholder="Leave blank to keep"><small class="admin-context-field-help">Revenue minus product cost</small>
                                    </label>
                                    <label class="admin-context-field" title="Completed orders only: cancelled, unpaid, refunded, returned, rejected, failed, expired or closed orders stay out">
                                        <span class="admin-context-field-label"><span class="admin-context-field-icon" aria-hidden="true">#</span><span class="admin-context-field-name">Orders</span></span>
                                        <input type="text" inputmode="numeric" data-context-field="orders_qty" aria-label="Orders quantity" placeholder="Leave blank to keep"><small class="admin-context-field-help">Count of completed orders</small>
                                    </label>
                                    <label class="admin-context-field" title="Total units inside the completed orders; one order can hold more than one item">
                                        <span class="admin-context-field-label"><span class="admin-context-field-icon" aria-hidden="true">×</span><span class="admin-context-field-name">Items</span></span>
                                        <input type="text" inputmode="numeric" data-context-field="items_qty" aria-label="Items quantity" placeholder="Leave blank to keep"><small class="admin-context-field-help">Units sold</small>
                                    </label>
                                </form>
                                <div class="admin-context-preview">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 18l5-5 3.5 3.5L20 9M15 9h5v5"/></svg>
                                    <span data-context-preview>January 2025 uses these figures in Revenue by month and the year totals.</span>
                                    <a href="./?view=overview" data-dashboard-view-link="overview">See it in the overview</a>
                                </div>
                                <p class="admin-form-error" data-context-error hidden></p>
                            </article>
                        </section>
                    </section>

                    <section class="admin-view admin-view-daily" data-view-panel="daily">
                <section class="daily-sheet-shell ed-daily">
                    <div class="ed-kpis" data-ed-daily-kpis>
                        <div class="ed-kpi"><span class="ed-kpi-label">Today so far</span><strong class="ed-kpi-value" data-ed-daily-today>Rp 0</strong><span class="ed-kpi-meta"><span data-ed-daily-today-meta>No orders yet today</span></span></div>
                        <div class="ed-kpi"><span class="ed-kpi-label">Month to date</span><strong class="ed-kpi-value" data-daily-summary-revenue>Rp 0</strong><span class="ed-kpi-meta"><span data-ed-daily-month-meta>This month</span></span></div>
                        <div class="ed-kpi"><span class="ed-kpi-label">Average per day</span><strong class="ed-kpi-value" data-daily-summary-average>Rp 0</strong><span class="ed-kpi-meta"><span class="ed-kpi-tone" data-ed-daily-average-tone></span><span data-ed-daily-average-meta>Calendar days so far</span></span></div>
                        <div class="ed-kpi"><span class="ed-kpi-label">Items this month</span><strong class="ed-kpi-value" data-daily-summary-qty>0</strong><span class="ed-kpi-meta"><span data-ed-daily-items-meta>Across all accounts</span><span class="ed-sr"><span data-daily-summary-orders>0</span> orders</span></span></div>
                    </div>

                    <article class="admin-panel admin-panel-chart daily-trend-panel">
                        <div class="admin-panel-head">
                            <div>
                                <h3 data-daily-trend-title>Revenue by day</h3>
                                <span class="admin-panel-meta" data-daily-trend-meta>Waiting for Daily data</span>
                            </div>
                            <div class="admin-panel-inline-toggles admin-sliding-chart-toggle daily-trend-toggle" data-daily-metric-controls data-sliding-chart-toggle role="group" aria-label="Daily chart metric">
                                <button type="button" class="admin-toggle-pill is-active" data-daily-metric="revenue"><span>Revenue</span></button>
                                <button type="button" class="admin-toggle-pill" data-daily-metric="qty"><span>Qty</span></button>
                                <button type="button" class="admin-toggle-pill" data-daily-metric="orders"><span>Orders</span></button>
                            </div>
                        </div>
                        <div class="ed-chart-legend" data-daily-trend-legend aria-hidden="true"></div>
                        <div class="admin-chart-surface daily-trend-chart-surface">
                            <canvas class="admin-chart-canvas daily-trend-chart" data-daily-trend-chart width="1200" height="260"></canvas>
                        </div>
                    </article>

                    <article class="admin-panel daily-sheet-panel">
                        <div class="admin-panel-head">
                            <div>
                                <h3>Daily spreadsheet</h3>
                                <span class="admin-panel-meta">Opens on today; click a day to see its orders</span>
                                <span class="ed-sr" data-daily-status aria-live="polite">Loading current month Daily.</span>
                            </div>
                            <a class="admin-ghost-btn" href="./?view=orders" data-dashboard-view-link="orders">Open orders</a>
                        </div>
                    <div class="daily-sheet-scroll" data-daily-sheet-scroll>
                        <table class="daily-sheet-table" data-daily-sheet>
                            <thead data-daily-sheet-head>
                                <tr><th>Day</th><th>Loading Daily.</th></tr>
                            </thead>
                            <tbody data-daily-sheet-body>
                                <tr><td colspan="2" class="admin-empty">Loading Daily.</td></tr>
                            </tbody>
                            <tfoot data-daily-sheet-foot></tfoot>
                        </table>
                    </div>
                    <p class="daily-sheet-foot-line" data-daily-foot-line></p>
                    </article>

                    <div class="admin-panel daily-sheet-footbar">
                        <div class="admin-panel-head"><div><h3>Custom columns</h3><span class="admin-panel-meta">Add your own column per channel, such as wholesale</span></div></div>
                        <form class="daily-platform-form" data-daily-platform-form>
                            <fieldset class="daily-platform-picker">
                                <legend class="ed-sr">Channels for the new column</legend>
                                <div class="daily-platform-options" data-daily-platform-options>
                                    <p class="admin-empty">Loading existing platforms.</p>
                                </div>
                            </fieldset>
                            <label class="daily-column-name-field">
                                <span>Column name</span>
                                <input type="text" data-daily-platform-name name="column_name" placeholder="Wholesale" maxlength="48" required title="The name is added under every selected channel.">
                            </label>
                            <button type="submit" class="admin-primary-btn daily-add-platform-btn" data-daily-platform-add disabled>
                                <span>Add column</span>
                            </button>
                            <p class="daily-platform-feedback" data-daily-platform-feedback hidden aria-live="polite"></p>
                        </form>
                        <div class="daily-platform-list" data-daily-platform-list>
                            <p class="admin-empty">No manual account columns.</p>
                        </div>
                    </div>
                </section>
                    </section>

                    <section class="admin-view admin-orders-view ed-orders" data-view-panel="orders">
                <div class="ed-order-channels" data-ed-order-channels role="group" aria-label="Channel"></div>
                <section class="admin-main-grid">
                    <article class="admin-panel admin-panel-table admin-panel-wide">
                        <div class="admin-panel-head admin-orders-toolbar">
                            <div class="admin-orders-cancellation-quick ed-seg" data-orders-cancellation-quick data-sliding-chart-toggle role="group" aria-label="Cancellation status">
                                <button type="button" class="admin-toggle-pill" data-toggle-order-cancellation="active">Not canceled<span class="ed-stock-count" data-orders-cancellation-count="active"></span></button>
                                <button type="button" class="admin-toggle-pill" data-toggle-order-cancellation="canceled">Canceled<span class="ed-stock-count" data-orders-cancellation-count="canceled"></span></button>
                            </div>
                            <div class="admin-sr-only"><h3>All orders</h3></div>
                            <span class="ed-stock-gap" aria-hidden="true"></span>
                            <div class="admin-orders-actions">
                                <label class="ed-stock-search ed-orders-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><span class="ed-sr">Search loaded orders</span><input type="search" data-orders-search placeholder="Order ID, product, buyer, address" autocomplete="off"></label>
                                <button type="button" class="ed-stock-filter ed-orders-filter-btn" data-orders-date-range aria-haspopup="dialog" aria-expanded="false"><span>Date</span><b data-orders-date-range-label>All time</b><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4"/></svg></button>
                                <label class="ed-stock-filter ed-orders-paid"><span>Paid</span><select data-orders-paid-select aria-label="Filter by payment"><option value="">Any</option><option value="paid">Paid</option><option value="unpaid">Unpaid</option></select></label>
                                <div class="ed-orders-product">
                                    <button type="button" class="ed-stock-filter ed-orders-filter-btn" data-orders-product-filter aria-haspopup="dialog" aria-expanded="false" aria-controls="orders-product-pop"><span>Product</span><b data-orders-product-label>Any</b><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4"/></svg></button>
                                    <div class="ed-orders-product-pop" id="orders-product-pop" role="dialog" aria-label="Filter by company, product or flavour" data-orders-product-pop hidden>
                                        <label class="ed-orders-product-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><span class="ed-sr">Search company, product, flavour or SKU</span><input type="search" data-orders-catalog-search placeholder="Company, product, flavour or SKU" autocomplete="off"></label>
                                        <div class="ed-orders-product-tree" data-orders-company-tree><p class="admin-empty">Loading SKU database.</p></div>
                                        <div class="ed-orders-product-foot"><button type="button" class="ed-orders-tool" data-orders-product-clear>Any product</button><button type="button" class="ed-orders-tool is-primary" data-orders-product-done>Done</button></div>
                                    </div>
                                </div>
                                <button type="button" class="ed-orders-tool admin-orders-load-btn" data-orders-load-more hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 8v4l2.5 1.5M20 12a8 8 0 1 1-2.3-5.7M20 4v3.5h-3.5"/></svg><span data-orders-load-label>Load older</span></button>
                                <button type="button" class="ed-orders-tool admin-orders-export-btn" data-orders-export disabled title="Choose a start and an end date first"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7.5 10.5 12 15l4.5-4.5M5 19.5h14"/></svg><span data-orders-export-label>Export CSV</span></button>
                            </div>
                        </div>
                        <div class="ed-orders-phone" data-orders-phone>
                            <div class="ed-orders-phone-chips" role="group" aria-label="Order filters">
                                <button type="button" class="ed-ochip" data-orders-phone-chip="date" aria-haspopup="dialog"><span data-orders-phone-label="date">All time</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4"/></svg></button>
                                <button type="button" class="ed-ochip" data-orders-phone-chip="account" aria-haspopup="listbox" aria-expanded="false"><span data-orders-phone-label="account">All accounts</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4"/></svg></button>
                                <button type="button" class="ed-ochip" data-orders-phone-chip="status" aria-haspopup="listbox" aria-expanded="false"><span data-orders-phone-label="status">Any status</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4"/></svg></button>
                                <button type="button" class="ed-ochip" data-orders-phone-chip="paid" aria-pressed="false">Paid</button>
                                <button type="button" class="ed-ochip" data-orders-phone-chip="unpaid" aria-pressed="false">Unpaid</button>
                            </div>
                            <div class="ed-orders-phone-menu" role="listbox" data-orders-phone-menu hidden></div>
                            <p class="ed-orders-phone-sum"><span data-orders-phone-summary>Loading orders</span><span>Newest first</span></p>
                        </div>
                        <div class="admin-table-wrap admin-orders-table-wrap" data-orders-scroll>
                            <table class="admin-table admin-orders-table">
                                <thead>
                                    <tr>
                                        <th aria-sort="descending"><button type="button" class="ed-th" data-orders-sort="time">Time<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th aria-sort="none"><button type="button" class="ed-th" data-orders-sort="id">Order ID<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th aria-sort="none"><button type="button" class="ed-th" data-orders-sort="channel">Channel<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th aria-sort="none"><button type="button" class="ed-th" data-orders-sort="product">Product<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th class="is-num" aria-sort="none"><button type="button" class="ed-th" data-orders-sort="qty">Qty<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th aria-sort="none"><button type="button" class="ed-th" data-orders-sort="po">PO<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th class="is-num" aria-sort="none"><button type="button" class="ed-th" data-orders-sort="net">Net revenue<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th class="is-num" aria-sort="none"><button type="button" class="ed-th" data-orders-sort="cogs">COGS<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th aria-sort="none"><button type="button" class="ed-th" data-orders-sort="funds">Funds<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th aria-sort="none"><button type="button" class="ed-th" data-orders-sort="buyer">Buyer<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                    </tr>
                                </thead>
	                                <tbody data-orders-table-body>
	                                    <tr><td colspan="10" class="admin-empty">Loading orders.</td></tr>
	                                </tbody>
	                            </table>
	                        </div>
	                        <div class="ed-stock-foot ed-orders-foot">
	                            <span class="admin-panel-meta" data-orders-status>Loading marketplace, partner, WhatsApp, website, and walk-in orders</span>
	                            <span class="admin-orders-payment-audit is-automatic ed-sr" data-orders-payment-audit>Order and payment statuses reconcile automatically in the background</span>
	                            <span class="ed-orders-pager" data-orders-pager>
	                                <button type="button" class="ed-orders-page-btn" data-orders-page="-1" aria-label="Previous page" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
	                                <span class="ed-orders-page-text" data-orders-page-text aria-live="polite">1 / 1</span>
	                                <button type="button" class="ed-orders-page-btn" data-orders-page="1" aria-label="Next page" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
	                            </span>
	                        </div>
	                        <button type="button" class="ed-orders-more" data-orders-phone-more hidden>Load 20 more</button>
	                    </article>
	                </section>
	                    </section>

	                    <section class="admin-view admin-wallet-view" data-view-panel="wallet">
	                <section class="ed-kpis admin-wallet-summary" aria-label="Wallet totals">
	                    <div class="ed-kpi"><span class="ed-kpi-label">Ready to withdraw</span><strong class="ed-kpi-value" data-wallet-total-balance>Rp 0</strong><span class="ed-kpi-meta"><span data-ed-wallet-balance-meta>Across all connected wallets</span></span></div>
	                    <div class="ed-kpi"><span class="ed-kpi-label">Still in escrow</span><strong class="ed-kpi-value" data-wallet-total-outstanding>Rp 0</strong><span class="ed-kpi-meta"><span data-ed-wallet-escrow-meta>Waiting for delivery</span></span></div>
	                    <div class="ed-kpi"><span class="ed-kpi-label">Released this month</span><strong class="ed-kpi-value" data-wallet-total-released>Rp 0</strong><span class="ed-kpi-meta"><span class="ed-kpi-tone" data-wallet-released-change></span><span data-wallet-released-meta>Paid out by the marketplaces</span></span></div>
	                    <div class="ed-kpi" data-wallet-oldest-card><span class="ed-kpi-label"><i class="ed-kpi-dot" aria-hidden="true"></i>Oldest unreleased</span><strong class="ed-kpi-value" data-wallet-oldest>—</strong><span class="ed-kpi-meta"><span data-wallet-oldest-meta>Orders still waiting for their money</span></span></div>
	                </section>

	                <section class="admin-panel admin-panel-table admin-panel-wide admin-wallet-panel">
	                    <div class="admin-panel-head">
	                        <h3>Withdrawable balances</h3>
	                        <div class="admin-wallet-mode admin-sliding-chart-toggle" data-sliding-chart-toggle role="group" aria-label="Wallet mode">
	                            <button type="button" class="admin-toggle-pill is-active" data-wallet-mode="wallet"><span>Wallets</span></button>
	                            <button type="button" class="admin-toggle-pill" data-wallet-mode="api"><span>API</span></button>
	                        </div>
	                        <span class="admin-panel-meta ed-sr" data-wallet-table-meta>Per account</span>
	                        <a class="admin-ghost-btn" href="../profit-loss/">Open in Accounting</a>
	                    </div>
	                    <div class="admin-table-wrap admin-wallet-table-wrap" data-wallet-wallet-panel>
	                        <table class="admin-table admin-wallet-table">
	                            <thead>
	                                <tr>
	                                    <th>Account</th>
	                                    <th class="is-num">Released this month</th>
	                                    <th class="is-num">Ready to withdraw</th>
	                                    <th class="is-num">In escrow</th>
	                                    <th class="is-num">Orders waiting</th>
	                                    <th>Updated</th>
	                                    <th class="admin-wallet-set-col"><span class="ed-sr">Set a balance by hand</span></th>
	                                </tr>
	                            </thead>
	                            <tbody data-wallet-table-body>
	                                <tr><td colspan="7" class="admin-empty">Loading wallets.</td></tr>
	                            </tbody>
	                        </table>
	                        <div class="admin-wallet-backtrack-row" data-wallet-backtrack-row role="status" hidden><svg class="admin-wallet-backtrack-spin" data-wallet-backtrack-icon viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a9 9 0 1 1-9 9"/></svg><span data-wallet-backtrack-text></span><button type="button" class="admin-wallet-set-link" data-wallet-backtrack-stop>Stop</button></div>
	                        <p class="admin-wallet-foot" data-wallet-status aria-live="polite">Loading wallets</p>
	                    </div>
	                    <div class="admin-wallet-api" data-wallet-api-panel hidden>
	                        <div class="admin-wallet-api-bar">
	                            <label class="admin-wallet-api-field"><span aria-hidden="true">GET</span><input type="text" data-wallet-api-input value="Jenang Gemi Shopee Wallet Info" autocomplete="off" spellcheck="false" aria-label="Wallet API query"></label>
	                            <button type="button" class="admin-wallet-action" data-wallet-api-run>Run</button>
	                            <button type="button" class="admin-wallet-action is-secondary" data-wallet-api-copy>Copy</button>
		                        </div>
		                        <pre class="admin-wallet-api-output" data-wallet-api-output>{}</pre>
		                        <p class="admin-wallet-api-foot" data-wallet-api-foot aria-live="polite">Example response · Run reads live wallets · read only</p>
		                    </div>
		                </section>

	                <section class="admin-panel admin-panel-chart admin-wallet-release-panel" data-wallet-release-panel>
	                    <div class="admin-panel-head">
	                        <div><h3>Released to wallets</h3><span class="admin-panel-meta" data-wallet-release-meta>Money released per week, last 12 weeks</span></div>
	                    </div>
	                    <div class="ed-chart-legend" data-wallet-release-legend aria-hidden="true"></div>
	                    <div class="admin-chart-surface">
	                        <canvas class="admin-chart-canvas" data-wallet-release-chart width="1200" height="260"></canvas>
	                    </div>
	                </section>
		                    </section>

	                    <section class="admin-view admin-inventory-recap-view ed-stock" data-view-panel="inventory-recap">
	                        <div class="ed-kpis ed-stock-kpis" aria-live="polite">
	                            <div class="ed-kpi" data-inventory-kpi-need><span class="ed-kpi-label"><i class="ed-stock-kpi-dot" aria-hidden="true"></i>Need a purchase</span><strong class="ed-kpi-value" data-inventory-recap-triggered>0</strong><span class="ed-kpi-meta"><span data-inventory-recap-triggered-meta>Projected at or below trigger</span></span></div>
	                            <div class="ed-kpi"><span class="ed-kpi-label">Median cover</span><strong class="ed-kpi-value" data-inventory-recap-cover>—</strong><span class="ed-kpi-meta"><span data-inventory-recap-cover-meta>Days of sales in stock</span></span></div>
	                            <div class="ed-kpi"><span class="ed-kpi-label">On the way</span><strong class="ed-kpi-value" data-inventory-recap-incoming>0 POs</strong><span class="ed-kpi-meta"><span data-inventory-recap-incoming-meta>Nothing in transit</span></span></div>
	                            <div class="ed-kpi"><span class="ed-kpi-label">Initial purchases</span><strong class="ed-kpi-value" data-inventory-recap-initial>0</strong><span class="ed-kpi-meta"><span>New SKUs never bought</span></span></div>
	                        </div>
	                        <section class="ed-stock-incoming" aria-labelledby="ed-stock-incoming-title">
	                            <div class="ed-stock-incoming-head"><h2 id="ed-stock-incoming-title">Already on the way</h2><span data-inventory-po-summary>Counted in coverage below</span></div>
	                            <div class="ed-stock-po-grid" data-inventory-po-list>
	                                <p class="ed-stock-po-empty">Loading purchase orders.</p>
	                            </div>
	                        </section>
	                        <section class="ed-stock-table" aria-label="Stock coverage by product">
	                            <div class="ed-stock-toolbar">
	                                <div class="admin-sliding-chart-toggle ed-stock-tabs" data-sliding-chart-toggle role="group" aria-label="Filter products by trigger status">
	                                    <button type="button" class="admin-toggle-pill is-active" data-inventory-filter="triggered">Needs purchase<span class="ed-stock-count" data-inventory-filter-count="triggered">0</span><span class="admin-inventory-filter-alert" data-inventory-partial-alert hidden aria-hidden="true"></span></button>
	                                    <button type="button" class="admin-toggle-pill" data-inventory-filter="initial">Initial purchases<span class="ed-stock-count" data-inventory-filter-count="initial">0</span></button>
	                                    <button type="button" class="admin-toggle-pill" data-inventory-filter="all">All products<span class="ed-stock-count" data-inventory-filter-count="all">0</span></button>
	                                </div>
	                                <span class="ed-stock-gap" aria-hidden="true"></span>
	                                <label class="ed-stock-search">
	                                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg>
	                                    <span class="ed-sr">Search products</span>
	                                    <input type="search" data-inventory-product-search placeholder="Search products" autocomplete="off">
	                                </label>
	                                <div class="ed-stock-filters">
	                                    <label class="ed-stock-filter"><span>Brand</span><select data-inventory-product-brand aria-label="Filter by brand"><option value="">All</option></select></label>
	                                    <label class="ed-stock-filter"><span>Product</span><select data-inventory-product-type aria-label="Filter by product"><option value="">All</option></select></label>
	                                    <label class="ed-stock-filter"><span>Flavor</span><select data-inventory-product-flavor aria-label="Filter by flavor"><option value="">All</option></select></label>
	                                    <label class="ed-stock-filter"><span>Volume</span><select data-inventory-product-volume aria-label="Filter by volume"><option value="">All</option></select></label>
	                                    <span class="ed-stock-gap" aria-hidden="true"></span>
	                                    <label class="ed-stock-filter"><span>Sort by</span><select data-inventory-sort aria-label="Sort products"><option value="urgency">Urgency</option><option value="cover">Cover</option><option value="stock">Stock</option><option value="buy">Suggested buy</option><option value="name">Name</option></select></label>
	                                    <form class="ed-stock-filter ed-stock-orderdays" data-inventory-global-days-form title="Order days apply to every product">
	                                        <label><span>Order days</span><input type="number" min="1" max="90" step="0.5" value="22.5" inputmode="decimal" data-inventory-global-days aria-label="Order days for every product"></label>
	                                        <button type="submit" class="ed-sr admin-sr-only" data-inventory-global-days-save><span data-inventory-global-days-save-label>Apply</span></button>
	                                    </form>
	                                </div>
	                            </div>
	                            <div class="ed-stock-list" data-inventory-recap-list>
	                                <p class="ed-stock-empty">Calculating product triggers.</p>
	                            </div>
	                            <div class="ed-stock-foot">
	                                <span data-inventory-recap-foot>Reading listed Store Ops orders</span>
	                                <small class="ed-stock-days-message" data-inventory-global-days-message role="status"></small>
	                                <span class="ed-stock-gap" aria-hidden="true"></span>
	                                <div class="ed-stock-pager" data-inventory-pager>
	                                    <button type="button" class="ed-stock-page-btn" data-inventory-page="-1" aria-label="Previous page" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
	                                    <span data-inventory-page-text>1 / 1</span>
	                                    <button type="button" class="ed-stock-page-btn" data-inventory-page="1" aria-label="Next page" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
	                                </div>
	                            </div>
	                        </section>
	                    </section>

	                    <section class="admin-view admin-purchase-order-view ed-plan" data-view-panel="purchase-order">
	                        <div class="ed-purchase-layout">
	                            <div class="ed-purchase-main">
	                                <div class="ed-plan-card ed-plan-modes">
	                                    <div class="admin-purchase-mode-picker" role="radiogroup" aria-label="Purchase order type">
	                                        <button type="button" role="radio" class="is-active" data-purchase-plan-mode="reorder" aria-checked="true">
	                                            <i aria-hidden="true"></i>
	                                            <span><strong>Reorder low stock</strong><small>Automatic, MOQ-ready recommendations</small></span>
	                                        </button>
	                                        <button type="button" role="radio" data-purchase-plan-mode="overflow" aria-checked="false">
	                                            <i aria-hidden="true"></i>
	                                            <span><strong>Buy overflow stock</strong><small>Any product, the exact extra quantity</small></span>
	                                        </button>
	                                    </div>
	                                </div>
	                                <section class="ed-plan-card ed-plan-list-card" aria-labelledby="ed-plan-title">
	                                    <div class="ed-plan-head">
	                                        <div class="ed-plan-heading">
	                                            <h2 id="ed-plan-title" data-purchase-plan-title>Recommended order</h2>
	                                            <p data-purchase-plan-status>Loading current recommendations</p>
	                                        </div>
	                                        <div class="admin-purchase-selection-bar ed-plan-tools">
	                                            <label class="ed-plan-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><span class="ed-sr">Search products</span><input type="search" data-purchase-plan-search placeholder="Search name or SKU" autocomplete="off"></label>
	                                            <button type="button" class="ed-plan-toggle-all" data-purchase-plan-toggle-all disabled aria-pressed="false">Select all</button>
	                                        </div>
	                                    </div>
	                                    <div class="admin-overflow-product-adder ed-plan-adder" data-overflow-product-adder hidden>
	                                        <label class="ed-plan-search ed-plan-adder-search"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg><span class="ed-sr">Find a product to add</span><input type="search" data-overflow-product-search placeholder="Add a product: type its name or SKU" autocomplete="off"></label>
	                                        <div class="admin-overflow-product-results ed-plan-results" data-overflow-product-results aria-live="polite"></div>
	                                    </div>
	                                    <div class="admin-purchase-list ed-plan-list" data-purchase-plan-list role="list">
	                                        <p class="ed-plan-empty">Loading recommended products.</p>
	                                    </div>
	                                    <details class="admin-purchase-advanced ed-plan-advanced" data-purchase-plan-advanced>
	                                        <summary>Advanced</summary>
	                                        <div class="admin-purchase-rule" data-purchase-plan-rule>
	                                            <span>Each product triggers at 25% of its monthly average. One shared order-days setting on Stock coverage sets every quantity, then it rounds up to the product's MOQ.</span>
	                                            <code>75% order 19 ÷ MOQ 11 → buy 22</code>
	                                        </div>
	                                        <label class="admin-purchase-no-cogs">
	                                            <input type="checkbox" data-purchase-plan-no-cogs>
	                                            <span><strong>No COGS</strong><small>Every product in this PO costs Rp 0. The PO counts as paid and adds no Accounting expense.</small></span>
	                                        </label>
	                                    </details>
	                                </section>
	                            </div>
	                            <aside class="ed-purchase-summary" aria-label="Purchase order summary">
	                                <h2 data-purchase-plan-po-title>New purchase order</h2>
	                                <dl class="ed-plan-totals">
	                                    <dt>Products</dt><dd data-purchase-plan-lines>0</dd>
	                                    <dt>Units</dt><dd data-purchase-plan-units>0</dd>
	                                    <dt class="is-total">Total</dt><dd class="is-total" data-purchase-plan-total>Rp 0</dd>
	                                </dl>
	                                <div class="admin-purchase-ledger-meta ed-plan-cash">
	                                    <span>Accounting cash <strong data-inventory-recap-cash>Rp 0</strong></span>
	                                    <span class="ed-sr admin-sr-only">Purchase total <strong data-inventory-recap-cost>Rp 0</strong></span>
	                                    <span data-inventory-recap-funding>Waiting for inventory</span>
	                                </div>
	                                <label class="admin-purchase-order-note">
	                                    <span>Purchase note</span>
	                                    <textarea rows="3" data-purchase-plan-note placeholder="Shown on the PO PDF"></textarea>
	                                </label>
	                                <div class="admin-purchase-actions ed-purchase-actions">
	                                    <button type="button" data-purchase-plan-copy disabled>Copy text</button>
	                                    <button type="button" data-purchase-plan-download disabled>Draft PDF</button>
	                                    <button type="button" class="is-primary" data-purchase-plan-place disabled>Confirm order</button>
	                                </div>
	                                <p class="ed-purchase-caption">Confirming sends the order to Store Ops and records it in Accounting</p>
	                            </aside>
	                        </div>
<div class="admin-purchase-success-modal" data-purchase-order-modal hidden>
	                            <div class="admin-purchase-success-backdrop" aria-hidden="true"></div>
	                            <section role="dialog" aria-modal="true" aria-labelledby="purchase-order-success-title">
	                                <span class="admin-purchase-success-icon" aria-hidden="true">✓</span>
	                                <span class="admin-panel-kicker">Sent to Store Ops</span>
	                                <h3 id="purchase-order-success-title">Order placed successfully</h3>
	                                <p><strong data-purchase-order-modal-number>Purchase order</strong> is now confirmed and pending in Store Ops. You can download the confirmed copy here.</p>
	                                <div class="admin-purchase-success-progress">
	                                    <span>Waiting for Store Ops to confirm delivery</span>
	                                    <i></i>
	                                </div>
	                                <div class="admin-purchase-success-actions">
	                                    <button type="button" class="is-primary" data-purchase-order-modal-download>Download PDF</button>
	                                    <button type="button" data-purchase-order-modal-close>Close</button>
	                                </div>
	                            </section>
	                        </div>
	                    </section>

	                    <section class="admin-view admin-po-history-view ed-stock ed-po" data-view-panel="po-history">
	                        <h2 class="ed-sr admin-sr-only">Purchase history</h2>
	                        <div class="ed-kpis ed-stock-kpis" aria-live="polite">
	                            <div class="ed-kpi"><span class="ed-kpi-label">Bought this year</span><strong class="ed-kpi-value" data-po-kpi="bought">—</strong><span class="ed-kpi-meta"><span data-po-kpi-meta="bought">Reading purchase orders</span><svg class="ed-kpi-spark" data-po-kpi-spark="bought" viewBox="0 0 86 30" aria-hidden="true"></svg></span></div>
	                            <div class="ed-kpi"><span class="ed-kpi-label">Waiting to arrive</span><strong class="ed-kpi-value" data-po-kpi="waiting">—</strong><span class="ed-kpi-meta"><span data-po-kpi-meta="waiting">Confirmed, not yet received</span></span></div>
	                            <div class="ed-kpi" data-po-kpi-card="due"><span class="ed-kpi-label"><i class="ed-stock-kpi-dot" aria-hidden="true"></i>Still to pay</span><strong class="ed-kpi-value" data-po-kpi="due">—</strong><span class="ed-kpi-meta"><span data-po-kpi-meta="due">Confirmed purchase orders</span></span></div>
	                            <div class="ed-kpi"><span class="ed-kpi-label">Average lead time</span><strong class="ed-kpi-value" data-po-kpi="lead">—</strong><span class="ed-kpi-meta"><span class="ed-kpi-tone" data-po-kpi-tone="lead"></span><span data-po-kpi-meta="lead">Confirmed to fully received</span><svg class="ed-kpi-spark" data-po-kpi-spark="lead" viewBox="0 0 86 30" aria-hidden="true"></svg></span></div>
	                        </div>
	                        <section class="ed-stock-table" aria-label="Purchase orders">
	                            <div class="ed-stock-toolbar">
	                                <div class="admin-sliding-chart-toggle ed-stock-tabs" data-sliding-chart-toggle role="group" aria-label="Filter purchase orders">
	                                    <button type="button" class="admin-toggle-pill is-active" data-po-history-tab="all">All<span class="ed-stock-count" data-po-history-count="all"></span></button>
	                                    <button type="button" class="admin-toggle-pill" data-po-history-tab="open">Open<span class="ed-stock-count" data-po-history-count="open"></span></button>
	                                    <button type="button" class="admin-toggle-pill" data-po-history-tab="draft">Drafts<span class="ed-stock-count" data-po-history-count="draft"></span></button>
	                                </div>
	                                <span class="ed-stock-gap" aria-hidden="true"></span>
	                                <label class="ed-stock-search">
	                                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg>
	                                    <span class="ed-sr">Search purchase orders</span>
	                                    <input type="search" data-po-history-search placeholder="PO number, tag, product or SKU" autocomplete="off">
	                                </label>
	                                <button type="button" class="ed-po-export" data-po-history-export><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7.5 10.5 12 15l4.5-4.5M5 19.5h14"/></svg>Export CSV</button>
	                            </div>
	                            <div class="ed-stock-scroll" data-po-history-list><p class="ed-stock-empty">Loading purchase orders.</p></div>
	                            <div class="ed-stock-foot">
	                                <span data-po-history-foot>Loading purchase orders</span>
	                                <span class="ed-stock-gap" aria-hidden="true"></span>
	                                <div class="ed-stock-pager" data-po-history-pager hidden>
	                                    <button type="button" class="ed-stock-page-btn" data-po-history-page="-1" aria-label="Previous page" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
	                                    <span data-po-history-page-text>1 / 1</span>
	                                    <button type="button" class="ed-stock-page-btn" data-po-history-page="1" aria-label="Next page" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
	                                </div>
	                            </div>
	                        </section>
	                    </section>

	                    <section class="admin-view admin-po-detail-view ed-stock ed-po" data-view-panel="po-detail">
	                        <h2 class="ed-sr admin-sr-only" data-po-detail-number>Purchase order</h2>
	                        <p class="ed-sr admin-sr-only" data-po-detail-status>Loading order details.</p>
	                        <div class="ed-po-detail" data-po-detail-content><p class="ed-stock-empty">Loading purchase order.</p></div>
	                    </section>

	                    <div class="admin-po-payment-modal" data-po-payment-modal hidden>
	                        <div class="admin-purchase-success-backdrop" data-po-payment-close></div>
	                        <form role="dialog" aria-modal="true" aria-labelledby="po-payment-title" data-po-payment-form>
	                            <button type="button" class="admin-po-modal-close" data-po-payment-close aria-label="Close">×</button>
	                            <span class="admin-panel-kicker">Accounting · money out</span>
	                            <h3 id="po-payment-title">Pay purchase order</h3>
	                            <p data-po-payment-summary></p>
	                            <div class="admin-po-payment-modes admin-sliding-chart-toggle" data-sliding-chart-toggle role="group" aria-label="Payment method">
	                                <button type="button" class="admin-toggle-pill is-active" data-po-payment-mode="full"><span>In full</span></button>
	                                <button type="button" class="admin-toggle-pill" data-po-payment-mode="amount"><span>Amount</span></button>
	                                <button type="button" class="admin-toggle-pill" data-po-payment-mode="percentage"><span>Percentage</span></button>
	                                <button type="button" class="admin-toggle-pill" data-po-payment-mode="products"><span>Products</span></button>
	                            </div>
	                            <div data-po-payment-fields></div>
	                            <label class="admin-po-payment-account"><span>Pay from balance</span><select required data-po-payment-account></select></label>
	                            <label class="admin-po-payment-proof">
	                                <span>Proof of payment</span>
	                                <input type="file" name="proofs[]" accept="application/pdf,image/png,image/jpeg,image/webp,.pdf,.png,.jpg,.jpeg,.webp" required multiple data-po-payment-proof>
	                                <small data-po-payment-proof-name>Required · up to 5 PDF, PNG, JPG, or WebP files · maximum 10 MB each</small>
	                            </label>
	                            <div class="admin-po-payment-total"><span>Payment now</span><strong data-po-payment-total>Rp 0</strong></div>
	                            <button type="submit" class="admin-po-payment-confirm" data-po-payment-confirm>
	                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
	                                <span>Confirm payment</span>
	                            </button>
	                            <small data-po-payment-message></small>
	                        </form>
	                    </div>
	                    <div class="admin-po-context-menu" data-po-context-menu hidden>
	                        <button type="button" data-po-context-remove>Remove draft</button>
	                    </div>

                    <section class="admin-view admin-shipment-arrangement" data-view-panel="shipment-arrangement" data-shipment-arrangement data-shipment-arrangement-endpoint="../api/shipment-arrangement/">
                        <h2 class="ed-sr admin-sr-only">Shipment arrangement</h2>
                        <nav class="sa-tabs" aria-label="Shipment arrangement sections">
                            <div class="sa-tabs-list" role="tablist">
                                <button type="button" role="tab" class="is-active" data-arrangement-tab="schedule" aria-selected="true">Schedule</button>
                                <button type="button" role="tab" data-arrangement-tab="rules" aria-selected="false">Pickup rules</button>
                            </div>
                            <span class="sa-tabs-meta" data-arrangement-access hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 10.5h10a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-5.5a2 2 0 0 1 2-2zM8.5 10.5V8a3.5 3.5 0 0 1 6.8-1.2"/></svg><span data-arrangement-access-label></span></span>
                        </nav>

                        <section class="sh-schedule" data-arrangement-page="schedule">
                            <div class="shipment-metrics" role="group" aria-label="Shipment status">
                                <button type="button" class="is-red" data-shipment-filter="attention" aria-pressed="false"><strong data-arrangement-metric="attention">—</strong><span>Needs attention</span><small>Missed window or needs review</small></button>
                                <button type="button" class="is-amber" data-shipment-filter="soon" aria-pressed="false"><strong data-arrangement-metric="soon">—</strong><span>Pickup soon</span><small>Window open or ship-by soon</small></button>
                                <button type="button" data-shipment-filter="pending" aria-pressed="false"><strong data-arrangement-metric="pending">—</strong><span>Awaiting pickup</span><small>Every outstanding shipment</small></button>
                                <button type="button" class="is-green" data-shipment-filter="complete" aria-pressed="false"><strong data-arrangement-metric="complete">—</strong><span data-shipment-completed-label>Picked up today</span><small>Confirmed by the marketplace</small></button>
                            </div>
                            <p class="shipment-notice" data-shipment-notice role="status" hidden></p>
                            <section class="shipment-board" aria-labelledby="shipment-board-title">
                                <div class="shipment-toolbar">
                                    <h3 id="shipment-board-title">Pickup timeline</h3>
                                    <div class="shipment-day-nav" role="group" aria-label="Timeline day">
                                        <button type="button" data-shipment-day="-1" aria-label="Previous day"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
                                        <button type="button" class="shipment-day-label" data-shipment-pick-day aria-haspopup="dialog" title="Choose a day"><span data-arrangement-window-label>Today</span></button>
                                        <button type="button" data-shipment-day="1" aria-label="Next day"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
                                    </div>
                                    <button type="button" class="shipment-today" data-shipment-today hidden>Back to today</button>
                                    <input type="date" class="shipment-date" data-shipment-date tabindex="-1" aria-hidden="true">
                                    <span class="shipment-gap" aria-hidden="true"></span>
                                    <label class="ed-stock-filter shipment-select"><span>Status</span><select data-shipment-status aria-label="Filter by status"><option value="all">All</option><option value="attention">Needs attention</option><option value="soon">Pickup soon</option><option value="pending">Awaiting pickup</option><option value="complete">Picked up</option></select></label>
                                    <label class="ed-stock-filter shipment-select"><span>Shop</span><select data-shipment-account aria-label="Filter by shop"><option value="">All shops</option></select></label>
                                    <label class="shipment-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><input type="search" data-shipment-search placeholder="Find order or courier" aria-label="Find order, package or courier"></label>
                                </div>
                                <div class="admin-arrangement-agenda" data-arrangement-map aria-busy="true">
                                    <p class="admin-empty">Loading pickup windows and outstanding shipments…</p>
                                </div>
                                <details class="shipment-legend"><summary>How to read this</summary><p>Each block is a courier pickup window for one shop. The number is how many parcels are waiting for it. A red outline means the window or ship-by time was missed, amber means it is open or due soon, grey is on track, green means the marketplace confirmed every pickup. All times are WIB.</p></details>
                            </section>
                        </section>

                        <section class="sa-rules" data-arrangement-page="rules" hidden>
                            <p class="sa-rules-empty" data-shipment-rules-unavailable hidden>Pickup rules are unavailable. Refresh to retry.</p>
                            <form class="sa-rules-form" data-arrangement-policy-form hidden novalidate>
                                <div class="sa-rules-grid">
                                    <section class="sa-card sa-flow" aria-labelledby="sa-flow-title">
                                        <div><h3 id="sa-flow-title">ZERO Shopee · how each order gets handed over</h3><p class="sa-sub">The highlighted path updates as you change the controls, before you save</p></div>
                                        <div class="sa-flow-body" data-arrangement-rule-grid></div>
                                    </section>
                                    <div class="sa-rules-side">
                                        <section class="sa-card" aria-labelledby="sa-days-title">
                                            <div class="sa-card-head"><h3 id="sa-days-title">Order day → pickup day</h3><span class="sa-card-note">All shops</span></div>
                                            <div class="sa-daymap" role="table" aria-labelledby="sa-days-title" data-arrangement-day-map></div>
                                        </section>
                                        <section class="sa-card" aria-labelledby="sa-hours-title">
                                            <div class="sa-card-head"><div><h3 id="sa-hours-title">Arrangement hours</h3><p class="sa-sub">When the worker books, per day</p></div><button type="button" class="sa-btn is-sm" data-arrangement-apply-monday>Apply Monday to all</button></div>
                                            <div class="sa-hours" data-arrangement-advanced-grid></div>
                                        </section>
                                    </div>
                                </div>
                                <div class="sa-savebar" data-arrangement-savebar>
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6z"/></svg>
                                    <span class="sa-savebar-note">These rules never turn website order activation back on, and Instant orders always stay manual.</span>
                                    <span class="sa-dirty" data-arrangement-dirty role="status">No unsaved changes</span>
                                    <span class="ed-sr" data-arrangement-policy-meta></span>
                                    <button type="button" class="sa-btn" data-arrangement-cancel>Cancel</button>
                                    <button type="submit" class="sa-pbtn" data-arrangement-save>Save rules</button>
                                    <p class="sa-error" data-arrangement-error role="alert" hidden></p>
                                </div>
                            </form>
                            <div class="sa-savebar sa-unlock" data-arrangement-unlock hidden>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 10.5h10a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-5.5a2 2 0 0 1 2-2zM8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/></svg>
                                <span class="sa-savebar-note">Read only. Branch-tier credentials unlock these rules, because they control the live arrangement worker.</span>
                                <form class="sa-unlock-form" data-arrangement-unlock-form>
                                    <label class="sa-fld"><span class="ed-sr">Username</span><input name="username" autocomplete="username" placeholder="Username" required></label>
                                    <label class="sa-fld"><span class="ed-sr">Password</span><input name="password" type="password" autocomplete="current-password" placeholder="Password" required></label>
                                    <button type="submit" class="sa-pbtn">Unlock</button>
                                </form>
                                <p class="sa-error" data-arrangement-unlock-error role="alert" hidden></p>
                            </div>
                        </section>

                        <div class="admin-arrangement-event-overlay" data-arrangement-event-overlay aria-hidden="true" hidden>
                            <section class="sa-dlg sa-inspector" role="dialog" aria-modal="true" aria-labelledby="arrangement-event-title" aria-describedby="arrangement-event-subtitle" tabindex="-1" data-arrangement-inspector>
                                <header class="sa-dlg-head">
                                    <div>
                                        <h3 id="arrangement-event-title" data-arrangement-event-title>Pickup</h3>
                                        <p id="arrangement-event-subtitle" class="sa-sub" data-arrangement-event-subtitle></p>
                                    </div>
                                    <button type="button" class="sa-btn is-sm" data-arrangement-event-close>Close</button>
                                </header>
                                <span class="sa-progress" data-arrangement-event-progress role="progressbar" aria-label="Picked up" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><i></i></span>
                                <div class="sa-dlg-body">
                                    <nav class="sa-dlg-list" aria-label="Orders in this pickup" data-arrangement-event-orders></nav>
                                    <main class="sa-dlg-detail" aria-live="polite" data-arrangement-order-detail></main>
                                </div>
                            </section>
                            <section class="sa-dlg sa-move" role="dialog" aria-modal="true" aria-labelledby="arrangement-move-title" aria-describedby="arrangement-move-subtitle" tabindex="-1" data-arrangement-move hidden></section>
                        </div>
                    </section>

	                    <section class="admin-view admin-store-ops-layout" data-view-panel="store-ops" data-store-ops-dashboard data-store-ops-endpoint="../api/store-ops/">
                <h2 class="ed-sr admin-sr-only">Store operations</h2>
                <section class="ed-kpis ed-stock-kpis ed-ops-kpis" aria-label="Fulfillment totals">
                    <div class="ed-kpi"><span class="ed-kpi-label" data-store-ops-fulfilled-label>Fulfilled today</span><strong class="ed-kpi-value" data-store-ops-metric="fulfilled_today">0</strong><span class="ed-kpi-meta"><span class="ed-kpi-tone" data-store-ops-delta="fulfilled"></span><span data-store-ops-period>Today so far</span></span></div>
                    <div class="ed-kpi"><span class="ed-kpi-label">Active claims</span><strong class="ed-kpi-value" data-store-ops-metric="active_claims">0</strong><span class="ed-kpi-meta"><span>Being picked right now</span></span></div>
                    <div class="ed-kpi"><span class="ed-kpi-label">Average pick time</span><strong class="ed-kpi-value" data-store-ops-metric="average_fulfillment_label">0s</strong><span class="ed-kpi-meta"><span class="ed-kpi-tone" data-store-ops-delta="pick"></span><span data-store-ops-pick-meta>Claim to fulfilled</span></span></div>
                    <div class="ed-kpi" data-store-ops-errors-card><span class="ed-kpi-label"><i class="ed-stock-kpi-dot" aria-hidden="true"></i>Scan errors</span><strong class="ed-kpi-value" data-store-ops-metric="scan_errors">0</strong><span class="ed-kpi-meta"><span>Wrong SKU scanned</span></span></div>
                </section>
                <div class="ed-ops-charts">
                    <section class="ed-ops-card ed-ops-hourly" aria-labelledby="ed-ops-hourly-title">
                        <h2 id="ed-ops-hourly-title">Fulfilled by hour</h2>
                        <p data-store-ops-hourly-meta>Orders fulfilled in each hour</p>
                        <div class="ed-ops-hourly-chart" data-store-ops-hourly role="img" aria-label="Orders fulfilled by hour"></div>
                    </section>
                    <section class="ed-ops-card ed-ops-people" aria-labelledby="ed-ops-people-title">
                        <h2 id="ed-ops-people-title">Throughput by person</h2>
                        <p data-store-ops-throughput-meta>Orders fulfilled</p>
                        <ol class="ed-ops-people-list" data-store-ops-throughput-list></ol>
                        <p class="ed-ops-people-foot"><span class="ed-sr" data-store-ops-throughput>0</span><span data-store-ops-throughput-detail>No fulfilled orders yet</span></p>
                    </section>
                </div>

                <section class="admin-panel admin-panel-wide admin-store-ops-filter-panel">
                    <form class="admin-store-ops-filter-grid" data-store-ops-filters>
                        <label>
                            <span>From</span>
                            <input type="date" name="date_from" data-store-ops-date-from>
                        </label>
                        <label>
                            <span>To</span>
                            <input type="date" name="date_to" data-store-ops-date-to>
                        </label>
                        <div class="admin-store-ops-employee-field">
                            <span id="store-ops-employees-label">Employee</span>
                            <details class="admin-store-ops-employee-picker">
                                <summary data-store-ops-employee-summary>Everyone</summary>
                                <div><select name="employees" multiple data-store-ops-employees aria-labelledby="store-ops-employees-label"></select><small>Select employees, then Apply.</small></div>
                            </details>
                        </div>
                        <label>
                            <span>Source</span>
                            <input type="search" name="source" placeholder="Channel" data-store-ops-source>
                        </label>
                        <label>
                            <span>Order ID</span>
                            <input type="search" name="q" placeholder="SPX, PARTNER..." data-store-ops-query>
                        </label>
                        <div class="admin-store-ops-status-controls" data-store-ops-status-controls>
                            <span>Status</span>
                            <button type="button" class="admin-toggle-pill is-active" data-status-value="">All</button>
                            <button type="button" class="admin-toggle-pill" data-status-value="CLAIMED">Claimed</button>
                            <button type="button" class="admin-toggle-pill" data-status-value="SCAN_IN_PROGRESS">Scanning</button>
                            <button type="button" class="admin-toggle-pill" data-status-value="SCAN_COMPLETED">Scan done</button>
                            <button type="button" class="admin-toggle-pill" data-status-value="LABEL_PRINTED">Label printed</button>
                            <button type="button" class="admin-toggle-pill" data-status-value="FULFILLED">Fulfilled</button>
                        </div>
                        <div class="admin-store-ops-filter-actions">
                            <button type="button" class="admin-ghost-btn" data-store-ops-reset>Reset</button>
                            <button type="submit" class="admin-primary-btn">Apply</button>
                        </div>
                    </form>
                </section>

                <section class="admin-panel admin-panel-wide">
                    <div class="admin-panel-head">
                        <div>
                            <h3>Fulfillment log</h3>
                        </div>
                    </div>
                    <div class="admin-table-wrap admin-store-ops-table-wrap">
                        <table class="admin-table admin-store-ops-table">
                            <thead>
                                <tr>
                                    <th>Order ID</th>
                                    <th>Source</th>
                                    <th>Status</th>
                                    <th>Packed by</th>
                                    <th>Claimed</th>
                                    <th>Scanned</th>
                                    <th>Label</th>
                                    <th>Fulfilled</th>
                                    <th class="is-num">Took</th>
                                </tr>
                            </thead>
                            <tbody data-store-ops-table-body>
                                <tr><td colspan="9" class="admin-empty">Loading Store Ops activity.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="ed-stock-foot ed-ops-foot"><span data-store-ops-table-meta>Newest activity first</span><span class="ed-stock-gap" aria-hidden="true"></span><span class="ed-ops-status ed-sr" data-store-ops-status role="status">Loading</span><span class="ed-orders-pager" data-store-ops-pager hidden><button type="button" class="ed-orders-page-btn" data-store-ops-page="-1" aria-label="Previous page" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button><span class="ed-orders-page-text" data-store-ops-page-text aria-live="polite">1 / 1</span><button type="button" class="ed-orders-page-btn" data-store-ops-page="1" aria-label="Next page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button></span></div>
                </section>

                <div class="admin-modal-shell admin-store-ops-drawer" data-store-ops-drawer hidden>
                    <div class="admin-modal-backdrop" data-store-ops-drawer-close></div>
                    <aside class="admin-modal-card admin-store-ops-drawer-card" role="dialog" aria-modal="true" aria-labelledby="store-ops-drawer-title">
                        <div class="admin-modal-head">
                            <div>
                                <span class="admin-panel-kicker">Timeline</span>
                                <h3 id="store-ops-drawer-title" data-store-ops-drawer-title>Order</h3>
                            </div>
                            <button type="button" class="admin-ghost-btn" data-store-ops-drawer-close>Close</button>
                        </div>
                        <div class="admin-event-feed admin-store-ops-events" data-store-ops-events>
                            <p class="admin-empty">Select an order.</p>
                        </div>
                    </aside>
                </div>
                    </section>

                    <section class="admin-view admin-campaign-view" data-view-panel="home">
                <section class="admin-campaign-command" aria-label="Campaign shortcuts">
                    <div class="admin-website-child-return">
                        <button type="button" class="admin-back-icon-button" data-view-switch="website" aria-label="Back to Website ecosystem" title="Back to Website ecosystem">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14.5 6-6 6 6 6"/></svg>
                        </button>
                        <span><small>Website ecosystem</small><strong>Campaigns</strong></span>
                    </div>
                    <div class="admin-launchpad admin-launchpad-compact" aria-label="Landing page launchpad">
                        <div class="admin-launchpad-section">
                            <div class="admin-launchpad-head">
                                <span class="admin-panel-kicker">Bubur</span>
                                <strong>4 pages</strong>
                            </div>
                            <div class="admin-launchpad-grid">
                                <a class="admin-launchpad-link" href="https://jenanggemi.com/bubur-youtube.html" target="_blank" rel="noopener">
                                    <span>YouTube</span>
                                    <small>/bubur-youtube.html</small>
                                </a>
                                <a class="admin-launchpad-link" href="https://jenanggemi.com/bubur-facebook.html" target="_blank" rel="noopener">
                                    <span>Facebook</span>
                                    <small>/bubur-facebook.html</small>
                                </a>
                                <a class="admin-launchpad-link" href="https://jenanggemi.com/bubur-instagram.html" target="_blank" rel="noopener">
                                    <span>Instagram</span>
                                    <small>/bubur-instagram.html</small>
                                </a>
                                <a class="admin-launchpad-link" href="https://jenanggemi.com/bubur-tiktok.html" target="_blank" rel="noopener">
                                    <span>TikTok</span>
                                    <small>/bubur-tiktok.html</small>
                                </a>
                            </div>
                        </div>

                        <div class="admin-launchpad-section admin-launchpad-section-jamu">
                            <div class="admin-launchpad-head">
                                <span class="admin-panel-kicker">Jamu</span>
                                <strong>4 pages</strong>
                            </div>
                            <div class="admin-launchpad-grid">
                                <a class="admin-launchpad-link admin-launchpad-link-jamu" href="https://jenanggemi.com/jamu-youtube.html" target="_blank" rel="noopener">
                                    <span>YouTube</span>
                                    <small>/jamu-youtube.html</small>
                                </a>
                                <a class="admin-launchpad-link admin-launchpad-link-jamu" href="https://jenanggemi.com/jamu-facebook.html" target="_blank" rel="noopener">
                                    <span>Facebook</span>
                                    <small>/jamu-facebook.html</small>
                                </a>
                                <a class="admin-launchpad-link admin-launchpad-link-jamu" href="https://jenanggemi.com/jamu-instagram.html" target="_blank" rel="noopener">
                                    <span>Instagram</span>
                                    <small>/jamu-instagram.html</small>
                                </a>
                                <a class="admin-launchpad-link admin-launchpad-link-jamu" href="https://jenanggemi.com/jamu-tiktok.html" target="_blank" rel="noopener">
                                    <span>TikTok</span>
                                    <small>/jamu-tiktok.html</small>
                                </a>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="admin-control-strip admin-control-strip-compact admin-campaign-controls">
                    <div class="admin-control-group">
                        <span class="admin-control-label ed-sr">Timeframe</span>
                        <div class="admin-toggle-row admin-sliding-chart-toggle" data-home-timeframe-controls data-sliding-chart-toggle role="group" aria-label="Campaign timeframe">
                            <button type="button" class="admin-toggle-pill" data-home-timeframe="1h"><span>1H</span></button>
                            <button type="button" class="admin-toggle-pill" data-home-timeframe="24h"><span>24H</span></button>
                            <button type="button" class="admin-toggle-pill is-active" data-home-timeframe="7d"><span>7D</span></button>
                            <button type="button" class="admin-toggle-pill" data-home-timeframe="30d"><span>30D</span></button>
                            <button type="button" class="admin-toggle-pill" data-home-timeframe="90d"><span>90D</span></button>
                            <button type="button" class="admin-toggle-pill" data-home-timeframe="all"><span>All</span></button>
                        </div>
                    </div>
                    <div class="admin-control-group">
                        <span class="admin-control-label ed-sr">Trend metric</span>
                        <div class="admin-toggle-row admin-sliding-chart-toggle" data-home-metric-controls data-sliding-chart-toggle role="group" aria-label="Campaign trend metric">
                            <button type="button" class="admin-toggle-pill is-active" data-home-metric="views"><span>Views</span></button>
                            <button type="button" class="admin-toggle-pill" data-home-metric="order_now_clicks"><span>Order Now</span></button>
                            <button type="button" class="admin-toggle-pill" data-home-metric="checkout_clicks"><span>Checkout</span></button>
                        </div>
                    </div>
                </section>

                <section class="admin-metric-grid">
                    <article class="admin-metric-card"><span>Views</span><strong data-home-summary-total-views>0</strong><small><span data-home-summary-time-spent>0s</span> average visit</small></article>
                    <article class="admin-metric-card"><span>Order Now clicks</span><strong data-home-summary-order-clicks>0</strong><small data-home-summary-order-meta>Sticky and hero buttons</small></article>
                    <article class="admin-metric-card"><span>Checkouts</span><strong data-home-summary-checkout-clicks>0</strong><small data-home-summary-checkout-meta>WhatsApp checkout clicks</small></article>
                    <article class="admin-metric-card"><span>Best source</span><strong data-home-summary-best-source>—</strong><small data-home-summary-best-source-meta>Share of views</small></article>
                </section>

                <section class="admin-main-grid">
                    <article class="admin-panel admin-panel-chart admin-panel-wide">
                        <div class="admin-panel-head">
                            <div>
                                <span class="admin-panel-kicker">Trend</span>
                                <div class="admin-chart-title-row">
                                    <h3 data-home-trend-title>Views over time</h3>
                                </div>
                            </div>
                            <span class="admin-panel-meta" data-home-trend-meta>Live over selected timeframe</span>
                        </div>
                        <div class="admin-panel-inline-toggles admin-sliding-chart-toggle" data-home-series-controls data-sliding-chart-toggle role="group" aria-label="Campaign product lines">
                            <button type="button" class="admin-toggle-pill admin-toggle-pill-series admin-toggle-pill-series-bubur is-active" data-home-series="bubur"><span>Bubur</span></button>
                            <button type="button" class="admin-toggle-pill admin-toggle-pill-series admin-toggle-pill-series-jamu is-active" data-home-series="jamu"><span>Jamu</span></button>
                        </div>
                        <div class="admin-chart-surface">
                            <canvas class="admin-chart-canvas admin-chart-canvas-lg" data-home-trend-chart width="1200" height="360"></canvas>
                        </div>
                    </article>

                    <article class="admin-panel admin-panel-chart admin-hour-activity-panel">
                        <div class="admin-panel-head">
                            <div>
                                <span class="admin-panel-kicker">Time of Day</span>
                                <div class="admin-chart-title-row">
                                    <h3>Activity by hour</h3>
                                </div>
                            </div>
                            <span class="admin-panel-meta" data-home-hour-meta>Average over the 7 days</span>
                        </div>
                        <div class="ed-chart-legend" aria-hidden="true"><span><i class="is-box" style="background:var(--ed-p1)"></i><span data-home-hour-legend>Views</span></span></div>
                        <div class="admin-chart-surface">
                            <canvas class="admin-chart-canvas admin-chart-canvas-tall" data-home-hour-chart width="1000" height="420"></canvas>
                        </div>
                    </article>

                    <article class="admin-panel admin-product-cart-panel">
                        <div class="admin-panel-head">
                            <div>
                                <span class="admin-panel-kicker">Cart Composition</span>
                                <h3>Added to cart</h3>
                            </div>
                            <span class="admin-panel-meta" data-home-product-cart-meta>From the landing pages</span>
                        </div>
                        <div class="admin-table-wrap admin-campaign-cart-wrap">
                            <table class="admin-table admin-campaign-cart-table">
                                <thead><tr><th>Product</th><th>Page</th><th class="is-num">Added</th><th class="is-num">Checked out</th><th class="is-num">Rate</th></tr></thead>
                                <tbody data-home-product-cart-rundown><tr><td colspan="5" class="admin-empty">Loading cart adds…</td></tr></tbody>
                            </table>
                        </div>
                        <p class="admin-campaign-cart-foot" data-home-product-cart-foot></p>
                    </article>

                </section>
                    </section>

                    <section class="admin-view" data-view-panel="ad-view">
                <section class="admin-ad-view-toolbar">
                    <div class="admin-ad-view-custom-range" data-ad-view-custom-range hidden>
                        <label><span>From</span><input type="date" data-ad-view-start-date></label>
                        <label><span>To</span><input type="date" data-ad-view-end-date></label>
                        <button type="button" class="admin-soft-btn" data-ad-view-load>Apply</button>
                    </div>


                    <p class="admin-form-error" data-ad-view-form-error hidden></p>
                </section>

                <section class="admin-ad-view-workspace">
                    <article class="admin-panel admin-ad-view-live-panel">
                        <div class="admin-panel-head">
                            <div class="admin-ad-view-live-title"><h3>Live ads</h3><span class="admin-panel-meta" data-ad-view-live-meta>Loading active campaigns</span></div>
                            <div class="admin-ad-view-timeframes admin-panel-inline-toggles admin-sliding-chart-toggle" data-sliding-chart-toggle role="group" aria-label="Ad performance timeframe">
                                <button type="button" class="admin-toggle-pill is-active" data-ad-view-timeframe="today">Today</button>
                                <button type="button" class="admin-toggle-pill" data-ad-view-timeframe="7d">7D</button>
                                <button type="button" class="admin-toggle-pill" data-ad-view-timeframe="30d">30D</button>
                                <button type="button" class="admin-toggle-pill" data-ad-view-timeframe="custom">Custom</button>
                            </div>
                        </div>
                        <div class="admin-ad-view-live-header" aria-hidden="true"><span>Ad</span><span>Cost</span><span>Net revenue</span><span>Net ROAS</span></div>
                        <div class="admin-ad-view-live-list" data-ad-view-live-list>
                            <p class="admin-empty">Syncing live Shopee ads.</p>
                        </div>
                        <p class="admin-ad-view-live-foot">Images come from each ad’s Shopee listing. Net ROAS is money we actually receive ÷ ad cost.</p>
                    </article>

                    <div class="admin-ad-view-side">
                    <aside class="admin-panel admin-ad-view-credit-panel" id="ad-credit">
<div class="admin-ad-view-credits" data-ad-view-credits aria-label="Current ad credit by Shopee account"></div>
                    </aside>
                    <section class="admin-panel admin-ad-view-paused-panel" data-ad-view-paused aria-labelledby="ad-view-paused-title" hidden>
                        <div class="admin-ad-view-paused-head"><h3 id="ad-view-paused-title">Paused</h3><span class="admin-panel-meta" data-ad-view-paused-meta></span></div>
                        <div class="admin-ad-view-paused-list" data-ad-view-paused-list></div>
                    </section>
                    </div>
                </section>

                        <article class="admin-panel admin-ad-view-trend-panel">
                            <div class="admin-ad-view-detail-head" data-ad-view-detail-head>
                                <div class="admin-ad-view-detail-empty"><strong>Select a live ad</strong><span>Its Shopee metrics and profitability will appear here.</span></div>
                            </div>
                            <section class="admin-ad-view-kpis" aria-label="Select chart metrics">
                                <button type="button" data-ad-view-summary-metric="impressions" aria-pressed="false"><i></i><span>Impressions</span><strong data-ad-view-kpi="impressions">0</strong><small data-ad-view-kpi-change="impressions"></small></button>
                                <button type="button" data-ad-view-summary-metric="clicks" aria-pressed="false"><i></i><span>Clicks</span><strong data-ad-view-kpi="clicks">0</strong><small data-ad-view-kpi-change="clicks"></small></button>
                                <button type="button" class="is-selected" data-ad-view-summary-metric="broad_orders" aria-pressed="true"><i></i><span>Orders</span><strong data-ad-view-kpi="broad-orders">0</strong><small data-ad-view-kpi-change="broad_orders"></small></button>
                                <button type="button" data-ad-view-summary-metric="broad_items" aria-pressed="false"><i></i><span>Items sold</span><strong data-ad-view-kpi="broad-items">0</strong><small data-ad-view-kpi-change="broad_items"></small></button>
                                <button type="button" class="is-selected" data-ad-view-summary-metric="expense" aria-pressed="true"><i></i><span>Ad cost</span><strong data-ad-view-kpi="expense">Rp 0</strong><small data-ad-view-kpi-change="expense"></small></button>
                                <button type="button" data-ad-view-summary-metric="net_revenue" aria-pressed="false" title="Net revenue is order-backed: Shopee-attributed sales × the actual seller net-to-gross ratio for matching SKU orders. It is an estimate because Shopee order payloads do not expose the Ads campaign ID; profitability never treats customer-paid sale value as money received."><i></i><span>Net revenue</span><strong data-ad-view-kpi="net-revenue">Rp 0</strong><small data-ad-view-kpi-change="net_revenue"></small></button>
                                <button type="button" class="is-selected" data-ad-view-summary-metric="net_roas" aria-pressed="true"><i></i><span>Net ROAS</span><strong data-ad-view-kpi="net-roas">0.00×</strong><small data-ad-view-kpi-change="net_roas"></small></button>
                            </section>
                            <div class="admin-ad-view-chart-head">
                                <h3 data-ad-view-trend-title>Select a live ad</h3>
                                <span class="admin-panel-meta" data-ad-view-trend-meta>Select up to four metrics</span>
                                <div class="ed-chart-legend" data-ad-view-chart-legend aria-hidden="true"></div>
                            </div>
                            <div class="admin-chart-surface"><canvas class="admin-chart-canvas admin-chart-canvas-lg" data-ad-view-chart width="1200" height="390"></canvas></div>
                        </article>

                <div class="ed-row admin-ad-view-profit-row">
                <article class="admin-panel admin-ad-view-detail-panel" data-ad-view-detail>
                    <div class="admin-ad-view-detail-empty">
                        <strong>Select a live ad</strong>
                        <span>Its profitability, COGS, and insights will appear here.</span>
                    </div>
                </article>
                <article class="admin-panel admin-ad-view-insights-panel" aria-labelledby="ad-view-insights-title">
                    <div class="admin-panel-head"><h3 id="ad-view-insights-title">What the numbers say</h3></div>
                    <div class="admin-ad-view-insights" data-ad-view-insights></div>
                </article>
                </div>

                <section class="admin-panel admin-ad-view-compare-panel" data-ad-view-comparison aria-labelledby="ad-view-compare-title">
                    <div class="admin-ad-view-compare-head">
                        <div class="admin-ad-view-compare-title"><h3 id="ad-view-compare-title">Compare two live ads</h3><span class="admin-panel-meta" data-ad-view-compare-meta>Daily averages over the same period</span></div>
                        <label class="admin-ad-view-compare-pick"><span aria-hidden="true">A</span><select data-ad-view-compare-a aria-label="Ad A"></select><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4"/></svg></label>
                        <label class="admin-ad-view-compare-pick"><span aria-hidden="true">B</span><select data-ad-view-compare-b aria-label="Ad B"></select><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4"/></svg></label>
                    </div>
                    <div class="admin-ad-view-scorecard" data-ad-view-scorecard>
                        <p class="admin-empty">Pick two live ads to compare their daily averages.</p>
                    </div>
                </section>

                <section class="admin-main-grid">
                    <article class="admin-panel admin-ad-view-action-panel">
                        <div class="admin-panel-head"><div><span class="admin-panel-kicker">Decision Log</span><h3>Add an action marker</h3><span class="admin-panel-meta">So you remember why the line moved</span></div></div>
                        <form class="admin-ad-view-action-form" data-ad-view-action-form>
                            <label><span>Campaign</span><select name="campaign_key" data-ad-view-action-campaign required></select></label>
                            <label><span>Action</span><select name="event_type"><option value="budget">Budget changed</option><option value="bid">Bid changed</option><option value="roas_target">ROAS target changed</option><option value="keyword">Keyword changed</option><option value="listing">Listing changed</option><option value="price">Price or voucher changed</option><option value="stock">Stock event</option><option value="promotion">Marketplace promotion</option><option value="note">Other note</option></select></label>
                            <label><span>When</span><input type="datetime-local" name="event_at" required></label>
                            <label class="admin-ad-view-field-wide"><span>Title</span><input name="title" placeholder="Budget raised for payday test" required></label>
                            <label><span>Before</span><input name="before_value" placeholder="Rp 175.000/day"></label>
                            <label><span>After</span><input name="after_value" placeholder="Rp 250.000/day"></label>
                            <label class="admin-ad-view-field-wide"><span>Tags</span><input name="tags" placeholder="payday, scale-test"></label>
                            <label class="admin-ad-view-field-wide"><span>Notes</span><textarea name="note" rows="3" placeholder="Why you changed it, what you expect, anything outside Shopee"></textarea></label>
                            <button class="admin-primary-btn" type="submit">Add to the timeline</button>
                        </form>
                    </article>

                    <article class="admin-panel admin-ad-view-events-panel">
                        <div class="admin-panel-head"><div><span class="admin-panel-kicker">Timeline</span><h3>Actions in this period</h3></div><span class="admin-panel-meta" data-ad-view-events-meta></span></div>
                        <div class="admin-event-feed" data-ad-view-events><p class="admin-empty">No actions recorded in this period.</p></div>
                    </article>
                </section>

                <section class="admin-panel admin-ad-view-library-panel" hidden>
                    <div class="admin-panel-head"><div><span class="admin-panel-kicker">All Imported Campaigns</span><h3>Names, tags, status, and performance</h3></div><span class="admin-panel-meta" data-ad-view-library-meta>0 campaigns</span></div>
                    <div class="admin-table-wrap">
                        <table class="admin-table admin-ad-view-table">
                            <thead><tr><th>Campaign</th><th>Account</th><th>Status</th><th>Placement</th><th>Spend</th><th>Net revenue</th><th>Net ROAS</th><th>Tags</th></tr></thead>
                            <tbody data-ad-view-library><tr><td colspan="8" class="admin-empty">Sync Shopee Ads to populate the library.</td></tr></tbody>
                        </table>
                    </div>
                </section>

                <dialog class="admin-ad-view-editor" data-ad-view-editor>
                    <form method="dialog" class="admin-ad-view-editor-card" data-ad-view-editor-form>
                        <div class="admin-panel-head"><div><span class="admin-panel-kicker">Ad Settings</span><h3>Edit your dashboard name</h3></div><button type="button" class="admin-icon-btn" data-ad-view-editor-close aria-label="Close">×</button></div>
                        <p data-ad-view-editor-source></p>
                        <input type="hidden" name="campaign_key">
                        <label><span>Dashboard name</span><input name="alias_name" maxlength="180" placeholder="Give this ad a clear working name"></label>
                        <label><span>Tags</span><input name="tags" placeholder="bubur, scale, payday"></label>
                        <label><span>COGS per attributed item (Rp)</span><input name="unit_cogs_override" type="number" min="0" step="1" placeholder="Leave blank to use linked SKU COGS"></label>
                        <small>COGS is matched from Shopee seller SKUs when possible. Use this override only when the campaign cannot be linked automatically.</small>
                        <div class="admin-ad-view-editor-actions"><button type="button" class="admin-ghost-btn" data-ad-view-editor-close>Cancel</button><button type="submit" class="admin-primary-btn">Save changes</button></div>
                    </form>
                </dialog>
                <dialog class="admin-ad-view-editor admin-ad-view-credit-alert-dialog" data-ad-view-credit-alert-dialog>
                    <form method="dialog" class="admin-ad-view-editor-card" data-ad-view-credit-alert-form>
                        <div class="admin-panel-head">
                            <div><span class="admin-panel-kicker">Ad Credit Alerts</span><h3>Low-balance triggers</h3></div>
                            <button type="button" class="admin-icon-btn" data-ad-view-credit-alert-close aria-label="Close">×</button>
                        </div>
                        <p>Set the Shopee ad balance that should trigger the repeating red alert for each account.</p>
                        <div class="admin-ad-view-credit-alert-fields">
                            <label><span>Jenang Gemi</span><span class="admin-ad-view-currency-input"><b>Rp</b><input type="number" name="jenang-gemi-shopee" min="0" step="1" inputmode="numeric" required></span></label>
                            <label><span>ZERO</span><span class="admin-ad-view-currency-input"><b>Rp</b><input type="number" name="zero-shopee" min="0" step="1" inputmode="numeric" required></span></label>
                            <label><span>ZFIT</span><span class="admin-ad-view-currency-input"><b>Rp</b><input type="number" name="zfit-shopee" min="0" step="1" inputmode="numeric" required></span></label>
                        </div>
                        <small>The alert starts when an account balance is equal to or below its trigger and stops after the balance rises above it.</small>
                        <p class="admin-form-error" data-ad-view-credit-alert-error hidden></p>
                        <div class="admin-ad-view-editor-actions"><button type="button" class="admin-ghost-btn" data-ad-view-credit-alert-close>Cancel</button><button type="submit" class="admin-primary-btn">Save triggers</button></div>
                    </form>
                </dialog>
            </section>

                    <section class="admin-view ed-ws" data-view-panel="website">
                <div class="ed-ws-head" data-website-header>
                    <div class="ed-ws-sites" role="tablist" aria-label="Site" data-website-selector>
                        <span class="ed-ws-sites-thumb" aria-hidden="true"></span>
                        <button type="button" role="tab" aria-selected="false" data-website-open="zero_foods"><span class="ed-ws-wordmark">Zero Foods</span><small>hub · one cart</small></button>
                        <button type="button" role="tab" aria-selected="true" data-website-open="jenang_gemi"><img class="ed-ws-logo is-jg" src="../assets/launch/jg-logo.png" alt="Jenang Gemi" width="92" height="18"><small>jenanggemi.com</small></button>
                        <button type="button" role="tab" aria-selected="false" data-website-open="zero"><img class="ed-ws-logo is-zero" src="../assets/launch/zero-logo.png" alt="ZERO" width="56" height="16"><small>zerofoods.id</small></button>
                    </div>
                    <div class="ed-ws-tabs" role="tablist" aria-label="Section" data-website-tabs>
                        <button type="button" role="tab" aria-selected="false" data-website-tab="hub_overview" data-website-tab-site="zero_foods" hidden>Overview</button>
                        <button type="button" role="tab" aria-selected="false" data-website-tab="hub_products" data-website-tab-site="zero_foods" hidden>Product pages</button>
                        <button type="button" role="tab" aria-selected="false" data-website-tab="hub_orders" data-website-tab-site="zero_foods" hidden>Orders</button>
                        <button type="button" role="tab" aria-selected="false" data-website-tab="hub_vouchers" data-website-tab-site="zero_foods" hidden>Voucher codes</button>
                        <button type="button" role="tab" aria-selected="false" data-website-tab="hub_resellers" data-website-tab-site="zero_foods" hidden>Resellers</button>
                        <button type="button" role="tab" aria-selected="true" data-website-tab="analytics">Analytics</button>
                        <button type="button" role="tab" aria-selected="false" data-website-tab="items" data-website-tab-site="jenang_gemi">Items for sale</button>
                        <button type="button" role="tab" aria-selected="false" data-website-tab="catalog" data-website-tab-site="zero" hidden>Catalog</button>
                        <button type="button" role="tab" aria-selected="false" data-website-tab="voucher" data-website-tab-site="zero" hidden>Event voucher</button>
                        <button type="button" role="tab" aria-selected="false" data-website-tab="discounts">Discounts</button>
                    </div>
                    <span class="ed-ws-status"><i aria-hidden="true"></i><span data-website-last-updated>Waiting for the first sync</span><span class="ed-ws-status-ips">· <span data-website-excluded-ip-count>0</span> <span data-website-excluded-ip-word>owner IPs</span> hidden from these numbers</span></span>
                </div>

                <div class="ed-ws-detail" data-website-detail>
                <div class="ed-ws-site ed-hub" data-zerofoods-hub data-endpoint="../api/zerofoods-commerce/" data-csrf="<?php echo htmlspecialchars($marketplaceAuthCsrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" hidden>
                <p class="admin-form-error ed-hub-error" data-hub-error role="alert" hidden></p>

                <div class="ed-ws-pane ed-hub-overview" data-website-pane="hub_overview" hidden>
                    <div class="ed-ws-kpis" aria-label="Zero Foods store, last 7 days">
                        <div class="ed-ws-kpi"><span>Paid orders</span><strong data-hub-kpi="paid_7d">—</strong><small>Last 7 days</small></div>
                        <div class="ed-ws-kpi"><span>Product sales</span><strong data-hub-kpi="revenue_7d">—</strong><small>Last 7 days, before shipping</small></div>
                        <div class="ed-ws-kpi"><span>To ship</span><strong data-hub-kpi="to_ship">—</strong><small>Paid, courier not booked</small></div>
                        <div class="ed-ws-kpi"><span>In transit</span><strong data-hub-kpi="in_transit">—</strong><small>With the courier</small></div>
                        <div class="ed-ws-kpi"><span>Reseller requests</span><strong data-hub-kpi="resellers_new">—</strong><small>Not answered yet</small></div>
                    </div>
                    <div class="ed-hub-two">
                        <article class="ed-ws-card ed-ws-tcard">
                            <div class="ed-ws-tcard-head"><div><h2>Sites</h2><p>One cart and one checkout serve every site</p></div></div>
                            <div class="ed-ws-tscroll">
                                <table class="ed-ws-table">
                                    <thead><tr><th scope="col">Site</th><th scope="col">Address</th><th scope="col">Role</th><th scope="col" class="is-num">Products on sale</th><th scope="col"><span class="ed-hub-sr">Manage</span></th></tr></thead>
                                    <tbody data-hub-sites><tr><td colspan="5" class="admin-empty">Loading the sites…</td></tr></tbody>
                                </table>
                            </div>
                        </article>
                        <section class="ed-ws-card ed-hub-ready" aria-labelledby="ed-hub-ready-title" aria-live="polite">
                            <div><h2 id="ed-hub-ready-title">Checkout</h2><p data-hub-ready-line>Checking…</p></div>
                            <ul class="ed-hub-steps" data-hub-ready-steps></ul>
                            <p class="ed-hub-note">Checkout is switched on and off on the server (<code>zerofoods_commerce_enabled</code>), not from this page.</p>
                        </section>
                    </div>
                </div>

                <div class="ed-ws-pane ed-hub-products" data-website-pane="hub_products" hidden>
                    <article class="ed-ws-card ed-ws-tcard">
                        <div class="ed-ws-tcard-head">
                            <div><h2>Product pages</h2><p>Words, pictures and ingredients shown on zerofoods.id · prices and stock stay with each brand's store</p></div>
                            <button type="button" class="ed-ws-tbtn" data-hub-product-new>Add a product page</button>
                        </div>
                        <div class="ed-ws-tscroll">
                            <table class="ed-ws-table">
                                <thead><tr><th scope="col">Product</th><th scope="col">Brand</th><th scope="col">Sells</th><th scope="col">Ingredients</th><th scope="col">Status</th><th scope="col"><span class="ed-hub-sr">Edit</span></th></tr></thead>
                                <tbody data-hub-products><tr><td colspan="6" class="admin-empty">Loading product pages…</td></tr></tbody>
                            </table>
                        </div>
                    </article>
                    <section class="ed-ws-card ed-hub-form-card" aria-labelledby="ed-hub-product-title" data-hub-product-card hidden>
                        <form class="ed-hub-form" data-hub-product-form novalidate>
                            <div><h2 id="ed-hub-product-title" data-hub-product-title>Product page</h2><p data-hub-product-meta></p></div>
                            <div class="ed-hub-grid">
                                <label class="ed-ws-field"><span class="ed-ws-lab">Page ID <small>lowercase letters, numbers, dashes</small></span><input name="id" maxlength="79" autocomplete="off" spellcheck="false" required></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Brand</span><select name="brand" required><option value="zero">ZERO</option><option value="zfit">ZFIT</option><option value="jenanggemi">Jenang Gemi</option></select></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Sells this store product</span><select name="product_slug" required data-hub-product-slug></select></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Name</span><input name="name" maxlength="120" required></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Kind <small>e.g. Zero-calorie syrup</small></span><input name="kind" maxlength="60"></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">One-line summary</span><input name="tagline" maxlength="160"></label>
                                <label class="ed-ws-field is-wide"><span class="ed-ws-lab">Description</span><textarea name="description" rows="4" maxlength="1500"></textarea></label>
                                <label class="ed-ws-field is-wide"><span class="ed-ws-lab">Ingredients <small>one per line, in label order · leave empty if not published yet</small></span><textarea name="ingredients" rows="5"></textarea></label>
                                <label class="ed-ws-field is-wide"><span class="ed-ws-lab">Ingredients note <small>e.g. "As printed on the label."</small></span><input name="ingredients_note" maxlength="500"></label>
                                <label class="ed-ws-field is-wide"><span class="ed-ws-lab">Colouring <small>say what is added, or that none is</small></span><input name="colouring" maxlength="300"></label>
                                <label class="ed-ws-field is-wide"><span class="ed-ws-lab">Facts <small>one per line as "Label: value" · only what a label or lab report shows</small></span><textarea name="facts" rows="4"></textarea></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Lab report</span><select name="lab" data-hub-product-lab><option value="">None published</option></select></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Order on the page <small>lower comes first</small></span><input name="sort_order" type="number" min="0" max="10000" step="1" value="100"></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Word for the options <small>e.g. Flavour</small></span><input name="option_label" maxlength="30"></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Word for the sizes <small>e.g. Size</small></span><input name="size_label" maxlength="30"></label>
                                <label class="ed-ws-field is-wide"><span class="ed-ws-lab">Pictures per option <small>one per line as "option-id = link" · HTTPS link or a site path such as img/syrup-plain.webp</small></span><textarea name="images" rows="4" spellcheck="false"></textarea></label>
                                <label class="ed-ws-field is-wide"><span class="ed-ws-lab">More pictures <small>one link per line, up to 12</small></span><textarea name="gallery" rows="3" spellcheck="false"></textarea></label>
                            </div>
                            <label class="ed-ws-switch is-field"><input type="checkbox" role="switch" name="visible" checked><span data-hub-product-visible-label>Shown on the site</span></label>
                            <p class="admin-form-error" data-hub-product-error hidden></p>
                            <div class="ed-ws-actions"><button type="button" class="ed-ws-btn" data-hub-product-cancel>Cancel</button><button type="submit" class="ed-ws-pbtn">Save product page</button></div>
                        </form>
                    </section>
                </div>

                <div class="ed-ws-pane ed-hub-orders" data-website-pane="hub_orders" hidden>
                    <article class="ed-ws-card ed-ws-tcard">
                        <div class="ed-ws-tcard-head">
                            <div><h2>Orders</h2><p>One payment and one parcel per order, whichever brands are in it</p></div>
                            <label class="ed-hub-filter"><span class="ed-hub-sr">Show</span><select data-hub-orders-filter aria-label="Show orders"><option value="">All orders</option><option value="unpaid">Waiting for payment</option><option value="to_ship">Paid, to ship</option><option value="in_transit">With the courier</option><option value="delivered">Delivered</option></select></label>
                        </div>
                        <div class="ed-ws-tscroll">
                            <table class="ed-ws-table">
                                <thead><tr><th scope="col">Order</th><th scope="col">Customer and address</th><th scope="col">Courier</th><th scope="col" class="is-num">Total</th><th scope="col">Payment and parcel</th><th scope="col"><span class="ed-hub-sr">Actions</span></th></tr></thead>
                                <tbody data-hub-orders><tr><td colspan="6" class="admin-empty">Loading orders…</td></tr></tbody>
                            </table>
                        </div>
                        <div class="ed-table-foot"><span data-hub-orders-foot></span></div>
                    </article>
                </div>

                <div class="ed-ws-pane ed-hub-vouchers" data-website-pane="hub_vouchers" hidden>
                    <article class="ed-ws-card ed-ws-tcard">
                        <div class="ed-ws-tcard-head">
                            <div><h2>Voucher codes</h2><p>Codes are saved as one-way hashes, so only a hint is shown here</p></div>
                            <button type="button" class="ed-ws-tbtn" data-hub-voucher-new>Add a voucher code</button>
                        </div>
                        <div class="ed-ws-tscroll">
                            <table class="ed-ws-table">
                                <thead><tr><th scope="col">Code</th><th scope="col">Name</th><th scope="col" class="is-num">Discount</th><th scope="col">Covers</th><th scope="col" class="is-num">Minimum spend</th><th scope="col" class="is-num">Used</th><th scope="col">Runs</th><th scope="col">Status</th><th scope="col"><span class="ed-hub-sr">Edit</span></th></tr></thead>
                                <tbody data-hub-vouchers><tr><td colspan="9" class="admin-empty">Loading voucher codes…</td></tr></tbody>
                            </table>
                        </div>
                        <div class="ed-table-foot ed-hub-foot"><span>Product discounts are run on each brand's own store and apply in the shared cart too.</span><span class="ed-hub-actions"><button type="button" class="ed-ws-tbtn" data-hub-go="zero:discounts">ZERO and ZFIT discounts</button><button type="button" class="ed-ws-tbtn" data-hub-go="jenang_gemi:discounts">Jenang Gemi discounts</button></span></div>
                    </article>
                    <section class="ed-ws-card ed-hub-form-card" aria-labelledby="ed-hub-voucher-title" data-hub-voucher-card hidden>
                        <form class="ed-hub-form" data-hub-voucher-form novalidate>
                            <div><h2 id="ed-hub-voucher-title" data-hub-voucher-title>Voucher code</h2><p data-hub-voucher-meta></p></div>
                            <div class="ed-hub-grid">
                                <label class="ed-ws-field"><span class="ed-ws-lab">Code <small data-hub-voucher-code-hint>3 to 40 letters, numbers, dashes</small></span><input name="code" maxlength="40" autocomplete="off" spellcheck="false"></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Name <small>shown to the shopper when it applies</small></span><input name="label" maxlength="160"></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Discount</span><span class="ed-ws-fld"><input name="discount_percent" type="number" min="0.01" max="90" step="0.01" value="10" required class="is-money"><span>%</span></span></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Covers</span><select name="store_scope"><option value="all">Every brand</option><option value="zero">ZERO and ZFIT only</option><option value="jenanggemi">Jenang Gemi only</option></select></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Minimum spend <small>on the products it covers · 0 for none</small></span><span class="ed-ws-fld"><span>Rp</span><input name="min_subtotal" inputmode="numeric" value="0" class="is-money"></span></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Number of uses <small>0 for no limit</small></span><input name="max_uses" type="number" min="0" max="1000000" step="1" value="0"></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Starts · WIB</span><input name="starts_at" type="datetime-local" required></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Ends · WIB</span><input name="ends_at" type="datetime-local" required></label>
                            </div>
                            <fieldset class="ed-ws-field"><legend class="ed-ws-lab">With running discounts</legend>
                                <div class="ed-ws-choice">
                                    <label><input type="radio" name="stacking_mode" value="compound" checked><span><strong>Add on top</strong><small>The voucher applies after other discounts</small></span></label>
                                    <label><input type="radio" name="stacking_mode" value="override"><span><strong>Replace others</strong><small>Only the voucher applies</small></span></label>
                                </div>
                            </fieldset>
                            <label class="ed-ws-switch is-field"><input type="checkbox" role="switch" name="is_enabled" checked><span data-hub-voucher-enabled-label>Voucher on</span></label>
                            <p class="admin-form-error" data-hub-voucher-error hidden></p>
                            <div class="ed-ws-actions"><button type="button" class="ed-ws-btn" data-hub-voucher-cancel>Cancel</button><button type="submit" class="ed-ws-pbtn">Save voucher code</button></div>
                        </form>
                    </section>
                </div>

                <div class="ed-ws-pane ed-hub-resellers" data-website-pane="hub_resellers" hidden>
                    <article class="ed-ws-card ed-ws-tcard">
                        <div class="ed-ws-tcard-head">
                            <div><h2>Reseller and drop-ship requests</h2><p>Sent from the form on zerofoods.id</p></div>
                            <label class="ed-hub-filter"><span class="ed-hub-sr">Show</span><select data-hub-resellers-filter aria-label="Show requests"><option value="">All requests</option><option value="new">New</option><option value="contacted">Contacted</option><option value="approved">Approved</option><option value="declined">Declined</option></select></label>
                        </div>
                        <div class="ed-hub-requests" data-hub-resellers><p class="admin-empty">Loading requests…</p></div>
                    </article>
                </div>
                </div>

                <div class="ed-ws-pane" data-website-pane="analytics">
                    <div class="ed-ws-toolbar">
                        <div class="ed-ws-seg is-time admin-sliding-chart-toggle" data-website-timeframe-controls data-sliding-chart-toggle role="radiogroup" aria-label="Timeframe">
                            <button type="button" role="radio" aria-checked="false" class="admin-toggle-pill" data-website-timeframe="1h">1H</button>
                            <button type="button" role="radio" aria-checked="false" class="admin-toggle-pill" data-website-timeframe="24h">24H</button>
                            <button type="button" role="radio" aria-checked="true" class="admin-toggle-pill is-active" data-website-timeframe="7d">7D</button>
                            <button type="button" role="radio" aria-checked="false" class="admin-toggle-pill" data-website-timeframe="30d">30D</button>
                            <button type="button" role="radio" aria-checked="false" class="admin-toggle-pill" data-website-timeframe="90d">90D</button>
                            <button type="button" role="radio" aria-checked="false" class="admin-toggle-pill" data-website-timeframe="all">All</button>
                        </div>
                        <div class="ed-ws-seg is-metric admin-sliding-chart-toggle" data-website-metric-controls data-sliding-chart-toggle role="radiogroup" aria-label="Chart">
                            <button type="button" role="radio" aria-checked="true" class="admin-toggle-pill is-active" data-website-metric="visitors">Visitors</button>
                            <button type="button" role="radio" aria-checked="false" class="admin-toggle-pill" data-website-metric="page_views">Page views</button>
                            <button type="button" role="radio" aria-checked="false" class="admin-toggle-pill" data-website-metric="add_to_cart_events">Add to cart</button>
                            <button type="button" role="radio" aria-checked="false" class="admin-toggle-pill" data-website-metric="checkout_clicks">Checkout</button>
                        </div>
                        <span class="ed-ws-links"><a class="ed-ws-link" href="../blog-builder/">Blog studio</a><a class="ed-ws-link" href="../dashboard/?view=campaigns" data-dashboard-view-link="home">Campaigns</a><a class="ed-ws-link" href="../affiliate-program/">Affiliates</a></span>
                    </div>
                    <div class="ed-ws-kpis" aria-label="Website traffic">
                        <div class="ed-ws-kpi"><span>Visitors</span><strong data-website-summary-total-visitors>—</strong><small>Unique sessions</small></div>
                        <div class="ed-ws-kpi"><span>Page views</span><strong data-website-summary-page-views>—</strong><small>Browser page loads</small></div>
                        <div class="ed-ws-kpi"><span>Add to cart</span><strong data-website-summary-add-to-cart>—</strong><small data-website-cart-share>Of visitors</small></div>
                        <div class="ed-ws-kpi"><span>Checkout intent</span><strong data-website-summary-checkout>—</strong><small data-website-checkout-note>WhatsApp checkout clicks</small></div>
                        <div class="ed-ws-kpi"><span>Time on site</span><strong data-website-summary-time-spent>—</strong><small>Average per visit</small></div>
                    </div>
                    <div class="ed-ws-split">
                        <article class="ed-ws-card ed-ws-chart" data-chart-id="WS">
                            <div class="ed-ws-card-head"><div><h2 data-website-trend-title>Visitors by day</h2><p data-website-trend-meta>Last 7 days</p></div></div>
                            <div class="ed-chart-legend" aria-hidden="true"><span><i data-website-legend-swatch></i><span data-website-legend-label>Visitors</span></span></div>
                            <div class="admin-chart-surface"><canvas class="admin-chart-canvas" data-website-trend-chart width="1200" height="400"></canvas></div>
                        </article>
                        <div class="ed-ws-sales" aria-label="Website sales">
                            <div class="ed-ws-kpi"><span>Top region</span><strong data-website-summary-top-region>—</strong><small data-website-region-share>Of visitors</small></div>
                            <div class="ed-ws-kpi" title="Paid website orders, all time"><span>Paid orders</span><strong data-website-paid-orders>—</strong><small>Confirmed only</small></div>
                            <div class="ed-ws-kpi" title="Units on paid orders, all time"><span>Paid units</span><strong data-website-paid-quantity>—</strong><small>Line-item units</small></div>
                            <div class="ed-ws-kpi" title="Revenue of paid orders after discounts, all time"><span>Paid revenue</span><strong data-website-paid-revenue>—</strong><small>After discounts</small></div>
                        </div>
                    </div>
                    <article class="ed-ws-card ed-ws-tcard ed-ws-orders">
                        <div class="ed-ws-tcard-head"><div><h2>Latest website orders</h2></div><a class="ed-ws-tbtn" href="./?view=orders" data-dashboard-view-link="orders">All orders</a></div>
                        <div class="ed-ws-tscroll">
                            <table class="ed-ws-table">
                                <thead><tr><th scope="col">Order</th><th scope="col">Customer</th><th scope="col" class="is-num">Items</th><th scope="col" class="is-num">Total</th><th scope="col">Status</th></tr></thead>
                                <tbody data-website-orders><tr><td colspan="5" class="admin-empty">Loading orders…</td></tr></tbody>
                            </table>
                        </div>
                        <div class="ed-table-foot"><span data-website-orders-foot></span></div>
                    </article>
                </div>

                <div class="ed-ws-site" data-jenang-gemi-store-panel hidden>
                <div class="ed-ws-pane ed-ws-items" data-website-pane="items" hidden>
                    <article class="ed-ws-card ed-ws-tcard">
                        <div class="ed-ws-tcard-head">
                            <div><h2>Items for sale</h2><p>Linked to the SKU database · price and visibility are set here</p></div>
                            <label class="ed-ws-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><input type="search" placeholder="SKU or product" aria-label="SKU or product" data-ws-items-search></label>
                        </div>
                        <div class="ed-ws-tscroll">
                            <table class="ed-ws-table ed-ws-items-table">
                                <thead><tr><th scope="col">SKU</th><th scope="col">Product</th><th scope="col" class="is-num">Stock</th><th scope="col" class="is-num">COGS</th><th scope="col" class="is-num">Price</th><th scope="col">Status</th><th scope="col"><span class="ed-sr">Edit</span></th></tr></thead>
                                <tbody data-ws-items-body><tr><td colspan="7" class="admin-empty">Loading the Jenang Gemi catalog…</td></tr></tbody>
                            </table>
                        </div>
                        <div class="ed-table-foot"><span data-ws-items-foot></span><span class="ed-pager" data-ws-items-pager hidden><button type="button" aria-label="Previous page" data-ws-items-page="-1"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button><span data-ws-items-page-text></span><button type="button" aria-label="Next page" data-ws-items-page="1"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button></span></div>
                    </article>
                    <section class="ed-ws-card ed-ws-edit" aria-labelledby="ed-ws-item-title">
                        <form class="ed-ws-edit-form" data-ws-item-form novalidate>
                            <div><h2 id="ed-ws-item-title" data-ws-item-title>Choose an item</h2><p class="ed-ws-mono" data-ws-item-meta>Pick Edit on a row to change its price or visibility</p></div>
                            <label class="ed-ws-field" data-ws-item-sku-field hidden><span class="ed-ws-lab">SKU database code</span><input name="sku" maxlength="12" placeholder="12-character SKU" autocomplete="off" spellcheck="false"></label>
                            <label class="ed-ws-field"><span class="ed-ws-lab">Website price</span><span class="ed-ws-fld"><span>Rp</span><input name="price" inputmode="numeric" autocomplete="off" aria-label="Website price" class="is-money"></span><small data-ws-item-margin></small></label>
                            <button type="button" role="switch" aria-checked="false" class="ed-ws-switch" data-ws-item-visible><span class="ed-ws-switch-track" aria-hidden="true"></span><span><span data-ws-item-visible-label>Hidden from the website</span><small>On jenanggemi.com</small></span></button>
                            <p class="admin-form-error" data-jg-store-error hidden></p>
                            <div class="ed-ws-actions"><button type="button" class="ed-ws-btn" data-ws-item-cancel>Cancel</button><button type="submit" class="ed-ws-pbtn" data-ws-item-save>Save</button></div>
                        </form>
                    </section>
                </div>
                <div class="ed-ws-pane ed-ws-disc" data-website-pane="discounts" data-ws-discounts="jenang_gemi" hidden></div>
                </div>

                <div class="ed-ws-site" data-zero-store-panel hidden>
                <div class="ed-ws-pane ed-ws-voucher" data-website-pane="voucher" hidden>
                    <section class="ed-ws-card" aria-labelledby="ed-ws-voucher-title">
                        <form class="ed-ws-voucher-form" data-zero-voucher-form>
                            <div><h2 id="ed-ws-voucher-title">Event voucher</h2><p>The code is saved as a one-way hash and never appears in the website’s source or catalog feed.</p></div>
                            <div class="ed-ws-voucher-grid">
                                <label class="ed-ws-field"><span class="ed-ws-lab">Voucher code <span data-zero-voucher-code-hint>· none saved</span></span><span class="ed-ws-fld"><input name="code" type="password" minlength="4" maxlength="64" autocomplete="new-password" placeholder="New code" class="is-code"></span></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Discount</span><span class="ed-ws-fld"><input name="discount_percent" type="number" min="0.01" max="100" step="0.01" value="15" required class="is-money"><span>%</span></span></label>
                                <label class="ed-ws-switch is-field"><input type="checkbox" role="switch" name="is_enabled" checked><span data-zero-voucher-switch-label>Voucher on</span></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Starts · WIB</span><input name="starts_at" type="datetime-local" required></label>
                                <label class="ed-ws-field"><span class="ed-ws-lab">Ends · WIB</span><input name="ends_at" type="datetime-local" required></label>
                            </div>
                            <fieldset class="ed-ws-field"><legend class="ed-ws-lab">With other discounts</legend>
                                <div class="ed-ws-choice">
                                    <label><input type="radio" name="stacking_mode" value="compound" checked><span><strong>Add on top</strong><small>The voucher applies after other discounts</small></span></label>
                                    <label><input type="radio" name="stacking_mode" value="override"><span><strong>Replace others</strong><small>Only the voucher applies</small></span></label>
                                </div>
                            </fieldset>
                            <p class="admin-form-error" data-zero-voucher-error hidden></p>
                            <div class="ed-ws-actions"><button type="reset" class="ed-ws-btn" data-zero-voucher-cancel>Cancel</button><button type="submit" class="ed-ws-pbtn">Save voucher</button></div>
                        </form>
                    </section>
                    <section class="ed-ws-card ed-ws-voucher-state" data-zero-voucher-status aria-live="polite">
                        <span class="ed-ws-state"><i aria-hidden="true"></i><span>Not set up</span></span>
                        <p>Save a code and its dates to offer the event voucher.</p>
                    </section>
                </div>
                <div class="ed-ws-pane ed-ws-catalog" data-website-pane="catalog" hidden>

                    <article class="admin-panel admin-panel-wide zero-catalog-panel" data-zero-catalog-editor>
                        <div class="admin-panel-head"><div><span class="admin-panel-kicker">ZERO Store</span><h3>Website catalog</h3><p>Manage each flavor and all its sizes in one place.</p></div><div class="admin-inline-actions"><a class="admin-soft-btn" href="https://zerofoods.id/catalog/" target="_blank" rel="noopener">View website ↗</a><button type="button" class="admin-primary-btn" data-catalog-add>Add flavor / size</button></div></div>
                        <div class="zero-catalog-toolbar"><label>Product<select data-catalog-product><option value="">All products</option><option value="syrup">ZERO Syrup</option><option value="drops">ZERO Drops</option><option value="maple-topping">ZERO Maple Topping</option><option value="fiber-syrup">ZFIT Fiber Syrup</option><option value="acvs">ZFIT ACVS</option></select></label><label>Find a flavor<input type="search" placeholder="Flavor or SKU…" data-catalog-search></label><span data-catalog-count></span></div>
                        <p class="zero-catalog-status" data-catalog-status role="status" aria-live="polite"></p>
                        <div class="zero-catalog-workspace"><div class="zero-catalog-list" data-catalog-list><p class="admin-empty">Loading flavors…</p></div><form data-catalog-editor-form class="zero-catalog-editor"><p class="admin-empty">Select a flavor to edit its sizes.</p></form></div>
                        <dialog class="zero-catalog-dialog" data-catalog-add-dialog><form data-catalog-add-form><div class="admin-panel-head"><div><span class="admin-panel-kicker">SKU Database → Website</span><h3>Add flavor / size</h3></div><button type="button" class="admin-soft-btn" data-catalog-add-close aria-label="Close">×</button></div><label>Find a SKU<input type="search" placeholder="Product, flavor, size or SKU…" data-catalog-candidate-search></label><div class="zero-catalog-candidates" data-catalog-candidates></div><p data-catalog-add-status role="status"></p><div class="admin-inline-actions"><a class="admin-soft-btn" href="/sku-db/new/" target="_blank" rel="noopener">Create a new SKU ↗</a><button type="submit" class="admin-primary-btn">Add selected sizes</button></div></form></dialog>
                    </article>
                </div>
                <div class="ed-ws-pane ed-ws-disc" data-website-pane="discounts" data-ws-discounts="zero" hidden></div>
                <p class="admin-form-error" data-zero-store-error hidden></p>
                </div>
                </div>
                    </section>

                    <section class="admin-view ed-act" data-view-panel="hard-set">
                <section class="ed-act-card ed-act-hero" aria-labelledby="ed-act-title">
                    <div class="ed-act-hero-copy">
                        <div><h2 id="ed-act-title">Big Set</h2><p data-hard-set-activation>Checking the cutover…</p></div>
                        <strong class="ed-act-state" data-hard-set-state>…</strong>
                        <p class="ed-act-explain" data-hard-set-explanation>Website metrics are live. Website order intake and automatic marketplace shipment arrangement stay off until Big Set is switched on.</p>
                    </div>
                    <div class="ed-act-switch-wrap">
                        <button type="button" class="ed-act-switch" role="switch" data-hard-set-switch aria-checked="false" aria-label="Turn on Big Set" disabled>
                            <span class="ed-act-knob" aria-hidden="true"><svg viewBox="0 0 24 24"><path data-hard-set-knob-icon d="M7 10.5h10a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-5.5a2 2 0 0 1 2-2zM8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/></svg></span>
                        </button>
                        <span class="ed-act-note" data-hard-set-switch-note>Unlock with Branch credentials to use the switch</span>
                    </div>
                </section>
                <section class="ed-act-card ed-act-lock" data-hard-set-access aria-labelledby="ed-act-lock-title">
                    <div class="ed-act-lock-head">
                        <span class="ed-act-lock-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path data-hard-set-lock-icon d="M7 10.5h10a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-5.5a2 2 0 0 1 2-2zM8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/></svg></span>
                        <div><h2 id="ed-act-lock-title" data-hard-set-access-title>Unlock the switch</h2><p data-hard-set-access-note>Same Branch username and password as the SKU database</p></div>
                    </div>
                    <form class="ed-act-lock-form" data-hard-set-unlock-form>
                        <input name="username" autocomplete="username" placeholder="Branch username" aria-label="Branch username" required>
                        <input name="password" type="password" autocomplete="current-password" placeholder="Branch password" aria-label="Branch password" required>
                        <button type="submit" class="ed-act-primary">Unlock controls</button>
                    </form>
                    <div class="ed-act-signed" data-hard-set-signed hidden><span>Signed in</span><b data-hard-set-user></b></div>
                    <button type="button" class="ed-act-secondary" data-hard-set-relock hidden>Lock again</button>
                    <p class="admin-form-error" data-hard-set-access-error hidden></p>
                </section>
                <section class="ed-act-card ed-act-ready" aria-labelledby="ed-act-ready-title">
                    <div class="ed-act-card-head">
                        <div><h2 id="ed-act-ready-title">Readiness</h2><p class="ed-act-ready-line" data-hard-set-ready-line><i aria-hidden="true"></i><span>Checking…</span></p></div>
                        <button type="button" class="ed-act-btn" data-hard-set-recheck><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12a7 7 0 1 1-2-4.9M19 5v3.5h-3.5"/></svg>Check again</button>
                    </div>
                    <div class="ed-act-ready-grid" data-hard-set-readiness aria-live="polite"><p class="admin-empty">Loading readiness…</p></div>
                </section>
                <section class="ed-act-card ed-act-audit" aria-labelledby="ed-act-audit-title">
                    <div><h2 id="ed-act-audit-title">Activation record</h2><p>Permanent · cannot be edited or removed</p></div>
                    <div class="ed-act-events" data-hard-set-audit><p class="ed-act-none">Loading…</p></div>
                </section>
                    </section>

                    <section class="admin-view admin-view-settings" data-view-panel="settings">
                <!-- Preferences board: theme tiles, locale with a live preview, Shopee authorization, ignored
                     browsers, the assistant connection and an API health summary. -->
                <section class="ed-pref" aria-label="Appearance and preferences">
                    <article class="ed-pref-card ed-pref-theme" aria-labelledby="pref-theme-title">
                        <div class="ed-pref-head"><div><h2 id="pref-theme-title">Theme</h2><p>Saved for this browser</p></div></div>
                        <div class="ed-pref-themes" data-theme-options role="radiogroup" aria-labelledby="pref-theme-title">
                            <button type="button" role="radio" class="ed-pref-tile" data-theme-option="dark" aria-checked="false" aria-pressed="false"><span class="ed-pref-mini" aria-hidden="true"><span class="ed-pref-mini-nav"><i></i><i></i><i></i></span><span class="ed-pref-mini-panel"><i></i><i></i><i></i></span></span><span class="ed-pref-tile-label"><span class="ed-pref-radio" aria-hidden="true"><i></i></span>Dark</span></button>
                            <button type="button" role="radio" class="ed-pref-tile" data-theme-option="light" aria-checked="false" aria-pressed="false"><span class="ed-pref-mini is-light" aria-hidden="true"><span class="ed-pref-mini-nav"><i></i><i></i><i></i></span><span class="ed-pref-mini-panel"><i></i><i></i><i></i></span></span><span class="ed-pref-tile-label"><span class="ed-pref-radio" aria-hidden="true"><i></i></span>Light</span></button>
                            <button type="button" role="radio" class="ed-pref-tile" data-theme-option="system" aria-checked="false" aria-pressed="false"><span class="ed-pref-mini is-system" aria-hidden="true"><span class="ed-pref-mini-nav"><i></i><i></i><i></i></span><span class="ed-pref-mini-panel"><i></i><i></i><i></i></span><span class="ed-pref-mini-split"><i></i><i></i></span></span><span class="ed-pref-tile-label"><span class="ed-pref-radio" aria-hidden="true"><i></i></span>System</span></button>
                        </div>
                        <p class="ed-pref-note" data-theme-note>Charcoal panels on a near-black frame.</p>
                    </article>

                    <article class="ed-pref-card ed-pref-locale" aria-labelledby="pref-locale-title">
                        <div class="ed-pref-head">
                            <div><h2 id="pref-locale-title">Locale and time</h2><p>Used on every page and export</p></div>
                            <div class="ed-pref-preview" aria-live="polite" aria-label="Formatting preview">
                                <strong data-regional-preview-date>Loading the preview…</strong>
                                <span data-regional-preview-currency>Rp 1.234.567</span>
                            </div>
                        </div>
                        <form class="ed-pref-locale-grid" data-regional-defaults-form>
                            <div class="ed-pref-field" data-pref-field="timezone">
                                <span id="pref-timezone-label">Timezone</span>
                                <select name="timezone" data-regional-setting hidden>
                                    <option value="Asia/Jakarta">Jakarta · WIB</option>
                                    <option value="Asia/Singapore">Singapore · SGT</option>
                                    <option value="UTC">UTC</option>
                                    <option value="America/New_York">US Eastern · ET</option>
                                    <option value="America/Los_Angeles">US Pacific · PT</option>
                                </select>
                                <button type="button" class="ed-pref-select" data-pref-select="timezone" aria-haspopup="listbox" aria-expanded="false" aria-labelledby="pref-timezone-label pref-timezone-value"><span id="pref-timezone-value" data-pref-shown></span><small data-pref-hint></small><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4"/></svg></button>
                                <div class="ed-pref-menu" role="listbox" data-pref-menu="timezone" aria-labelledby="pref-timezone-label" tabindex="-1" hidden></div>
                            </div>
                            <div class="ed-pref-field" data-pref-field="numberLocale">
                                <span id="pref-number-label">Number format</span>
                                <select name="numberLocale" data-regional-setting hidden>
                                    <option value="id-ID">Indonesia</option>
                                    <option value="en-US">United States</option>
                                    <option value="en-GB">United Kingdom</option>
                                </select>
                                <button type="button" class="ed-pref-select" data-pref-select="numberLocale" aria-haspopup="listbox" aria-expanded="false" aria-labelledby="pref-number-label pref-number-value"><span id="pref-number-value" data-pref-shown></span><small data-pref-hint></small><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4"/></svg></button>
                                <div class="ed-pref-menu" role="listbox" data-pref-menu="numberLocale" aria-labelledby="pref-number-label" tabindex="-1" hidden></div>
                            </div>
                            <div class="ed-pref-field">
                                <span id="pref-date-label">Date format</span>
                                <select name="dateFormat" data-regional-setting hidden>
                                    <option value="dmy">Day Month Year</option>
                                    <option value="mdy">Month Day Year</option>
                                    <option value="iso">Year-Month-Day</option>
                                </select>
                                <div class="ed-pref-seg" role="radiogroup" aria-labelledby="pref-date-label" data-pref-seg="dateFormat"></div>
                            </div>
                            <div class="ed-pref-field">
                                <span id="pref-currency-label">Currency</span>
                                <select name="currencyDisplay" data-regional-setting hidden>
                                    <option value="symbol">Rp</option>
                                    <option value="code">IDR</option>
                                </select>
                                <div class="ed-pref-seg" role="radiogroup" aria-labelledby="pref-currency-label" data-pref-seg="currencyDisplay"></div>
                            </div>
                        </form>
                    </article>

                    <article class="ed-pref-card ed-pref-shopee" data-marketplace-auth-card aria-labelledby="pref-shopee-title">
                        <div class="ed-pref-head">
                            <div><h2 id="pref-shopee-title">Shopee authorization</h2><p>Renew a shop without API keys. The current connection keeps working until Shopee confirms the new one.</p></div>
                            <button type="button" class="ed-pref-btn" data-marketplace-auth-refresh><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12a7 7 0 1 1-2-4.9M19 5v3.5h-3.5"/></svg>Refresh status</button>
                        </div>
                        <div class="ed-pref-notice" data-marketplace-auth-notice role="status" aria-live="polite" hidden></div>
                        <div class="ed-pref-shops" data-marketplace-auth-list aria-live="polite">
                            <p class="ed-pref-empty">Checking Shopee authorization…</p>
                        </div>
                        <p class="ed-pref-foot">Shopee asks the shop owner or an administrator to sign in and confirm. The dashboard does the rest.</p>
                    </article>

                    <article class="ed-pref-card ed-pref-devices" aria-labelledby="pref-devices-title">
                        <div class="ed-pref-head"><div><h2 id="pref-devices-title">Browsers and devices</h2><p>Ignored browsers are left out of website visitor numbers</p></div></div>
                        <div class="ed-pref-me">
                            <span class="ed-pref-me-line">This browser<b data-current-device-id>Reading this browser’s ID…</b></span>
                            <div class="ed-pref-me-row">
                                <label class="ed-pref-input"><input type="text" name="current_device_label" data-current-device-label placeholder="Label" aria-label="Label for this browser" maxlength="120"></label>
                                <button type="button" class="ed-pref-primary" data-ignore-current-device disabled>Ignore this browser</button>
                            </div>
                        </div>
                        <button type="button" class="ed-pref-add" data-pref-add-device aria-expanded="false" aria-controls="pref-add-device">Add another device ID<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg></button>
                        <form class="ed-pref-add-form" id="pref-add-device" data-device-exclusion-form hidden>
                            <label class="ed-pref-input is-mono"><input type="text" name="device_id" placeholder="device-2a4f…" aria-label="Device ID" maxlength="120" required></label>
                            <button type="submit" class="ed-pref-btn">Ignore</button>
                        </form>
                        <p class="admin-form-error ed-pref-error" data-device-exclusion-error hidden></p>
                        <div class="ed-pref-ignored">
                            <span class="ed-pref-ignored-head">Ignored · <span data-device-exclusion-count>0</span></span>
                            <div class="ed-pref-ignored-list" data-device-exclusion-list>
                                <p class="ed-pref-none">No ignored browsers yet</p>
                            </div>
                        </div>
                    </article>

                    <article class="ed-pref-card ed-pref-assistant" aria-labelledby="pref-assistant-title">
                        <div class="ed-pref-head">
                            <div><h2 id="pref-assistant-title">Assistant connection</h2><p>Approve or switch off each capability in Manage. Activity is kept 180 days.</p></div>
                            <a class="ed-pref-btn" href="../assistant/settings/" aria-label="Manage assistant connection">Manage<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
                        </div>
                        <ul class="ed-pref-caps" aria-label="Capabilities the owner can approve">
                            <li><i aria-hidden="true"></i><span>Read product sales in the configured accounts</span></li>
                            <li><i aria-hidden="true"></i><span>Read dashboard business tables</span></li>
                            <li><i aria-hidden="true"></i><span>Read P&amp;L and allocations for named recipients</span></li>
                            <li><i aria-hidden="true"></i><span>Read and write monthly report notes</span></li>
                        </ul>
                    </article>

                    <article class="ed-pref-card ed-pref-health" aria-labelledby="pref-health-title" data-pref-health>
                        <div class="ed-pref-head">
                            <div><h2 id="pref-health-title">API health</h2><p data-pref-health-meta>Checks marketplace ingest, Store Ops and the dashboard databases</p></div>
                            <a class="ed-pref-btn" href="../api-health/" aria-label="Open API health">Open<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
                        </div>
                        <div class="ed-pref-health-count"><strong data-pref-health-pass>—</strong><span data-pref-health-of>Checking…</span></div>
                        <div class="ed-pref-health-bar" data-pref-health-bar role="img" aria-label="Checks not run yet"></div>
                        <div class="ed-pref-health-list" data-pref-health-list></div>
                    </article>

                    <dialog class="ed-pref-dialog" data-marketplace-auth-dialog aria-labelledby="shopee-renew-title">
                        <form method="dialog" class="ed-pref-dialog-card">
                            <div><h2 id="shopee-renew-title" data-marketplace-auth-dialog-title>Renew Shopee</h2><p data-marketplace-auth-dialog-shop>Secure handoff to Shopee</p></div>
                            <ol>
                                <li><span aria-hidden="true">1</span><span>Sign in to Shopee as the owner or an administrator of this shop.</span></li>
                                <li><span aria-hidden="true">2</span><span>Check that Shopee lists Auto Transactions, then confirm.</span></li>
                                <li><span aria-hidden="true">3</span><span>Shopee sends you back here. API Ingest checks the shop before switching.</span></li>
                                <li><span aria-hidden="true">4</span><span>If Shopee shows another shop, cancel and switch accounts. A mismatch is rejected.</span></li>
                            </ol>
                            <p class="admin-form-error" data-marketplace-auth-dialog-error hidden></p>
                            <div class="ed-pref-dialog-actions">
                                <button type="submit" value="cancel" class="ed-pref-btn" data-marketplace-auth-cancel>Cancel</button>
                                <button type="button" class="ed-pref-primary" data-marketplace-auth-continue>Continue to Shopee<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 5h5v5M19 5l-8 8M17 14v4a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V8a1 1 0 0 1 1-1h4"/></svg></button>
                            </div>
                        </form>
                    </dialog>
                </section>
                    </section>
                </main>
            </div>
        </div>
    </div>
    <!-- Phone tab bar: the phone boards' four tabs. Overview and Orders switch views in place; every
         other page is in the menu. data-ed-tabs tells mobile.js the bar is already in its final shape. -->
    <nav class="admin-mobile-tabbar" data-ed-tabs="4" aria-label="Main">
        <button type="button" class="admin-mobile-tab is-active" data-view-switch="overview" data-ed-tab="overview">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5h5v5H5zM14 5h5v5h-5zM5 14h5v5H5zM14 14h5v5h-5z"/></svg>
            <span>Overview</span>
        </button>
        <button type="button" class="admin-mobile-tab" data-view-switch="orders" data-ed-tab="orders">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4h12v16H6zM9 8h6M9 12h6M9 16h4"/></svg>
            <span>Orders</span>
        </button>
        <a class="admin-mobile-tab" href="/whatsapp-orders/" data-ed-tab="new-order">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg>
            <span>New order</span>
        </a>
        <a class="admin-mobile-tab" href="/profit-loss/" data-ed-tab="money">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 7.5h12.5a2 2 0 0 1 2 2V17a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6.5A1.5 1.5 0 0 1 5.5 5H16M16 13.25h.01"/></svg>
            <span>Money</span>
        </a>
    </nav>
    <aside class="admin-notification-drawer admin-partner-billing-drawer" data-billing-notification-drawer role="dialog" aria-label="Notifications" aria-hidden="true">
        <div class="admin-notification-head">
            <div class="admin-notification-head-main">
                <button type="button" class="admin-notification-round-btn admin-notification-back" data-billing-notification-back aria-label="Back to notifications" hidden>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                </button>
                <span class="admin-notification-store-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M6 3h12a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>
                </span>
                <div><h2>Notifications</h2><p class="admin-notification-mode" data-billing-notification-mode>Partner activity requiring attention</p></div>
            </div>
            <button type="button" class="admin-orders-icon-btn" data-billing-notification-close aria-label="Close notifications"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        </div>
        <div class="admin-notification-list admin-partner-billing-list" data-billing-notification-list aria-live="polite"><p class="admin-empty">Loading notifications...</p></div>
    </aside>
    <div class="admin-notification-backdrop" data-billing-notification-backdrop hidden></div>
    <dialog class="admin-hard-set-dialog ed-act-confirm" role="alertdialog" data-hard-set-dialog aria-labelledby="hard-set-confirm-title" aria-describedby="hard-set-confirm-copy">
        <form method="dialog" data-hard-set-form>
            <div class="ed-act-confirm-head">
                <span class="ed-act-confirm-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10.3 4.6 2.9 17.5A2 2 0 0 0 4.6 20.5h14.8a2 2 0 0 0 1.7-3L13.7 4.6a2 2 0 0 0-3.4 0zM12 10v4M12 17h.01"/></svg></span>
                <div><h2 id="hard-set-confirm-title">Turn on Big Set for good?</h2><p id="hard-set-confirm-copy">This sets the Store Ops cutover time and freezes the marketplace account scope. It cannot be undone. Automatic shipment arrangement starts paused; resume it separately.</p></div>
            </div>
            <label class="ed-act-confirm-field"><span>Type <b>ACTIVATE BIG SET</b> to confirm</span><input name="confirmation" autocomplete="off" spellcheck="false" aria-label="Confirmation phrase" required></label>
            <p class="admin-form-error" data-hard-set-error hidden></p>
            <div class="ed-act-confirm-actions"><button type="button" class="ed-act-secondary" data-hard-set-cancel>Keep it off</button><button type="submit" class="ed-act-danger">Turn on permanently</button></div>
        </form>
    </dialog>
    <dialog class="daily-column-remove-dialog" role="alertdialog" data-daily-column-remove-dialog aria-labelledby="daily-column-remove-title" aria-describedby="daily-column-remove-copy">
        <form method="dialog" novalidate data-daily-column-remove-form>
            <div class="daily-column-remove-head">
                <h2 id="daily-column-remove-title">Remove the “<span data-daily-column-remove-name>manual</span>” column?</h2>
                <p id="daily-column-remove-copy">Its numbers leave the Daily sheet. Enter the dashboard PIN to confirm.</p>
            </div>
            <div class="daily-pin-field">
                <input type="hidden" name="pin" value="" data-daily-column-remove-pin>
                <div class="daily-pin-boxes" role="group" aria-label="Dashboard PIN" data-daily-pin-boxes>
                    <input type="password" inputmode="numeric" pattern="[0-9]*" autocomplete="off" aria-label="PIN digit 1 of 6" data-daily-pin-digit>
                    <input type="password" inputmode="numeric" pattern="[0-9]*" autocomplete="off" aria-label="PIN digit 2 of 6" data-daily-pin-digit>
                    <input type="password" inputmode="numeric" pattern="[0-9]*" autocomplete="off" aria-label="PIN digit 3 of 6" data-daily-pin-digit>
                    <input type="password" inputmode="numeric" pattern="[0-9]*" autocomplete="off" aria-label="PIN digit 4 of 6" data-daily-pin-digit>
                    <input type="password" inputmode="numeric" pattern="[0-9]*" autocomplete="off" aria-label="PIN digit 5 of 6" data-daily-pin-digit>
                    <input type="password" inputmode="numeric" pattern="[0-9]*" autocomplete="off" aria-label="PIN digit 6 of 6" data-daily-pin-digit>
                </div>
                <small class="daily-pin-error" role="alert" data-daily-column-remove-error></small>
            </div>
            <div class="daily-column-remove-actions"><button type="button" class="admin-ghost-btn" data-daily-column-remove-cancel>Keep column</button><button type="submit" class="admin-danger-btn" data-daily-column-remove-submit>Check PIN and remove</button></div>
        </form>
    </dialog>
    <dialog class="admin-hard-set-dialog daily-column-edit-dialog" data-daily-column-edit-dialog aria-labelledby="daily-column-edit-title">
        <form method="dialog" data-daily-column-edit-form>
            <span class="admin-panel-kicker">Manual column</span>
            <h2 id="daily-column-edit-title">Edit column name</h2>
            <p>Platform: <strong data-daily-column-edit-platform>-</strong></p>
            <label><span>Column name</span><input type="text" name="column_name" maxlength="48" autocomplete="off" data-daily-column-edit-name required></label>
            <p class="admin-form-error" data-daily-column-edit-error hidden></p>
            <div class="admin-modal-actions"><button type="button" class="admin-ghost-btn" data-daily-column-edit-cancel>Cancel</button><button type="submit" class="admin-primary-btn">Save name</button></div>
        </form>
    </dialog>
    <dialog class="admin-hard-set-dialog admin-order-payment-dialog" data-order-payment-dialog aria-labelledby="order-payment-title">
        <form method="dialog" class="ed-pay-form" data-order-payment-form>
            <div class="ed-pay-head">
                <h2 id="order-payment-title">Mark <span data-order-payment-id>order</span> as paid</h2>
                <p>The payment goes into Accounting once you say how the customer paid.</p>
            </div>
            <div class="admin-order-payment-methods ed-pay-choices" role="radiogroup" aria-label="Paid into">
                <label class="ed-pay-choice"><input type="radio" name="payment_method" value="cash"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16v10H4zM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z"/></svg><span><strong>Cash</strong><small>Added to the cash office</small></span></label>
                <label class="ed-pay-choice"><input type="radio" name="payment_method" value="bank" checked><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10 12 5l9 5M5 10v8M9 10v8M15 10v8M19 10v8M3 20h18"/></svg><span><strong>Bank</strong><small>Added to the bank balance</small></span></label>
            </div>
            <p class="admin-form-error" data-order-payment-error hidden></p>
            <div class="admin-modal-actions"><button type="button" class="admin-ghost-btn" data-order-payment-cancel>Cancel</button><button type="submit" class="admin-primary-btn" data-order-payment-confirm>Confirm paid</button></div>
        </form>
    </dialog>
    <dialog class="ad-monitor-dialog" data-monitor-confirm aria-labelledby="monitor-confirm-title">
        <h2 id="monitor-confirm-title" data-monitor-confirm-title></h2><p data-monitor-confirm-description></p><dl class="ad-monitor-dialog-summary" data-monitor-confirm-summary></dl><p data-monitor-confirm-error role="status"></p>
        <div class="ad-monitor-actions"><button type="button" class="admin-ghost-btn" data-monitor-confirm-cancel>Cancel</button><button type="button" class="admin-primary-btn" data-monitor-confirm-save>Confirm monitoring choice</button></div>
    </dialog>
    <script src="../ad-monitor.js?v=<?php echo urlencode((string) @filemtime(dirname(__DIR__) . '/ad-monitor.js')); ?>" defer></script>
    <script type="module" src="../admin.js?v=<?php echo urlencode($adminJsVersion ?: '1'); ?>"></script>
    <script type="module" src="../partner-billing-notifications.js?v=<?php echo urlencode((string) @filemtime(dirname(__DIR__) . '/partner-billing-notifications.js')); ?>"></script>
    <script type="module" src="../zerofoods-hub.js?v=<?php echo urlencode((string) @filemtime(dirname(__DIR__) . '/zerofoods-hub.js')); ?>"></script>
    <script src="../store-ops.js?v=<?php echo urlencode($storeOpsJsVersion ?: '1'); ?>" defer></script>
    <script src="../shipment-schedule.js?v=<?php echo urlencode($shipmentScheduleJsVersion ?: '1'); ?>" defer></script>
    <script src="../shipment-arrangement.js?v=<?php echo urlencode($shipmentArrangementJsVersion ?: '1'); ?>" defer></script>
<?php endif; ?>
</body>
</html>
