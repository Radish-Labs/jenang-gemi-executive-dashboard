// The Zero Foods hub section of Websites & storefronts: its tabs, its script, and the store routes it calls.
// Run with: node tests/zerofoods-hub-ui-test.js
const fs = require('fs');
const path = require('path');

const root = path.resolve(__dirname, '..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
let checks = 0;
const expect = (condition, message) => {
  checks += 1;
  if (!condition) throw new Error(message);
};

const dashboard = read('dashboard/index.php');
const hub = read('zerofoods-hub.js');
const styles = read('ed4/pages.css');
const registry = JSON.parse(read('data/god-api-registry.json'));
const proof = read('api/zero-sales-proof/index.php');

const websitePanel = dashboard.slice(dashboard.indexOf('data-view-panel="website"'));

// 1. Three sites in the switcher, the hub first, and one section tab per hub pane.
const sites = [...websitePanel.matchAll(/data-website-open="([a-z_]+)"/g)].map((match) => match[1]);
expect(sites.join(',') === 'zero_foods,jenang_gemi,zero', `Site switcher should list the hub, Jenang Gemi and ZERO, found: ${sites.join(',')}`);
const tabs = [...websitePanel.matchAll(/data-website-tab="(hub_[a-z]+)" data-website-tab-site="zero_foods"/g)].map((match) => match[1]);
expect(tabs.join(',') === 'hub_overview,hub_products,hub_orders,hub_vouchers,hub_resellers', `Hub tabs are wrong: ${tabs.join(',')}`);
expect(/<script type="module" src="\.\.\/zerofoods-hub\.js\?v=/.test(dashboard), 'The dashboard must load zerofoods-hub.js with a cache-busting version');

// 2. Every store route the page calls is in the route list, with a description.
const entry = registry.files.find((file) => file.file === 'api/zerofoods-commerce/index.php');
expect(entry, 'api/zerofoods-commerce/index.php is missing from data/god-api-registry.json');
const listed = new Map();
for (const route of entry.routes || []) {
  const action = String(route.action || (String(route.path || '').match(/action=([a-z_]+)/) || [])[1] || '');
  if (action) listed.set(action, route);
}
const called = new Set([
  ...[...hub.matchAll(/\bcall\('([a-z_]+)'/g)].map((match) => match[1]),
  ...[...hub.matchAll(/\bload\([^,]+,\s*'([a-z_]+)'/g)].map((match) => match[1]),
  ...[...hub.matchAll(/\?action=([a-z_]+)/g)].map((match) => match[1]),
]);
expect(called.size >= 8, `Expected the hub page to use at least 8 store routes, found ${called.size}`);
for (const action of called) {
  const route = listed.get(action);
  expect(route, `zerofoods-hub.js calls "${action}", which is not in the route list`);
  expect(String(route.description || '').trim().length > 20, `Route "${action}" needs a plain description`);
}

// 3. Saving goes through the dashboard session and its CSRF token, never a key stored in the page.
expect(/init\.headers\['X-JG-CSRF-Token'\] = csrf/.test(hub), 'Saves must send the dashboard CSRF token');
expect(!/god_[A-Za-z0-9]{8,}/.test(hub) && !/Authorization['"]?\s*:/.test(hub), 'The page must not carry a GOD key or an Authorization header');

// 4. No value from the store is placed straight into markup: it goes through esc() first.
const raw = hub.split('\n')
  .filter((line) => /<[a-z][^>]*>[^`]*\$\{(order|voucher|reseller|product|row|item|entry)\.[a-z_]+\}/i.test(line))
  .map((line) => line.trim().slice(0, 90));
expect(raw.length === 0, `Values from the store must go through esc() before they reach the page: ${raw.slice(0, 3).join(' | ')}`);
expect((hub.match(/\besc\(/g) || []).length > 40, 'The page should escape what it draws');

// 5. Phones: three sites must fit the switcher (it used to clip "jenanggemi.com" at 320 px).
const phone = styles.slice(styles.indexOf('@media (max-width: 767px) {\n  .ed-ws-head'));
expect(/\.ed-ws-sites-thumb \{ width: calc\(\(100% - 12px\) \/ 3\); \}/.test(phone), 'The phone switcher thumb must be one third wide');
expect(/\.ed-ws-sites > \[role='tab'\] small \{[^}]*text-overflow: ellipsis/.test(phone), 'Site addresses must shorten instead of clipping on phones');

// 6. The public sales number may be read by the hub site and its subdomains only.
expect(/zerofoods\\?\.id/.test(proof), 'The sales number endpoint must allow zerofoods.id');
expect(!/Access-Control-Allow-Origin:\s*\*/.test(proof), 'The sales number endpoint must not allow every site');

console.log(`zerofoods-hub-ui-test: ok (${checks} checks, ${called.size} store routes)`);
