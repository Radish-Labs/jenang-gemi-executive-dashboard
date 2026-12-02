const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const page = fs.readFileSync(path.join(root, 'order/index.php'), 'utf8');
const script = fs.readFileSync(path.join(root, 'order/order-breakdown.js'), 'utf8');
const styles = fs.readFileSync(path.join(root, 'order/order-breakdown.css'), 'utf8');
const api = fs.readFileSync(path.join(root, 'api/orders/index.php'), 'utf8');

assert.match(page, /data-order-breakdown[\s\S]*data-order-net[\s\S]*data-order-cogs[\s\S]*data-order-packing[\s\S]*data-order-gp/);
assert.match(page, /Buyer paid[\s\S]*Marketplace fees[\s\S]*Net revenue[\s\S]*COGS[\s\S]*Packing[\s\S]*Gross profit/, 'Money follows the OrderDetail board.');
assert.doesNotMatch(page, /Back to Inventory Recap|data-back|history\.back/, 'The new-tab order page must not create a return flow that opens more Inventory Recap tabs.');
assert.match(script, /action: 'order_detail'[\s\S]*order_id: orderId/);
assert.match(script, /coverage\.complete[\s\S]*without COGS[\s\S]*without packing cost/);
assert.match(script, /item\.net_revenue[\s\S]*item\.cogs[\s\S]*item\.packing_cost[\s\S]*item\.estimated_gross_profit/);
assert.match(page, /<th>SKU<\/th><th>Product<\/th><th class="is-num">Qty<\/th><th class="is-num">Price<\/th><th class="is-num">COGS<\/th>/, 'Products processed follows the OrderDetail board columns.');
assert.match(styles, /\.admin-order-economics[\s\S]*grid-template-columns: repeat\(4/);
assert.match(styles, /\.admin-order-breakdown-loading\[hidden\][\s\S]*display: none !important/, 'The loading skeleton must disappear after the order loads.');
assert.match(script, /admin-order-timeline-marker[\s\S]*admin-order-timeline-copy/);
assert.match(script, /nextIndex[\s\S]*milestoneState === 'next' \? 'Next'[\s\S]*shortWhen/, 'The next milestone reads Next; done ones show their time, as on the board.');
assert.match(styles, /\.admin-order-timeline::before[\s\S]*background: #34383e/, 'Timeline events must be connected by a neutral lifecycle rail.');
assert.match(styles, /\.admin-order-current-state[\s\S]*admin-order-current-pulse[\s\S]*\.admin-order-next-state/);
assert.doesNotMatch(page, /admin-panel-kicker/, 'Order breakdown headings must not use eyebrow labels.');
assert.doesNotMatch(styles, /gradient\(/, 'The order breakdown must not use gradients.');
assert.match(page, /data-order-label[\s\S]*Reprint label/);
assert.match(script, /labelAvailable[\s\S]*aria-disabled[\s\S]*The label is not ready yet/);
assert.match(styles, /\.admin-order-timeline li\.is-done \{ --timeline-tone: #25df93; \}[\s\S]*\.admin-order-timeline li\.is-next \{ --timeline-tone: #f0f2f4; \}/, 'Only completed timeline milestones should use green; the next step must remain white.');
assert.match(api, /function jg_orders_order_detail_from_rows[\s\S]*estimated_gross_profit'[\s\S]*\$netRevenue - \$cogs - \$packing/);
assert.match(api, /function jg_orders_optional_fulfillment_detail[\s\S]*\/fulfillment\/order-detail/);
assert.match(api, /function jg_orders_stream_shipping_label[\s\S]*orders\/shipping-label[\s\S]*'reprint' => '1'[\s\S]*Content-Disposition: inline/);
assert.match(api, /function jg_orders_label_available[\s\S]*\['READY_TO_SHIP', 'PROCESSED', 'TO_SHIP'\]/, 'Processed Shopee orders must retain live label regeneration eligibility.');

console.log('order-breakdown-ui-test: ok');
