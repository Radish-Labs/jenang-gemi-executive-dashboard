<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/');
    exit;
}

$pickerJsVersion = (string) @filemtime(__DIR__ . '/campaign-picker.js');
$pageJsVersion = (string) @filemtime(__DIR__ . '/accounting-campaigns.js');
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ads Without a Campaign | Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('accounting'); ?>
    <?php ed4_head([], ['ed4/pages-finance.css']); ?>
</head>
<body class="admin-body is-dashboard is-executive-dashboard is-accounting-campaigns">
<div class="admin-app admin-app-suite" data-campaigns-page data-campaigns-endpoint="../api/accounting/">
    <div class="admin-shell">
        <?php render_admin_sidebar('accounting'); ?>
        <div class="admin-shell-main">
            <header class="admin-topbar admin-finance-page-head">
                <div class="admin-topbar-brand">
                    <h1>Ads without a campaign</h1>
                </div>
                <div class="fin-topbar-actions" aria-label="Month">
                    <label class="fin-frame-select" data-campaigns-month-field hidden><span>Month</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 5.5h12a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7.5a2 2 0 0 1 2-2zM4 10h16M8.5 3.5v4M15.5 3.5v4"/></svg><select data-campaigns-month></select></label>
                    <button type="button" class="fin-frame-btn" data-campaigns-refresh aria-label="Refresh the list"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12a7 7 0 1 1-2-4.9M19 5v3.5h-3.5"/></svg><span>Refresh</span></button>
                </div>
                <?php render_admin_topbar_actions('accounting-campaigns'); ?>
            </header>

            <main class="admin-accounting-view fin-page fin-accounting fin-campaigns">
                <p class="fin-campaigns-connect" data-campaigns-connect hidden>There are no campaigns to choose from yet. Connect Executive in Marketing, under Connections. The campaigns then appear here on their own.</p>

                <section class="ed-kpis ed-kpis-3" aria-label="Ad spend totals" data-campaigns-totals>
                    <div class="ed-kpi"><span class="ed-kpi-label">Ad spend</span><strong class="ed-kpi-value" data-campaigns-total="spend">—</strong><span class="ed-kpi-meta"><span data-campaigns-scope>Loading…</span></span></div>
                    <div class="ed-kpi"><span class="ed-kpi-label">Assigned</span><strong class="ed-kpi-value" data-campaigns-total="allocated">—</strong><span class="ed-kpi-meta"><span data-campaigns-share></span></span></div>
                    <div class="ed-kpi" data-campaigns-open-card><span class="ed-kpi-label"><i class="ed-kpi-dot" aria-hidden="true"></i>Without a campaign</span><strong class="ed-kpi-value" data-campaigns-total="unassigned">—</strong><span class="ed-kpi-meta"><span data-campaigns-count></span></span></div>
                </section>

                <section class="admin-accounting-panel admin-accounting-ledger fin-campaigns-board" aria-labelledby="campaigns-title" data-campaigns-board>
                    <div class="fin-ledger-head">
                        <div class="fin-campaigns-title">
                            <h2 id="campaigns-title">Waiting for a campaign</h2>
                            <p>Topping up an ad wallet is not ad spend, so it is not listed here.</p>
                        </div>
                        <span class="fin-ledger-gap" aria-hidden="true"></span>
                        <label class="fin-ledger-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><span class="fin-sr">Search this page</span><input type="search" data-campaigns-search placeholder="Vendor, brand, category" autocomplete="off"></label>
                    </div>
                    <div class="fin-ledger-scroll">
                        <table class="fin-ledger-table fin-campaigns-table">
                            <thead>
                                <tr>
                                    <th scope="col" class="fin-campaigns-check"><input type="checkbox" data-campaigns-pick-all aria-label="Select every charge in this list"></th>
                                    <th scope="col">Date</th>
                                    <th scope="col">Ad charge</th>
                                    <th scope="col" class="fin-campaigns-brand">Brand</th>
                                    <th scope="col" class="is-num">Amount</th>
                                    <th scope="col">Suggested campaign</th>
                                </tr>
                            </thead>
                            <tbody data-campaigns-body>
                                <tr class="fin-ledger-skeleton"><td colspan="6"><span class="ed-skel"></span><span class="ed-skel"></span><span class="ed-skel"></span></td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="ed-table-foot fin-ledger-foot">
                        <span data-campaigns-meta role="status">Loading ad charges…</span>
                        <div class="ed-pager" data-campaigns-pager hidden>
                            <button type="button" data-campaigns-page-step="-1" aria-label="Previous page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
                            <span data-campaigns-page-text>1 / 1</span>
                            <button type="button" data-campaigns-page-step="1" aria-label="Next page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
                        </div>
                    </div>
                </section>

                <section class="admin-accounting-panel admin-accounting-ledger fin-campaigns-board" aria-labelledby="campaigns-other-title" data-campaigns-other-board hidden>
                    <div class="fin-ledger-head">
                        <div class="fin-campaigns-title">
                            <h2 id="campaigns-other-title">Other marketing costs</h2>
                            <p>A campaign is optional here. A cost without one counts for its brand only.</p>
                        </div>
                    </div>
                    <div class="fin-ledger-scroll">
                        <table class="fin-ledger-table fin-campaigns-table">
                            <thead>
                                <tr>
                                    <th scope="col" class="fin-campaigns-check"><input type="checkbox" data-campaigns-other-pick-all aria-label="Select every cost in this list"></th>
                                    <th scope="col">Date</th>
                                    <th scope="col">Cost</th>
                                    <th scope="col" class="fin-campaigns-brand">Brand</th>
                                    <th scope="col" class="is-num">Amount</th>
                                    <th scope="col">Suggested campaign</th>
                                </tr>
                            </thead>
                            <tbody data-campaigns-other-body></tbody>
                        </table>
                    </div>
                    <div class="ed-table-foot fin-ledger-foot">
                        <span data-campaigns-other-meta role="status"></span>
                        <div class="ed-pager" data-campaigns-other-pager hidden>
                            <button type="button" data-campaigns-page-step="-1" aria-label="Previous page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
                            <span data-campaigns-other-page-text>1 / 1</span>
                            <button type="button" data-campaigns-page-step="1" aria-label="Next page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
                        </div>
                    </div>
                </section>

                <section class="fin-campaigns-bulk" aria-label="Selected entries" data-campaigns-bulk hidden>
                    <p role="status"><strong data-campaigns-bulk-count></strong><span data-campaigns-bulk-note></span></p>
                    <button type="button" class="ed-btn is-small" data-campaigns-bulk-accept></button>
                    <button type="button" class="ed-btn is-small" data-campaigns-bulk-assign>Assign campaign</button>
                    <button type="button" class="ed-btn is-small" data-campaigns-bulk-none>Not for a campaign</button>
                    <button type="button" class="ed-btn is-small is-quiet" data-campaigns-bulk-clear>Clear</button>
                </section>

                <dialog class="ed-plain fin-campaigns-dialog" aria-labelledby="campaigns-dialog-title" data-campaigns-dialog>
                    <form class="ed-sheet" novalidate data-campaigns-form>
                        <h2 id="campaigns-dialog-title" data-campaigns-dialog-title></h2>
                        <p data-campaigns-dialog-copy></p>
                        <div class="fin-campaign-field" data-campaigns-dialog-picker></div>
                        <div class="fin-campaigns-dialog-actions">
                            <button type="button" class="ed-btn is-quiet" data-campaigns-dialog-close>Cancel</button>
                            <button type="submit" class="ed-btn is-primary" data-campaigns-dialog-save>Save</button>
                        </div>
                    </form>
                </dialog>
            </main>
        </div>
    </div>
</div>
<?php render_admin_notification_drawer(); ?>
<?php render_admin_chrome_script('../'); ?>
<script defer src="./campaign-picker.js?v=<?php echo urlencode($pickerJsVersion ?: '1'); ?>"></script>
<script type="module" src="./accounting-campaigns.js?v=<?php echo urlencode($pageJsVersion ?: '1'); ?>"></script>
</body>
</html>
