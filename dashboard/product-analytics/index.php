<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../', true, 302);
    exit;
}

$slug = static function (mixed $value): string {
    $clean = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', (string) $value), '-'));
    return substr($clean, 0, 80);
};
$product = $slug($_GET['product'] ?? 'syrup') ?: 'syrup';
$dimension = strtolower(trim((string) ($_GET['dimension'] ?? 'product')));
if (!in_array($dimension, ['product', 'flavor', 'volume', 'sku'], true)) {
    $dimension = 'product';
}
$flavor = $slug($_GET['flavor'] ?? '');
$volume = $slug($_GET['volume'] ?? '');
$productLabel = ucwords(str_replace('-', ' ', $product));
$buildVersion = 'product-analytics-4.0.0';
$cssVersion = $buildVersion . '-' . (string) @filemtime(__DIR__ . '/product-analytics.css');
$jsVersion = $buildVersion . '-' . (string) @filemtime(__DIR__ . '/product-analytics.js');
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($productLabel, ENT_QUOTES); ?> sales analytics</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('home'); ?>
    <?php ed4_head([], ['ed4/pages-products.css']); ?>
</head>
<body class="ed-standalone product-analytics-body admin-body is-dashboard ed-prod pp-analytics">
<div class="admin-app">
    <div class="admin-shell">
        <?php render_admin_sidebar(); ?>
        <div
            class="admin-shell-main product-analytics-page"
            data-product-analytics
            data-product="<?php echo htmlspecialchars($product, ENT_QUOTES); ?>"
            data-dimension="<?php echo htmlspecialchars($dimension, ENT_QUOTES); ?>"
            data-flavor="<?php echo htmlspecialchars($flavor, ENT_QUOTES); ?>"
            data-volume="<?php echo htmlspecialchars($volume, ENT_QUOTES); ?>"
            data-endpoint="../../api/orders/"
        >
            <header class="admin-topbar product-analytics-topbar">
                <div class="admin-topbar-left">
                    <a class="pp-back admin-back-icon-link product-analytics-back" href="../../product-breakdowns/" data-back aria-label="Back to Product performance" title="Back to Product performance">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
                    </a>
                    <div class="admin-topbar-brand product-analytics-heading">
                        <a href="../../product-breakdowns/">Product performance</a>
                        <h1 data-page-title><?php echo htmlspecialchars($productLabel, ENT_QUOTES); ?></h1>
                        <span class="ed-sr" data-dimension-label>Sales intelligence</span>
                    </div>
                </div>
                <div class="admin-topbar-actions" data-admin-home-chrome>
                    <span class="pp-status product-analytics-status" data-load-status aria-live="polite"><i aria-hidden="true"></i><span>Loading…</span></span>
                    <a class="ed-frame-btn" href="../product-flavors/?product=<?php echo urlencode($product); ?>" data-flavour-sheet><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="2"/><path d="M4 10h16M10 4v16"/></svg><span>Flavour × size sheet</span></a>
                    <button type="button" class="ed-frame-btn product-analytics-export" data-export><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m0 0 4.5-4.5M12 15l-4.5-4.5M5 19.5h14"/></svg><span>Export</span></button>
                    <?php render_admin_topbar_action_buttons(); ?>
                </div>
            </header>

            <main class="pp-analytics-main">
                <section class="pp-analytics-controls product-analytics-controls" aria-label="Analytics controls">
                    <div class="pp-seg is-big product-analytics-segment" role="group" aria-label="Period" data-scope-controls>
                        <button type="button" data-scope="today">Today</button>
                        <button type="button" data-scope="month">This month</button>
                        <button type="button" data-scope="year">This year</button>
                        <button type="button" class="is-active" data-scope="all">All time</button>
                        <button type="button" data-scope="custom">Custom</button>
                    </div>
                    <form class="pp-date-form product-analytics-date-form" data-date-form hidden>
                        <label class="pp-inline-field"><span>From</span><input type="date" data-start-date required></label>
                        <label class="pp-inline-field"><span>To</span><input type="date" data-end-date required></label>
                        <button type="submit" class="admin-primary-btn">Apply</button>
                    </form>
                    <span class="pp-controls-note" data-page-subtitle>Loading the complete product history and sales mix…</span>
                </section>

                <div class="pp-analytics-content product-analytics-content" data-content hidden>
                    <section class="ed-kpis pp-kpis product-analytics-kpis" aria-label="Performance summary" data-kpis></section>
                    <section class="ed-kpis pp-kpis pp-comparison product-analytics-comparison" aria-label="Product comparison" data-comparison hidden></section>

                    <div class="ed-row ed-row-8-4 pp-analytics-row">
                        <section class="pp-card pp-chart-card product-analytics-hero" aria-labelledby="sales-history-title">
                            <div class="pp-card-head">
                                <div>
                                    <h2 id="sales-history-title">Monthly sales pace</h2>
                                    <p data-chart-eyebrow>Actual + run rate</p>
                                </div>
                                <span class="pp-grow"></span>
                                <div class="pp-seg is-small product-analytics-segment" role="group" aria-label="Chart metric" data-metric-controls>
                                    <button type="button" class="is-active" data-metric="quantity">Units</button>
                                    <button type="button" data-metric="revenue">Revenue</button>
                                </div>
                            </div>
                            <div class="pp-legend product-analytics-chart-legend" data-chart-legend aria-label="Chart legend"><span class="is-actual"><i></i>Actual to date</span><span class="is-forecast"><i></i>Projected month-end</span></div>
                            <div class="pp-canvas-wrap product-analytics-chart-wrap">
                                <canvas data-history-chart role="img" aria-label="Monthly actual and predicted sales chart"></canvas>
                                <div class="pp-chart-tip product-analytics-tooltip" data-chart-tooltip role="tooltip" hidden></div>
                            </div>
                            <p class="pp-chart-note product-analytics-method" data-forecast-method></p>
                        </section>

                        <section class="pp-card pp-compare product-analytics-compare" aria-labelledby="compare-title">
                            <div class="pp-card-head">
                                <div>
                                    <h2 id="compare-title">Compare with</h2>
                                    <p class="product-analytics-compare-context">Compare <b data-compare-primary><?php echo htmlspecialchars($productLabel, ENT_QUOTES); ?></b> with any product, then narrow by flavour or size. Both use the same dates.</p>
                                </div>
                            </div>
                            <div class="pp-compare-fields product-analytics-compare-fields">
                                <label class="pp-field"><span>Product</span><select data-compare-product disabled><option value="">Loading products…</option></select></label>
                                <label class="pp-field"><span>Flavour</span><select data-compare-flavor disabled><option value="">All flavors</option></select></label>
                                <label class="pp-field"><span>Size</span><select data-compare-volume disabled><option value="">All sizes</option></select></label>
                            </div>
                            <p class="pp-compare-message product-analytics-compare-message" data-compare-message aria-live="polite"></p>
                            <div class="pp-compare-actions">
                                <button type="button" class="admin-ghost-btn" data-compare-retry hidden>Retry</button>
                                <button type="button" class="admin-ghost-btn product-analytics-export" data-compare-clear hidden>Clear comparison</button>
                            </div>
                        </section>
                    </div>

                    <p class="pp-mix-context product-analytics-mix-context" data-mix-context hidden></p>
                    <section class="pp-mix product-analytics-grid" aria-label="Sales mix breakdowns">
                        <article class="pp-card pp-donut-card product-analytics-panel">
                            <div class="pp-card-head"><div><h2>Flavours</h2><p data-mix-sub="flavor">Share of units</p></div></div>
                            <div class="pp-donut-body product-analytics-ranking" data-flavor-breakdown></div>
                        </article>
                        <article class="pp-card pp-donut-card product-analytics-panel">
                            <div class="pp-card-head"><div><h2>Sizes</h2><p data-mix-sub="volume">Share of units</p></div></div>
                            <div class="pp-donut-body product-analytics-ranking" data-volume-breakdown></div>
                        </article>
                        <article class="pp-card pp-donut-card product-analytics-panel">
                            <div class="pp-card-head"><div><h2>Shopee &amp; TikTok by account</h2><p>Tokopedia sales are grouped under the TikTok platform family.</p></div></div>
                            <div class="pp-donut-body product-analytics-ranking is-account-grid" data-account-breakdown></div>
                        </article>
                        <article class="pp-card pp-donut-card product-analytics-panel">
                            <div class="pp-card-head"><div><h2>Platforms</h2><p>Where it sells</p></div></div>
                            <div class="pp-donut-body product-analytics-ranking" data-platform-breakdown></div>
                        </article>
                        <article class="pp-card pp-donut-card product-analytics-panel">
                            <div class="pp-card-head"><div><h2>Partners</h2><p>Who sells it</p></div></div>
                            <div class="pp-donut-body product-analytics-ranking" data-partner-breakdown></div>
                        </article>
                    </section>

                    <section class="pp-card pp-table-card product-analytics-history" aria-labelledby="monthly-change-title">
                        <div class="pp-card-head">
                            <div>
                                <h2 id="monthly-change-title">Monthly increase &amp; decrease</h2>
                                <p data-history-note>The current month projection is separated from recorded sales.</p>
                            </div>
                        </div>
                        <div class="pp-table-wrap product-analytics-table-scroll">
                            <table class="pp-table pp-history-table">
                                <thead data-history-head><tr><th>Month</th><th>Units</th><th>Unit change</th><th>Revenue</th><th>Revenue change</th><th>Status</th></tr></thead>
                                <tbody data-history-body></tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <section class="ed-empty pp-analytics-empty product-analytics-empty" data-empty hidden>
                    <strong>No sales found for this selection</strong>
                    <p class="pp-empty-text">Try All time, choose another flavor or volume, or return to the product sheet.</p>
                    <a class="admin-ghost-btn" href="../product-flavors/?product=<?php echo urlencode($product); ?>">Open the <?php echo htmlspecialchars($productLabel, ENT_QUOTES); ?> flavour sheet</a>
                </section>
            </main>
        </div>
    </div>
</div>
<?php render_admin_notification_drawer(); ?>
<?php render_admin_chrome_script('../../'); ?>
<script src="./product-analytics.js?v=<?php echo urlencode($jsVersion); ?>" defer></script>
</body>
</html>
