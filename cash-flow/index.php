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
                    <h1>Cash flow</h1>
                </div>
                <div class="cash-flow-period-controls fin-topbar-actions" aria-label="Cash flow period">
                    <label class="fin-frame-select"><span>Month</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 5.5h12a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7.5a2 2 0 0 1 2-2zM4 10h16M8.5 3.5v4M15.5 3.5v4"/></svg><select data-cash-flow-month></select></label>
                    <button type="button" class="fin-frame-btn" data-cash-flow-refresh aria-label="Refresh cash flow"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12a7 7 0 1 1-2-4.9M19 5v3.5h-3.5"/></svg><span>Refresh</span></button>
                </div>
                <?php render_admin_topbar_actions('cash-flow'); ?>
            </header>

            <main class="cash-flow-page fin-page fin-cash-flow">
                <section class="ed-kpis" aria-label="Cash flow totals">
                    <div class="ed-kpi is-income"><span class="ed-kpi-label">Income</span><strong class="ed-kpi-value" data-cash-flow-total="income">—</strong><span class="ed-kpi-meta"><span class="ed-kpi-tone" data-cash-flow-change="income"></span><span data-cash-flow-count="income">Loading…</span><svg class="ed-kpi-spark" viewBox="0 0 86 30" aria-hidden="true" data-cash-flow-spark="income"></svg></span></div>
                    <div class="ed-kpi is-cost"><span class="ed-kpi-label">Cost</span><strong class="ed-kpi-value" data-cash-flow-total="cost">—</strong><span class="ed-kpi-meta"><span class="ed-kpi-tone" data-cash-flow-change="cost"></span><span data-cash-flow-count="cost">Loading…</span><svg class="ed-kpi-spark" viewBox="0 0 86 30" aria-hidden="true" data-cash-flow-spark="cost"></svg></span></div>
                    <div class="ed-kpi is-net"><span class="ed-kpi-label">Net cash</span><strong class="ed-kpi-value" data-cash-flow-total="net">—</strong><span class="ed-kpi-meta"><span data-cash-flow-net-share>Income minus cost</span></span></div>
                    <div class="ed-kpi is-biggest"><span class="ed-kpi-label">Biggest single cost</span><strong class="ed-kpi-value" data-cash-flow-biggest>—</strong><span class="ed-kpi-meta"><span data-cash-flow-biggest-note>No costs paid yet</span></span></div>
                </section>

                <section class="cash-flow-section cash-flow-chart-section" aria-labelledby="cash-flow-chart-title">
                    <header>
                        <h2 id="cash-flow-chart-title">Income and cost by payment date</h2>
                        <p><span data-cash-flow-period>Selected month</span> · income in colour, cost in grey behind</p>
                    </header>
                    <div class="cash-flow-legend" aria-hidden="true"><span class="is-income">Income</span><span class="is-cost">Cost</span></div>
                    <div class="cash-flow-plot-wrap">
                        <div class="cash-flow-plot" data-cash-flow-chart role="img" aria-label="Daily income and paid cost chart">
                            <div class="cash-flow-axis" data-cash-flow-chart-axis aria-hidden="true"></div>
                            <div class="cash-flow-bars" data-cash-flow-bars aria-hidden="true"></div>
                            <div class="cash-flow-hover" data-cash-flow-hover hidden><i></i><div class="cash-flow-tip" role="status"></div></div>
                            <p class="cash-flow-chart-empty" data-cash-flow-chart-empty>Loading chart…</p>
                        </div>
                        <div class="cash-flow-xlabels" data-cash-flow-xlabels aria-hidden="true"></div>
                    </div>
                    <p class="fin-sr" data-cash-flow-status role="status">Loading confirmed payments…</p>
                </section>

                <section class="cash-flow-breakdowns" aria-label="Cash flow breakdowns">
                    <article class="cash-flow-breakdown cash-flow-section" data-cash-flow-breakdown="income">
                        <header>
                            <div><h2>Where money came from</h2><p data-cash-flow-breakdown-caption="income">Income by source</p></div>
                            <div class="fin-chart-seg" role="tablist" aria-label="Group income by">
                                <i aria-hidden="true"></i>
                                <button type="button" role="tab" aria-selected="true" data-cash-flow-group="income:source">Source</button>
                                <button type="button" role="tab" aria-selected="false" data-cash-flow-group="income:category">Category</button>
                            </div>
                        </header>
                        <div class="cash-flow-donut-card" data-cash-flow-sources><p class="cash-flow-chart-empty">Loading…</p></div>
                    </article>
                    <article class="cash-flow-breakdown cash-flow-section" data-cash-flow-breakdown="cost">
                        <header>
                            <div><h2>Where money went</h2><p data-cash-flow-breakdown-caption="cost">Cost by category</p></div>
                            <div class="fin-chart-seg" role="tablist" aria-label="Group costs by">
                                <i aria-hidden="true"></i>
                                <button type="button" role="tab" aria-selected="false" data-cash-flow-group="cost:source">Source</button>
                                <button type="button" role="tab" aria-selected="true" data-cash-flow-group="cost:category">Category</button>
                            </div>
                        </header>
                        <div class="cash-flow-donut-card" data-cash-flow-categories><p class="cash-flow-chart-empty">Loading…</p></div>
                    </article>
                </section>

                <section class="cash-flow-section cash-flow-ledger" aria-labelledby="cash-flow-ledger-title">
                    <header class="cash-flow-ledger-head">
                        <h2 id="cash-flow-ledger-title">Every confirmed movement</h2>
                        <span class="cash-flow-ledger-gap" aria-hidden="true"></span>
                        <label class="cash-flow-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><span class="fin-sr">Find a movement</span><input type="search" data-cash-flow-search placeholder="Transaction, category, reference" autocomplete="off"></label>
                        <label class="cash-flow-filter"><span>Show</span><select data-cash-flow-filter><option value="all">Income and cost</option><option value="income">Income only</option><option value="cost">Cost only</option></select></label>
                        <a class="cash-flow-export" href="../api/accounting/?action=export_cash_flow_csv" data-cash-flow-export data-no-prefetch><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7.5 10.5 12 15l4.5-4.5M5 19.5h14"/></svg>Export CSV</a>
                    </header>
                    <div class="cash-flow-table-wrap">
                        <table class="cash-flow-table">
                            <thead><tr>
                                <th scope="col" aria-sort="none"><button type="button" data-cash-flow-sort="date">Date<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                <th scope="col" aria-sort="none"><button type="button" data-cash-flow-sort="flow">Flow<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                <th scope="col" aria-sort="none"><button type="button" data-cash-flow-sort="transaction">Transaction<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                <th scope="col" aria-sort="none"><button type="button" data-cash-flow-sort="category">Category<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                <th scope="col" aria-sort="none"><button type="button" data-cash-flow-sort="account">Account<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                <th scope="col" aria-sort="none"><button type="button" data-cash-flow-sort="reference">Reference<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                                <th scope="col" class="is-numeric" aria-sort="none"><button type="button" data-cash-flow-sort="amount">Amount<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M7 13l5 5 5-5"/></svg></button></th>
                            </tr></thead>
                            <tbody data-cash-flow-transactions><tr><td colspan="7" class="cash-flow-table-empty">Loading movements…</td></tr></tbody>
                        </table>
                    </div>
                    <footer class="cash-flow-foot">
                        <span data-cash-flow-ledger-count role="status">Loading movements…</span>
                        <span class="cash-flow-pager">
                            <button type="button" data-cash-flow-page="-1" aria-label="Previous page" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
                            <span data-cash-flow-page-text>1 / 1</span>
                            <button type="button" data-cash-flow-page="1" aria-label="Next page" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
                        </span>
                    </footer>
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
