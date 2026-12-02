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
                    <section class="whatsapp-history-metrics ed-kpis" aria-label="Direct order summary">
                        <article class="ed-kpi"><span class="ed-kpi-label">Orders this month</span><strong class="ed-kpi-value" data-history-overview="month_orders">—</strong><small class="ed-kpi-meta" data-history-overview="month_split">WhatsApp 0 · walk-in 0</small></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Customer totals</span><strong class="ed-kpi-value" data-history-overview="month_total">—</strong><small class="ed-kpi-meta">Merchandise + shipping</small></article>
                        <article class="ed-kpi" data-history-unpaid-card><span class="ed-kpi-label"><i class="ed-sales-kpi-dot" aria-hidden="true"></i>Unpaid</span><strong class="ed-kpi-value" data-history-overview="unpaid_amount">—</strong><small class="ed-kpi-meta" data-history-overview="unpaid_count">0 orders waiting</small></article>
                        <article class="ed-kpi"><span class="ed-kpi-label">Queued for Store Ops</span><strong class="ed-kpi-value" data-history-overview="queued">—</strong><small class="ed-kpi-meta">Sent when you release them</small></article>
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
                                        <th scope="col" class="ed-sales-th" aria-sort="none"><button type="button" class="ed-sales-sort" data-history-sort="order">Order<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th scope="col" class="ed-sales-th" aria-sort="none"><button type="button" class="ed-sales-sort" data-history-sort="customer">Customer<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th scope="col" class="ed-sales-th" aria-sort="none"><button type="button" class="ed-sales-sort" data-history-sort="fulfillment">Fulfillment<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th scope="col" class="ed-sales-th" aria-sort="none"><button type="button" class="ed-sales-sort" data-history-sort="items">Items<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th scope="col" class="ed-sales-th is-num" aria-sort="none"><button type="button" class="ed-sales-sort" data-history-sort="merchandise">Merchandise<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th scope="col" class="ed-sales-th is-num" aria-sort="none"><button type="button" class="ed-sales-sort" data-history-sort="shipping">Shipping<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th scope="col" class="ed-sales-th is-num" aria-sort="none"><button type="button" class="ed-sales-sort" data-history-sort="total">Customer total<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th scope="col" class="ed-sales-th" aria-sort="none"><button type="button" class="ed-sales-sort" data-history-sort="payment">Payment<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                        <th scope="col" class="ed-sales-th" aria-sort="none"><button type="button" class="ed-sales-sort" data-history-sort="created">Created<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                    </tr>
                                </thead>
                                <tbody data-history-body>
                                    <?php for ($row = 0; $row < 6; $row++): ?>
                                    <tr class="ed-sales-skeleton-row" aria-hidden="true"><td colspan="9"><span class="ed-skel"></span></td></tr>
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
    </div>

    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <script type="module" src="../whatsapp-order-history.js?v=<?php echo urlencode($historyJsVersion ?: '1'); ?>"></script>
</body>
</html>
