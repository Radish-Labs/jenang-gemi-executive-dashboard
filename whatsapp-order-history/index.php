<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/?view=overview');
    exit;
}

$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$historyCssVersion = (string) @filemtime(dirname(__DIR__) . '/whatsapp-order-history.css');
$historyJsVersion = (string) @filemtime(dirname(__DIR__) . '/whatsapp-order-history.js');
?>
<!DOCTYPE html>
<html lang="id" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Direct order history | Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('whatsapp'); ?>
    <?php ed4_head([], ['ed4/pages-sales.css']); ?>
</head>
<body class="admin-body is-dashboard is-whatsapp-history-page ed-sales ed-sales-history">
    <div class="admin-build-badge" aria-label="Dashboard build version">Build exec3.98.20</div>
    <div class="admin-app admin-app-suite" data-whatsapp-order-history data-endpoint="../api/whatsapp-orders/">
        <div class="admin-shell">
            <?php render_admin_sidebar(''); ?>

            <div class="admin-shell-main whatsapp-history-page">
                <header class="admin-topbar whatsapp-history-topbar">
                    <div class="admin-topbar-left">
                        <div class="admin-topbar-brand">
                            <h1>Direct order history</h1>
                        </div>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <a class="ed-frame-btn is-primary" href="../whatsapp-orders/"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>Create direct order</a>
                        <?php render_admin_topbar_action_buttons('whatsapp-history'); ?>
                    </div>
                </header>

                <main class="whatsapp-history-layout">
                    <h2 class="ed-sr admin-sr-only">All direct-order records</h2>
                    <section class="whatsapp-history-metrics ed-kpis" aria-label="Direct order history summary">
                        <article class="ed-kpi"><span class="ed-kpi-label">Orders</span><strong class="ed-kpi-value" data-history-summary="orders">0</strong><small class="ed-kpi-meta">Matching records</small></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Customer totals</span><strong class="ed-kpi-value" data-history-summary="customer_total">Rp0</strong><small class="ed-kpi-meta">Merchandise, shipping and tax</small></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Items</span><strong class="ed-kpi-value" data-history-summary="item_count">0</strong><small class="ed-kpi-meta">Units ordered</small></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Discounts</span><strong class="ed-kpi-value" data-history-summary="discount_total">Rp0</strong><small class="ed-kpi-meta">Item and order discounts</small></article>
                    </section>

                    <section class="whatsapp-history-ledger ed-sales-table-card" aria-labelledby="history-ledger-title">
                        <div class="ed-sales-toolbar whatsapp-history-filters">
                            <h2 class="ed-sr admin-sr-only" id="history-ledger-title">Order ledger</h2>
                            <label class="ed-sales-search">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg>
                                <span class="ed-sr admin-sr-only">Search</span>
                                <input type="search" data-history-search placeholder="Order, customer, phone, SKU, product">
                            </label>
                            <label class="ed-sales-filter">
                                <span>Channel</span>
                                <select data-history-channel-filter>
                                    <option value="all">All</option>
                                    <option value="whatsapp">WhatsApp</option>
                                    <option value="walk_in">Walk-in</option>
                                </select>
                            </label>
                            <label class="ed-sales-filter">
                                <span>Status</span>
                                <select data-history-status-filter>
                                    <option value="">All</option>
                                    <option value="paid">Paid</option>
                                    <option value="unpaid">Unpaid</option>
                                    <option value="canceled">Canceled</option>
                                    <option value="queued">Queued</option>
                                </select>
                            </label>
                            <label class="ed-sales-filter">
                                <span>Records</span>
                                <select data-history-archive-filter>
                                    <option value="active">Active</option>
                                    <option value="archived">Archived</option>
                                    <option value="all">All</option>
                                </select>
                            </label>
                            <button type="button" class="ed-btn ed-sales-export" data-history-export title="Download every order that matches these filters"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m0 0-4-4m4 4 4-4M5 19h14"/></svg><span>Export CSV</span></button>
                        </div>

                        <p class="admin-form-error ed-sales-alert" data-history-error role="alert" hidden></p>
                        <div class="whatsapp-history-table-wrap">
                            <table class="whatsapp-history-table">
                                <thead>
                                    <tr>
                                        <th>Order</th>
                                        <th>Customer</th>
                                        <th>Fulfillment</th>
                                        <th class="is-num">Items</th>
                                        <th class="is-num">Merchandise</th>
                                        <th class="is-num">Shipping</th>
                                        <th class="is-num">Customer total</th>
                                        <th>Payment</th>
                                        <th>Created</th>
                                        <th><span class="ed-sr admin-sr-only">Order actions</span></th>
                                    </tr>
                                </thead>
                                <tbody data-history-body>
                                    <?php for ($row = 0; $row < 6; $row++): ?>
                                    <tr class="ed-sales-skeleton-row" aria-hidden="true"><td colspan="10"><span class="ed-skel"></span></td></tr>
                                    <?php endfor; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="whatsapp-history-pagination ed-sales-foot">
                            <span data-history-status role="status">Loading orders…</span>
                            <span class="ed-sales-pager">
                                <button type="button" class="ed-sales-page-btn" data-history-previous aria-label="Previous page" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
                                <span data-history-page>1 / 1</span>
                                <button type="button" class="ed-sales-page-btn" data-history-next aria-label="Next page" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
                            </span>
                        </div>
                    </section>
                </main>
            </div>
        </div>

        <dialog class="admin-hard-set-dialog whatsapp-history-invoice-dialog ed-sales-dialog is-wide" data-history-invoice-dialog aria-labelledby="history-invoice-title">
            <div class="whatsapp-history-invoice-heading ed-sales-dialog-head">
                <div>
                    <h2 id="history-invoice-title" data-history-invoice-title>Walk-in receipt</h2>
                    <p data-history-invoice-sub></p>
                </div>
                <div class="ed-sales-dialog-tools">
                    <button type="button" class="admin-ghost-btn" data-history-invoice-print hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="7" rx="1"/></svg>Print</button>
                    <form method="dialog"><button class="admin-ghost-btn" aria-label="Close receipt">Close</button></form>
                </div>
            </div>
            <div class="whatsapp-history-invoice-body" data-history-invoice-content aria-live="polite"></div>
        </dialog>
        <dialog class="admin-hard-set-dialog admin-order-payment-dialog whatsapp-history-payment-dialog ed-sales-dialog" data-history-payment-dialog aria-labelledby="history-payment-title">
            <form method="dialog" data-history-payment-form>
                <div class="ed-sales-dialog-head">
                    <div>
                        <h2 id="history-payment-title">Mark <span class="mono" data-history-payment-id>-</span> as paid</h2>
                        <p><span data-history-payment-amount>This order</span> goes into Accounting once you confirm how the customer paid.</p>
                    </div>
                </div>
                <div class="admin-order-payment-methods ed-sales-choice-grid">
                    <label class="ed-sales-choice"><input type="radio" name="payment_method" value="cash"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6.5 9.5v.01M17.5 14.5v.01"/></svg><span><strong>Cash</strong><small>Added to the cash office</small></span></label>
                    <label class="ed-sales-choice"><input type="radio" name="payment_method" value="bank" checked><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M4 10h16M12 3l8 5H4l8-5ZM6 10v8M10 10v8M14 10v8M18 10v8"/></svg><span><strong>Bank</strong><small>Added to the bank balance</small></span></label>
                </div>
                <p class="admin-form-error ed-sales-alert" data-history-payment-error role="alert" hidden></p>
                <div class="admin-modal-actions">
                    <button type="button" class="admin-ghost-btn" data-history-payment-cancel>Cancel</button>
                    <button type="submit" class="admin-primary-btn" data-history-payment-confirm>Confirm paid</button>
                </div>
            </form>
        </dialog>

        <dialog class="whatsapp-archive-dialog ed-sales-dialog" data-history-archive-dialog aria-labelledby="history-archive-title">
            <form method="dialog" data-history-archive-form>
                <div class="whatsapp-archive-dialog-head ed-sales-dialog-head">
                    <div>
                        <h2 id="history-archive-title">Archive <span class="mono" data-history-archive-id>order</span></h2>
                        <p class="whatsapp-archive-dialog-copy">Choose what to correct. The order leaves the active ledger; its record and fulfillment status stay available for audit.</p>
                    </div>
                </div>
                <div class="whatsapp-archive-options">
                    <label class="ed-sales-check-card"><input type="checkbox" name="hide_charts" checked><span><strong>Hide from charts</strong><small>Remove its revenue, orders, units, COGS and customer numbers from analytics.</small></span></label>
                    <label class="ed-sales-check-card"><input type="checkbox" name="hide_financials" checked><span><strong>Remove financial impact</strong><small>Leave it out of Bank, Cash and unpaid receivable totals.</small></span></label>
                    <label class="ed-sales-check-card"><input type="checkbox" name="restore_stock"><span><strong>Redeem stock</strong><small data-default-text="Put back the stock Store Ops took out when it packed this order. Retrying never adds stock twice.">Put back the stock Store Ops took out when it packed this order. Retrying never adds stock twice.</small></span></label>
                </div>
                <p class="whatsapp-archive-notice">This does not cancel the order in Store Ops or change its fulfillment state.</p>
                <p class="admin-form-error ed-sales-alert" data-history-archive-error role="alert" hidden></p>
                <div class="admin-modal-actions">
                    <button type="button" class="admin-ghost-btn" data-history-archive-cancel>Keep active</button>
                    <button type="submit" class="admin-danger-btn is-archive" data-history-archive-confirm>Archive order</button>
                </div>
            </form>
        </dialog>
    </div>

    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <script type="module" src="../whatsapp-order-history.js?v=<?php echo urlencode($historyJsVersion ?: '1'); ?>"></script>
</body>
</html>
