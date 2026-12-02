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
                                <span class="ed-sales-crumb"><a href="../dashboard/?view=orders">All orders</a><span data-order-subtitle hidden></span></span>
                                <div class="ed-sales-title-row">
                                    <h1 data-order-title><?php echo htmlspecialchars($orderId !== '' ? $orderId : 'Order not selected', ENT_QUOTES); ?></h1>
                                    <span class="ed-pill admin-order-breakdown-status" data-order-status>Loading</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="admin-topbar-actions admin-order-hero-actions" data-admin-home-chrome>
                        <a class="ed-frame-btn" data-order-marketplace-link target="_blank" rel="noopener noreferrer" aria-label="Open in Shopee" hidden>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 5h5v5M19 5l-8 8M17 14v4a1.5 1.5 0 0 1-1.5 1.5H6.5A1.5 1.5 0 0 1 5 18V8.5A1.5 1.5 0 0 1 6.5 7H10"/></svg>
                            <span>Open in Shopee</span>
                        </a>
                        <a class="ed-frame-btn admin-order-label-button" data-order-label aria-disabled="true" title="The label is not ready yet">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 9V5h10v4M7 17H6a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-1"/><rect x="8" y="14" width="8" height="6" rx="0.5"/></svg>
                            <span>Reprint label</span>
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
                                <div class="ed-sales-toolbar"><div class="ed-sales-toolbar-title"><h2>Products processed</h2><p data-order-items-sub>Cost of each line from the SKU's cost history</p></div></div>
                                <div class="admin-order-product-table-wrap">
                                    <table class="admin-order-product-table">
                                        <thead><tr><th>SKU</th><th>Product</th><th class="is-num">Qty</th><th class="is-num">Price</th><th class="is-num">COGS</th><th>Cost from</th></tr></thead>
                                        <tbody class="admin-order-product-list" data-order-items></tbody>
                                    </table>
                                </div>
                                <div class="ed-sales-foot"><span data-order-item-count>0 units</span></div>
                            </section>

                            <section class="admin-order-breakdown-card ed-sales-card">
                                <h2 class="ed-sales-card-title is-timeline">Order timeline</h2>
                                <ol class="admin-order-timeline" data-order-timeline></ol>
                            </section>
                        </div>

                        <aside class="ed-sales-record-side">
                            <section class="admin-order-economics ed-sales-card" aria-label="Order economics">
                                <h2 class="ed-sales-card-title">Money</h2>
                                <dl class="ed-sales-facts is-money">
                                    <div data-order-gross-row hidden><dt>Buyer paid</dt><dd data-order-gross>Rp0</dd></div>
                                    <div data-order-fees-row hidden><dt>Marketplace fees</dt><dd data-order-fees>Rp0</dd></div>
                                    <div class="is-strong is-net"><dt>Net revenue</dt><dd data-order-net>Rp0</dd></div>
                                    <div><dt>COGS</dt><dd data-order-cogs>Rp0</dd></div>
                                    <div><dt>Packing</dt><dd data-order-packing>Rp0</dd></div>
                                    <div class="is-strong is-profit"><dt>Gross profit</dt><dd data-order-gp>Rp0</dd></div>
                                </dl>
                                <div class="admin-order-cost-quality" data-order-coverage></div>
                            </section>

                            <section class="admin-order-breakdown-card admin-order-facts-card ed-sales-card">
                                <h2 class="ed-sales-card-title">Source and fulfillment</h2>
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
