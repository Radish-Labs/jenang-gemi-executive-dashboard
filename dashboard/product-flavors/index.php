<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../', true, 302);
    exit;
}

$productKey = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', (string) ($_GET['product'] ?? 'syrup')), '-'));
if ($productKey === '') {
    $productKey = 'syrup';
}
$productLabel = ucwords(str_replace('-', ' ', $productKey));
$buildVersion = 'flavor-detail-4.0.0';
$cssVersion = $buildVersion . '-' . (string) @filemtime(__DIR__ . '/product-flavors.css');
$jsVersion = $buildVersion . '-' . (string) @filemtime(__DIR__ . '/product-flavors.js');
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($productLabel, ENT_QUOTES); ?> flavor breakdown</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('home'); ?>
    <?php ed4_head([], ['ed4/pages-products.css']); ?>
</head>
<body class="ed-standalone product-flavor-body admin-body is-dashboard ed-prod pp-flavors">
<div class="admin-app">
    <div class="admin-shell">
        <?php render_admin_sidebar(); ?>
        <div
            class="admin-shell-main product-flavor-page"
            data-product-flavor-page
            data-product="<?php echo htmlspecialchars($productKey, ENT_QUOTES); ?>"
            data-product-label="<?php echo htmlspecialchars($productLabel, ENT_QUOTES); ?>"
            data-endpoint="../../api/orders/"
        >
            <header class="admin-topbar product-flavor-topbar">
                <div class="admin-topbar-left">
                    <a class="pp-back admin-back-icon-link product-flavor-close" href="../product-analytics/?product=<?php echo urlencode($productKey); ?>&amp;dimension=product" data-close-detail aria-label="Back to <?php echo htmlspecialchars($productLabel, ENT_QUOTES); ?> analytics" title="Back to <?php echo htmlspecialchars($productLabel, ENT_QUOTES); ?> analytics">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
                    </a>
                    <div class="admin-topbar-brand product-flavor-title">
                        <a href="../product-analytics/?product=<?php echo urlencode($productKey); ?>&amp;dimension=product"><?php echo htmlspecialchars($productLabel, ENT_QUOTES); ?> analytics</a>
                        <h1><?php echo htmlspecialchars($productLabel, ENT_QUOTES); ?> flavours and sizes</h1>
                    </div>
                </div>
                <div class="admin-topbar-actions" data-admin-home-chrome>
                    <span class="pp-status product-flavor-live-status" aria-live="polite"><i aria-hidden="true"></i><span data-load-status>Loading sales…</span></span>
                    <button type="button" class="ed-frame-btn product-flavor-export" data-export-csv><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m0 0 4.5-4.5M12 15l-4.5-4.5M5 19.5h14"/></svg><span>Export CSV</span></button>
                    <?php render_admin_topbar_action_buttons(); ?>
                </div>
            </header>

            <main class="pp-flavor-main">
                <section class="pp-flavor-controls product-flavor-controls" aria-label="Breakdown controls">
                    <div class="pp-seg is-big product-flavor-segment" role="group" aria-label="Period" data-scope-controls>
                        <button type="button" data-scope="today">Today</button>
                        <button type="button" data-scope="month">This month</button>
                        <button type="button" class="is-active" data-scope="year">This year</button>
                        <button type="button" data-scope="all">All time</button>
                        <button type="button" data-scope="custom">Custom</button>
                    </div>
                    <div class="pp-seg is-big product-flavor-segment" role="group" aria-label="Group by" data-grain-controls>
                        <button type="button" data-grain="day">Day</button>
                        <button type="button" data-grain="week">Week</button>
                        <button type="button" class="is-active" data-grain="month">Month</button>
                    </div>
                    <div class="pp-seg is-big product-flavor-segment" role="group" aria-label="Measure" data-metric-controls>
                        <button type="button" class="is-active" data-metric="quantity">Units</button>
                        <button type="button" data-metric="revenue">Revenue</button>
                    </div>
                    <form class="pp-date-form product-flavor-date-range" data-date-form hidden>
                        <label class="pp-inline-field"><span>From</span><input type="date" data-start-date required></label>
                        <label class="pp-inline-field"><span>To</span><input type="date" data-end-date required></label>
                        <button type="submit" class="admin-primary-btn">Apply</button>
                    </form>
                </section>

                <section class="pp-card pp-chart-card pp-flavor-chart" aria-labelledby="product-flavor-chart-title" data-flavor-chart-card>
                    <div class="pp-card-head">
                        <div>
                            <h2 id="product-flavor-chart-title" data-flavor-chart-title>Units by month</h2>
                            <p data-flavor-chart-sub>Top five flavours and the rest</p>
                        </div>
                    </div>
                    <div class="pp-legend" data-flavor-chart-legend aria-hidden="true"></div>
                    <div class="pp-stack-wrap" data-flavor-chart role="img" aria-label="Sales by flavour for each period"></div>
                </section>

                <section class="pp-card pp-table-card pp-sheet product-flavor-sheet" aria-labelledby="product-flavor-sheet-title">
                    <div class="pp-card-head product-flavor-sheet-heading">
                        <div>
                            <h2 id="product-flavor-sheet-title">Flavour × size</h2>
                            <p data-sheet-eyebrow>Showing this year · grouped by month</p>
                        </div>
                        <span class="pp-grow"></span>
                        <div class="pp-trend-legend product-flavor-performance-guide" aria-label="Bar colour compares each cell with the previous period">
                            <span class="is-up"><i aria-hidden="true"></i>Increase</span>
                            <span class="is-down"><i aria-hidden="true"></i>Decrease</span>
                            <span class="is-flat"><i aria-hidden="true"></i>No comparison</span>
                        </div>
                        <a class="ed-btn is-small" href="../product-analytics/?product=<?php echo urlencode($productKey); ?>&amp;dimension=product">Open <?php echo htmlspecialchars($productLabel, ENT_QUOTES); ?> analytics</a>
                    </div>
                    <div class="pp-table-wrap pp-sheet-scroll product-flavor-sheet-scroll" data-sheet-scroll>
                        <table class="pp-table pp-sheet-table product-flavor-table">
                            <thead data-sheet-head></thead>
                            <tbody data-sheet-body>
                                <tr><td class="pp-table-empty product-flavor-loading-cell"><span class="ed-spin" aria-hidden="true"></span> Preparing the breakdown…</td></tr>
                            </tbody>
                            <tfoot data-sheet-foot></tfoot>
                        </table>
                    </div>
                    <div class="ed-empty pp-sheet-empty product-flavor-empty" data-empty-state hidden>
                        <strong>No matching sales in this period</strong>
                        <p>Try a wider date range or switch to All time.</p>
                    </div>
                    <div class="pp-card-foot" data-sheet-footnote>Click a flavour, a size or any cell to open its analytics.</div>
                </section>
            </main>
        </div>
    </div>
</div>
<?php render_admin_notification_drawer(); ?>
<?php render_admin_chrome_script('../../'); ?>
<script src="./product-flavors.js?v=<?php echo urlencode($jsVersion); ?>" defer></script>
</body>
</html>
