const fs = require('fs');
const path = require('path');

const root = path.resolve(__dirname, '..');
const accountingHtml = fs.readFileSync(path.join(root, 'profit-loss', 'index.php'), 'utf8');
const accountingScript = fs.readFileSync(path.join(root, 'profit-loss', 'accounting.js'), 'utf8');
const page = fs.readFileSync(path.join(root, 'cash-flow', 'index.php'), 'utf8');
const script = fs.readFileSync(path.join(root, 'cash-flow', 'cash-flow.js'), 'utf8');
const css = fs.readFileSync(path.join(root, 'admin.css'), 'utf8');
const api = fs.readFileSync(path.join(root, 'api', 'accounting', 'index.php'), 'utf8');

const expect = (condition, message) => {
  if (condition) return;
  process.stderr.write(`${message}\n`);
  process.exit(1);
};

expect(accountingHtml.includes('data-accounting-cash-flow-link'), 'Accounting must show a clickable cash-flow chart at the bottom of the page.');
expect(accountingHtml.includes('Money in') && accountingHtml.includes('Money out') && accountingHtml.includes('last 8 weeks') && accountingScript.includes('buildFlowWeeks'), 'The Accounting preview must show both sides of cash flow for the last 8 weeks.');
expect(accountingScript.includes("buildUrl('cash_flow'"), 'The Accounting preview must use the canonical cash-flow report.');
expect(accountingScript.includes('../cash-flow/?month='), 'The Accounting chart must open the full breakdown for the selected month.');
expect(page.includes('data-cash-flow-month') && script.includes('monthNames[month - 1]} ${year}') && script.includes('for (let index = last.year * 12 + last.month - 1; index >= 2024 * 12'), 'Cash Flow must offer one month picker ("November 2026") covering every month back to 2024.');
expect(page.includes('data-cash-flow-chart-axis'), 'The cash-flow chart must expose a readable value scale.');
expect(page.includes('Every confirmed movement') && script.includes('PAGE_SIZE') && page.includes('data-cash-flow-page-text'), 'Cash Flow must provide a comprehensive, paged transaction breakdown.');
expect(page.includes('data-cash-flow-filter') && page.includes('data-cash-flow-search'), 'The comprehensive ledger must be easy to filter and search.');
expect(script.includes('state.report?.transactions') && script.includes('row.category') && script.includes('row.reference'), 'The ledger must expose transaction, category, and reference details.');
expect(script.includes("['http:', 'https:'].includes(receiptUrl.protocol)"), 'Cash-flow receipt links must reject unsafe URL protocols.');
expect(api.includes("$action === 'cash_flow'") && api.includes('jg_accounting_cash_flow_report'), 'The Accounting API must expose the actual-payment cash-flow report.');
expect(css.includes('.cash-flow-chart') && css.includes('.cash-flow-table'), 'The daily chart and full cash-flow breakdown must be styled.');
expect(css.includes("color-scheme: light") && css.includes('--cash-flow-income: #087a58') && css.includes('--cash-flow-cost: #c03a41'), 'Cash Flow light mode must use accessible native controls and legible semantic income/cost colors.');
expect(css.includes('@media (max-width: 680px)') && css.includes('.cash-flow-kpis'), 'The Cash Flow page must adapt for mobile screens.');

process.stdout.write('accounting-cash-flow-ui-test: ok\n');
