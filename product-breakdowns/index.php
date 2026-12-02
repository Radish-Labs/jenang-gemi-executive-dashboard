<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/', true, 302);
    exit;
}

$buildVersion = 'product-breakdowns-4.0.0';
$adminCssVersion = $buildVersion . '-' . (string) @filemtime(dirname(__DIR__) . '/admin.css');
$cssVersion = $buildVersion . '-' . (string) @filemtime(__DIR__ . '/product-breakdowns.css');
$jsVersion = $buildVersion . '-' . (string) @filemtime(__DIR__ . '/product-breakdowns.js');
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Product performance</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('product-breakdowns'); ?>
    <?php ed4_head([], ['ed4/pages-products.css']); ?>
</head>
<body class="product-catalog-body admin-body is-dashboard ed-prod pp-perf">
    <div class="admin-app admin-product-catalog-app">
        <div class="admin-shell">
            <?php render_admin_sidebar('product-breakdowns'); ?>

            <div class="admin-shell-main">
                <header class="admin-topbar">
                    <div class="admin-topbar-left">
                        <div class="admin-topbar-brand">
                            <h1>Product performance</h1>
                        </div>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <a class="ed-frame-btn is-text" href="../dashboard/product-analytics/" data-perf-compare><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19V9M10 19V5M16 19v-7M22 19H2"/></svg><span>Compare products</span></a>
                        <button type="button" class="ed-frame-btn" data-perf-export disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m0 0 4.5-4.5M12 15l-4.5-4.5M5 19.5h14"/></svg><span>Export</span></button>
                        <?php render_admin_topbar_action_buttons(); ?>
                    </div>
                </header>
                <main
                    class="product-catalog-page pp-perf-page"
                    data-product-catalog
                    data-endpoint="../api/orders/?action=product_breakdown_catalog"
                    data-orders-endpoint="../api/orders/"
                    data-stock-endpoint="../api/inventory-recap/"
                >
                    <div class="pp-perf-bar">
                        <label class="pp-search is-big product-catalog-search">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg>
                            <input
                                type="search"
                                data-catalog-search
                                placeholder="Find any product, flavour, size, tag or SKU"
                                autocomplete="off"
                                aria-label="Search product, flavor, size, brand, tag, or SKU"
                            >
                            <button type="button" class="pp-search-clear" data-search-clear aria-label="Clear search" title="Clear search" hidden>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                            </button>
                            <kbd aria-hidden="true">/</kbd>
                        </label>
                        <div class="pp-seg is-big" role="group" aria-label="Period" data-perf-periods>
                            <button type="button" data-perf-period="today" aria-pressed="false">Today</button>
                            <button type="button" data-perf-period="30d" aria-pressed="true">30 days</button>
                            <button type="button" data-perf-period="year" aria-pressed="false">This year</button>
                            <button type="button" data-perf-period="all" aria-pressed="false">All time</button>
                        </div>
                    </div>

                    <section class="pp-movers" aria-label="Movers" data-perf-movers>
                        <span class="pp-mover is-loading"><span class="ed-skel"></span><span class="ed-skel"></span><span class="ed-skel"></span></span>
                        <span class="pp-mover is-loading"><span class="ed-skel"></span><span class="ed-skel"></span><span class="ed-skel"></span></span>
                        <span class="pp-mover is-loading"><span class="ed-skel"></span><span class="ed-skel"></span><span class="ed-skel"></span></span>
                        <span class="pp-mover is-loading"><span class="ed-skel"></span><span class="ed-skel"></span><span class="ed-skel"></span></span>
                    </section>

                    <section class="pp-card pp-perf-card product-catalog-results-section" aria-labelledby="product-catalog-results-title">
                        <div class="pp-card-head">
                            <h2 id="product-catalog-results-title" data-results-title>All products</h2>
                            <div class="pp-seg is-small product-catalog-filters" role="group" aria-label="Group by" data-catalog-filters>
                                <button type="button" data-result-type="product" aria-pressed="true">By product</button>
                                <button type="button" data-result-type="flavor" aria-pressed="false">By flavour</button>
                                <button type="button" data-result-type="volume" aria-pressed="false">By size</button>
                            </div>
                            <span class="pp-grow"></span>
                            <button type="button" class="ed-btn is-small" data-perf-expand>Expand all</button>
                            <label class="pp-filter is-small"><span>Sort</span><select data-perf-sort aria-label="Sort by"><option value="revenue">Revenue</option><option value="quantity">Units</option><option value="change">Change</option><option value="name">Name</option></select></label>
                        </div>
                        <div class="pp-tree" role="treegrid" aria-labelledby="product-catalog-results-title" aria-busy="true" data-catalog-results>
                            <div class="pp-tree-row is-head" role="row">
                                <span role="columnheader">Product</span>
                                <span role="columnheader" class="is-num">Units</span>
                                <span role="columnheader" class="is-num">Revenue</span>
                                <span role="columnheader" class="is-num">Change</span>
                                <span role="columnheader" class="is-trend" data-perf-trend-label>30 days</span>
                                <span role="columnheader" class="is-share">Share</span>
                                <span role="columnheader" class="is-cover">Stock cover</span>
                                <span role="columnheader"><span class="ed-sr">Open</span></span>
                            </div>
                            <div class="pp-tree-body" data-perf-rows>
                                <div class="pp-tree-loading"><span class="ed-spin" aria-hidden="true"></span>Loading sales for every product…</div>
                            </div>
                        </div>
                        <div class="pp-tree-empty" data-catalog-empty hidden>
                            <strong>No matching products</strong>
                            <span data-perf-empty-text>Try a flavour, a size like 500 ml, or a SKU.</span>
                            <button type="button" class="ed-btn is-small" data-empty-reset>Clear search</button>
                        </div>
                        <div class="pp-card-foot">
                            <span data-results-count>Loading</span>
                            <span class="pp-grow"></span>
                            <span>Click any row to open its analytics</span>
                        </div>
                    </section>
                </main>
            </div>
        </div>
    </div>
    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script('../'); ?>
    <script src="./product-breakdowns.js?v=<?php echo urlencode($jsVersion); ?>" defer></script>
</body>
</html>
