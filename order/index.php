<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/', true, 302);
    exit;
}
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$orderId = trim((string) ($_GET['order_id'] ?? $_GET['order'] ?? ''));
$assetVersion = (string) max(
    (int) @filemtime(__DIR__ . '/order-breakdown.css'),
    (int) @filemtime(__DIR__ . '/order-breakdown.js')
);
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($orderId !== '' ? $orderId . ' · Order breakdown' : 'Order breakdown', ENT_QUOTES); ?></title>
    <meta name="robots" content="noindex,nofollow">
    <?php render_admin_initial_theme_script(); ?>
    <?php render_admin_favicons('orders'); ?>
    <?php ed4_head([], ['ed4/pages-sales.css']); ?>
</head>
<body class="admin-body is-dashboard admin-order-breakdown-body ed-sales ed-sales-record ed-sales-order">
    <div class="admin-app admin-app-suite">
        <div class="admin-shell">
            <?php render_admin_sidebar(); ?>
            <div class="admin-shell-main admin-order-breakdown-shell" data-order-breakdown data-endpoint="../api/orders/" data-order-id="<?php echo htmlspecialchars($orderId, ENT_QUOTES); ?>">
                <header class="admin-topbar admin-order-breakdown-hero">
                    <div class="admin-topbar-left">
                        <div class="ed-sales-titlebar">
                            <a class="admin-back-icon-link" href="../dashboard/?view=orders" aria-label="Back to All orders" title="All orders"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14.5 6-6 6 6 6"/></svg></a>
                            <div>
                                <span class="ed-sales-crumb"><a href="../dashboard/?view=orders">All orders</a><span data-order-subtitle>Loading status, products and order economics…</span></span>
                                <div class="ed-sales-title-row">
                                    <h1 data-order-title><?php echo htmlspecialchars($orderId !== '' ? $orderId : 'Order not selected', ENT_QUOTES); ?></h1>
                                    <span class="ed-pill admin-order-breakdown-status" data-order-status>Loading</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="admin-topbar-actions admin-order-hero-actions" data-admin-home-chrome>
                        <a class="ed-frame-btn" data-order-marketplace-link target="_blank" rel="noopener noreferrer" aria-label="Open in Shopee" hidden>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>
                            <span>Open in Shopee</span>
                        </a>
                        <a class="ed-frame-btn admin-order-label-button" data-order-label aria-disabled="true" aria-label="Label unavailable">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="7" rx="1"/></svg>
                            <span>Label unavailable</span>
                        </a>
                        <?php render_admin_topbar_action_buttons('orders'); ?>
                    </div>
                </header>

                <main class="admin-order-breakdown-main">
                    <section class="admin-order-breakdown-loading ed-sales-record-grid" data-order-loading aria-live="polite" aria-label="Loading order">
                        <div class="ed-sales-record-main"><span class="ed-skel" style="height:220px"></span><span class="ed-skel" style="height:300px"></span></div>
                        <div class="ed-sales-record-side"><span class="ed-skel" style="height:230px"></span><span class="ed-skel" style="height:260px"></span></div>
                    </section>

                    <section class="admin-order-breakdown-error ed-sales-card ed-sales-state" data-order-error hidden>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5m0 3h.01"/></svg>
                        <h2>The order breakdown could not be loaded</h2>
                        <p data-order-error-message>Please retry after the order source finishes syncing.</p>
                        <button type="button" class="admin-primary-btn" data-order-retry>Retry</button>
                    </section>

                    <div class="ed-sales-record-grid" data-order-content hidden>
                        <div class="ed-sales-record-main">
                            <section class="admin-order-breakdown-card ed-sales-table-card">
                                <div class="ed-sales-toolbar"><div class="ed-sales-toolbar-title"><h2>Products processed</h2><p>Revenue, cost and estimated gross profit for each line</p></div></div>
                                <div class="admin-order-product-table-wrap">
                                    <table class="admin-order-product-table">
                                        <thead><tr><th>Product</th><th class="is-num">Qty</th><th class="is-num">Net revenue</th><th class="is-num">COGS</th><th class="is-num">Packing</th><th class="is-num">Est. GP</th></tr></thead>
                                        <tbody class="admin-order-product-list" data-order-items></tbody>
                                    </table>
                                </div>
                                <div class="ed-sales-foot"><span data-order-item-count>0 units</span></div>
                            </section>

                            <section class="admin-order-breakdown-card ed-sales-card">
                                <div class="ed-sales-card-head"><div><h2>Order timeline</h2></div></div>
                                <div class="admin-order-timeline-summary" data-order-timeline-summary></div>
                                <ol class="admin-order-timeline" data-order-timeline></ol>
                            </section>
                        </div>

                        <aside class="ed-sales-record-side">
                            <section class="admin-order-economics ed-sales-card" aria-label="Order economics">
                                <div class="ed-sales-card-head"><div><h2>Money</h2></div></div>
                                <dl class="ed-sales-facts is-money">
                                    <div data-order-gross-row hidden><dt>Buyer paid</dt><dd data-order-gross>Rp0</dd></div>
                                    <div data-order-fees-row hidden><dt>Marketplace fees</dt><dd data-order-fees>Rp0</dd></div>
                                    <div class="is-total is-net"><dt>Net revenue</dt><dd data-order-net>Rp0</dd></div>
                                    <div><dt>COGS</dt><dd data-order-cogs>Rp0</dd></div>
                                    <div><dt>Packing</dt><dd data-order-packing>Rp0</dd></div>
                                    <div class="is-total is-profit"><dt>Estimated GP</dt><dd data-order-gp>Rp0</dd></div>
                                </dl>
                                <p class="ed-sales-card-caption" data-order-margin>Net revenue − COGS − packing</p>
                                <div class="admin-order-cost-quality" data-order-coverage></div>
                            </section>

                            <section class="admin-order-breakdown-card admin-order-facts-card ed-sales-card">
                                <div class="ed-sales-card-head"><div><h2>Source and fulfillment</h2></div></div>
                                <dl class="admin-order-facts ed-sales-facts" data-order-facts></dl>
                            </section>
                        </aside>
                    </div>
                </main>
            </div>
        </div>
    </div>
    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <script type="module" src="./order-breakdown.js?v=<?php echo urlencode($assetVersion ?: '1'); ?>"></script>
</body>
</html>
