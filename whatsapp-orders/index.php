<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/?view=overview');
    exit;
}

$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$pageJsVersion = (string) @filemtime(dirname(__DIR__) . '/whatsapp-orders.js');
$shippingDialogJsVersion = (string) @filemtime(dirname(__DIR__) . '/whatsapp-shipping-dialog.js');
?>
<!DOCTYPE html>
<html lang="id" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Direct Orders | Jenang Gemi Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('whatsapp'); ?>
    <?php ed4_head([], ['ed4/pages-sales.css']); ?>
</head>
<body class="admin-body is-dashboard is-whatsapp-orders-page ed-sales ed-sales-new">
    <div class="admin-build-badge" aria-label="Dashboard build version">Build exec3.98.43</div>
    <div class="admin-app admin-app-suite" data-whatsapp-orders data-endpoint="../api/whatsapp-orders/">
        <div class="admin-shell">
            <?php render_admin_sidebar('whatsapp'); ?>

            <div class="admin-shell-main whatsapp-orders-page">
                <header class="admin-topbar whatsapp-orders-topbar">
                    <div class="admin-topbar-left">
                        <div class="admin-topbar-brand">
                            <h1><span class="ed-sales-wide-only">Create direct order</span><span class="ed-sales-phone-only">New direct order</span></h1>
                        </div>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <a class="ed-frame-btn" href="../whatsapp-order-history/">Order history</a>
                        <?php render_admin_topbar_action_buttons('whatsapp-orders'); ?>
                    </div>
                </header>

                <main class="whatsapp-orders-layout ed-sales-new-layout">
                    <section class="whatsapp-order-builder" aria-labelledby="whatsapp-builder-title">
                        <div class="ed-sr admin-sr-only">
                            <h2 id="whatsapp-builder-title" data-builder-title>Create WhatsApp order</h2>
                            <p data-builder-description>Enter the customer, choose products, and upload the shipping label. Saved prices sync to Store Ops for customer invoice printing.</p>
                        </div>

                        <form class="whatsapp-order-form" data-order-form>
                            <section class="whatsapp-order-panel ed-sales-card ed-sales-new-who" aria-labelledby="whatsapp-who-title">
                                <h2 class="ed-sales-card-title" id="whatsapp-who-title"><span class="ed-sales-wide-only">Who is it for?</span><span class="ed-sales-phone-only">Customer</span></h2>
                                <div class="whatsapp-order-field-grid">
                                    <div class="ed-sales-field is-wide">
                                        <span class="ed-sales-field-label" id="whatsapp-channel-label">Channel</span>
                                        <div class="whatsapp-order-channel" role="radiogroup" aria-labelledby="whatsapp-channel-label">
                                            <label class="is-active" data-channel-option="whatsapp">
                                                <input type="radio" name="sales_channel" value="whatsapp" checked>
                                                <span>WhatsApp</span>
                                                <small>Delivery order, sent to Store Ops to pack</small>
                                            </label>
                                            <label data-channel-option="walk_in">
                                                <input type="radio" name="sales_channel" value="walk_in">
                                                <span>Walk-in</span>
                                                <small>Counter sale, completed now, no label</small>
                                            </label>
                                        </div>
                                    </div>
                                    <label class="ed-sales-field"><span>Customer name</span><input name="customer_name" type="text" maxlength="160" autocomplete="name" required data-phone-placeholder="Customer name"></label>
                                    <label class="ed-sales-field"><span data-phone-label>WhatsApp phone</span><span class="ed-sales-icon-field"><input name="customer_phone" type="tel" maxlength="50" autocomplete="tel" placeholder="08…" class="mono" data-phone-placeholder="WhatsApp phone"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 3h8a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zM11 18h2"/></svg></span></label>
                                    <label class="ed-sales-field is-wide"><span>Delivery address</span><textarea name="customer_address" maxlength="1000" rows="2" autocomplete="street-address" data-phone-placeholder="Delivery address"></textarea></label>
                                    <label class="ed-sales-field is-wide"><span>Packing notes</span><textarea name="notes" maxlength="500" rows="1" placeholder="Optional" data-phone-placeholder="Packing notes (optional)"></textarea></label>
                                </div>
                            </section>

                            <section class="whatsapp-order-panel ed-sales-card ed-sales-new-products" aria-labelledby="whatsapp-products-title">
                                <div class="ed-sales-card-head">
                                    <div><h2 id="whatsapp-products-title"><span class="ed-sales-wide-only">Choose products</span><span class="ed-sales-phone-only">Products</span></h2><p><span class="ed-sales-wide-only">Stock shown is what Store Ops can pick now</span><span class="ed-sales-phone-only">Stock shown live</span></p></div>
                                    <label class="whatsapp-sku-search ed-sales-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><span class="ed-sr admin-sr-only">Search products</span><input type="search" data-sku-search placeholder="SKU, product, flavour, tag"></label>
                                </div>
                                <div class="whatsapp-product-browser">
                                    <div class="whatsapp-filter-row">
                                        <div class="whatsapp-filter-pills ed-sales-chips" role="group" aria-label="Company" data-company-filter><button type="button" class="is-active" aria-pressed="true" data-company-value="">All</button></div>
                                        <div class="whatsapp-filter-pills whatsapp-product-filter ed-sales-chips" role="group" aria-label="Product" data-product-filter><button type="button" class="is-active" aria-pressed="true" data-product-value="">All products</button></div>
                                        <div class="whatsapp-filter-pills ed-sales-chips" role="group" aria-label="Flavour" data-flavor-filter><button type="button" class="is-active" aria-pressed="true" data-flavor-value="">All flavours</button></div>
                                    </div>
                                    <div class="whatsapp-sku-list" data-sku-list>
                                        <?php for ($card = 0; $card < 6; $card++): ?><span class="ed-skel whatsapp-sku-skeleton" aria-hidden="true"></span><?php endfor; ?>
                                    </div>
                                </div>
                            </section>

                            <aside class="whatsapp-order-cart ed-sales-card ed-sales-new-order" aria-label="Order preview">
                                <div class="whatsapp-order-cart-head"><h2>Order</h2><span data-cart-count>0 items</span></div>
                                <div class="whatsapp-cart-list" data-cart-list><p class="ed-sales-empty-inline">Add products from the list</p></div>
                                <hr class="ed-sales-rule">

                                <div class="ed-sales-new-fields">
                                    <div class="ed-sr admin-sr-only"><span data-fulfillment-kicker>Fulfillment</span><h3 data-fulfillment-title>Label, deadline, and metrics</h3></div>
                                    <div class="ed-sales-field" data-fulfillment-panel>
                                        <span class="ed-sales-field-label">Shipping label</span>
                                        <label class="whatsapp-label-drop ed-sales-drop is-compact" data-label-drop>
                                            <input type="file" name="label" accept=".pdf,application/pdf" data-label-input required>
                                            <svg class="ed-sales-drop-glyph" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V4M7.5 8.5 12 4l4.5 4.5M5 15v3.5A1.5 1.5 0 0 0 6.5 20h11a1.5 1.5 0 0 0 1.5-1.5V15"/></svg>
                                            <span class="ed-sales-drop-copy"><strong data-label-name>Choose the label PDF</strong><small data-label-hint>Required for WhatsApp delivery orders</small></span>
                                        </label>
                                    </div>
                                    <div class="ed-sales-field" data-fulfillment-panel>
                                        <span class="ed-sales-field-label" id="whatsapp-deadline-label">Store Ops deadline</span>
                                        <div class="ed-sales-seg is-3" role="radiogroup" aria-labelledby="whatsapp-deadline-label">
                                            <label><input type="radio" name="deadline_hours" value="12"><span>12 hours</span></label>
                                            <label><input type="radio" name="deadline_hours" value="24" checked><span>24 hours</span></label>
                                            <label><input type="radio" name="deadline_hours" value="48"><span>48 hours</span></label>
                                        </div>
                                    </div>
                                    <label class="whatsapp-money-field ed-sales-field" data-fulfillment-panel>
                                        <span>Shipping cost</span>
                                        <span class="ed-sales-money"><b>Rp</b><input class="ed-sales-bare" type="number" name="shipping_cost" min="0" max="99999999999999" step="1" value="0" inputmode="numeric" required></span>
                                        <small data-shipping-hint>Added to the customer total and metrics</small>
                                    </label>
                                    <div class="whatsapp-discount-field ed-sales-field">
                                        <span class="ed-sales-field-label" id="whatsapp-discount-label">Order discount</span>
                                        <div class="whatsapp-discount-modes ed-sales-seg is-2" role="group" aria-labelledby="whatsapp-discount-label">
                                            <button type="button" class="is-active" aria-pressed="true" data-discount-mode="percentage">Percentage</button>
                                            <button type="button" aria-pressed="false" data-discount-mode="sale_price">Sale price</button>
                                        </div>
                                        <label class="ed-sales-money">
                                            <b data-discount-prefix>%</b>
                                            <input class="ed-sales-bare" type="number" min="0" max="100" step="0.01" inputmode="decimal" placeholder="0" data-discount-value aria-labelledby="whatsapp-discount-label">
                                        </label>
                                        <small data-discount-help>Off the merchandise after item discounts</small>
                                    </div>
                                    <div class="ed-sales-field">
                                        <span class="ed-sales-field-label" id="whatsapp-payment-label">Payment</span>
                                        <div class="ed-sales-seg is-3 whatsapp-payment-method" role="radiogroup" aria-labelledby="whatsapp-payment-label" data-payment-method>
                                            <label><input type="radio" name="payment_method" value="cash"><span>Cash</span></label>
                                            <label><input type="radio" name="payment_method" value="bank"><span>Bank</span></label>
                                            <label class="whatsapp-pay-later-toggle"><input type="radio" name="payment_method" value="" data-pay-later checked><span>Pay later</span></label>
                                        </div>
                                    </div>
                                    <label class="whatsapp-queue-toggle" data-queue-toggle data-fulfillment-panel>
                                        <input type="checkbox" role="switch" name="queue" value="1" data-queue-order>
                                        <span data-queue-hint>Queue order · off, sends to Store Ops now</span>
                                    </label>
                                </div>
                                <hr class="ed-sales-rule">

                                <dl class="whatsapp-order-totals">
                                    <dt>Merchandise</dt><dd data-merchandise-subtotal>Rp0</dd>
                                    <dt data-fulfillment-panel>Shipping</dt><dd data-fulfillment-panel data-shipping-total>Rp0</dd>
                                    <dt>Discount</dt><dd data-discount-total>Rp0</dd>
                                    <dt class="is-total">Customer pays</dt><dd class="is-total" data-customer-total>Rp0</dd>
                                </dl>
                                <p class="admin-form-error ed-sales-alert" data-form-error role="alert" hidden></p>
                                <div class="ed-sales-new-submit">
                                    <div class="ed-sales-new-total" aria-hidden="true"><span data-submit-count>0 items · total</span><strong data-submit-total>Rp0</strong></div>
                                    <button type="submit" class="admin-primary-btn ed-sales-send-btn" data-submit-order disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6"/></svg><span data-submit-label>Send to Store Ops</span></button>
                                    <small data-submit-hint>Store Ops sees it on the Listed board right away</small>
                                </div>
                            </aside>
                        </form>
                    </section>

                    <section class="whatsapp-order-history ed-sales-table-card ed-sales-new-recent" aria-labelledby="whatsapp-history-title">
                        <div class="whatsapp-order-history-head ed-sales-toolbar">
                            <h2 id="whatsapp-history-title">Recent direct orders</h2>
                            <button type="button" class="ed-btn ed-sales-tool-btn" data-refresh-orders><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12a7 7 0 1 1-2-4.9M19 5v3.5h-3.5"/></svg>Refresh</button>
                        </div>
                        <p class="admin-form-error ed-sales-alert" data-order-list-error role="alert" hidden></p>
                        <div class="whatsapp-recent-table-wrap">
                            <table class="whatsapp-recent-table">
                                <thead><tr><th>Order</th><th>Customer</th><th class="is-num">Total</th><th>Payment</th><th>Created</th></tr></thead>
                                <tbody data-order-list>
                                    <?php for ($row = 0; $row < 4; $row++): ?><tr class="ed-sales-skeleton-row" aria-hidden="true"><td colspan="5"><span class="ed-skel"></span></td></tr><?php endfor; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="ed-sales-foot"><span data-order-list-status>Loading recent orders…</span></div>
                    </section>
                </main>
            </div>
        </div>
    </div>

    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <script type="module" src="../whatsapp-shipping-dialog.js?v=<?php echo urlencode($shippingDialogJsVersion ?: '1'); ?>"></script>
    <script type="module" src="../whatsapp-orders.js?v=<?php echo urlencode($pageJsVersion ?: '1'); ?>"></script>
</body>
</html>
