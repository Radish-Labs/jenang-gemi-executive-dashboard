const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const dashboard = fs.readFileSync(path.join(root, 'dashboard/index.php'), 'utf8');
const script = fs.readFileSync(path.join(root, 'admin.js'), 'utf8');
const styles = fs.readFileSync(path.join(root, 'admin.css'), 'utf8');
const navigation = fs.readFileSync(path.join(root, 'admin-nav.php'), 'utf8');
const api = fs.readFileSync(path.join(root, 'api/inventory-recap/index.php'), 'utf8');
const purchaseOrders = fs.readFileSync(path.join(root, 'purchase-orders-bootstrap.php'), 'utf8');
const inventoryBootstrap = fs.readFileSync(path.join(root, 'inventory-recap-bootstrap.php'), 'utf8');

assert.match(dashboard, /data-view-panel="inventory-recap"[\s\S]*Need a purchase[\s\S]*data-inventory-filter="triggered"[^>]*>Needs purchase[\s\S]*data-inventory-filter="initial"[^>]*>Initial purchases[\s\S]*data-inventory-filter="all"[^>]*>All products/);
assert.doesNotMatch(dashboard, /data-inventory-filter="(?:partial|near|healthy|manual)"/);
assert.match(script, /committed to listed Store Ops orders[\s\S]*cover uses \$\{formatRegionalInteger\(historyDays\)\} days of sales/, 'Rows explain listed Store Ops commitments and the foot names the sales window behind cover.');
assert.match(dashboard, /ed-kpis ed-stock-kpis[\s\S]*Need a purchase[\s\S]*Median cover[\s\S]*On the way[\s\S]*Initial purchases[\s\S]*New SKUs never bought/, 'Stock coverage opens with the four KPI cards of the StockCoverage board.');
assert.doesNotMatch(dashboard, /Projected stock = stock now − every unit committed to listed Store Ops orders/);
assert.match(dashboard, /data-inventory-filter="triggered"[\s\S]*data-inventory-partial-alert[^>]*hidden/);
assert.match(dashboard, /data-inventory-product-search[^>]*placeholder="Search products"/);
assert.match(dashboard, /<span>Brand<\/span><select data-inventory-product-brand[^>]*><option value="">All<[\s\S]*<span>Product<\/span><select data-inventory-product-type[^>]*><option value="">All</);
assert.match(dashboard, /<span>Flavor<\/span><select data-inventory-product-flavor[^>]*><option value="">All<[\s\S]*<span>Volume<\/span><select data-inventory-product-volume[^>]*><option value="">All</, 'The 3.99 Flavor and Volume filters are back beside Brand and Product.');
assert.match(dashboard, /<span>Sort by<\/span><select data-inventory-sort[^>]*><option value="urgency">Urgency<\/option><option value="cover">Cover<\/option><option value="stock">Stock<\/option><option value="buy">Suggested buy<\/option><option value="name">Name<\/option>/, 'A Sort by select replaces the table headers.');
assert.match(dashboard, /data-inventory-sort[\s\S]*data-inventory-global-days-form[\s\S]*<div class="ed-stock-list" data-inventory-recap-list>/, 'Sort by and Order days sit above the product rows.');
assert.match(dashboard, /data-inventory-recap-triggered-meta>Projected at or below trigger[\s\S]*data-inventory-recap-foot>Reading listed Store Ops orders/);
assert.match(script, /summary\.prediction_available === false \? 'Store Ops queue unavailable, so stock on hand is used'/, 'The table foot says when Store Ops commitments are unavailable.');
assert.match(script, /openUnits\)\} units · \$\{formatCurrency\(openValue, \{ compact: true \}\)\}/, 'On the way shows the open POs with their units and value still to arrive.');
assert.match(dashboard, /75% order 19 ÷ MOQ 11 → buy 22/);
assert.match(dashboard, /data-view-panel="purchase-order"[\s\S]*Recommended order[\s\S]*data-purchase-plan-download[\s\S]*data-purchase-plan-place/);
assert.match(dashboard, /data-ed-view-actions="purchase-order"[\s\S]*data-view-switch="po-history"[^>]*>Purchase history</);
assert.match(dashboard, /data-purchase-plan-toggle-all[^>]*disabled[^>]*>Select all</);
assert.match(dashboard, /data-purchase-mode-open="overflow"[\s\S]*Buy overflow/);
assert.match(dashboard, /data-purchase-plan-mode="overflow"[\s\S]*Any product, the exact extra quantity/);
assert.match(dashboard, /data-overflow-product-search[\s\S]*data-overflow-product-results/);
assert.match(dashboard, /admin-purchase-selection-bar[\s\S]*data-purchase-plan-toggle-all[\s\S]*data-purchase-plan-list[\s\S]*data-purchase-plan-advanced[\s\S]*admin-purchase-rule/);
assert.match(script, /data-purchase-plan-step="-1"[\s\S]*data-purchase-plan-step="1"/, 'Each plan row has the board stepper.');
assert.match(script, /data-purchase-plan-step[\s\S]*planQuantities\[sku\] = Math\.max\(row\.moq, Number\(row\.quantity \|\| 0\) \+ direction \* row\.moq\)/, 'The stepper moves a quantity by one MOQ.');
assert.match(dashboard, /Sent to Store Ops[\s\S]*confirmed and pending in Store Ops/);
assert.match(dashboard, /Already on the way[\s\S]*Counted in coverage below[\s\S]*data-inventory-po-list/);

assert.match(script, /data-inventory-automatic/);
assert.match(script, /inventoryRecapClientCacheKey[\s\S]*trigger-v9/, 'The first-sale observation model must not restore pre-change cached values.');
assert.match(script, /data-inventory-manual-trigger/);
assert.match(script, /data-inventory-moq/);
assert.match(script, /data-inventory-moq-save disabled>\$\{settingSaving \? 'Saving' : \(justSaved \? 'Saved' : 'Save'\)\}/, 'Save starts disabled and shows Saving and Saved.');
assert.match(script, /const syncInventorySaveButton[\s\S]*inventorySettingsDirty\(form\)[\s\S]*button\.disabled = saving \|\| !dirty[\s\S]*'Saving' : \(saved \? 'Saved' : 'Save'\)/, 'Save wakes up only after the manual trigger or MOQ changes.');
assert.match(script, /addEventListener\('input'[\s\S]{0,300}data-inventory-manual-trigger\], \[data-inventory-moq\][\s\S]{0,200}syncInventorySaveButton\(form\)/, 'Typing in either field re-checks Save.');
assert.match(script, /closest\('\[data-inventory-moq-save\]'\)[\s\S]{0,700}manualDirty[\s\S]{0,300}saveInventoryManualTrigger\(form, manualInput\)[\s\S]{0,120}if \(moqDirty\) saveInventoryMoq\(form\)/, 'Save sends the manual trigger and MOQ with their own requests.');
assert.match(script, /const inventoryManualFieldValue = \(item, automatic\) => [^;]*automatic \? item\?\.automatic_trigger : item\?\.manual_trigger/, 'The Manual trigger field shows the auto value while Automatic is on.');
assert.match(dashboard, /admin-inventory-order-action[^>]*>Order low stock<[\s\S]*data-inventory-global-days-form[\s\S]*Order days/);
assert.match(script, /inventoryRecapRefs\.globalDays\?\.addEventListener\('change'[\s\S]*saveGlobalInventoryDays/, 'Order days apply as soon as a new value is committed.');
assert.match(dashboard, /admin-po-payment-modes admin-sliding-chart-toggle[\s\S]*admin-toggle-pill is-active[\s\S]*data-po-payment-mode="products"/);
assert.match(script, /admin-po-pay-action[\s\S]*Record payment[\s\S]*admin-po-payment-modes[\s\S]*syncSlidingIndicator/);
assert.match(script, /paymentModeToggle\.dataset\.activeMode = mode/);
assert.match(styles, /admin-po-pay-action:not\(\.is-paid\)[\s\S]*color:#090909 !important/);
assert.match(styles, /admin-po-payment-modes\[data-active-mode="products"\][\s\S]*translate3d\(300%/);
assert.match(script, /data-inventory-global-days/);
assert.match(script, /Math\.ceil\(entered \/ moq\) \* moq/);
const modeSaveSource = script.slice(
  script.indexOf('const saveInventoryMode'),
  script.indexOf('const saveInventoryManualTrigger')
);
assert.match(modeSaveSource, /action: 'update_inventory_mode'/);
assert.doesNotMatch(modeSaveSource, /manual_trigger:|purchase_moq:/, 'Automatic must persist without bundling trigger or MOQ values.');
assert.match(modeSaveSource, /modeSaving\[sku\][\s\S]*while \(state\.inventoryRecap\.modeDesired\[sku\] !== state\.inventoryRecap\.modePersisted\[sku\]\)/, 'Each SKU must save independently and preserve the last toggle choice.');
const moqSaveSource = script.slice(
  script.indexOf('const saveInventoryMoq'),
  script.indexOf('const saveGlobalInventoryDays')
);
assert.match(moqSaveSource, /action: 'update_purchase_moq'[\s\S]*purchase_moq: purchaseMoq/);
assert.doesNotMatch(moqSaveSource, /automatic:|manual_trigger:/, 'The MOQ button must save only MOQ.');
assert.match(script, /action: 'update_manual_trigger'/, 'Manual trigger changes must save without using the MOQ button.');
assert.match(script, /queueInventorySettingRefresh[\s\S]*settingsRevision/, 'Derived inventory figures must refresh after fast setting updates without accepting stale responses.');
assert.match(script, /Trigger model: time-based demand \+ high-order allowance \+ slow-mover allowance \+ price allowance \+ tapering small-data allowance counted from first sale \(10, 8, 6, then 5 until sales day 90\); MOQ does not affect the trigger/);
assert.match(script, /const inventoryTriggerWhy[\s\S]*admin-inventory-trigger-why[\s\S]*See why/);
assert.match(script, /data-inventory-setting-message[\s\S]*\$\{inventoryTriggerWhy\(item\)\}/, 'Every inventory row must render its trigger explanation, including manual-mode rows.');
assert.doesNotMatch(script, /!message && \(automatic \|\| initialPurchase\)[\s\S]{0,80}inventoryTriggerWhy/, 'Saving state and manual mode must not hide the trigger explanation.');
assert.match(script, /large_order_addition[\s\S]*slow_mover_boost_units[\s\S]*price_addition[\s\S]*small_data_addition[\s\S]*automatic_trigger/);
assert.match(script, /time-based demand trigger from[\s\S]*sales days/);
assert.match(script, /observation window starts on the first sale and grows daily until the 90-day model takes over/);
assert.match(script, /MOQ is not included in the trigger; it only rounds a purchase quantity/);
assert.match(script, /buildPurchaseOrderPdf/);
assert.match(script, /PURCHASE ORDER/);
const purchasePdfSource = script.slice(
  script.indexOf('const buildPurchaseOrderPdf'),
  script.indexOf('const downloadInventoryPurchasePdf')
);
assert.match(purchasePdfSource, /const pageWidth = 595;[\s\S]*const pageHeight = 842;/);
assert.doesNotMatch(purchasePdfSource, /#9dff00|#d6294f|#101419|#ffffff/i);
assert.match(script, /action: 'create_draft'/);
assert.match(script, /action: 'confirm_order'/);
assert.match(script, /draftOrderId[\s\S]*action: 'confirm_order'[\s\S]*action: 'place_order'/);
assert.match(script, /purchasePlanRefs\.place\.disabled = state\.inventoryRecap\.loading \|\| state\.inventoryRecap\.placingOrder \|\| !rows\.length;/);
assert.match(script, /form\.set\('action', 'pay_order'\)/);
assert.match(script, /temporary_mark_paid_eligible[\s\S]*data-po-mark-historical-paid[\s\S]*Mark paid/);
assert.match(script, /markHistoricalPoPaid[\s\S]*action: 'mark_historical_paid'/);
assert.match(api, /mark_historical_paid[\s\S]*jg_purchase_orders_mark_historical_paid/);
assert.match(purchaseOrders, /historical-paid-reconciliation-[\s\S]*historical_full/);
assert.match(styles, /\.admin-po-temporary-paid[\s\S]*#15803d/);
assert.match(script, /data-purchase-plan-search/);
assert.match(dashboard, /data-view-panel="po-history"[\s\S]*Bought this year[\s\S]*Waiting to arrive[\s\S]*Still to pay[\s\S]*Average lead time[\s\S]*data-po-history-tab="all"[\s\S]*data-po-history-tab="open"[\s\S]*data-po-history-tab="draft"[\s\S]*data-po-history-export/);
assert.match(dashboard, /data-view-panel="po-detail"[\s\S]*data-po-detail-content/);
assert.match(script, /Items<\/h2><p>Unit cost is saved on the PO and becomes COGS when received[\s\S]*Order<\/h2>[\s\S]*Payments<\/h2>[\s\S]*Other actions<\/h2>/, 'PO details follow the PurchaseDetail board.');
assert.match(script, /const exportPoHistoryCsv[\s\S]*text\/csv/, 'Purchase history exports the listed POs as CSV.');
assert.match(script, /admin-po-download-action" data-po-download="\$\{id\}">Download PO PDF</);
assert.match(script, /closest\('\[data-po-download\]'\)[\s\S]*purchaseOrders\(\)\.find[\s\S]*downloadInventoryPurchasePdf\(order\)/);
assert.match(styles, /\.admin-po-download-action[\s\S]*min-width:164px/);
assert.match(dashboard, /data-po-payment-mode="full"[\s\S]*data-po-payment-mode="products"/);
assert.match(dashboard, /name="proofs\[\]"[\s\S]*multiple[\s\S]*data-po-payment-proof[\s\S]*up to 5 PDF, PNG, JPG, or WebP files/);
assert.match(script, /data-po-tag/);
assert.match(script, /payment\.proofs[\s\S]*proofs\.map[\s\S]*Open proof/);
assert.match(script, /new FormData\(\)[\s\S]*proofs\.forEach[\s\S]*form\.append\('proofs\[\]'/);
assert.match(script, /ed-po-facts[\s\S]{0,1400}data-po-tag="\$\{id\}"/, 'A PO tag is edited on its details page.');
assert.match(script, /class="ed-stock-po is-\$\{escapeHtml\(status\)\} is-state-\$\{poState\.key\}"[^`]*data-po-open=/, 'Each PO on the way opens its details page.');
assert.match(script, /const inventoryPoState[\s\S]*'Draft · not sent'[\s\S]*'Awaiting payment'[\s\S]*`Arriving · \$\{formatRegionalInteger\(progress\)\}%`[\s\S]*'Ordered'/, 'Each PO state has its own chip.');
assert.match(script, /const renderInventoryPurchaseOrders[\s\S]*data-po-resume="\$\{id\}">Resume<[\s\S]*data-inventory-po-cancel="\$\{id\}"[\s\S]*'Cancel PO'[\s\S]*added to stock · <b>\$\{formatRegionalInteger\(remaining\)\}<\/b> still incoming[\s\S]*'No COGS'[\s\S]*Paid in full[\s\S]*paid of \$\{escapeHtml\(formatKpiCurrency\(total\)\)\}[\s\S]*formatKpiCurrency\(due\)\)\} due[\s\S]*data-po-sku>[\s\S]*data-po-tag="\$\{id\}"/, 'A PO card carries its action, received and paid meters, tag and SKU lines.');
assert.match(script, /order\.paid_total[\s\S]{0,200}order\.amount_due[\s\S]{0,200}order\.payment_percent/, 'The paid meter reads the PO payment fields.');
assert.match(script, /const fitInventoryPoSkus[\s\S]*data-po-sku-more[\s\S]*\+\$\{formatRegionalInteger\(items\.length - shown\)\} more/, 'SKU lines fold into +N more after two lines.');
assert.match(script, /inventoryRecapRefs\.poList\?\.addEventListener\('click'[\s\S]{0,600}data-inventory-po-cancel[\s\S]{0,300}cancelInventoryPurchaseOrder[\s\S]{0,300}data-po-resume[\s\S]{0,200}resumePoDraft/, 'Cancel PO and Resume work from the cards.');
assert.match(script, /inventoryRecapRefs\.poList\?\.addEventListener\('change'[\s\S]{0,200}data-po-tag[\s\S]{0,200}savePoTag/, 'A PO tag is edited on its card.');
assert.match(script, /downloadInventoryPurchasePdf\(state\.inventoryRecap\.placedOrder\)/);
assert.match(script, /inventoryUrgencyCompare[\s\S]*\.sort\(inventoryUrgencyCompare\)/);
assert.match(script, /priority = \{ urgent: 8, partial: 7, triggered: 6, initial: 5,[\s\S]*predicted_stock/);
assert.match(script, /return trigger > 0 \? Number\(item\.predicted_stock \?\? item\.current_stock \?\? 0\) \/ trigger/);
assert.match(script, /meterTarget = initialPurchase[^;]*initial_target_qty[^;]*: trigger[\s\S]*stockPercent = [^;]*predictedStock \/ meterTarget/);
assert.match(script, /filter: 'triggered'/);
assert.match(script, /needsPurchaseRisks = \['urgent', 'triggered', 'partial', 'near'\]/);
assert.match(script, /syncInventoryProductFilters[\s\S]*inventoryDistinctValues\(rows, 'brand_name'\)[\s\S]*inventoryDistinctValues\(brandRows, 'base_product_name'\)/);
assert.match(script, /inventoryProductMatchesSearch[\s\S]*item\.flavor_name,[\s\S]*volumeText, volumeText \? `\$\{volumeText\}\$\{item\.unit_name \|\| ''\}` : ''[\s\S]*matchesBrand[\s\S]*matchesProduct/, 'Search matches flavour and size, so the old Flavor and Volume filters are covered.');
assert.match(script, /const inventorySortKeys = \['urgency', 'cover', 'stock', 'buy', 'name'\][\s\S]*const inventorySortCompare[\s\S]*inventoryRecapRefs\.sort\?\.addEventListener\('change'/, 'Stock coverage rows sort by the Sort by select.');
assert.match(script, /syncInventoryProductFilters[\s\S]*inventoryDistinctValues\(productRows, 'flavor_name'\)[\s\S]*flavorRows\.map\(inventoryVolumeLabel\)/, 'Flavor and Volume options follow the Brand and Product choice.');
assert.match(script, /matchesFlavor[\s\S]*matchesVolume[\s\S]*return matchesQuery && matchesBrand && matchesProduct && matchesFlavor && matchesVolume/, 'Flavor and Volume filter the rows.');
assert.match(script, /INVENTORY_PAGE_SIZE = 25[\s\S]*data-inventory-page/, 'Stock coverage pages its rows.');
assert.doesNotMatch(script, /data-inventory-expand|inventoryDetailMarkup/, 'Product rows no longer open in place.');
assert.match(script, /const inventoryRowMarkup[\s\S]*class="ed-stock-id"[\s\S]*class="ed-stock-balance admin-inventory-predicted-stock"[\s\S]*class="ed-stock-demand"[\s\S]*class="ed-stock-settings" data-inventory-settings=/, 'Every product row shows identity, stock, demand and controls at once.');
assert.match(script, /pageRows\.map\(\(item, index\) => inventoryRowMarkup\(item, index, animate\)\)/, 'The list renders every row in full.');
assert.match(script, /const inventoryRowUrgency[\s\S]*'Out of stock now'[\s\S]*'Purchase soon'[\s\S]*'Near trigger'[\s\S]*return null;/, 'Rows carry the 3.99 urgency pill, and none when covered.');
assert.match(script, /class="ed-stock-meter"[\s\S]{0,700}<b style="left:\$\{tickAt\.toFixed\(1\)\}%"><\/b>/, 'The stock bar marks the trigger with a tick.');
assert.match(script, /windowGrowing \? '<p class="ed-stock-note">The observation window/, 'The observation-window note shows only while the window grows.');
assert.match(script, /class="\$\{index >= values\.length - 3 \? 'is-recent' : ''\}"/, 'The latest 30 days of demand are drawn brighter.');
assert.match(script, /class="admin-inventory-commitment-details ed-stock-proj" data-inventory-proj[\s\S]*class="ed-stock-proj-btn" aria-expanded="false"/, 'Projected stock opens its orders on hover, focus or a tap.');
assert.match(script, /\['urgent', 'triggered', 'partial', 'initial', 'near', 'healthy', 'quiet', 'incoming'\]/);
assert.match(script, /filter === 'initial' && Boolean\(item\.initial_purchase\)/);
assert.match(script, /const needRows = rows\.filter\(\(item\) => inventoryRowInFilter\(item, 'triggered'\)\)[\s\S]*inventoryRecapRefs\.triggered\.textContent = loaded \? formatRegionalInteger\(needRows\.length\)/, 'Need a purchase counts the same rows as the Needs purchase tab.');
assert.match(script, /Projected stock[\s\S]*committedQty[\s\S]*incoming PO[\s\S]*covered/);
assert.match(script, /const inventoryProjectedStockMarkup[\s\S]*committed_orders[\s\S]*admin-inventory-commitment-details[\s\S]*Orders reducing stock/);
assert.match(script, /href="\.\.\/order\/\?order_id=\$\{encodeURIComponent[\s\S]*target="_blank"[\s\S]*rel="noopener noreferrer"/, 'Committed order IDs must open the Executive order breakdown in a new tab.');
assert.match(script, /admin-inventory-predicted-stock[\s\S]*inventoryProjectedStockMarkup\(item, predictedStock, predictionAvailable\)/);
assert.match(styles, /\.admin-inventory-commitment-details summary[\s\S]*cursor: pointer[\s\S]*\.admin-inventory-commitment-panel[\s\S]*max-height: 220px/);
assert.match(script, /partialRequiredCount[\s\S]*partialAlert\.hidden = partialRequiredCount === 0[\s\S]*Needs purchase, including/);
assert.match(script, /const syncInventoryRecapAlert[\s\S]*summary\?\.has_alert \?\? summary\?\.is_critical/);
assert.doesNotMatch(script, /const syncInventoryRecapAlert[\s\S]{0,180}state\.activeView === 'overview'/);
assert.match(script, /const purchasePlanRows[\s\S]*suggestions\.map[\s\S]*\.sort\(inventoryUrgencyCompare\)/);
assert.match(script, /admin-inventory-incoming-qty[\s\S]*units in process[\s\S]*buy \$\{formatRegionalInteger\(item\.recommended_order_qty/);
assert.match(script, /planSelected:\s*\{\}/);
assert.match(script, /purchaseMode:[\s\S]*overflowProductSearch:[\s\S]*overflowItems:/);
assert.match(script, /const purchaseCatalogRows[\s\S]*const renderOverflowProductResults/);
assert.match(inventoryBootstrap, /'purchase_catalog'\s*=>\s*array_values\(\$skus\)/);
assert.match(inventoryBootstrap, /inventory_commitments=1[\s\S]*Authorization: Bearer/);
assert.match(inventoryBootstrap, /currentStock - \$committedQty/);
assert.match(inventoryBootstrap, /jg_inventory_recap_is_initial_purchase\(\$currentStock, !empty\(\$history\['ever_stocked'\]\)\)/);
const triggerAdditionsSource = inventoryBootstrap.slice(
  inventoryBootstrap.indexOf('function jg_inventory_recap_trigger_additions'),
  inventoryBootstrap.indexOf('function jg_inventory_recap_empty_trigger_model')
);
assert.match(triggerAdditionsSource, /demandTrigger[\s\S]*slowMoverAddition[\s\S]*smallDataAddition[\s\S]*largeOrderAddition[\s\S]*priceAddition[\s\S]*automatic_trigger/);
assert.match(triggerAdditionsSource, /sales_age_days/);
assert.doesNotMatch(triggerAdditionsSource, /stocked_age_days/, 'Stock age must not control the small-data allowance.');
assert.doesNotMatch(triggerAdditionsSource, /purchase_moq|purchaseMoq/, 'MOQ must not participate in automatic trigger arithmetic.');
assert.match(script, /order_type: state\.inventoryRecap\.purchaseMode/);
assert.match(script, /data-purchase-plan-select[\s\S]*planSelected\[selectionSku\] = input\.checked/);
assert.match(script, /purchasePlanRefs\.toggleAll[\s\S]*every\(\(item\) => item\.selected\)/);
assert.doesNotMatch(script, /data-purchase-plan-remove|planExcluded/);
assert.match(script, /quantitySku[\s\S]*planEdited\[quantitySku\] = true/);
assert.match(script, /data-inventory-po-cancel[\s\S]*action: 'cancel_order'/);
assert.match(script, /removed from Store Ops/);
assert.match(script, /const purchaseOrderIsPaid[\s\S]*paid_total[\s\S]*amount_due/);
assert.match(script, /filter\(\(order\) => String\(order\.status \|\| ''\) !== 'cancelled' && !\(String\(order\.status \|\| ''\) === 'received' && purchaseOrderIsPaid\(order\)\)\)/, 'Already on the way keeps every PO until it is received and paid; cancelled POs leave.');
assert.match(script, /state\.activeView === 'purchase-order' \? 'inventory-recap'/);
assert.doesNotMatch(script, /inventoryRecapDays|current_days_remaining/);

assert.match(api, /update_settings/);
assert.match(api, /purchase_moq = :purchase_moq/);
assert.match(api, /update_inventory_mode[\s\S]*inventory_mode = :inventory_mode/);
assert.match(api, /update_manual_trigger[\s\S]*stock_trigger = :stock_trigger/);
assert.match(api, /update_purchase_moq[\s\S]*purchase_moq = :purchase_moq/);
assert.match(api, /is_array\(\$fastSettingUpdate\)[\s\S]*settings_updated[\s\S]*return;/, 'Single-product settings must return before the full inventory payload is rebuilt.');
assert.match(api, /update_purchase_days/);
assert.match(api, /jg_purchase_orders_place/);
assert.match(api, /jg_purchase_orders_create_draft/);
assert.match(api, /jg_accounting_create_transaction/);
assert.match(api, /jg_accounting_cash_account_balances/);
assert.match(api, /multipart\/form-data[\s\S]*jg_purchase_orders_validate_payment_proofs/);
assert.doesNotMatch(api, /jg_accounting_account_balances/);
assert.match(api, /jg_purchase_orders_cancel/);
assert.doesNotMatch(api, /sku_skus[\s\S]{0,300}purchase_days\s*=/);
assert.match(purchaseOrders, /confirmed_at = :confirmed_at, updated_at = :updated_at/, 'Direct PO confirmation must use unique native-MySQL placeholders.');
assert.doesNotMatch(purchaseOrders, /confirmed_at = :now, updated_at = :now/, 'Direct PO confirmation must not reuse one named placeholder twice.');

assert.match(navigation, /'purchase-order'\s*=>\s*\[[\s\S]*'label'\s*=>\s*'Purchase Plan'/);
assert.ok(JSON.parse(fs.readFileSync(path.join(root, 'navigation-map.json'), 'utf8')).pages.some(page => page.href === '/dashboard/?view=inventory-recap' && page.area === 'products'));
assert.match(styles, /\.admin-rail-icon-inventory/);
assert.match(styles, /admin-rail-icon-inventory[\s\S]{0,700}M9 3v3h6V3/);
assert.match(styles, /\.admin-purchase-select\s*\{[\s\S]*\.admin-purchase-select input:checked \+ span/);
assert.match(styles, /\.admin-inventory-incoming-qty\s*\{[\s\S]*color:\s*#60a5fa/);
assert.match(styles, /\.admin-inventory-trigger-row\.is-urgent[\s\S]*var\(--inventory-red\)/);
assert.match(styles, /\.admin-inventory-trigger-row\.is-triggered[\s\S]*var\(--inventory-amber\)/);
assert.match(styles, /\.admin-inventory-filter-alert\s*\{[\s\S]*background:\s*var\(--inventory-red\)/);
assert.match(styles, /\.admin-inventory-trigger-why[\s\S]*\.admin-inventory-trigger-why summary[\s\S]*text-decoration:\s*underline/);
assert.match(styles, /\.admin-inventory-trigger-row\.is-incoming,[\s\S]*\.admin-inventory-trigger-row\.is-partial[\s\S]*#3b82f6/);
assert.match(inventoryBootstrap, /\$predictedStock = \$coveredStock - \$incomingQty[\s\S]*\$predictedStock < 0[\s\S]*'key' => 'partial'[\s\S]*'label' => 'Partial required'/);
assert.match(inventoryBootstrap, /'trigger_gap' => \(int\) floor\(\$predictedStockWithoutIncoming - \$triggerQty\)/);
assert.match(styles, /\.admin-purchase-remove/);
assert.match(styles, /\.admin-overflow-product-adder/);
assert.match(purchaseOrders, /order_type[\s\S]*\['reorder', 'overflow'\]/);
assert.match(purchaseOrders, /\$orderType === 'overflow'[\s\S]*\(int\) \$request\['quantity'\]/);

const inventoryStyles = styles.slice(
  styles.indexOf('/* Inventory coverage and editable purchase plan */'),
  styles.indexOf(":root[data-admin-theme='light'] .admin-wallet-command")
);
assert.ok(inventoryStyles.length > 1000, 'Inventory overhaul styles should exist.');
assert.doesNotMatch(inventoryStyles, /gradient\s*\(/i);
assert.match(inventoryStyles, /\.admin-inventory-trigger-row/);
assert.match(inventoryStyles, /\.admin-inventory-auto-switch/);
assert.match(inventoryStyles, /@media \(max-width: 560px\)/);

console.log('inventory-recap-ui-test: ok');
