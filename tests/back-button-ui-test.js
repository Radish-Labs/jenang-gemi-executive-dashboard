const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const read = (...parts) => fs.readFileSync(path.join(root, ...parts), 'utf8');
const pages = [
  ['Product Costs', read('product-costs', 'index.php')],
  ['Partner Profile', read('partner-profile', 'index.php')],
  ['Partner Sales', read('partner-sales', 'index.php')],
  ['Affiliate Profile', read('affiliate-profile', 'index.php')],
  ['WhatsApp Order', read('whatsapp-order', 'index.php')],
  ['Product Flavor Detail', read('dashboard', 'product-flavors', 'index.php')],
];

pages.forEach(([label, source]) => {
  assert.match(source, /class="[^"]*admin-back-icon-(?:link|button)[^"]*"/, `${label} must use the shared back control.`);
  assert.match(source, /aria-label="(?:Go back|Back to [^"]+)"/, `${label} must give its back control an accessible label.`);
});

const dashboard = read('dashboard', 'index.php');
// Purchasing views go back from the top bar (PurchaseDetail board), not a second button in the page.
const navigationMap = JSON.parse(read('navigation-map.json'));
assert.equal(navigationMap.pages.find((page) => page.id === 'po-detail')?.parent, 'po-history', 'Purchase order details must go back to Purchase history from the top bar.');
assert.doesNotMatch(dashboard, /admin-back-icon-button admin-purchase-back/, 'Purchasing views must not repeat the top bar back control.');
// Websites opens straight into a site with the storefronts as tabs (Websites board), so it has no
// hub to go back to; the top bar's Back caption is the only back control, as on Purchasing.
assert.doesNotMatch(dashboard, /admin-website-back-button/, 'Websites must not add a second back control under the top bar.');
const websitePanel = dashboard.slice(dashboard.indexOf('data-view-panel="website"'), dashboard.indexOf('data-view-panel="hard-set"'));
assert.match(websitePanel, /role="tablist" aria-label="Site"[\s\S]*data-website-open="jenang_gemi"[\s\S]*data-website-open="zero"/, 'Both storefronts must stay one tap away as site tabs.');

const styles = read('admin.css');
assert.match(styles, /\.admin-back-icon-link,[\s\S]*?width: 42px;[\s\S]*?border-radius: 50%;[\s\S]*?background: var\(--admin-surface\);/, 'The shared back control must retain its standard circular dimensions and surface.');

console.log('Back button UI tests passed.');
