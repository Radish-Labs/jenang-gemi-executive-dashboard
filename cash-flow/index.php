<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/');
    exit;
}

$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$pageJsVersion = (string) @filemtime(__DIR__ . '/cash-flow.js');
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cash Flow | Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('accounting'); ?>
    <?php ed4_head([], ['ed4/pages-finance.css']); ?>
</head>
<body class="admin-body is-dashboard is-executive-dashboard is-cash-flow">
<div class="admin-app admin-app-suite" data-cash-flow-page data-cash-flow-endpoint="../api/accounting/">
    <div class="admin-shell">
        <?php render_admin_sidebar('accounting'); ?>
        <div class="admin-shell-main">
            <header class="admin-topbar admin-finance-page-head cash-flow-topbar">
                <div class="admin-topbar-brand">
                    <a class="cash-flow-back" href="../profit-loss/">← Accounting</a>
                    <h1>Cash flow</h1>
                </div>
                <div class="cash-flow-period-controls fin-topbar-actions" aria-label="Cash flow period">
                    <label><span>Month</span><select data-cash-flow-month></select></label>
                    <label><span>Year</span><select data-cash-flow-year></select></label>
                    <button type="button" class="fin-frame-btn" data-cash-flow-refresh aria-label="Refresh cash flow"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6v5h-5M4 18v-5h5M18.5 9A7 7 0 0 0 6 6.5L4 9m2 6a7 7 0 0 0 12 2.5L20 15"/></svg><span>Refresh</span></button>
                </div>
                <?php render_admin_topbar_actions('cash-flow'); ?>
            </header>

            <main class="cash-flow-page fin-page fin-cash-flow">
                <section class="cash-flow-kpis" aria-label="Cash flow totals">
                    <div class="cash-flow-kpi is-income"><span>Income received</span><strong data-cash-flow-total="income">Rp0</strong><small data-cash-flow-count="income">0 received transactions</small></div>
                    <div class="cash-flow-kpi is-cost"><span>Costs paid</span><strong data-cash-flow-total="cost">Rp0</strong><small data-cash-flow-count="cost">0 paid transactions</small></div>
                    <div class="cash-flow-kpi is-net"><span>Net cash flow</span><strong data-cash-flow-total="net">Rp0</strong><small data-cash-flow-net-share>Income received − costs paid</small></div>
                    <div class="cash-flow-kpi is-biggest"><span>Biggest single cost</span><strong data-cash-flow-biggest>—</strong><small data-cash-flow-biggest-note>No costs paid yet</small></div>
                </section>

                <section class="cash-flow-section cash-flow-chart-section" aria-labelledby="cash-flow-chart-title">
                    <header>
                        <div><h2 id="cash-flow-chart-title">Income and cost by payment date</h2><p><span data-cash-flow-period>Selected month</span><span data-cash-flow-status>Loading confirmed payments…</span></p></div>
                        <div class="cash-flow-legend"><span class="is-income">Income</span><span class="is-cost">Cost</span></div>
                    </header>
                    <div class="cash-flow-chart-stage">
                        <div class="cash-flow-chart-axis" data-cash-flow-chart-axis aria-hidden="true"></div>
                        <div class="cash-flow-chart" data-cash-flow-chart role="img" aria-label="Daily income and paid cost chart">
                            <p class="admin-empty">Loading chart…</p>
                        </div>
                    </div>
                </section>

                <section class="cash-flow-breakdowns" aria-label="Cash flow breakdowns">
                    <article class="cash-flow-breakdown cash-flow-section" data-cash-flow-breakdown="income">
                        <header>
                            <div><h2>Where money came from</h2><p data-cash-flow-breakdown-caption="income">Income by source</p></div>
                            <div class="ed-seg" role="group" aria-label="Group income by">
                                <button type="button" aria-pressed="true" data-cash-flow-group="income:source">Source</button>
                                <button type="button" aria-pressed="false" data-cash-flow-group="income:category">Category</button>
                            </div>
                        </header>
                        <div class="cash-flow-summary-list" data-cash-flow-sources><p class="admin-empty">Loading sources…</p></div>
                    </article>
                    <article class="cash-flow-breakdown cash-flow-section" data-cash-flow-breakdown="cost">
                        <header>
                            <div><h2>Where money went</h2><p data-cash-flow-breakdown-caption="cost">Cost by category</p></div>
                            <div class="ed-seg" role="group" aria-label="Group costs by">
                                <button type="button" aria-pressed="false" data-cash-flow-group="cost:source">Source</button>
                                <button type="button" aria-pressed="true" data-cash-flow-group="cost:category">Category</button>
                            </div>
                        </header>
                        <div class="cash-flow-summary-list" data-cash-flow-categories><p class="admin-empty">Loading categories…</p></div>
                    </article>
                </section>

                <section class="cash-flow-section cash-flow-ledger" aria-labelledby="cash-flow-ledger-title">
                    <header class="cash-flow-ledger-head">
                        <div><h2 id="cash-flow-ledger-title">Every confirmed cash movement</h2><p data-cash-flow-ledger-count>0 transactions</p></div>
                        <div class="cash-flow-ledger-filters">
                            <label class="cash-flow-search"><span class="fin-sr">Find</span><input type="search" data-cash-flow-search placeholder="Transaction, category, reference…"></label>
                            <label><span class="fin-sr">Show</span><select data-cash-flow-filter><option value="all">Income + cost</option><option value="income">Income only</option><option value="cost">Cost only</option></select></label>
                            <a class="admin-ghost-btn cash-flow-export" href="../api/accounting/?action=export_cash_flow_csv" data-cash-flow-export data-no-prefetch><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m0 0 4.5-4.5M12 15l-4.5-4.5"/><path d="M5 17.5V20h14v-2.5"/></svg>Export CSV</a>
                        </div>
                    </header>
                    <div class="cash-flow-table-wrap">
                        <table class="cash-flow-table">
                            <thead><tr><th>Date</th><th>Flow</th><th>Transaction</th><th>Category</th><th>Source / account</th><th>Reference</th><th>Notes</th><th class="is-numeric">Amount</th></tr></thead>
                            <tbody data-cash-flow-transactions><tr><td colspan="8" class="admin-empty">Loading transactions…</td></tr></tbody>
                        </table>
                    </div>
                </section>

                <details class="cash-flow-methodology cash-flow-section">
                    <summary>What is included in this report?</summary>
                    <div data-cash-flow-methodology></div>
                </details>
            </main>
        </div>
    </div>
</div>
<?php render_admin_notification_drawer(); ?>
<?php render_admin_chrome_script('../'); ?>
<script type="module" src="./cash-flow.js?v=<?php echo urlencode($pageJsVersion ?: '1'); ?>"></script>
</body>
</html>
