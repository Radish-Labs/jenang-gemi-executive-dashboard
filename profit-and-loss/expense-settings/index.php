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
                <div class="fin-expense-dirty" data-expense-bar role="status" aria-live="polite" hidden>
                    <i aria-hidden="true"></i>
                    <span data-expense-status></span>
                    <button type="button" data-expense-undo>Undo</button>
                    <button type="button" data-expense-save disabled>Save changes</button>
                </div>
                <section class="pnl-expense-page-list" aria-labelledby="expense-category-list-title">
                    <header class="fin-expense-head">
                        <div>
                            <h2 id="expense-category-list-title">How each category counts in Profit &amp; loss</h2>
                            <p>Changes apply to every month, past and future</p>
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
                                    <option value="included">Yes</option>
                                    <option value="excluded">No</option>
                                </select>
                            </label>
                            <label class="fin-select-label">
                                <span>Treatment</span>
                                <select data-expense-bucket-filter>
                                    <option value="all">All</option>
                                </select>
                            </label>
                        </div>
                    </header>

                    <div class="pnl-expense-page-columns" role="row"><span role="columnheader">Category</span><span role="columnheader">Included</span><span role="columnheader">Treatment</span><label class="fin-expense-year" role="columnheader"><span class="fin-sr">Posted totals for the year</span><select data-expense-year aria-label="Year for the posted totals" title="Posted entries of the year, in each category’s own direction"></select></label></div>
                    <div class="pnl-expense-page-rows" data-expense-rows role="rowgroup"><p class="pnl-expense-page-empty">Loading categories…</p></div>
                    <footer class="pnl-expense-page-foot"><span data-expense-visible-count role="status">Loading categories…</span><a href="/accounting-category/">Category guide</a><div class="ed-pager" data-expense-pager hidden><button type="button" data-expense-page="-1" aria-label="Previous page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button><span data-expense-page-text>1 / 1</span><button type="button" data-expense-page="1" aria-label="Next page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button></div></footer>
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
