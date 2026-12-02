<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/');
    exit;
}

$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$pageCssVersion = (string) @filemtime(__DIR__ . '/product-costs.css');
$pageJsVersion = (string) @filemtime(__DIR__ . '/product-costs.js');
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Product Costs | Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('sku-db'); ?>
    <?php ed4_head([], ['ed4/pages-products.css']); ?>
</head>
<body class="admin-body is-dashboard is-product-costs ed-prod pp-costs">
<div class="admin-app admin-app-suite" data-product-costs data-api-endpoint="../api/product-costs/">
    <div class="admin-shell">
            <?php render_admin_sidebar('sku'); ?>
            <div class="admin-shell-main">
                <header class="admin-topbar product-costs-topbar">
                    <div class="admin-topbar-left product-costs-heading">
                        <button type="button" class="pp-back admin-back-icon-button product-costs-back" data-product-costs-back aria-label="Go back" title="Go back" hidden>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
                        </button>
                        <div class="admin-topbar-brand">
                            <h1>Product costs</h1>
                        </div>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <button type="button" class="ed-frame-btn" data-cost-refresh><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.34 5.66"/><path d="M20 4v7h-7"/></svg><span>Refresh</span></button>
                        <?php render_admin_topbar_action_buttons('sku-db'); ?>
                    </div>
                </header>

            <main class="product-costs-layout">
                <section class="pp-card pp-packing product-costs-default" aria-labelledby="packing-default-title">
                    <div class="pp-packing-copy product-costs-default-copy">
                        <h2 id="packing-default-title" data-default-title>Packing cost per item</h2>
                        <p data-default-note>Applies to every product unless it has a custom price in Advanced settings.</p>
                        <p class="pp-packing-state product-costs-default-status" data-default-status role="status"></p>
                        <p class="admin-form-error" data-default-error hidden></p>
                    </div>
                    <div class="pp-packing-controls product-costs-controls" aria-label="Packing month and price">
                        <label class="pp-inline-field">
                            <span>Month</span>
                            <input type="month" data-cost-month min="2025-01" max="2100-12" aria-label="Packing month">
                        </label>
                        <form class="pp-packing-form product-costs-default-form" data-default-form>
                            <span class="pp-affix product-costs-money"><b>Rp</b><input type="number" name="packing_per_item" min="0" step="0.01" inputmode="decimal" required aria-labelledby="packing-default-title"></span>
                            <button type="submit" class="admin-primary-btn">Save</button>
                        </form>
                    </div>
                </section>

                <section class="pp-card pp-table-card product-costs-panel">
                    <div class="pp-card-head product-costs-panel-head">
                        <div>
                            <div class="pp-title-line product-costs-title-line">
                                <h2>Product and volume costs</h2>
                                <p class="pp-readiness product-costs-readiness" data-cost-readiness><i aria-hidden="true"></i><strong data-cost-missing>0</strong> <span data-cost-missing-label>need packing price</span></p>
                            </div>
                            <p>Click a row to see COGS per SKU. One change updates every chosen variant of that product size.</p>
                        </div>
                        <label class="pp-search product-costs-search">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg>
                            <input type="search" data-cost-search placeholder="Product, flavour, volume or SKU" aria-label="Find a product by name, flavour, volume or SKU">
                        </label>
                    </div>
                    <div class="admin-table-wrap product-costs-table-wrap pp-table-wrap">
                        <table class="admin-table product-costs-table pp-table">
                            <thead><tr><th scope="col">Status</th><th scope="col">Product</th><th scope="col">Volume</th><th scope="col">Variants</th><th scope="col" class="is-num">Current COGS</th><th scope="col" class="is-num">Packing per item</th><th scope="col"><span class="ed-sr">Actions</span></th></tr></thead>
                            <tbody data-cost-rows><tr><td colspan="7" class="pp-table-empty"><span class="ed-spin" aria-hidden="true"></span> Loading product groups…</td></tr></tbody>
                        </table>
                    </div>
                    <div class="pp-card-foot">
                        <span data-cost-status role="status">Loading product costs…</span>
                    </div>
                </section>

                <p class="pp-foot-note product-costs-note"><strong>Gross profit</strong> is net revenue minus the COGS and packing cost of every physical item. Free gifts still use both costs.</p>
            </main>
        </div>
    </div>
</div>

<div class="admin-modal-shell" data-packing-modal hidden>
    <div class="admin-modal-backdrop" data-close-packing></div>
    <div class="admin-modal-card product-costs-modal pp-dialog" role="dialog" aria-modal="true" aria-labelledby="packing-modal-title">
        <div class="admin-modal-head product-costs-modal-head">
            <div>
                <h2 id="packing-modal-title" data-packing-title>Packing cost</h2>
                <p class="product-costs-packing-summary">Monthly packing cost <b data-packing-default-value>Not set</b> per item. <span data-packing-default-note></span></p>
            </div>
            <button type="button" class="ed-icon-btn" data-close-packing aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        </div>
        <form class="pp-dialog-form" data-packing-form>
            <input type="hidden" name="source_sku">
            <details class="product-costs-advanced" data-packing-advanced open>
                <summary>Advanced settings</summary>
                <div class="product-costs-advanced-body pp-dialog-form">
                    <label class="pp-toggle product-costs-toggle"><input type="checkbox" role="switch" name="packing_required" checked><span><strong>Needs packing</strong><small>Turn this off only when this product ships without packing.</small></span></label>
                    <label class="pp-toggle product-costs-toggle" data-packing-custom-field><input type="checkbox" role="switch" name="custom_price"><span><strong>Use its own packing price</strong><small>Ignores the monthly packing cost for the months chosen below.</small></span></label>
                    <label class="pp-field" data-packing-price-field hidden><span>Custom packing price per physical item</span><span class="pp-affix product-costs-money"><b>Rp</b><input type="number" name="packing_per_item" min="0" step="0.01" inputmode="decimal"></span></label>
                    <fieldset class="pp-field product-costs-timing product-costs-packing-timing">
                        <legend>Which months</legend>
                        <div class="pp-seg is-fill pp-radio-seg">
                            <label><input type="radio" name="change_mode" value="monthly" checked><span data-packing-month-label>Selected month</span></label>
                            <label><input type="radio" name="change_mode" value="period"><span>A period</span></label>
                            <label class="is-danger"><input type="radio" name="change_mode" value="retroactive"><span>Fully retroactive</span></label>
                        </div>
                        <small class="pp-field-note" data-packing-period></small>
                    </fieldset>
                    <div class="pp-fields product-costs-date-range" data-packing-month-range hidden>
                        <label class="pp-field"><span>Start month</span><input type="month" name="start_month" min="2025-01" max="2100-12"></label>
                        <label class="pp-field"><span>End month</span><input type="month" name="end_month" min="2025-01" max="2100-12"></label>
                    </div>
                    <div class="pp-field product-costs-affected"><span>Affected SKUs</span><div class="pp-chips pp-sku-chips" data-packing-skus></div></div>
                </div>
            </details>
            <p class="admin-form-error" data-packing-error hidden></p>
            <div class="admin-sku-actions product-costs-modal-actions"><button type="submit" class="admin-primary-btn">Save packing</button><button type="button" class="admin-ghost-btn" data-close-packing>Cancel</button></div>
        </form>
    </div>
</div>

<div class="admin-modal-shell" data-cogs-cost-modal hidden>
    <div class="admin-modal-backdrop" data-close-cost-cogs></div>
    <div class="admin-modal-card product-costs-modal product-costs-cogs-modal pp-dialog" role="dialog" aria-modal="true" aria-labelledby="cost-cogs-modal-title">
        <div class="admin-modal-head product-costs-modal-head">
            <div>
                <h2 id="cost-cogs-modal-title" data-cogs-cost-title>Change COGS</h2>
                <p>Matching variants are included. Remove any that need a different COGS; the rest keep their ASTRA-linked sizes in step.</p>
            </div>
            <button type="button" class="ed-icon-btn" data-close-cost-cogs aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        </div>
        <form class="pp-dialog-form" data-cogs-cost-form>
            <input type="hidden" name="source_sku">
            <label class="pp-field"><span>New COGS for this selling size</span><span class="pp-affix product-costs-money"><b>Rp</b><input type="number" name="new_price" min="0" step="0.01" inputmode="decimal" required></span><small data-cogs-current></small></label>
            <fieldset class="pp-field pp-options product-costs-timing">
                <legend>When it applies</legend>
                <label class="pp-option"><input type="radio" name="change_mode" value="quarterly" checked><span><strong>Next quarter</strong><small data-cogs-quarter-label>Standard schedule</small></span></label>
                <label class="pp-option"><input type="radio" name="change_mode" value="period"><span><strong>Specific period</strong><small>Overrides the timeline for a while, then goes back.</small></span></label>
                <label class="pp-option is-danger"><input type="radio" name="change_mode" value="retroactive"><span><strong>Fully retroactive</strong><small>Recalculates all history and replaces earlier schedules.</small></span></label>
            </fieldset>
            <div class="pp-fields product-costs-date-range" data-cogs-date-range hidden>
                <label class="pp-field"><span>Start date</span><input type="date" name="start_date"></label>
                <label class="pp-field"><span>End date</span><input type="date" name="end_date"></label>
            </div>
            <div class="pp-variants product-costs-variant-picker">
                <div class="pp-variants-head product-costs-variant-picker-head"><span><strong>Variants to update</strong> · <small data-cogs-selection-count>All variants selected</small></span><button type="button" class="ed-btn is-small is-quiet" data-cogs-select-all hidden>Restore all</button></div>
                <div class="pp-variant-list product-costs-variant-list" data-cogs-cost-skus></div>
            </div>
            <p class="admin-form-error" data-cogs-cost-error hidden></p>
            <div class="admin-sku-actions product-costs-modal-actions"><button type="submit" class="admin-primary-btn">Save COGS change</button><button type="button" class="admin-ghost-btn" data-close-cost-cogs>Cancel</button></div>
        </form>
    </div>
</div>

<?php render_admin_notification_drawer(); ?>
<?php render_admin_chrome_script('../'); ?>
<script type="module" src="./product-costs.js?v=<?php echo urlencode($pageJsVersion ?: '1'); ?>"></script>
</body>
</html>
