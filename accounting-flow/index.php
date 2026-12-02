<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/');
    exit;
}

$cssVersion = (string) @filemtime(__DIR__ . '/flow.css');
?>
<!doctype html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>How Accounting Works | Executive Dashboard</title>
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('accounting'); ?>
    <?php ed4_head(['flow.css'], ['ed4/pages-finance.css']); ?>
</head>
<body class="admin-body is-dashboard is-executive-dashboard is-accounting-flow">
<div class="admin-app admin-app-suite">
    <div class="admin-shell">
        <?php render_admin_sidebar('accounting-flow'); ?>
        <div class="admin-shell-main">
            <header class="admin-topbar admin-finance-page-head">
                <div class="admin-topbar-brand">
                    <h1>How accounting works</h1>
                </div>
                <?php render_admin_topbar_actions('accounting'); ?>
            </header>

            <main class="fin-page fin-flow">
                <p class="flow-hero"><strong>How money becomes one trustworthy number.</strong> Every source enters the same ledger, receives the same checks, and then feeds the pages your team uses. Values are classified once and reused everywhere.</p>

                <section class="flow-map" aria-label="Accounting system map">
                    <div class="flow-map-col">
                        <h2 id="sources-title">Money starts here</h2>
                        <div class="source-grid" aria-labelledby="sources-title">
                            <article><h3>Marketplace orders</h3><p>Shopee, TikTok, and Tokopedia order facts record sales, fees, payment status, and expected wallet value.</p></article>
                            <article><h3>Direct sales</h3><p>WhatsApp, walk-in, website, reseller, and partner orders supply revenue and payment details.</p></article>
                            <article><h3>Wallet deposits</h3><p>Marketplace withdrawals and bank deposits turn expected money into confirmed available money.</p></article>
                            <article><h3>Bills and purchases</h3><p>Supplier bills, purchase orders, payroll, ads, and operating costs create obligations before or when cash leaves.</p></article>
                            <article><h3>Daily entries</h3><p>Staff record exceptional expenses, income, transfers, refunds, loans, owner money, and supporting receipts.</p></article>
                            <article><h3>Cash checks</h3><p>Bank and physical cash reconciliations establish a verified balance without deleting earlier history.</p></article>
                        </div>
                    </div>
                    <div class="flow-link" aria-hidden="true"><i></i><small>Normalize and identify</small></div>
                    <section class="flow-core" aria-labelledby="core-title">
                        <h2 id="core-title">The ledger</h2>
                        <p>One source of truth for every rupiah.</p>
                        <dl class="core-grid">
                            <div><dt>Account</dt><dd>Where money is now or expected: bank, cash, marketplace wallet, receivable, or payable.</dd></div>
                            <div><dt>Category</dt><dd>Why it moved: Money in/out → big group → exact category.</dd></div>
                            <div><dt>Who</dt><dd>Vendor, customer, partner, marketplace, employee, owner, or other counterparty.</dd></div>
                            <div><dt>Proof</dt><dd>Order reference, invoice, receipt, payment reference, notes, and audit history.</dd></div>
                        </dl>
                    </section>
                </section>

                <section class="flow-section" aria-labelledby="bills-title">
                    <h2 id="bills-title">How a bill moves</h2>
                    <div class="rule-row">
                        <article><b>1</b><h3>Bills are obligations</h3><p>A bill records what is owed. It affects projected cash and stays outstanding until allocated payments cover it.</p></article>
                        <i aria-hidden="true"></i>
                        <article><b>2</b><h3>Bill payments are cash movements</h3><p>One payment transaction can allocate money across several bills. Each allocation reduces that bill once; reports exclude the duplicate obligation/payment path.</p></article>
                        <i aria-hidden="true"></i>
                        <article><b>3</b><h3>Paid means zero left</h3><p>When allocations equal the bill total, the bill is marked paid, visually retired, and its amount-to-pay becomes Rp0.</p></article>
                    </div>
                </section>

                <section class="flow-section" aria-labelledby="checks-title">
                    <h2 id="checks-title">Rules that keep totals honest</h2>
                    <div class="check-list">
                        <article><b>01</b><h3>Stable identity</h3><p>External IDs, references, and transaction keys prevent the same event from being imported twice.</p></article>
                        <article><b>02</b><h3>Payment documentation</h3><p>Paid-status history and backfills convert undocumented order payments into recorded receipts, reducing false outstanding value.</p></article>
                        <article><b>03</b><h3>Receipt and category review</h3><p>Missing proof, missing categories, overdue bills, and suspected duplicates enter the review queue.</p></article>
                        <article><b>04</b><h3>Permanent audit trail</h3><p>Edits, reconciliations, bill allocations, category moves, and intentional removals retain what changed and why. Removed entries leave normal views but never silently erase the audit record.</p></article>
                    </div>
                </section>

                <section class="flow-section" aria-labelledby="outputs-title">
                    <h2 id="outputs-title">Pages that read the same ledger</h2>
                    <div class="output-grid">
                        <a href="../profit-loss/"><h3>Accounting</h3><p>Liquidity, daily entry, bills, activity ledger, review queue, cash history, and reconciliation.</p><strong>Reads accounts, transactions, bills, allocations, and reviews.</strong></a>
                        <a href="../profit-and-loss/"><h3>Profit &amp; Loss</h3><p>Income and expenses by month, big group, exact category, brand, channel, and SKU COGS.</p><strong>Category moves change classification, never the amount.</strong></a>
                        <a href="../dashboard/"><h3>Executive Dashboard</h3><p>Revenue, paid/outstanding orders, cash position, obligations, and operating performance.</p><strong>Order payments and ledger facts drive the KPIs.</strong></a>
                        <a href="../dashboard/?view=orders"><h3>Orders &amp; profiles</h3><p>Payment status, customer/order history, and links from activity back to the originating record.</p><strong>Uses the same order and payment identities.</strong></a>
                        <a href="../dashboard/?view=wallet"><h3>Wallet operations</h3><p>Ready-to-withdraw balances, withdrawals, deposits, and marketplace settlement details.</p><strong>Expected wallet money becomes available after confirmation.</strong></a>
                        <a href="../dashboard/?view=inventory"><h3>Purchasing &amp; inventory</h3><p>Supplier obligations, purchase orders, receiving, and the cost context used for inventory and COGS.</p><strong>Bills connect purchasing to cash and reports.</strong></a>
                        <a href="../profit-loss/"><h3>Pembukuan export</h3><p>Structured transactions, bills, accounts, categories, and supporting references for bookkeeping.</p><strong>Exports the same ledger rather than rebuilding totals.</strong></a>
                        <a href="../profit-loss/#accounting-review"><h3>Reviews &amp; alerts</h3><p>Exceptions that need a person: overdue, undocumented, missing receipt/category, or suspicious duplication.</p><strong>Resolution updates the shared record.</strong></a>
                    </div>
                </section>

                <section class="flow-section category-map" aria-labelledby="categories-title">
                    <h2 id="categories-title">A category in three taps</h2>
                    <div class="category-path">
                        <article><b>1</b><div><h3>Money in or money out</h3><p>The supreme direction. This keeps income and expense choices separate.</p></div></article>
                        <article><b>2</b><div><h3>Big group</h3><p>Marketing, Operations, Product/COGS, Payroll, Tax, or a group you add.</p></div></article>
                        <article><b>3</b><div><h3>Exact category</h3><p>Shopee Ads, Packaging, Rent, Salary, or another clear team choice.</p></div></article>
                    </div>
                    <dl class="category-notes">
                        <div><dt>Active and shown</dt><dd>Appears on new bills and entries and remains in reports.</dd></div>
                        <div><dt>Active and hidden</dt><dd>Stays in history and reports but disappears from new-entry dropdowns.</dd></div>
                        <div><dt>Not active</dt><dd>Retired from normal use; old records remain intact.</dd></div>
                        <div><dt>Date-range move</dt><dd>Only transactions and bills dated inside the chosen period are reclassified.</dd></div>
                        <div><dt>Fully retroactive move</dt><dd>Moves the category itself, so past and future uses follow the new group.</dd></div>
                    </dl>
                    <a class="flow-guide-link" href="../accounting-category/">Open the category guide →</a>
                </section>
            </main>
        </div>
    </div>
</div>
<?php render_admin_notification_drawer(); ?>
<?php render_admin_chrome_script('../'); ?>
</body>
</html>
