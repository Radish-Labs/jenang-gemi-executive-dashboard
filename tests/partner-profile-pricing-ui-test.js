const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

const root = path.resolve(__dirname, '..');
const page = fs.readFileSync(path.join(root, 'partner-profile/index.php'), 'utf8');
const script = fs.readFileSync(path.join(root, 'partner-profile.js'), 'utf8');

assert.match(page, /data-partner-discount-toggle[\s\S]*data-partner-discount-percent/, 'Partner profiles must expose a discount toggle and percentage input.');
assert.match(page, /data-toggle-all-visible>Allow all</, 'The SKU list must expose the board\'s Allow all action.');
assert.match(script, /toggleAllVisibleButton\.textContent = allInViewSelected \? 'Clear all' : 'Allow all'/, 'Allow all must become Clear all when every shown SKU is allowed.');
assert.match(page, /data-partner-bulk-price[\s\S]*data-apply-bulk-price/, 'The bulk editor must expose a price input and apply action.');
assert.match(script, /const displayedSkuCodes = \(\) =>[\s\S]*skuList\.querySelectorAll\('\[data-toggle-sku\]'\)/, 'The bulk editor must derive its scope from SKU rows actually rendered in the current view.');
assert.match(script, /const toggleAllVisible = \(\) =>[\s\S]*displayedSkuCodes\(\)[\s\S]*skuCodes\.every/, 'Toggle All must operate only on displayed SKU rows.');
assert.match(script, /const applyBulkPrice = \(\) =>[\s\S]*displayedSkuCodes\(\)\.filter\(\(skuCode\) => selected\.has\(skuCode\)\)[\s\S]*skuCodes\.forEach[\s\S]*state\.pricing\[skuCode\] = price/, 'Bulk pricing must update only selected SKU rows displayed in the current view.');
assert.match(script, /discount_enabled: state\.discount\.enabled[\s\S]*discount_percent: state\.discount\.percent/, 'Saved profiles must include the discount rule.');
assert.match(page, /name="billing_period_type" value="calendar_week"[\s\S]*Weekly \(Mon–Sun\)[\s\S]*value="calendar_month"[\s\S]*Calendar month/, 'Partner profiles must expose both supported billing-period choices.');
assert.match(script, /billing_period_type\.value = partner\.billing_period_type === 'calendar_month' \? 'calendar_month' : 'calendar_week'/, 'Existing and unset profiles must render Calendar Week by default.');
assert.match(script, /billing_period_type: formData\.get\('billing_period_type'\)/, 'Saving a profile must send the selected billing period.');

console.log('partner-profile-pricing-ui-test: ok');
