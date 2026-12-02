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
                            <h1>Create direct order</h1>
                        </div>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <a class="ed-frame-btn" href="../whatsapp-order-history/"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>Order history</a>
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
                                <div class="ed-sales-card-head"><div><h2 id="whatsapp-who-title">Who is it for?</h2></div></div>
                                <div class="ed-sales-field">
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
                                <div class="ed-sales-subhead"><h3 data-customer-section-title>Delivery details</h3><small data-customer-section-note>Only fulfillment details go to Store Ops</small></div>
                                <div class="whatsapp-order-field-grid">
                                    <label class="ed-sales-field"><span>Customer name</span><input name="customer_name" type="text" maxlength="160" autocomplete="name" required></label>
                                    <label class="ed-sales-field"><span>WhatsApp phone</span><input name="customer_phone" type="tel" maxlength="50" autocomplete="tel" placeholder="08…" class="mono"></label>
                                    <label class="ed-sales-field is-wide"><span>Delivery address</span><textarea name="customer_address" maxlength="1000" rows="2" autocomplete="street-address"></textarea></label>
                                    <label class="ed-sales-field is-wide"><span>Internal / packing notes</span><textarea name="notes" maxlength="500" rows="2" placeholder="Optional"></textarea></label>
                                </div>
                            </section>

                            <section class="whatsapp-order-panel ed-sales-card ed-sales-new-products" aria-labelledby="whatsapp-products-title">
                                <div class="ed-sales-card-head">
                                    <div><h2 id="whatsapp-products-title">Choose products</h2><p>Stock shown is what Store Ops can pick now</p></div>
                                    <label class="whatsapp-sku-search ed-sales-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><span class="ed-sr admin-sr-only">Search</span><input type="search" data-sku-search placeholder="SKU, product, flavour, tag"></label>
                                </div>
                                <div class="whatsapp-product-browser">
                                    <div class="whatsapp-filter-row">
                                        <div class="whatsapp-filter-block" role="group" aria-label="Company">
                                            <div class="whatsapp-filter-pills ed-sales-chips" data-company-filter><button type="button" class="is-active" data-company-value="">All</button></div>
                                        </div>
                                        <div class="whatsapp-filter-block" role="group" aria-label="Product">
                                            <div class="whatsapp-filter-pills whatsapp-product-filter ed-sales-chips" data-product-filter><button type="button" class="is-active" data-product-value="">All products</button></div>
                                        </div>
                                    </div>
                                    <div class="whatsapp-filter-block" role="group" aria-label="Flavour">
                                        <div class="whatsapp-filter-pills ed-sales-chips" data-flavor-filter><button type="button" class="is-active" data-flavor-value="">All flavours</button></div>
                                    </div>
                                    <div class="whatsapp-sku-list" data-sku-list>
                                        <?php for ($card = 0; $card < 6; $card++): ?><span class="ed-skel whatsapp-sku-skeleton" aria-hidden="true"></span><?php endfor; ?>
                                    </div>
                                </div>
                            </section>

                            <aside class="whatsapp-order-cart ed-sales-card ed-sales-new-order" aria-label="Order preview">
                                <div class="whatsapp-order-cart-head ed-sales-card-head"><div><h2>Order</h2></div><span data-cart-count>0 SKUs</span></div>
                                <div class="whatsapp-cart-list" data-cart-list><p class="ed-sales-empty-inline">Add products from the list to build the order.</p></div>

                                <div class="ed-sales-new-section ed-sales-new-fulfil">
                                    <div class="ed-sr admin-sr-only"><span data-fulfillment-kicker>Fulfillment</span><h3 data-fulfillment-title>Label, deadline, and metrics</h3></div>
                                    <div class="ed-sales-field" data-fulfillment-panel>
                                        <span class="ed-sales-field-label">Shipping label</span>
                                        <label class="whatsapp-label-drop ed-sales-drop" data-label-drop data-fulfillment-panel>
                                            <input type="file" name="label" accept=".pdf,application/pdf" data-label-input required>
                                            <span class="ed-sales-drop-icon whatsapp-label-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 15V4m0 0L8 8m4-4 4 4M5 15v3a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-3"/></svg></span>
                                            <span class="ed-sales-drop-copy"><strong data-label-name>Choose the label PDF</strong><small data-label-hint>Required, following the Partner order flow</small></span>
                                        </label>
                                        <small data-fulfillment-panel>PDF · maximum 10 MB</small>
                                    </div>
                                    <label class="whatsapp-range-field ed-sales-field" data-fulfillment-panel>
                                        <span class="ed-sales-range-head">Store Ops deadline <strong class="mono" data-deadline-value>24h</strong></span>
                                        <input type="range" name="deadline_hours" min="12" max="48" value="24" data-deadline-input>
                                        <small class="ed-sales-range-scale"><span>12 hours</span><span>48 hours</span></small>
                                    </label>
                                    <label class="whatsapp-money-field ed-sales-field" data-fulfillment-panel>
                                        <span>Shipping cost</span>
                                        <span class="ed-sales-money"><b>Rp</b><input class="ed-sales-bare" type="number" name="shipping_cost" min="0" max="99999999999999" step="1" value="0" inputmode="numeric" required></span>
                                        <small data-shipping-hint>Saved for metrics and the customer invoice total</small>
                                    </label>
                                    <div class="whatsapp-discount-field ed-sales-field">
                                        <span class="ed-sales-field-label" id="whatsapp-discount-label">Order discount</span>
                                        <div class="whatsapp-discount-modes ed-seg" role="group" aria-labelledby="whatsapp-discount-label">
                                            <button type="button" data-discount-mode="sale_price">Sale price</button>
                                            <button type="button" class="is-active" data-discount-mode="percentage">Percentage</button>
                                        </div>
                                        <label class="ed-sales-money">
                                            <b data-discount-prefix>%</b>
                                            <input class="ed-sales-bare" type="number" min="0" max="100" step="0.01" inputmode="decimal" placeholder="0" data-discount-value aria-labelledby="whatsapp-discount-label">
                                        </label>
                                        <small data-discount-help>Percentage off the merchandise total after item discounts.</small>
                                    </div>
                                </div>

                                <div class="ed-sales-new-section ed-sales-new-pay">
                                    <div class="ed-sales-field">
                                        <span class="ed-sales-field-label" id="whatsapp-payment-label">Payment</span>
                                        <div class="ed-sales-pay-seg" role="group" aria-labelledby="whatsapp-payment-label">
                                            <div class="whatsapp-payment-method" data-payment-method>
                                                <label><input type="radio" name="payment_method" value="cash"><span>Cash</span></label>
                                                <label><input type="radio" name="payment_method" value="bank" checked><span>Bank</span></label>
                                            </div>
                                            <label class="whatsapp-pay-later-toggle"><input type="checkbox" name="pay_later" value="1" data-pay-later checked><span>Pay later</span></label>
                                        </div>
                                    </div>
                                    <label class="whatsapp-queue-toggle" data-queue-toggle data-fulfillment-panel>
                                        <input type="checkbox" role="switch" name="queue" value="1" data-queue-order>
                                        <span><strong>Queue order</strong><small data-queue-hint>Off · sends to Store Ops now</small></span>
                                    </label>
                                    <p class="whatsapp-queue-notice ed-sales-note is-warn" data-queue-notice role="status" hidden><i aria-hidden="true"></i><span><strong>Queue is on.</strong> This order will be saved here and stay hidden from Store Ops until you press “Send to Store Ops”. The shipping label and shipping cost can be added later.</span></p>
                                </div>

                                <dl class="whatsapp-order-totals ed-sales-facts is-money">
                                    <div><dt>Merchandise subtotal</dt><dd data-merchandise-subtotal>Rp0</dd></div>
                                    <div><dt>Discount</dt><dd data-discount-total>Rp0</dd></div>
                                    <div><dt>Merchandise total</dt><dd data-merchandise-total>Rp0</dd></div>
                                    <div data-fulfillment-panel><dt>Shipping</dt><dd data-shipping-total>Rp0</dd></div>
                                </dl>
                                <p class="admin-form-error ed-sales-alert" data-form-error role="alert" hidden></p>
                                <div class="ed-sales-new-submit">
                                    <div class="ed-sales-new-total"><span>Customer pays</span><strong data-customer-total>Rp0</strong></div>
                                    <button type="submit" class="admin-primary-btn" data-submit-order disabled>Send listed order to Store Ops</button>
                                    <small data-submit-hint>Store Ops sees it on the Listed board right away</small>
                                </div>
                            </aside>
                        </form>
                    </section>

                    <section class="whatsapp-order-history ed-sales-table-card ed-sales-new-recent" aria-labelledby="whatsapp-history-title">
                        <div class="whatsapp-order-history-head ed-sales-toolbar">
                            <h2 id="whatsapp-history-title">Recent direct orders</h2>
                            <button type="button" class="admin-ghost-btn ed-btn is-small" data-refresh-orders><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.3 5.7M20 5v6h-6"/></svg>Refresh</button>
                        </div>
                        <p class="admin-form-error ed-sales-alert" data-order-list-error role="alert" hidden></p>
                        <div class="whatsapp-order-history-list" data-order-list>
                            <?php for ($row = 0; $row < 4; $row++): ?><span class="ed-skel whatsapp-history-skeleton" aria-hidden="true"></span><?php endfor; ?>
                        </div>
                        <div class="ed-sales-foot">
                            <span data-order-list-status>Latest active orders</span>
                            <a class="ed-btn is-quiet is-small" href="../whatsapp-order-history/">View all history</a>
                        </div>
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
