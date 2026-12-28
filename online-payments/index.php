<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/');
    exit;
}

$csrfToken = jg_admin_csrf_token();
$pageJsVersion = (string) @filemtime(__DIR__ . '/online-payments.js');
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Online Payments | Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('accounting'); ?>
    <?php ed4_head([], ['ed4/pages-finance.css', 'ed4/pages-online-payments.css']); ?>
</head>
<body class="admin-body is-dashboard is-executive-dashboard is-online-payments">
<div class="admin-app admin-app-suite" data-online-page data-endpoint="../api/zero-payments/" data-csrf="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    <div class="admin-shell">
        <?php render_admin_sidebar('accounting'); ?>
        <div class="admin-shell-main">
            <header class="admin-topbar admin-finance-page-head">
                <div class="admin-topbar-brand">
                    <h1>Online payments</h1>
                </div>
                <div class="fin-topbar-actions" role="group" aria-label="Online payments">
                    <button type="button" class="fin-frame-btn" data-online-refresh aria-label="Refresh online payments"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12a7 7 0 1 1-2-4.9M19 5v3.5h-3.5"/></svg><span>Refresh</span></button>
                    <button type="button" class="fin-frame-btn is-primary" data-online-record hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg><span>Record a transfer</span></button>
                </div>
                <?php render_admin_topbar_actions('online-payments'); ?>
            </header>

            <main class="admin-accounting-view fin-page fin-accounting fin-online">
                <p class="fin-online-note" data-online-note hidden></p>

                <section class="ed-empty is-large" data-online-off hidden>
                    <strong>Online payments are not switched on yet</strong>
                    <p>When the ZERO website takes payments through DOKU, the money first lands with the company that receives it for us. Here you will see how much that is, and record it when it arrives in the bank.</p>
                </section>

                <section class="ed-empty is-large" data-online-failed hidden>
                    <strong>Online payments could not be loaded</strong>
                    <p data-online-failed-text></p>
                    <div class="ed-empty-actions"><button type="button" class="ed-btn" data-online-refresh>Try again</button></div>
                </section>

                <div class="fin-online-content" data-online-content>
                    <section class="fin-online-holders" data-online-holders aria-label="Money that is not in the bank yet">
                        <div class="fin-online-holder"><span class="ed-skel"></span><span class="ed-skel"></span><span class="ed-skel"></span></div>
                    </section>

                    <section class="admin-accounting-panel fin-online-attention" aria-labelledby="online-attention-title" data-online-attention hidden>
                        <h2 id="online-attention-title">Needs attention</h2>
                        <ul data-online-attention-list></ul>
                    </section>

                    <section class="admin-accounting-panel admin-accounting-ledger is-expanded" aria-labelledby="online-payments-title">
                        <div class="fin-ledger-head">
                            <h2 id="online-payments-title">Payments</h2>
                            <div class="ed-seg fin-online-filters" role="group" aria-label="Which payments" data-online-filters></div>
                            <span class="fin-ledger-gap" aria-hidden="true"></span>
                            <label class="fin-ledger-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><span class="fin-sr">Find a payment</span><input type="search" placeholder="Order or customer" autocomplete="off" data-online-search></label>
                        </div>
                        <div class="fin-ledger-scroll">
                            <table class="fin-ledger-table fin-online-table is-payments">
                                <thead><tr data-online-columns></tr></thead>
                                <tbody data-online-payments><tr class="fin-ledger-skeleton"><td colspan="7"><span class="ed-skel"></span><span class="ed-skel"></span><span class="ed-skel"></span></td></tr></tbody>
                            </table>
                        </div>
                        <div class="ed-table-foot fin-ledger-foot" data-online-foot hidden>
                            <span role="status" data-online-payments-count></span>
                            <div class="ed-pager" data-online-pager hidden>
                                <button type="button" data-online-page-step="-1" aria-label="Newer payments"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
                                <span data-online-page-text>1 / 1</span>
                                <button type="button" data-online-page-step="1" aria-label="Older payments"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
                            </div>
                        </div>
                    </section>

                    <section class="admin-accounting-panel admin-accounting-ledger is-expanded" aria-labelledby="online-transfers-title">
                        <div class="fin-ledger-head"><h2 id="online-transfers-title">Transfers to our bank</h2></div>
                        <div class="fin-ledger-scroll">
                            <table class="fin-ledger-table fin-online-table is-transfers">
                                <thead><tr><th scope="col">Arrived</th><th scope="col">Transfer</th><th scope="col">Covers</th><th scope="col" class="is-num">Payments</th><th scope="col" class="is-num">Kept back</th><th scope="col" class="is-num">Received</th><th scope="col"><span class="fin-sr">Actions</span></th></tr></thead>
                                <tbody data-online-transfers><tr class="fin-ledger-skeleton"><td colspan="7"><span class="ed-skel"></span><span class="ed-skel"></span></td></tr></tbody>
                            </table>
                        </div>
                    </section>

                    <details class="admin-accounting-panel fin-online-help">
                        <summary>How this works</summary>
                        <ul data-online-help></ul>
                    </details>
                </div>

                <dialog class="ed-plain fin-online-dialog is-wide" aria-labelledby="online-record-title" data-online-record-dialog>
                    <form class="ed-sheet" novalidate>
                        <header>
                            <h2 id="online-record-title">Record a transfer</h2>
                            <p>Money that arrived in our bank from <span data-online-record-holder></span>.</p>
                        </header>
                        <div class="fin-online-record">
                            <fieldset class="fin-online-pick">
                                <legend class="fin-sr">Payments in this transfer</legend>
                                <label class="fin-online-pick-all"><input type="checkbox" data-online-pick-all><span>Payments in this transfer</span><b data-online-pick-count></b></label>
                                <div class="fin-online-pick-list" data-online-pick-list></div>
                            </fieldset>
                            <div class="fin-online-fields">
                                <label data-online-holder-field hidden><span>Sent by</span><select name="held_by"></select></label>
                                <label><span>Arrived on</span><input type="date" name="received_on" required></label>
                                <label><span>Bank account</span><select name="bank_account_key" required></select></label>
                                <label><span>Amount that arrived</span><input type="text" name="amount_received" inputmode="numeric" autocomplete="off" placeholder="0" data-online-money required></label>
                                <label><span>Payment fee</span><input type="text" name="provider_fee" inputmode="numeric" autocomplete="off" placeholder="0" data-online-money required></label>
                                <label><span>Other deductions <small>if any</small></span><input type="text" name="other_deduction" inputmode="numeric" autocomplete="off" placeholder="0" data-online-money></label>
                                <label data-online-reason hidden><span>What were they for?</span><input type="text" name="other_reason" maxlength="200" autocomplete="off"></label>
                                <label class="is-full"><span>Transfer number or note <small>optional</small></span><input type="text" name="reference" maxlength="120" autocomplete="off"></label>
                                <dl class="fin-online-sum is-full" data-online-sum aria-live="polite"></dl>
                            </div>
                        </div>
                        <footer>
                            <p class="fin-online-error" role="alert" data-online-error hidden></p>
                            <button type="button" class="ed-btn is-quiet" data-online-close>Cancel</button>
                            <button type="submit" class="ed-btn is-primary">Save transfer</button>
                        </footer>
                    </form>
                </dialog>

                <dialog class="ed-plain fin-online-dialog" aria-labelledby="online-ask-title" data-online-ask-dialog>
                    <form class="ed-sheet" novalidate>
                        <header>
                            <h2 id="online-ask-title" data-online-ask-title></h2>
                            <p data-online-ask-text></p>
                        </header>
                        <label><span data-online-ask-label></span><input type="text" name="answer" autocomplete="off" required></label>
                        <footer>
                            <p class="fin-online-error" role="alert" data-online-error hidden></p>
                            <button type="button" class="ed-btn is-quiet" data-online-close>Cancel</button>
                            <button type="submit" class="ed-btn" data-online-ask-save></button>
                        </footer>
                    </form>
                </dialog>
            </main>
        </div>
    </div>
</div>
<?php render_admin_notification_drawer(); ?>
<?php render_admin_chrome_script('../'); ?>
<script type="module" src="./online-payments.js?v=<?php echo urlencode($pageJsVersion ?: '1'); ?>"></script>
</body>
</html>
