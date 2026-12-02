// Revenue by month: the solid line is what came in, the dotted line is what the current month is
// on pace for, and the dotted line starts from the last full month's actual point.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(path.resolve(__dirname, '..', 'admin.js'), 'utf8');
const start = source.indexOf('const lineChartGeometry = ');
const end = source.indexOf('const strokeSegments = ', start);
assert(start >= 0 && end > start, 'lineChartGeometry must stay a separate, testable helper in admin.js.');
const { lineChartGeometry } = new Function(`${source.slice(start, end)}\nreturn { lineChartGeometry };`)();

const box = { width: 1000, height: 300, padding: { top: 14, right: 16, bottom: 28, left: 64 }, maxValue: 4e9 };
const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const rows = months.map((label, index) => ({ label, revenue: 1.5e9 + index * 5e7 }));
// December is in progress: 2 days of revenue so far, on pace for 2.1B.
rows[11] = { label: 'Dec', revenue: 1.4e8, projection: { revenue: 2.1e9 } };

const geometry = lineChartGeometry(rows, 'revenue', box);

assert.equal(geometry.actual.filter(Boolean).length, 11, 'The solid line covers the eleven full months only.');
assert(!geometry.actual.some((point) => point && point.index === 11), 'The partial month is never drawn as a solid point (no false drop).');
assert(geometry.projection, 'The current month has an on-pace point.');
assert.equal(geometry.projection.index, 11, 'The on-pace point sits on the current month.');
assert.equal(geometry.projection.value, 2.1e9, 'The on-pace point uses the projected value.');
assert.equal(geometry.projection.actual, 1.4e8, 'The month-so-far value is kept for the tooltip.');
assert(geometry.projection.from, 'The dotted line has a starting point.');
assert.equal(geometry.projection.from.index, 10, 'The dotted line starts at the last full month (November).');
const november = geometry.actual.find((point) => point && point.index === 10);
assert.equal(geometry.projection.from.x, november.x, 'The dotted line joins the solid line exactly at November (x).');
assert.equal(geometry.projection.from.y, november.y, 'The dotted line joins the solid line exactly at November (y).');

// Missing months before the current one: the dotted line reaches back to the latest full month with data.
const gappy = rows.map((row, index) => (index === 10 ? { label: row.label, revenue: null } : row));
const gappyGeometry = lineChartGeometry(gappy, 'revenue', box);
assert.equal(gappyGeometry.projection.from.index, 9, 'With November missing, the dotted line starts at October.');

// January in progress: there is no earlier month in the year, so there is nothing to join.
const january = [{ label: 'Jan', revenue: 4e7, projection: { revenue: 1.6e9 } }];
const januaryGeometry = lineChartGeometry(january, 'revenue', box);
assert.equal(januaryGeometry.projection.from, null, 'A year that starts in progress shows the on-pace point alone.');

console.log('overview projection join: ok');
