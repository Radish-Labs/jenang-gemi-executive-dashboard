const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const read = (...parts) => fs.readFileSync(path.join(root, ...parts), 'utf8');
const historyPage = read('whatsapp-order-history', 'index.php');
const historyScript = read('whatsapp-order-history.js');
const profilesPage = read('customer-profiles', 'index.php');
const profilesScript = read('customer-profiles', 'customer-profiles.js');
const detailPage = read('whatsapp-order', 'index.php');
const detailScript = read('whatsapp-order-detail.js');
const orderPage = read('order', 'index.php');
const orderScript = read('order', 'order-breakdown.js');
const bootstrap = read('whatsapp-orders-bootstrap.php');
const ordersApi = read('api', 'orders', 'index.php');

// Export CSV: every matching record, read page by page with the page's filters; never a partial file.
assert.match(historyPage, /data-history-export[\s\S]*?Export CSV/, 'Direct order history offers Export CSV in the ledger toolbar.');
assert.match(historyScript, /action: 'history'[^\n]*per_page: '100'[\s\S]*?totalPages = Number\(payload\.pagination\?\.total_pages/, 'The export reads every page of the history API.');
assert.match(historyScript, /payload\.warnings\?\.length\) throw new Error/, 'A partial history source stops the export instead of producing an incomplete file.');
assert.match(profilesPage, /data-profile-export[\s\S]*?Export CSV/, 'Customer profiles offers Export CSV in the directory toolbar.');
assert.match(profilesScript, /data-profile-export[\s\S]*?filteredProfiles\(\)\.map/, 'The customer export covers every profile matching the directory filters, not just one page.');
assert.match(historyScript + profilesScript, /text = `'\$\{text\}`/, 'Exports neutralise spreadsheet formulas typed into customer fields.');

// Send invoice: a WhatsApp draft to the customer's own number, only when there is one.
assert.match(bootstrap, /'whatsapp' => jg_customer_profiles_whatsapp_number\(/, 'Direct orders expose the customer\'s WhatsApp number in international form.');
assert.match(detailPage, /data-detail-send-invoice[\s\S]*?Send invoice/, 'The direct order page offers Send invoice.');
assert.match(detailScript, /refs\.sendInvoice\.hidden = !number/, 'Send invoice is hidden when the order has no usable phone.');
assert.match(detailScript, /https:\/\/wa\.me\/\$\{encodeURIComponent\(number\)\}\?text=\$\{encodeURIComponent\(invoiceMessage\(order\)\)\}/, 'Send invoice opens wa.me with the invoice text prefilled.');
assert.match(detailScript, /invoiceMessage[\s\S]*?Subtotal[\s\S]*?Total[\s\S]*?Status pembayaran/, 'The invoice text carries the lines, totals and payment status.');

// The customer's nth order and the Shopee link come from the server.
assert.match(bootstrap, /\$order\['customer_history'\] = \$customerHistory/, 'Direct order details include the customer\'s order number.');
assert.match(detailScript, /ordinal\(history\.order_number\)\} order/, 'The direct order page shows "nth order".');
assert.match(ordersApi, /\['marketplace_link'\] = jg_orders_marketplace_order_link\([\s\S]*?\['customer_history'\] = /, 'Order details include the Seller Centre link and the buyer\'s order number.');
assert.match(orderPage, /data-order-marketplace-link[\s\S]*?Open in Shopee/, 'The order page offers Open in Shopee.');
assert.match(orderScript, /refs\.marketplaceLink\.hidden = !link\?\.url/, 'Open in Shopee appears only when the server supplies a link.');
assert.match(orderScript, /ordinal\(history\.order_number\)\} order/, 'The order page shows the buyer\'s nth order.');

console.log('sales-record-actions-ui-test: ok');
