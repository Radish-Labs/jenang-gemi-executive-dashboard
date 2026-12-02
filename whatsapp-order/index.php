<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';
require_once dirname(__DIR__) . '/config.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/?view=overview');
    exit;
}

$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$historyCssVersion = (string) @filemtime(dirname(__DIR__) . '/whatsapp-order-history.css');
$detailJsVersion = (string) @filemtime(dirname(__DIR__) . '/whatsapp-order-detail.js');
$shippingDialogJsVersion = (string) @filemtime(dirname(__DIR__) . '/whatsapp-shipping-dialog.js');
$storeOpsBaseUrl = rtrim(
    jg_dashboard_env_value('JG_STORE_OPS_BASE_URL')
        ?: (string) (jg_dashboard_load_local_config()['store_ops_base_url'] ?? 'https://store.jenanggemi.com'),
    '/'
);
?>
<!DOCTYPE html>
<html lang="id" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>WhatsApp Order | Jenang Gemi Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('whatsapp'); ?>
    <?php ed4_head([], ['ed4/pages-sales.css']); ?>
</head>
<body class="admin-body is-dashboard is-whatsapp-history-page ed-sales ed-sales-record ed-sales-detail">
    <div class="admin-build-badge" aria-label="Dashboard build version">Build exec3.98.43</div>
    <div class="admin-app admin-app-suite" data-whatsapp-order-detail data-endpoint="../api/whatsapp-orders/" data-invoice-printer-url="<?php echo htmlspecialchars($storeOpsBaseUrl . '/invoice-printer/', ENT_QUOTES, 'UTF-8'); ?>">
        <div class="admin-shell">
            <?php render_admin_sidebar(''); ?>

            <div class="admin-shell-main whatsapp-history-page">
                <header class="admin-topbar whatsapp-history-topbar">
                    <div class="admin-topbar-left">
                        <div class="ed-sales-titlebar whatsapp-detail-identity">
                            <a href="../whatsapp-order-history/" class="admin-back-icon-link whatsapp-detail-back" aria-label="Back to direct order history" title="Direct order history">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14.5 6-6 6 6 6"/></svg>
                            </a>
                            <div>
                                <span class="ed-sales-crumb"><a href="../whatsapp-order-history/">Direct order history</a><span data-detail-created></span></span>
                                <div class="ed-sales-title-row">
                                    <h1 data-detail-topbar-title>Order details</h1>
                                    <span class="ed-pill" data-detail-payment-pill hidden></span>
                                    <span class="ed-pill whatsapp-detail-archived-badge" data-detail-archived hidden>Archived</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <a class="ed-frame-btn" data-detail-send-invoice target="_blank" rel="noopener" aria-label="Send invoice" title="Open WhatsApp with this order's invoice ready to send to the customer" hidden>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 3 10 14M21 3l-7 18-4-7-7-4 18-7Z"/></svg>
                            <span>Send invoice</span>
                        </a>
                        <a class="ed-frame-btn whatsapp-detail-icon-action" data-detail-invoice-link target="_blank" rel="noopener" aria-label="Print invoice" title="Print the customer invoice in Store Ops" hidden>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="7" rx="1"/><path d="M18 12h.01"/></svg>
                            <span>Print invoice</span>
                        </a>
                        <?php render_admin_topbar_action_buttons('whatsapp-history'); ?>
                    </div>
                </header>

                <main class="whatsapp-detail-layout">
                    <p class="admin-form-error ed-sales-alert" data-detail-error role="alert" hidden></p>
                    <section class="ed-sales-card ed-sales-state" data-detail-unavailable hidden>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5m0 3h.01"/></svg>
                        <h2>This direct order could not be opened</h2>
                        <p>Check the order ID, or return to the history and choose the order again.</p>
                        <a class="admin-ghost-btn" href="../whatsapp-order-history/">Back to direct order history</a>
                    </section>
                    <section class="whatsapp-detail-loading ed-sales-record-grid" data-detail-loading aria-label="Loading order">
                        <h2 class="ed-sr admin-sr-only">Preparing order breakdown…</h2>
                        <div class="ed-sales-record-main"><span class="ed-skel" style="height:300px"></span><span class="ed-skel" style="height:180px"></span></div>
                        <div class="ed-sales-record-side"><span class="ed-skel" style="height:220px"></span><span class="ed-skel" style="height:150px"></span><span class="ed-skel" style="height:240px"></span></div>
                    </section>

                    <div class="ed-sales-detail-grid" data-detail-content hidden>
                        <section class="whatsapp-detail-panel whatsapp-detail-items-panel ed-sales-table-card">
                            <div class="ed-sales-toolbar whatsapp-detail-panel-head">
                                <div class="ed-sales-toolbar-title"><h2>Ordered items</h2><p data-detail-item-count>0 items</p></div>
                                <div class="whatsapp-detail-item-actions">
                                    <button type="button" class="admin-ghost-btn ed-btn is-small" data-detail-edit-quantities hidden>Edit quantities</button>
                                </div>
                            </div>
                            <form data-detail-quantity-form>
                                <p class="whatsapp-detail-quantity-note ed-sales-note" data-detail-quantity-note hidden>Saved unit prices and effective discounts are kept. Merchandise and customer totals update when you save; shipping stays the same.</p>
                                <div class="whatsapp-detail-table-wrap">
                                    <table class="whatsapp-detail-items-table">
                                        <thead><tr><th>Product</th><th class="is-num">Qty</th><th class="is-num">Unit price</th><th class="is-num">Gross</th><th class="is-num">Discount</th><th class="is-num">Net</th></tr></thead>
                                        <tbody data-detail-items></tbody>
                                    </table>
                                </div>
                                <p class="admin-form-error ed-sales-alert" data-detail-quantity-error role="alert" hidden></p>
                                <p class="whatsapp-detail-quantity-note whatsapp-detail-quantity-status" data-detail-quantity-status role="status"></p>
                                <div class="whatsapp-detail-quantity-actions" data-detail-quantity-actions hidden>
                                    <button type="button" class="admin-ghost-btn" data-detail-quantity-cancel>Cancel</button>
                                    <button type="submit" class="admin-primary-btn" data-detail-quantity-save>Save quantities</button>
                                </div>
                            </form>
                            <dl class="whatsapp-detail-metrics" aria-label="Order financial summary">
                                <div><dt>Subtotal</dt><dd data-detail-metric="subtotal">Rp0</dd><small>Before discounts</small></div>
                                <div><dt>Discount</dt><dd data-detail-metric="discount">Rp0</dd><small data-detail-discount-kind>No discount</small></div>
                                <div><dt>Merchandise</dt><dd data-detail-metric="merchandise">Rp0</dd><small>After discounts</small></div>
                                <div><dt>Shipping</dt><dd data-detail-metric="shipping">Rp0</dd><small>Paid by the customer</small></div>
                                <div class="is-total"><dt>Customer total</dt><dd data-detail-metric="customer_total">Rp0</dd><small>Final amount</small></div>
                            </dl>
                        </section>

                        <aside class="whatsapp-detail-side ed-sales-detail-side">
                            <section class="whatsapp-detail-panel ed-sales-card ed-sales-customer-card">
                                <h3 class="ed-sr admin-sr-only">Delivery details</h3>
                                <div class="ed-sales-customer-head">
                                    <span class="ed-sales-avatar" data-detail-avatar aria-hidden="true">—</span>
                                    <div><h2 data-detail-customer-name>Customer</h2><p data-detail-channel>WhatsApp customer</p></div>
                                </div>
                                <dl class="whatsapp-detail-facts ed-sales-facts">
                                    <div><dt>Phone</dt><dd class="mono" data-detail-customer="phone">—</dd></div>
                                    <div><dt>Address</dt><dd data-detail-customer="address">—</dd></div>
                                    <div><dt>Notes</dt><dd data-detail-notes>—</dd></div>
                                </dl>
                                <div class="ed-sales-card-actions is-split">
                                    <a class="admin-ghost-btn" data-detail-profile-link href="../customer-profiles/">Customer profile</a>
                                    <button type="button" class="admin-ghost-btn" data-detail-copy-address>Copy address</button>
                                </div>
                            </section>

                            <section class="whatsapp-detail-panel ed-sales-card ed-sales-payment-card" data-detail-payment-card>
                                <div class="ed-sales-card-head"><div><h2>Payment</h2></div></div>
                                <div class="ed-sales-payment-line"><span data-detail-payment-label>—</span><strong data-detail-payment-amount>Rp0</strong></div>
                                <p class="ed-sales-card-caption" data-detail-payment-note hidden></p>
                                <button type="button" class="admin-primary-btn ed-sales-wide-btn" data-detail-mark-paid hidden>Mark paid</button>
                            </section>

                            <section class="whatsapp-detail-panel ed-sales-card ed-sales-delivery-card">
                                <div class="ed-sales-card-head"><div><h2>Delivery</h2></div></div>
                                <dl class="whatsapp-detail-facts ed-sales-facts">
                                    <div><dt>Status</dt><dd><span class="whatsapp-history-status" data-detail-status>Status</span></dd></div>
                                    <div><dt>Deadline</dt><dd class="mono" data-detail-time="deadline">—</dd></div>
                                    <div><dt>Label</dt><dd><a class="ed-sales-label-link whatsapp-detail-icon-action" data-detail-label-link target="_blank" rel="noopener" title="Open shipping label"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.6 13.6 11 23.2a2 2 0 0 1-2.8 0L.8 15.8a2 2 0 0 1 0-2.8L10.4 3.4A2 2 0 0 1 11.8 3H20a1 1 0 0 1 1 1v8.2a2 2 0 0 1-.4 1.4Z"/><circle cx="16" cy="8" r="1"/></svg><span data-detail-label-name>shipping-label.pdf</span></a><span class="is-dim" data-detail-label-none hidden>No label yet</span></dd></div>
                                </dl>
                                <div class="ed-sales-card-actions whatsapp-detail-hero-actions">
                                    <button type="button" class="admin-ghost-btn whatsapp-detail-queue-action is-send" data-detail-attach title="A shipping label is needed before this order can go to Store Ops" hidden>Add label and shipping cost</button>
                                    <button type="button" class="admin-primary-btn whatsapp-detail-queue-action is-send" data-detail-send hidden>Send to Store Ops</button>
                                    <button type="button" class="admin-ghost-btn whatsapp-detail-queue-action" data-detail-queue title="Pull this order out of Store Ops while it is unclaimed and its label is unprinted" hidden>Move back to queue</button>
                                </div>
                                <div class="ed-sales-card-actions is-danger-zone">
                                    <button type="button" class="admin-danger-btn whatsapp-detail-icon-action is-archive" data-detail-archive title="Archive order"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M5 7l1 13h12l1-13M9 11h6M8 4h8l1 3H7l1-3Z"/></svg>Archive order</button>
                                    <button type="button" class="admin-danger-btn whatsapp-detail-icon-action is-cancel" data-detail-cancel title="Cancel order" hidden>
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/></svg>
                                        Cancel order
                                    </button>
                                </div>
                            </section>
                        </aside>

                        <div class="ed-sales-detail-pair">
                            <section class="whatsapp-detail-panel ed-sales-card">
                                <div class="ed-sales-card-head"><div><h2>Cost and margin</h2><p>From the cost snapshot saved with the order</p></div></div>
                                <dl class="whatsapp-detail-facts is-financial ed-sales-facts is-money">
                                    <div><dt>COGS snapshot</dt><dd data-detail-economics="cogs">Rp0</dd></div>
                                    <div class="is-total"><dt>Gross profit</dt><dd data-detail-economics="profit">Rp0</dd></div>
                                    <div><dt>Margin</dt><dd data-detail-economics="margin">0%</dd></div>
                                </dl>
                            </section>
                            <section class="whatsapp-detail-panel ed-sales-card">
                                <div class="ed-sales-card-head"><div><h2>Order timing</h2></div></div>
                                <dl class="whatsapp-detail-facts ed-sales-facts is-money">
                                    <div><dt>Created</dt><dd data-detail-time="created">—</dd></div>
                                    <div><dt>Sent to Store Ops</dt><dd data-detail-time="listed">—</dd></div>
                                    <div><dt>Fulfilled</dt><dd data-detail-time="fulfilled">—</dd></div>
                                    <div><dt>Paid</dt><dd data-detail-time="paid">—</dd></div>
                                </dl>
                            </section>
                        </div>
                    </div>
                </main>
            </div>
        </div>

        <dialog class="admin-hard-set-dialog admin-order-payment-dialog ed-sales-dialog" data-detail-payment-dialog aria-labelledby="detail-payment-title">
            <form method="dialog" data-detail-payment-form>
                <div class="ed-sales-dialog-head">
                    <div>
                        <h2 id="detail-payment-title">Mark <span class="mono" data-detail-payment-id>order</span> as paid</h2>
                        <p><span data-detail-payment-dialog-amount>This order</span> goes into Accounting once you confirm how the customer paid.</p>
                    </div>
                </div>
                <div class="admin-order-payment-methods ed-sales-choice-grid">
                    <label class="ed-sales-choice"><input type="radio" name="payment_method" value="cash"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6.5 9.5v.01M17.5 14.5v.01"/></svg><span><strong>Cash</strong><small>Added to the cash office</small></span></label>
                    <label class="ed-sales-choice"><input type="radio" name="payment_method" value="bank" checked><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M4 10h16M12 3l8 5H4l8-5ZM6 10v8M10 10v8M14 10v8M18 10v8"/></svg><span><strong>Bank</strong><small>Added to the bank balance</small></span></label>
                </div>
                <p class="admin-form-error ed-sales-alert" data-detail-payment-error role="alert" hidden></p>
                <div class="admin-modal-actions">
                    <button type="button" class="admin-ghost-btn" data-detail-payment-cancel>Cancel</button>
                    <button type="submit" class="admin-primary-btn" data-detail-payment-confirm>Confirm paid</button>
                </div>
            </form>
        </dialog>

        <dialog class="ed-sales-dialog" data-detail-cancel-dialog aria-labelledby="detail-cancel-title">
            <form method="dialog" data-detail-cancel-form>
                <div class="ed-sales-dialog-head">
                    <div>
                        <h2 id="detail-cancel-title">Cancel <span class="mono" data-detail-cancel-id>order</span>?</h2>
                        <p data-detail-cancel-copy>Cancellation is allowed while the order is unclaimed in Store Ops, including after a claim is released.</p>
                    </div>
                </div>
                <div class="admin-modal-actions">
                    <button type="button" class="admin-ghost-btn" data-detail-cancel-keep>Keep order</button>
                    <button type="submit" class="admin-danger-btn" data-detail-cancel-confirm>Cancel order</button>
                </div>
            </form>
        </dialog>

        <dialog class="whatsapp-archive-dialog ed-sales-dialog" data-detail-archive-dialog aria-labelledby="detail-archive-title">
            <form method="dialog" data-detail-archive-form>
                <div class="whatsapp-archive-dialog-head ed-sales-dialog-head">
                    <div>
                        <h2 id="detail-archive-title">Archive <span class="mono" data-detail-archive-id>order</span></h2>
                        <p class="whatsapp-archive-dialog-copy">Choose what to correct. The order leaves the active ledger; its record and fulfillment status stay available for audit.</p>
                    </div>
                </div>
                <div class="whatsapp-archive-options">
                    <label class="ed-sales-check-card"><input type="checkbox" name="hide_charts" checked><span><strong>Hide from charts</strong><small>Remove its revenue, orders, units, COGS and customer numbers from analytics.</small></span></label>
                    <label class="ed-sales-check-card"><input type="checkbox" name="hide_financials" checked><span><strong>Remove financial impact</strong><small>Leave it out of Bank, Cash and unpaid receivable totals.</small></span></label>
                    <label class="ed-sales-check-card"><input type="checkbox" name="restore_stock"><span><strong>Redeem stock</strong><small data-default-text="Put back the stock Store Ops took out when it packed this order. Retrying never adds stock twice.">Put back the stock Store Ops took out when it packed this order. Retrying never adds stock twice.</small></span></label>
                </div>
                <p class="whatsapp-archive-notice">This does not cancel the order in Store Ops or change its fulfillment state.</p>
                <p class="admin-form-error ed-sales-alert" data-detail-archive-error role="alert" hidden></p>
                <div class="admin-modal-actions"><button type="button" class="admin-ghost-btn" data-detail-archive-cancel>Keep active</button><button type="submit" class="admin-danger-btn is-archive" data-detail-archive-confirm>Archive order</button></div>
            </form>
        </dialog>
    </div>

    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <script type="module" src="../whatsapp-shipping-dialog.js?v=<?php echo urlencode($shippingDialogJsVersion ?: '1'); ?>"></script>
    <script type="module" src="../whatsapp-order-detail.js?v=<?php echo urlencode($detailJsVersion ?: '1'); ?>"></script>
</body>
</html>
