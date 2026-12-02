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
                <p class="flow-hero">Every rupiah comes in from a few places, lands in one ledger with an account, a category and proof, and every report reads that same ledger.</p>

                <section class="flow-map" aria-label="Sources flow into the ledger, the ledger feeds the reports">
                    <div class="flow-tiles" aria-label="Where money comes from">
                        <article><h3>Marketplace orders</h3><p>Shopee, TikTok payouts</p></article>
                        <article><h3>Direct sales</h3><p>WhatsApp and walk-in</p></article>
                        <article><h3>Wallet deposits</h3><p>Withdrawals to bank</p></article>
                        <article><h3>Bills and POs</h3><p>Suppliers and costs</p></article>
                        <article><h3>Daily entries</h3><p>Typed in Accounting</p></article>
                        <article><h3>Cash checks</h3><p>Counted and reconciled</p></article>
                    </div>
                    <div class="flow-link" aria-hidden="true"><i></i></div>
                    <section class="flow-core" aria-labelledby="core-title">
                        <h2 id="core-title">The ledger</h2>
                        <dl class="core-grid">
                            <div><dt>Account</dt><dd>Which bank, wallet or cash box</dd></div>
                            <div><dt>Category</dt><dd>What it was for, in three taps</dd></div>
                            <div><dt>Who</dt><dd>Vendor, customer or partner</dd></div>
                            <div><dt>Proof</dt><dd>Receipt, reference or transfer slip</dd></div>
                        </dl>
                    </section>
                    <div class="flow-link is-late" aria-hidden="true"><i></i></div>
                    <nav class="flow-tiles" aria-label="Pages that read the ledger">
                        <a href="../profit-loss/"><h3>Accounting</h3><p>Liquid assets, ledger</p></a>
                        <a href="../profit-and-loss/"><h3>Profit &amp; loss</h3><p>Revenue to net profit</p></a>
                        <a href="../cash-flow/"><h3>Cash flow</h3><p>In and out by date</p></a>
                        <a href="../dashboard/?view=overview"><h3>Overview</h3><p>Year totals</p></a>
                        <a href="../dashboard/?view=po-history"><h3>Purchasing</h3><p>PO balances</p></a>
                        <a href="../profit-loss/"><h3>Pembukuan export</h3><p>For the accountant</p></a>
                    </nav>
                </section>

                <section class="flow-section" aria-labelledby="checks-title">
                    <h2 id="checks-title">Rules that keep totals honest</h2>
                    <div class="check-list">
                        <article><b>01</b><h3>Stable identity</h3><p>Each order and payment is stored once, so a refresh never counts it twice.</p></article>
                        <article><b>02</b><h3>Paid means zero left</h3><p>A bill is paid only when its balance reaches zero; part payments stay open.</p></article>
                        <article><b>03</b><h3>Proof or a reason</h3><p>Entries without a receipt show in review until one is attached or marked not needed.</p></article>
                        <article><b>04</b><h3>Permanent audit trail</h3><p>Edits keep the old value and who changed it; nothing is silently overwritten.</p></article>
                    </div>
                </section>

                <section class="flow-section category-map" aria-labelledby="categories-title">
                    <h2 id="categories-title">A category in three taps</h2>
                    <div class="category-path">
                        <article><b>1</b><div><h3>Money in or money out</h3><p>Or a transfer between your own accounts</p></div></article>
                        <article><b>2</b><div><h3>Big group</h3><p>Stock, people, logistics, marketing…</p></div></article>
                        <article><b>3</b><div><h3>Exact category</h3><p>Packaging supplies, salaries, Meta ads…</p></div></article>
                    </div>
                    <dl class="category-notes" aria-label="Category states and moves">
                        <div><dt>Active and shown</dt><dd>Offered on new bills and entries, and counted in reports.</dd></div>
                        <div><dt>Active and hidden</dt><dd>Kept in history and reports, left out of new-entry lists.</dd></div>
                        <div><dt>Not active</dt><dd>Retired from use; old records stay as they were.</dd></div>
                        <div><dt>Date-range move</dt><dd>Reclassifies only the entries and bills dated in that period.</dd></div>
                        <div><dt>Fully retroactive move</dt><dd>Moves the category itself, so past and future uses follow.</dd></div>
                    </dl>
                    <a class="flow-guide-link" href="../accounting-category/">Open the category guide</a>
                </section>

                <section class="flow-section" aria-labelledby="bills-title">
                    <h2 id="bills-title">How a bill moves</h2>
                    <div class="rule-row">
                        <article><b>1</b><h3>Bills are obligations</h3><p>A bill records what is owed. It lowers projected cash and stays open until payments cover it.</p></article>
                        <i aria-hidden="true"></i>
                        <article><b>2</b><h3>Bill payments are cash movements</h3><p>One transfer can pay several bills; each share lowers its own bill once, so reports never count a bill and its payment twice.</p></article>
                        <i aria-hidden="true"></i>
                        <article><b>3</b><h3>Paid at zero</h3><p>When payments equal the bill total, the bill is marked paid and its amount to pay becomes Rp 0.</p></article>
                    </div>
                </section>

                <section class="flow-section" aria-labelledby="more-pages-title">
                    <h2 id="more-pages-title">Also reading the ledger</h2>
                    <div class="flow-more">
                        <a href="../dashboard/?view=orders"><h3>Orders &amp; profiles</h3><p>Payment status and order history link back to the same payments.</p></a>
                        <a href="../dashboard/?view=wallet"><h3>Wallet operations</h3><p>Expected wallet money becomes available once a withdrawal is confirmed.</p></a>
                        <a href="../profit-loss/#accounting-review"><h3>Reviews &amp; alerts</h3><p>Overdue bills, missing receipts and possible duplicates wait for a person.</p></a>
                    </div>
                </section>
            </main>
        </div>
    </div>
</div>
<?php render_admin_notification_drawer(); ?>
<?php render_admin_chrome_script('../'); ?>
</body>
</html>
