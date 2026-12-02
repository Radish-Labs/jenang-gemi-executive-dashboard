<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/');
    exit;
}

$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$pageCssVersion = (string) @filemtime(__DIR__ . '/pnl.css');
$pageJsVersion = (string) @filemtime(__DIR__ . '/pnl.js');
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Profit &amp; Loss | Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('profit-loss'); ?>
    <?php ed4_head(['pnl.css'], ['ed4/pages-finance.css']); ?>
</head>
<body class="admin-body is-dashboard is-executive-dashboard is-profit-and-loss">
<div class="admin-app admin-app-suite" data-pnl-page data-pnl-ready="false" data-sales-endpoint="../api/sales/" data-accounting-endpoint="../api/accounting/" data-profit-loss-endpoint="../api/profit-loss/">
    <div class="admin-shell">
        <?php render_admin_sidebar('profit-loss'); ?>
        <div class="admin-shell-main">
            <header class="admin-topbar profit-loss-topbar admin-finance-page-head">
                <div class="admin-topbar-brand">
                    <h1>Profit &amp; loss</h1>
                </div>
                <section class="pnl-controls pnl-v2-controls fin-topbar-actions" aria-label="Profit and loss period">
                    <label><span>Year</span><select data-pnl-year></select></label>
                    <label><span>Period</span><select data-pnl-period></select></label>
                    <button type="button" class="fin-frame-btn pnl-v2-refresh" data-pnl-refresh>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6v5h-5M4 18v-5h5M18.5 9A7 7 0 0 0 6 6.5L4 9m2 6a7 7 0 0 0 12 2.5L20 15"/></svg>
                        <span>Refresh</span>
                    </button>
                </section>
                <?php render_admin_topbar_actions('profit-loss'); ?>
            </header>

            <main class="pnl-layout pnl-v2-layout fin-page fin-pnl" data-pnl-view>
                <section class="pnl-v2-bottom-line" aria-labelledby="pnl-bottom-line-title">
                    <h2 id="pnl-bottom-line-title" class="fin-sr admin-sr-only">Bottom line</h2>
                    <dl class="pnl-v2-totals">
                        <div><dt>Revenue counted<small><span class="pnl-v2-yoy" data-pnl-yoy="revenue" hidden></span>Non-Partner sales + Partner payments + other posted revenue</small></dt><dd data-pnl-revenue-total>—</dd></div>
                        <div class="is-cost"><dt>Costs subtracted<small><span class="pnl-v2-yoy" data-pnl-yoy="cost" hidden></span>Sold-product COGS + Rp1.000/unit packing + posted OpEx</small></dt><dd data-pnl-cost-total>—</dd></div>
                        <div class="is-profit"><dt>Net profit<small><span class="pnl-v2-yoy" data-pnl-yoy="net" hidden></span><span class="pnl-v2-compare" data-pnl-compare hidden></span><span data-pnl-net-margin>—</span></small></dt><dd data-pnl-net-profit>—</dd></div>
                        <div class="pnl-v2-retention">
                            <svg viewBox="0 0 42 42" aria-hidden="true">
                                <circle class="pnl-v2-ring-track" cx="21" cy="21" r="15.9155"/>
                                <circle class="pnl-v2-ring-value" data-pnl-retention-ring cx="21" cy="21" r="15.9155"/>
                            </svg>
                            <div><strong data-pnl-margin>—</strong><span>of revenue kept</span></div>
                            <p><span><i></i><b data-pnl-spent-rate>—</b> costs</span><span><i></i><b data-pnl-profit-rate>—</b> profit</span></p>
                        </div>
                    </dl>
                </section>

                <nav class="pnl-v2-tabs" aria-label="Profit and loss views">
                    <div role="tablist">
                        <button type="button" id="pnl-tab-statement" class="is-active" role="tab" aria-selected="true" aria-controls="pnl-panel-statement" data-pnl-tab="statement">Statement</button>
                        <button type="button" id="pnl-tab-monthly" role="tab" aria-selected="false" aria-controls="pnl-panel-monthly" data-pnl-tab="monthly">Monthly performance</button>
                        <button type="button" id="pnl-tab-allocation" role="tab" aria-selected="false" aria-controls="pnl-panel-allocation" data-pnl-tab="allocation">Profit allocation</button>
                    </div>
                    <p class="pnl-v2-tab-note"><span data-pnl-bottom-period role="status" aria-live="polite">Loading current period…</span><span data-pnl-status>Loading financial report…</span></p>
                </nav>

                <section id="pnl-panel-statement" class="pnl-v2-tab-panel" role="tabpanel" aria-labelledby="pnl-tab-statement" data-pnl-tab-panel="statement">
                    <div class="pnl-grid pnl-v2-statement-grid">
                        <article class="pnl-panel pnl-bridge-panel">
                            <div class="pnl-panel-head"><h2 data-pnl-period-title>Statement</h2><a class="pnl-v2-action" href="../profit-loss/">Open Accounting ↗</a></div>
                            <p class="pnl-bridge-compare-note" data-pnl-compare-note hidden></p>
                            <div class="pnl-bridge-columns" aria-hidden="true"><span>Line</span><span>Amount</span><span>Of revenue</span><span data-pnl-compare-heading>vs last year</span></div>
                            <div class="pnl-bridge" data-pnl-bridge></div>
                        </article>

                        <div class="pnl-v2-side">
                            <article class="pnl-panel pnl-v2-story">
                                <h3>For every Rp100 of counted revenue, <strong data-pnl-hundred-profit>—</strong></h3>
                                <p data-pnl-cost-copy>Loading the exact cost share…</p>
                                <div class="pnl-v2-composition-head"><span>How counted revenue was used</span><strong data-pnl-revenue-caption>—</strong></div>
                                <div class="pnl-v2-composition" data-pnl-composition aria-label="Revenue composition"></div>
                                <div class="pnl-v2-composition-legend" data-pnl-composition-legend></div>
                            </article>

                            <article class="pnl-panel pnl-v2-expenses">
                                <div class="pnl-panel-head"><div><h2>What consumed profit</h2><p>Operating expenses in this period</p></div><a class="pnl-v2-action" href="./expense-settings/">Manage categories →</a></div>
                                <div class="pnl-v2-expense-overview">
                                    <div class="pnl-v2-expense-composition" data-pnl-expense-composition aria-label="Operating expense composition"></div>
                                    <p><span>Operating expense rate</span><strong data-pnl-expense-rate>—</strong><small><b data-pnl-expense-total>—</b> of revenue</small></p>
                                </div>
                                <div class="pnl-expense-mix" data-pnl-expense-mix></div>
                            </article>
                        </div>
                    </div>
                </section>

                <section id="pnl-panel-monthly" class="pnl-panel pnl-monthly-panel pnl-v2-tab-panel" role="tabpanel" aria-labelledby="pnl-tab-monthly" data-pnl-tab-panel="monthly" hidden>
                    <div class="pnl-panel-head"><div><h2>Monthly net profit</h2><p>Choose a month to focus the statement</p></div></div>
                    <div class="pnl-trend" data-pnl-trend aria-label="Monthly net profit trend"></div>
                    <div class="admin-table-wrap pnl-table-wrap">
                        <table class="admin-table pnl-table">
                            <thead><tr><th>Month</th><th>Revenue</th><th>Product COGS</th><th>Packing @ Rp1.000</th><th>Gross Profit</th><th>Ad Cost</th><th>Other OpEx</th><th>Net Profit</th><th>Margin</th></tr></thead>
                            <tbody data-pnl-months><tr><td colspan="9" class="admin-empty">Loading monthly statement.</td></tr></tbody>
                        </table>
                    </div>
                </section>

                <section id="pnl-panel-allocation" class="pnl-v2-tab-panel pnl-v2-allocation" role="tabpanel" data-pnl-tab-panel="allocation" hidden aria-labelledby="pnl-tab-allocation pnl-allocation-title">
                    <article class="pnl-panel pnl-allocation-panel">
                        <div class="pnl-panel-head">
                            <div><h2 id="pnl-allocation-title">Profit allocation</h2><p class="pnl-allocation-intro" data-pnl-allocation-intro>Positive net profit is distributed through the configured sharing levels.</p></div>
                            <div class="pnl-allocation-stepper" role="group" aria-label="Allocation month">
                                <button type="button" data-pnl-allocation-step="-1" aria-label="Previous month"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 7-5 5 5 5"/></svg></button>
                                <span data-pnl-allocation-month>—</span>
                                <button type="button" data-pnl-allocation-step="1" aria-label="Next month"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m10 7 5 5-5 5"/></svg></button>
                            </div>
                            <button type="button" class="admin-primary-btn pnl-v2-action" data-pnl-edit-allocation disabled>Change split</button>
                        </div>
                        <div class="pnl-allocation-tree" data-pnl-allocation-tree></div>
                    </article>
                    <aside class="pnl-allocation-side" aria-label="Where this split comes from">
                        <section class="pnl-panel pnl-allocation-share">
                            <span data-pnl-allocation-share-label>Net profit to share</span>
                            <strong data-pnl-allocation-share>—</strong>
                            <div class="pnl-allocation-source" data-pnl-allocation-source hidden></div>
                        </section>
                        <section class="pnl-panel pnl-allocation-history">
                            <h2>Split by month</h2>
                            <div data-pnl-allocation-history><p class="pnl-allocation-empty">Loading saved splits…</p></div>
                        </section>
                    </aside>
                </section>

                <section class="pnl-v2-formula" aria-label="Exact profit calculation">
                    <div><b>1</b><p><strong>Revenue counted</strong><span>Seller-received sales from walk-ins, WhatsApp, and online platforms (Partner excluded) + confirmed Partner payments + other revenue not already counted − refunds</span><em data-pnl-formula-revenue>—</em></p></div>
                    <i aria-hidden="true">→</i>
                    <div><b>2</b><p><strong>Gross profit</strong><span>Net revenue − COGS of products sold − Rp1.000 for every unit sold. Purchase-order payments and actual packing purchases are not used.</span><em data-pnl-formula-gross>—</em></p></div>
                    <i aria-hidden="true">→</i>
                    <div><b>3</b><p><strong>Net profit</strong><span>Gross profit − posted operating expenses. It does not use an imported or estimated Gross Profit value.</span><em data-pnl-formula-net>—</em><small data-pnl-review-status>Checking Accounting review items…</small></p></div>
                </section>
            </main>
        </div>
    </div>
    <dialog class="pnl-allocation-dialog fin-dialog" data-pnl-allocation-dialog aria-labelledby="pnl-allocation-settings-title">
        <form class="pnl-allocation-form" data-pnl-allocation-form>
            <div class="pnl-allocation-dialog-head">
                <div><h2 id="pnl-allocation-settings-title">Change the split</h2><span>Selected month: <b data-pnl-allocation-period>—</b></span><p>Rename, change percentages or add sub-splits. Each level must add up to 100%.</p></div>
                <button type="button" class="pnl-dialog-close ed-icon-btn" data-pnl-close-allocation aria-label="Close allocation settings"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
            </div>
            <div class="pnl-allocation-editor" data-pnl-allocation-editor></div>
            <button type="button" class="admin-ghost-btn" data-pnl-add-allocation><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg>Add an allocation</button>
            <p class="pnl-allocation-carry-note"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12a8 8 0 0 1 13.7-5.6L20 9M20 4v5h-5M20 12a8 8 0 0 1-13.7 5.6L4 15M4 20v-5h5"/></svg><span>Saves for <b data-pnl-allocation-period-note>this month</b>. Every later month without its own split uses this one, so you only change it when it actually changes.</span></p>
            <p class="pnl-allocation-error" data-pnl-allocation-error hidden></p>
            <div class="pnl-allocation-actions">
                <button type="button" class="admin-ghost-btn" data-pnl-cancel-allocation>Cancel</button>
                <button type="submit" class="admin-primary-btn" data-pnl-save-allocation>Save split</button>
            </div>
        </form>
    </dialog>
</div>
<?php render_admin_notification_drawer(); ?>
<?php render_admin_chrome_script('../'); ?>
<script type="module" src="./pnl.js?v=<?php echo urlencode($pageJsVersion ?: '1'); ?>"></script>
</body>
</html>
