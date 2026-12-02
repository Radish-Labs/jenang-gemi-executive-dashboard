<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';
if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/');
    exit;
}
jg_admin_release_session();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Purchases by product | Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('inventory-recap'); ?>
    <?php ed4_head([], ['ed4/pages-products.css']); ?>
</head>
<body class="admin-body is-dashboard is-product-purchases ed-prod pp-purchases">
<div class="admin-app admin-app-suite" data-product-purchases data-api-endpoint="../api/product-purchases/">
    <div class="admin-shell">
        <?php render_admin_sidebar('inventory-recap'); ?>
        <div class="admin-shell-main">
            <header class="admin-topbar">
                <div class="admin-topbar-left">
                    <div class="admin-topbar-brand">
                        <h1>Purchases by product</h1>
                    </div>
                </div>
                <div class="admin-topbar-actions" data-admin-home-chrome>
                    <a class="ed-frame-btn is-text" href="../dashboard/?view=po-history"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8"/><path d="M12 8v4l2.5 2.5"/></svg><span>Purchase history</span></a>
                    <button type="button" class="ed-frame-btn" data-purchases-export disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m0 0 4.5-4.5M12 15l-4.5-4.5M5 19.5h14"/></svg><span>Export CSV</span></button>
                    <?php render_admin_topbar_action_buttons('inventory-recap'); ?>
                </div>
            </header>
            <main class="product-purchases-layout">
                <form class="pp-card pp-filters product-purchases-filters" data-purchases-form aria-label="Purchase history filters">
                    <label class="pp-field is-product product-purchases-picker"><span>Product</span><select data-purchases-product aria-label="Product"><option value="">All products</option></select></label>
                    <label class="pp-field"><span>Period</span><select data-purchases-period><option value="year">This year</option><option value="last30">Last 30 days</option><option value="month">This month</option><option value="lastmonth">Last month</option><option value="all">All time</option><option value="custom">Custom dates</option></select></label>
                    <label class="pp-field"><span>From</span><input type="date" data-purchases-start required></label>
                    <label class="pp-field"><span>To</span><input type="date" data-purchases-end required></label>
                    <div class="pp-filters-foot">
                        <p class="pp-filters-status product-purchases-status" data-purchases-status role="status" aria-live="polite">Loading purchase history…</p>
                        <button type="submit" class="admin-primary-btn" data-purchases-apply>Apply</button>
                    </div>
                </form>
                <section class="pp-results product-purchases-results" data-purchases-results hidden aria-label="Purchase report">
                    <div class="pp-report-head product-purchases-report-head" data-purchases-head hidden>
                        <div>
                            <h2 data-purchases-title>All products</h2>
                            <p data-purchases-caption></p>
                        </div>
                        <a class="admin-ghost-btn pp-all-link" data-purchases-all href="./" hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>All products</a>
                    </div>
                    <div class="ed-kpis pp-kpis product-purchases-metrics">
                        <article class="ed-kpi"><span class="ed-kpi-label">Units bought</span><strong class="ed-kpi-value" data-purchases-ordered>0</strong><span class="ed-kpi-meta" data-purchases-order-count></span></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Purchase value</span><strong class="ed-kpi-value" data-purchases-value>Rp 0</strong><span class="ed-kpi-meta">At saved PO unit cost</span></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Received so far</span><strong class="ed-kpi-value" data-purchases-received>0</strong><span class="ed-kpi-meta" data-purchases-received-share>Received to date from these POs</span></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Average unit cost</span><strong class="ed-kpi-value" data-purchases-avg>Rp 0</strong><span class="ed-kpi-meta" data-purchases-avg-change>&nbsp;</span></article>
                    </div>
                    <section class="pp-card pp-chart-card" aria-labelledby="purchases-chart-title">
                        <div class="pp-card-head">
                            <div>
                                <h2 id="purchases-chart-title" data-purchases-chart-title>Bought each month</h2>
                                <p data-purchases-chart-sub>Units on confirmed purchase orders</p>
                            </div>
                            <span class="pp-grow"></span>
                            <div class="pp-seg is-small" role="group" aria-label="Chart measure" data-purchases-metric>
                                <button type="button" aria-pressed="true" data-purchases-metric-value="units">Units</button>
                                <button type="button" aria-pressed="false" data-purchases-metric-value="value">Value</button>
                            </div>
                        </div>
                        <div class="pp-chart-body" data-purchases-chart></div>
                    </section>
                    <section class="pp-card pp-table-card product-purchases-panel">
                        <div class="pp-card-head">
                            <h2 data-purchases-table-title>By product</h2>
                            <span class="pp-grow"></span>
                            <label class="pp-search product-purchases-search" data-purchases-search-label><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><span class="admin-sr-only">Search purchased products</span><input type="search" data-purchases-search aria-label="Search purchased products" placeholder="Product or SKU"></label>
                        </div>
                        <div class="pp-table-wrap product-purchases-table-wrap" tabindex="0" role="region" aria-label="Purchase history table">
                            <table class="pp-table product-purchases-table"><thead data-purchases-table-head></thead><tbody data-purchases-rows></tbody></table>
                        </div>
                        <div class="pp-card-foot">
                            <span data-purchases-foot></span>
                            <span class="pp-grow"></span>
                            <span class="pp-pager" data-purchases-pager hidden>
                                <button type="button" class="pp-page-btn" data-purchases-page-prev aria-label="Previous page" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
                                <span data-purchases-page-text>1 / 1</span>
                                <button type="button" class="pp-page-btn" data-purchases-page-next aria-label="Next page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
                            </span>
                        </div>
                    </section>
                </section>
            </main>
        </div>
    </div>
</div>
<?php render_admin_notification_drawer(); ?>
<?php render_admin_chrome_script('../'); ?>
<script type="module" src="./product-purchases.js?v=<?php echo filemtime(__DIR__ . '/product-purchases.js'); ?>"></script>
</body>
</html>
