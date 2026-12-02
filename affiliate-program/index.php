<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/?view=overview');
    exit;
}

$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$affiliateJsVersion = (string) @filemtime(dirname(__DIR__) . '/affiliate-program.js');
?>
<!DOCTYPE html>
<html lang="id" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Affiliate Program | Jenang Gemi Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('affiliates'); ?>
    <?php ed4_head([], ['ed4/pages-growth.css']); ?>
</head>
<body class="admin-body is-dashboard ed-growth g-affiliates-page">
    <div class="admin-app admin-app-suite" data-affiliate-dashboard data-analytics-endpoint="../api/analytics/" data-affiliates-endpoint="../api/affiliates/" data-live-endpoint="../api/live/">
        <div class="admin-shell">
            <?php render_admin_sidebar('website'); ?>

            <div class="admin-shell-main">
                <header class="admin-topbar">
                    <div class="admin-topbar-left g-titletab">
                        <div class="admin-topbar-brand"><h1>Affiliate performance</h1></div>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <span class="ed-live g-live" title="Live: new visits arrive as they happen"><i aria-hidden="true"></i>Live <small data-last-updated></small></span>
                        <div class="g-top-actions">
                            <label class="g-frame-select">
                                <span class="ed-sr">Affiliate</span>
                                <select data-affiliate-select disabled aria-label="Affiliate">
                                    <option value="">Loading affiliates…</option>
                                </select>
                            </label>
                            <a class="ed-frame-btn" href="../affiliate-profiles/">Directory</a>
                        </div>
                        <?php render_admin_topbar_action_buttons(); ?>
                    </div>
                </header>

                <main class="admin-layout">
                    <div class="g-control-row">
                        <div class="ed-seg admin-sliding-chart-toggle g-seg-56" data-timeframe-controls role="group" aria-label="Period">
                            <button type="button" class="admin-toggle-pill" data-timeframe="1h">1H</button>
                            <button type="button" class="admin-toggle-pill" data-timeframe="24h">24H</button>
                            <button type="button" class="admin-toggle-pill" data-timeframe="7d">7D</button>
                            <button type="button" class="admin-toggle-pill is-active" data-timeframe="30d">30D</button>
                            <button type="button" class="admin-toggle-pill" data-timeframe="90d">90D</button>
                            <button type="button" class="admin-toggle-pill" data-timeframe="all">All</button>
                        </div>
                        <div class="ed-seg admin-sliding-chart-toggle g-seg-96" data-metric-controls role="group" aria-label="Measure">
                            <button type="button" class="admin-toggle-pill" data-metric="views">Views</button>
                            <button type="button" class="admin-toggle-pill" data-metric="order_now_clicks">Order Now</button>
                            <button type="button" class="admin-toggle-pill is-active" data-metric="checkout_clicks">Checkout</button>
                        </div>
                        <div class="ed-seg admin-sliding-chart-toggle g-seg-72" data-affiliate-series-controls role="group" aria-label="Product">
                            <button type="button" class="admin-toggle-pill is-active" data-affiliate-series="both">Both</button>
                            <button type="button" class="admin-toggle-pill" data-affiliate-series="bubur">Bubur</button>
                            <button type="button" class="admin-toggle-pill" data-affiliate-series="jamu">Jamu</button>
                        </div>
                    </div>

                    <section class="ed-kpis" aria-label="Affiliate totals">
                        <article class="ed-kpi"><span class="ed-kpi-label">Checkouts</span><strong class="ed-kpi-value" data-summary-checkout-clicks>–</strong><span class="ed-kpi-meta"><span class="ed-kpi-tone" data-kpi-checkout-delta></span><span data-kpi-checkout-meta>WhatsApp chats started</span></span></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Revenue from affiliates</span><strong class="ed-kpi-value" data-kpi-revenue>–</strong><span class="ed-kpi-meta" data-kpi-revenue-meta>&nbsp;</span></article>
                        <article class="ed-kpi"><span class="ed-kpi-label" data-kpi4-label>Active affiliates</span><strong class="ed-kpi-value" data-kpi4-value>–</strong><span class="ed-kpi-meta" data-kpi4-meta>&nbsp;</span></article>
                        <article class="ed-kpi"><span class="ed-kpi-label" data-kpi5-label>Best converting</span><strong class="ed-kpi-value g-kpi-name" data-kpi5-value>–</strong><span class="ed-kpi-meta" data-kpi5-meta>&nbsp;</span></article>
                    </section>

                    <div class="ed-row ed-row-8-4">
                        <article class="g-card g-chart-card">
                            <div class="g-card-head">
                                <div><h2 data-trend-title>Checkouts over time</h2><p data-trend-meta>Loading affiliates</p></div>
                            </div>
                            <div class="g-legend" data-trend-legend aria-hidden="true">
                                <span class="g-legend-item" data-legend-series="bubur"><i style="background:var(--ed-p1)"></i>Bubur</span>
                                <span class="g-legend-item" data-legend-series="jamu"><i style="background:var(--ed-p3)"></i>Jamu</span>
                            </div>
                            <div class="admin-chart-surface g-chart-surface">
                                <canvas class="admin-chart-canvas" data-trend-chart role="img" aria-label="Affiliate trend chart"></canvas>
                            </div>
                        </article>
                        <article class="g-card g-top-card">
                            <div class="g-card-head">
                                <div><h2>Top affiliates</h2><p data-top-meta>Checkouts</p></div>
                            </div>
                            <ol class="g-top-list" data-top-affiliates><li class="g-top-skel"><span class="ed-skel"></span></li><li class="g-top-skel"><span class="ed-skel"></span></li><li class="g-top-skel"><span class="ed-skel"></span></li></ol>
                            <p class="g-caption g-top-foot" data-top-foot></p>
                        </article>
                    </div>

                    <div class="ed-row g-row-5-7">
                        <article class="g-card g-chart-card">
                            <div class="g-card-head">
                                <div><h2>Activity by hour</h2><p>When their audiences buy</p></div>
                            </div>
                            <div class="g-legend is-bars" aria-hidden="true"><span class="g-legend-item"><i style="background:var(--ed-p1)"></i><span data-hour-legend>Checkouts</span></span></div>
                            <div class="admin-chart-surface g-chart-surface">
                                <canvas class="admin-chart-canvas" data-hour-chart role="img" aria-label="Activity by hour of day"></canvas>
                            </div>
                        </article>
                        <article class="g-table-card admin-product-cart-panel">
                            <div class="g-table-head">
                                <h2>Added to cart</h2>
                            </div>
                            <div class="g-table-scroll">
                                <table class="g-table">
                                    <thead data-cart-head><tr><th scope="col" aria-sort="none"><button type="button" class="g-th" data-sort="label">Product</button></th><th scope="col" class="is-num" aria-sort="none"><button type="button" class="g-th" data-sort="added">Added</button></th><th scope="col" class="is-num" aria-sort="none"><button type="button" class="g-th" data-sort="checked">Checked out</button></th><th scope="col" class="is-num" aria-sort="none"><button type="button" class="g-th" data-sort="rate">Rate</button></th></tr></thead>
                                    <tbody data-product-cart-rundown><tr class="g-skel-row"><td colspan="4"><span class="ed-skel"></span></td></tr></tbody>
                                </table>
                            </div>
                            <div class="g-table-foot"><span data-product-cart-foot></span></div>
                        </article>
                    </div>
                </main>
            </div>
        </div>
    </div>

    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <script defer src="../growth-charts.js?v=<?php echo urlencode((string) @filemtime(dirname(__DIR__) . '/growth-charts.js')); ?>"></script>
    <script type="module" src="../affiliate-program.js?v=<?php echo urlencode($affiliateJsVersion ?: '1'); ?>"></script>
</body>
</html>
