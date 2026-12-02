<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../../dashboard/');
    exit;
}

$adminCssVersion = (string) @filemtime(dirname(__DIR__, 2) . '/admin.css');
$pageCssVersion = (string) @filemtime(__DIR__ . '/expense-settings.css');
$pageJsVersion = (string) @filemtime(__DIR__ . '/expense-settings.js');
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <base href="/">
    <title>P&amp;L Expense Settings | Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('profit-loss'); ?>
    <?php ed4_head(['expense-settings.css'], ['ed4/pages-finance.css']); ?>
</head>
<body class="admin-body is-dashboard is-executive-dashboard is-profit-and-loss">
<div class="admin-app admin-app-suite" data-pnl-expense-page data-accounting-endpoint="/api/accounting/">
    <div class="admin-shell">
        <?php render_admin_sidebar('profit-loss'); ?>
        <div class="admin-shell-main">
            <header class="admin-topbar admin-finance-page-head">
                <div class="admin-topbar-brand">
                    <h1>Expense categories</h1>
                </div>
                <nav class="pnl-expense-page-nav fin-topbar-actions" aria-label="Profit and loss navigation">
                    <a class="fin-frame-btn" href="/profit-and-loss/">Profit &amp; loss</a>
                </nav>
                <?php render_admin_topbar_actions('profit-loss'); ?>
            </header>

            <main class="pnl-expense-page fin-page fin-expense">
                <section class="pnl-expense-page-list" aria-labelledby="expense-category-list-title">
                    <header class="fin-expense-head">
                        <div>
                            <h2 id="expense-category-list-title">How each category counts in Profit &amp; loss</h2>
                            <p>Changes apply to every month, past and future. Product and packing purchases stay reconciliation-only because Gross Profit uses sold-product COGS and fixed packing.</p>
                        </div>
                        <div class="pnl-expense-page-controls" role="search" aria-label="Find and filter categories">
                            <label class="pnl-expense-page-search">
                                <span class="fin-sr">Find a category</span>
                                <input type="search" autocomplete="off" placeholder="Name, parent or account code" data-expense-search>
                            </label>
                            <label class="fin-select-label">
                                <span>Included</span>
                                <select data-expense-inclusion-filter>
                                    <option value="all">All</option>
                                    <option value="included">Yes — included</option>
                                    <option value="excluded">No — excluded</option>
                                </select>
                            </label>
                            <label class="fin-select-label">
                                <span>Treatment</span>
                                <select data-expense-bucket-filter>
                                    <option value="all">All</option>
                                </select>
                            </label>
                            <label class="fin-select-label">
                                <span>Year</span>
                                <select data-expense-year aria-label="Year for the posted totals"></select>
                            </label>
                        </div>
                    </header>

                    <div class="pnl-expense-page-summary" aria-label="Category setting totals">
                        <p><span><strong data-expense-total>0</strong> categories</span><span class="is-included"><strong data-expense-included>0</strong> included in net profit</span><span><strong data-expense-excluded>0</strong> excluded</span></p>
                        <p class="pnl-expense-status" data-expense-status role="status">Loading Accounting categories…</p>
                        <button type="button" class="admin-primary-btn" data-expense-save disabled>Save changes</button>
                    </div>

                    <div class="pnl-expense-page-columns" aria-hidden="true"><span>Category</span><span>Accounting group</span><span>Included</span><span>Treatment</span><span data-expense-year-heading>This year</span></div>
                    <div class="pnl-expense-page-rows" data-expense-rows><p class="pnl-expense-page-empty">Loading categories…</p></div>
                    <footer class="pnl-expense-page-foot"><strong data-expense-visible-count>0 shown</strong><span>A category that is not included never reduces net profit, whatever its treatment. Totals add the posted entries of the year in the category’s own direction.</span><a href="/accounting-category/">Category guide</a></footer>
                </section>
            </main>
        </div>
    </div>
</div>
<?php render_admin_notification_drawer(); ?>
<?php render_admin_chrome_script('../../'); ?>
<script type="module" src="/profit-and-loss/expense-settings/expense-settings.js?v=<?php echo urlencode($pageJsVersion ?: '1'); ?>"></script>
</body>
</html>
