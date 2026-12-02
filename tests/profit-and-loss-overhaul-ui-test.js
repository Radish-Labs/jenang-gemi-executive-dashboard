const assert = require('assert');
const fs = require('fs');
const path = require('path');

const root = path.resolve(__dirname, '..');
const page = fs.readFileSync(path.join(root, 'profit-and-loss/index.php'), 'utf8');
const script = fs.readFileSync(path.join(root, 'profit-and-loss/pnl.js'), 'utf8');
const styles = fs.readFileSync(path.join(root, 'profit-and-loss/pnl.css'), 'utf8');
const finance = fs.readFileSync(path.join(root, 'ed4/pages-finance.css'), 'utf8');

// 4.0 board: KPI cards (Revenue, Gross profit, Operating costs, Net profit) lead the page.
assert.match(page, /class="ed-kpis pnl-totals"/, 'The page must lead with the four KPI cards.');
for (const hook of ['data-pnl-revenue-total', 'data-pnl-gross-total', 'data-pnl-cost-total', 'data-pnl-net-profit']) assert.match(page, new RegExp(hook), `The KPI row must keep ${hook}.`);
assert.match(page, /data-pnl-bottom-period/, 'The tab row must keep a live status note for loading and errors.');
assert.match(page, /data-pnl-expense-composition/, 'The statement must show what consumed profit as a donut.');
assert.match(page, /data-pnl-trend/, 'The statement must show net profit by month.');
assert.match(page, /data-pnl-tab="statement"/, 'The statement tab must remain available.');
assert.match(page, /data-pnl-tab="monthly"/, 'Monthly performance must remain available.');
assert.match(page, /data-pnl-tab="allocation"/, 'Profit allocation must remain available.');
assert.match(page, /href="\.\/expense-settings\/"/, 'Expense category management must remain a separate page.');
assert.doesNotMatch(page, /class="pnl-kpis"/, 'The redesign must not restore the top KPI card row.');

assert.match(script, /const setDonutActive/, 'Hovering a donut slice or legend row must highlight it.');
assert.match(script, /const setBarActive/, 'Hovering a month in the bars must show its tooltip.');
assert.match(script, /requestAnimationFrame\(\(\) => box\.querySelectorAll\('\.pnl-donut-slice'\)/, 'Donut slices must grow in rather than appear static.');
assert.match(finance, /@keyframes pnl-grow-y/, 'Net profit bars must grow in.');
assert.match(script, /const setActiveTab/, 'The redesign must provide working panel navigation.');
assert.match(script, /netProfit: revenue - productCosts - packingCosts - opex/, 'The production P&L arithmetic must remain unchanged.');
assert.match(script, /pnl_summary/, 'The existing Accounting P&L summary source must remain connected.');
assert.match(script, /scope=allocation_settings/, 'The existing allocation settings source must remain connected.');

assert.doesNotMatch(styles, /gradient\s*\(/i, 'The redesign must use flat fills without gradients.');
assert.match(styles, /\.is-profit-and-loss[^{]*\{[\s\S]*?--pnl-v2-bg:\s*#000(?:000)?;/, 'Dark mode must use true black.');
assert.match(styles, /:root\[data-admin-theme=['"]light['"]\][\s\S]*?--pnl-v2-bg:/, 'The page must define a complete light theme.');
assert.match(styles, /backdrop-filter:\s*none/, 'The allocation dialog backdrop must not use glass blur.');
assert.match(styles, /@keyframes pnl-v2-segment-in/, 'Composition segments must have an entrance animation.');
assert.match(styles, /@keyframes pnl-v2-bar-in/, 'Ranked expense bars must have an entrance animation.');
assert.match(styles, /@media \(prefers-reduced-motion: reduce\)/, 'Motion must respect reduced-motion preferences.');

console.log('Profit & Loss overhaul UI test passed.');
