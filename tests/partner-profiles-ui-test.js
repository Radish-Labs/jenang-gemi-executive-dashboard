const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const page = fs.readFileSync(path.join(root, 'partner-profiles/index.php'), 'utf8');
const script = fs.readFileSync(path.join(root, 'partner-profiles.js'), 'utf8');
const styles = fs.readFileSync(path.join(root, 'partner-access.css'), 'utf8');

assert.doesNotMatch(page, /partner-directory-metrics/, 'Summary metric cards should not be rendered.');
assert.doesNotMatch(page, /<span class="admin-chip">Partner Profiles<\/span>/, 'The duplicate header chip should be removed.');
assert.match(page, /partner-add-button[\s\S]*?<svg/, 'Add Partner should include its profile-plus icon.');

// 4.0 board: Partner, Code, Class, Billing, SKUs, Balance, Last order and an Open button to the profile.
assert.match(page, /data-sort="skus">SKUs[\s\S]*data-sort="owed">Balance[\s\S]*data-sort="last">Last order/, 'The directory should show SKUs, Balance and Last order like the board.');
assert.match(script, /class="g-row-btn" href="\.\.\/partner-profile\/\?code=/, 'Open should go to the partner profile.');
assert.match(script, /owes \$\{escapeHtml\(compactMoney\(row\.owed\)\)\}/, 'Unpaid balances should read "owes Rp …".');
assert.match(script, /action=program_summary/, 'Balances and last orders should come from the program summary.');
assert.match(script, /const PAGE_SIZE = 9;/, 'The directory should page nine partners at a time.');
assert.match(script, /data-partner-sales-url="\.\.\/partner-sales\/\?code=/, 'Partner rows should open their sales breakdown.');
assert.match(script, /prefillFromPartner[\s\S]*selected_skus[\s\S]*pricing/, 'Copy as new should prefill Add partner from the source partner.');

assert.match(styles, /partner-primary-text/, 'White primary surfaces should use their contrasting theme text token.');
assert.match(styles, /partner-directory-icon-btn[\s\S]*border: 0;[\s\S]*background: transparent;/, 'Row actions should be bare icons without pills or cards.');

console.log('Partner Profiles UI tests passed.');
