<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/?view=overview');
    exit;
}

$partnerCode = trim((string) ($_GET['code'] ?? ''));
$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$partnerAccessCssVersion = (string) @filemtime(dirname(__DIR__) . '/partner-access.css');
$salesJsVersion = (string) @filemtime(dirname(__DIR__) . '/partner-sales.js');
$adminJsVersion = (string) @filemtime(dirname(__DIR__) . '/partner-admin.js');
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Partner Sales | Jenang Gemi Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('partner-profile'); ?>
    <?php ed4_head(['partner-access.css'], ['ed4/pages-growth.css']); ?>
</head>
<body class="admin-body is-dashboard ed-growth g-partner-page">
    <div class="admin-app admin-app-suite" data-partner-sales data-sales-endpoint="../api/partner-sales/" data-disputes-endpoint="../api/partner-billing/" data-partner-code="<?php echo htmlspecialchars($partnerCode, ENT_QUOTES); ?>">
        <div class="admin-shell">
            <?php render_admin_sidebar('partner'); ?>

            <div class="admin-shell-main">
                <header class="admin-topbar">
                    <div class="admin-topbar-left g-titletab">
                        <a class="g-back admin-back-icon-link" href="../partner-profile/?code=<?php echo urlencode($partnerCode); ?>" aria-label="Back to partner profiles" title="Back to the partner profile" data-sales-settings-link><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></a>
                        <div class="admin-topbar-brand g-titlestack"><a class="g-crumb" href="../partner-profile/?code=<?php echo urlencode($partnerCode); ?>" data-sales-partner-code data-sales-settings-link><?php echo htmlspecialchars($partnerCode !== '' ? $partnerCode : 'Partner directory', ENT_QUOTES); ?></a><h1><span data-sales-partner-name>Partner</span> sales</h1></div>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <div class="g-top-actions">
                            <button type="button" class="ed-frame-btn partner-sales-disputes-button" data-open-disputes><span>See disputes</span></button>
                            <button type="button" class="ed-frame-btn" data-sales-export><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7.5 10.5 12 15l4.5-4.5M5 19.5h14"/></svg><span>Export</span></button>
                        </div>
                        <?php render_admin_topbar_action_buttons(); ?>
                    </div>
                </header>

                <main class="admin-layout partner-sales-page">
                    <p class="admin-form-error partner-sales-error" data-sales-error hidden></p>

                    <section class="partner-sales-loading" data-sales-loading aria-label="Loading partner sales">
                        <div class="ed-kpis"><span class="ed-kpi ed-skel"></span><span class="ed-kpi ed-skel"></span><span class="ed-kpi ed-skel"></span><span class="ed-kpi ed-skel"></span></div>
                        <span class="g-card g-skel-block ed-skel"></span>
                    </section>

                    <div class="g-sales-content" data-sales-content hidden>
                        <div class="g-control-row g-sales-toolbar">
                            <div class="ed-seg admin-sliding-chart-toggle g-seg-92" data-sales-periods role="group" aria-label="Period">
                                <button type="button" class="is-active" data-sales-period="30">30 days</button>
                                <button type="button" data-sales-period="90">90 days</button>
                                <button type="button" data-sales-period="ytd">This year</button>
                                <button type="button" data-sales-period="all">All time</button>
                            </div>
                            <span class="g-caption g-range-text" data-sales-range></span>
                        </div>

                        <section class="ed-kpis" aria-label="Partner sales totals">
                            <article class="ed-kpi"><span class="ed-kpi-label">Order value</span><strong class="ed-kpi-value" data-sales-total>–</strong><span class="ed-kpi-meta"><span class="ed-kpi-tone" data-sales-change></span><span data-sales-total-meta>&nbsp;</span></span></article>
                            <article class="ed-kpi"><span class="ed-kpi-label">Items</span><strong class="ed-kpi-value" data-sales-units>–</strong><span class="ed-kpi-meta" data-sales-order-count>&nbsp;</span></article>
                            <article class="ed-kpi g-kpi-alert" data-sales-paid-card><span class="ed-kpi-label">Paid</span><strong class="ed-kpi-value" data-sales-paid>–</strong><span class="ed-kpi-meta" data-sales-outstanding>&nbsp;</span></article>
                            <article class="ed-kpi"><span class="ed-kpi-label">Average order</span><strong class="ed-kpi-value" data-sales-average>–</strong><span class="ed-kpi-meta" data-sales-cancelled-count>&nbsp;</span></article>
                        </section>

                        <div class="ed-row ed-row-8-4">
                            <article class="g-card g-chart-card">
                                <div class="g-card-head"><div><h2>Order value over time</h2><p data-sales-trend-caption>By week, paid in colour and unpaid in grey</p></div></div>
                                <div class="g-legend is-bars" aria-hidden="true"><span class="g-legend-item"><i style="background:var(--ed-p1)"></i>Paid</span><span class="g-legend-item"><i style="background:var(--ed-p0)"></i>Unpaid</span></div>
                                <div class="admin-chart-surface g-chart-surface">
                                    <canvas class="admin-chart-canvas" data-sales-chart role="img" aria-label="Order value over time, paid and unpaid"></canvas>
                                    <p class="g-chart-state" data-sales-chart-state hidden>No orders in this period.</p>
                                </div>
                            </article>
                            <article class="g-card g-chart-card">
                                <div class="g-card-head"><div><h2 data-sales-channels-title>Where they sell</h2><p>Their order value by channel</p></div></div>
                                <div class="g-donut-wrap" data-sales-channels></div>
                            </article>
                        </div>

                        <div class="ed-row g-row-2">
                            <article class="g-card">
                                <div class="g-card-head"><div><h2>Top products</h2><p data-sales-products-meta>Units, last 30 days</p></div></div>
                                <ol class="g-top-list is-wide" data-sales-products></ol>
                            </article>
                            <article class="g-table-card">
                                <div class="g-table-head"><h2>Recent settlements</h2></div>
                                <div class="g-table-scroll">
                                    <table class="g-table g-settlements-table">
                                        <thead><tr><th scope="col">Period</th><th scope="col" class="is-num">Amount</th><th scope="col">Paid on</th></tr></thead>
                                        <tbody data-sales-payments></tbody>
                                    </table>
                                </div>
                                <div class="g-table-foot"><span data-sales-payments-foot></span></div>
                            </article>
                        </div>

                        <section class="g-table-card partner-sales-ledger-panel">
                            <div class="g-table-head">
                                <h2>Orders, items and payment</h2>
                                <span class="g-grow"></span>
                                <label class="g-search partner-sales-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><input type="search" placeholder="Order, customer, channel, SKU" aria-label="Order, customer, channel, SKU" data-sales-search></label>
                                <label class="g-filter partner-sales-filter"><span>Payment</span><select data-sales-status-filter aria-label="Payment"><option value="all">All</option><option value="unpaid">Unpaid</option><option value="partial">Partially paid</option><option value="paid">Paid</option><option value="cancelled">Cancelled</option></select></label>
                            </div>
                            <div class="g-table-scroll">
                                <table class="g-table is-stack g-orders-table">
                                    <thead data-sales-head><tr><th scope="col" aria-sort="none"><button type="button" class="g-th" data-sort="id">Order</button></th><th scope="col" aria-sort="none"><button type="button" class="g-th" data-sort="date">Date</button></th><th scope="col" aria-sort="none"><button type="button" class="g-th" data-sort="items">Items</button></th><th scope="col" class="is-num" aria-sort="none"><button type="button" class="g-th" data-sort="value">Value</button></th><th scope="col" aria-sort="none"><button type="button" class="g-th" data-sort="payment">Payment</button></th></tr></thead>
                                    <tbody data-sales-orders></tbody>
                                </table>
                            </div>
                            <div class="g-table-foot"><span data-sales-ledger-count>0 orders</span><span class="g-caption" data-sales-limit-note hidden>Showing the latest 2.500 orders.</span><span class="g-grow"></span><div class="g-pager" data-sales-pager hidden><button type="button" class="g-page-btn" data-sales-page="-1" aria-label="Previous page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button><span data-sales-page-text>1 / 1</span><button type="button" class="g-page-btn" data-sales-page="1" aria-label="Next page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button></div></div>
                        </section>
                    </div>
                </main>
            </div>
        </div>
    </div>

    <div class="g-modal" data-payment-modal hidden>
        <div class="g-modal-scrim" data-close-payment-modal></div>
        <div class="g-modal-card ps-dialog psd-payment" role="dialog" aria-modal="true" aria-labelledby="payment-modal-title">
            <div class="ps-dialog-head">
                <div><h2 id="payment-modal-title" data-payment-title>Record payment</h2><p>Outstanding <b class="g-mono" data-payment-balance>Rp 0</b> · <span class="g-mono" data-payment-order-title>Order</span></p></div>
                <button type="button" class="g-icon-close" data-close-payment-modal aria-label="Close payment form"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg></button>
            </div>
            <form class="psd-form" data-payment-form>
                <input type="hidden" name="order_id">
                <div class="psd-two">
                    <label class="g-field"><span>Amount</span><span class="g-prefix-field psd-amount"><b>Rp</b><input type="text" name="amount" inputmode="numeric" autocomplete="off" required data-payment-amount></span></label>
                    <label class="g-field"><span>Paid on</span><input type="date" name="payment_date" class="psd-date" required></label>
                </div>
                <fieldset class="g-field psd-methods"><legend>Method</legend><div class="g-chip-row"><label class="g-check-chip psd-chip"><input type="radio" name="payment_method" value="Bank transfer" checked><span>Bank transfer</span></label><label class="g-check-chip psd-chip"><input type="radio" name="payment_method" value="Cash"><span>Cash</span></label><label class="g-check-chip psd-chip"><input type="radio" name="payment_method" value="QRIS"><span>QRIS</span></label><label class="g-check-chip psd-chip"><input type="radio" name="payment_method" value="Marketplace settlement"><span>Marketplace settlement</span></label><label class="g-check-chip psd-chip"><input type="radio" name="payment_method" value="Other"><span>Other</span></label></div></fieldset>
                <label class="g-field"><span>Reference</span><input type="text" name="reference_no" maxlength="120" placeholder="Transfer ID or receipt number"></label>
                <label class="g-field"><span>Notes</span><textarea name="notes" maxlength="300" rows="2" placeholder="Anything finance should know"></textarea></label>
                <p class="admin-form-error" data-payment-error hidden></p>
                <footer class="g-dialog-foot">
                    <button type="button" class="ed-btn" data-close-payment-modal>Cancel</button>
                    <button type="submit" class="ed-btn is-primary">Record payment</button>
                </footer>
            </form>
        </div>
    </div>

    <div class="g-modal" data-settlement-detail-modal hidden>
        <div class="g-modal-scrim" data-close-settlement-detail></div>
        <article class="g-modal-card ps-dialog psd-settlement" role="dialog" aria-modal="true" aria-labelledby="settlement-detail-title" data-settlement-detail-body></article>
    </div>

    <div class="g-modal" data-disputes-modal hidden>
        <div class="g-modal-scrim" data-close-disputes></div>
        <div class="g-modal-card ps-dialog psd-disputes" role="dialog" aria-modal="true" aria-labelledby="disputes-modal-title">
            <div class="ps-dialog-head">
                <div><h2 id="disputes-modal-title" data-disputes-title>Disputes</h2><p>Messages, orders, outcomes and evidence</p></div>
                <form class="psd-week" data-disputes-window-form>
                    <label class="g-select-btn psd-week-select"><span class="ed-sr">Billing week</span><select data-disputes-week aria-label="Billing week" disabled><option value="">Loading weeks…</option></select><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4"/></svg></label>
                </form>
                <button type="button" class="g-icon-close" data-close-disputes aria-label="Close dispute history"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg></button>
            </div>
            <p class="admin-form-error" data-disputes-error hidden></p>
            <div class="psd-outcomes" data-disputes-summary></div>
            <div class="psd-dispute-list" data-disputes-list><span class="ed-skel g-skel-line"></span></div>
        </div>
    </div>

    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <script type="module" src="../partner-admin.js?v=<?php echo urlencode($adminJsVersion ?: '1'); ?>"></script>
    <script defer src="../growth-charts.js?v=<?php echo urlencode((string) @filemtime(dirname(__DIR__) . '/growth-charts.js')); ?>"></script>
    <script type="module" src="../partner-sales.js?v=<?php echo urlencode($salesJsVersion ?: '1'); ?>"></script>
</body>
</html>
