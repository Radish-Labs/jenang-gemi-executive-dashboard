const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { pathToFileURL } = require('node:url');

// P&L "vs last year": the statement and KPI cards compare the same months of the previous year.
const root = path.resolve(__dirname, '..');
const page = fs.readFileSync(path.join(root, 'profit-and-loss', 'index.php'), 'utf8');
const script = fs.readFileSync(path.join(root, 'profit-and-loss', 'pnl.js'), 'utf8');

assert.match(page, /data-pnl-compare-heading/, 'The statement must have a column for the change against last year.');
assert.match(page, /data-pnl-compare-note/, 'The statement must say which months it compares with.');
for (const key of ['revenue', 'cost', 'net']) assert.match(page, new RegExp(`data-pnl-yoy="${key}"`), `The ${key} card must show its change against last year.`);
assert.match(script, /action=pnl_summary&year=\$\{previousYear\}/, 'Last year must come from the same Accounting P&L summary.');
assert.match(script, /salesEndpoint\}\?year=\$\{previousYear\}/, 'Last year must come from the same sales summary.');
assert.match(script, /Number\(accounting\?\.year\) === previousYear/, 'A clamped or substituted year must never be shown as last year.');
assert.match(script, /previousYear < 2025/, 'Years before Accounting starts must not be compared.');
assert.match(script, /periodRows\.some\(\(current\) => current\.month === row\.month\)/, 'Only the same months of last year are compared.');

(async () => {
  const { yearOverYear } = await import(pathToFileURL(path.join(root, 'profit-and-loss', 'pnl.js')).href);
  assert.deepEqual(yearOverYear(126.3, 100), { text: '+26.3%', tone: 'good', change: 26.299999999999997 }, 'Revenue growth is good.');
  assert.equal(yearOverYear(90, 100).text, '−10.0%', 'A fall shows a minus sign.');
  assert.equal(yearOverYear(90, 100).tone, 'bad', 'Falling revenue is bad.');
  assert.equal(yearOverYear(-118, -100, { cost: true }).text, '+18.0%', 'Costs compare by size.');
  assert.equal(yearOverYear(-118, -100, { cost: true }).tone, 'bad', 'A growing cost is bad.');
  assert.equal(yearOverYear(-80, -100, { cost: true }).tone, 'good', 'A shrinking cost is good.');
  assert.equal(yearOverYear(50, -100).text, '+150.0%', 'A loss turning into profit is measured against the size of the loss.');
  assert.equal(yearOverYear(50, -100).tone, 'good', 'Moving from loss to profit is good.');
  assert.deepEqual(yearOverYear(5, 0), { text: 'new', tone: 'none', change: null }, 'Nothing last year means no percentage.');
  assert.deepEqual(yearOverYear(0, 0), { text: '—', tone: 'none', change: null }, 'Nothing in either year shows a dash.');
  assert.equal(yearOverYear(100.04, 100).text, '0.0%', 'Tiny changes round to zero.');
  assert.equal(yearOverYear(100.04, 100).tone, 'none', 'A zero change has no colour.');
  console.log('Profit and loss year comparison checks passed.');
})().catch((error) => {
  console.error(error);
  process.exit(1);
});
