<?php
declare(strict_types=1);

// php tests/accounting-category-year-totals-test.php
// Expense categories "This year": posted Accounting entries per category for one reporting year.

require dirname(__DIR__) . '/accounting-bootstrap.php';

function year_totals_expect(mixed $expected, mixed $actual, string $message): void
{
    if ($expected === $actual) {
        return;
    }
    fwrite(STDERR, $message . PHP_EOL);
    fwrite(STDERR, 'Expected: ' . var_export($expected, true) . PHP_EOL);
    fwrite(STDERR, 'Actual: ' . var_export($actual, true) . PHP_EOL);
    exit(1);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE accounting_categories (id INTEGER PRIMARY KEY, parent_id INTEGER NULL, name TEXT, type TEXT, flow TEXT, category_key TEXT, is_active INTEGER DEFAULT 1)');
$pdo->exec('CREATE TABLE accounting_pnl_category_settings (category_id INTEGER PRIMARY KEY, include_in_net_profit INTEGER NOT NULL, pnl_bucket TEXT NOT NULL, updated_at TEXT)');
$pdo->exec('CREATE TABLE accounting_transactions (
    id INTEGER PRIMARY KEY, business_month TEXT, status TEXT, direction TEXT,
    type TEXT, category_id INTEGER NULL, amount REAL, transfer_fee_amount REAL
)');
$pdo->exec('CREATE TABLE accounting_bills (id INTEGER PRIMARY KEY, category_id INTEGER NULL)');
$pdo->exec('CREATE TABLE accounting_bill_payments (id INTEGER PRIMARY KEY, bill_id INTEGER, transaction_id INTEGER, amount REAL)');
$pdo->exec('CREATE TABLE accounting_review_queue (id INTEGER PRIMARY KEY, status TEXT)');

$pdo->exec("INSERT INTO accounting_categories (id, parent_id, name, type, flow, category_key) VALUES
    (1, 10, 'Rent', 'operations', 'expense', 'rent'),
    (2, 10, 'Packaging', 'cogs_support', 'expense', 'packaging'),
    (3, 11, 'Owner withdrawal', 'owner', 'expense', 'owner-draw'),
    (4, 12, 'Walk-in sales', 'income', 'income', 'walk-in'),
    (5, 13, 'Internal transfer', 'transfer', 'expense', 'operating-cash'),
    (6, 10, 'Unused', 'operations', 'expense', 'unused'),
    (10, NULL, 'Operations', 'operations', 'expense', 'operations-group'),
    (11, NULL, 'Owner', 'owner', 'expense', 'owner-group'),
    (12, NULL, 'Sales', 'income', 'income', 'sales-group'),
    (13, NULL, 'Cash and bank', 'transfer', 'expense', 'cash-group')");
$pdo->exec("INSERT INTO accounting_transactions VALUES
    (1, '2026-01', 'posted', 'money_out', 'expense', 1, 1000, 0),
    (2, '2026-07', 'posted', 'money_out', 'expense', 1, 1500, 0),
    (3, '2026-07', 'posted', 'money_out', 'adjustment', 1, 200, 0),
    (4, '2026-07', 'void', 'money_out', 'expense', 1, 9999, 0),
    (5, '2026-07', 'draft', 'money_out', 'expense', 1, 8888, 0),
    (6, '2026-07', 'pending_review', 'money_out', 'expense', 1, 7777, 0),
    (7, '2025-12', 'posted', 'money_out', 'expense', 1, 6666, 0),
    (8, '2027-01', 'posted', 'money_out', 'expense', 1, 5555, 0),
    (9, '2026-03', 'posted', 'money_out', 'owner_draw', 3, 4000, 0),
    (10, '2026-03', 'posted', 'money_in', 'manual_income', 4, 2500, 0),
    (11, '2026-04', 'posted', 'money_in', 'manual_income', 4, 500, 0),
    (12, '2026-05', 'posted', 'internal_transfer', 'transfer', 5, 30000, 50),
    (13, '2026-05', 'posted', 'money_out', 'bill_payment', 2, 900, 0),
    (14, '2026-06', 'posted', 'money_out', 'bill_payment', NULL, 400, 0),
    (15, '2026-06', 'void', 'money_out', 'bill_payment', NULL, 300, 0)");
// One payment (13) split across two packaging bills; payment 14 pays a rent bill; voided payment 15 is ignored.
$pdo->exec('INSERT INTO accounting_bills VALUES (1, 2), (2, 2), (3, 1), (4, 1)');
$pdo->exec('INSERT INTO accounting_bill_payments VALUES (1, 1, 13, 600), (2, 2, 13, 300), (3, 3, 14, 400), (4, 4, 15, 300)');

$result = jg_accounting_category_year_totals($pdo, 2026);
year_totals_expect(2026, $result['year'], 'The reporting year must be echoed.');
year_totals_expect('posted_accounting_entries_by_business_month', $result['basis'], 'The basis must be disclosed.');
$totals = array_column($result['totals'], null, 'category_id');

// Rent: 1000 + 1500 + 200 posted in 2026, plus the 400 bill payment; void, draft, pending, 2025 and 2027 rows are excluded.
year_totals_expect(['category_id' => 1, 'amount' => 3100, 'entry_count' => 4, 'pnl_amount' => 3100], $totals[1], 'Rent must total its posted 2026 expenses and bill payments.');
// Packaging is paid only through bills: the split payment counts once per allocation, never as the payment row itself.
year_totals_expect(['category_id' => 2, 'amount' => 900, 'entry_count' => 2, 'pnl_amount' => 900], $totals[2], 'Bill payments must count through their allocations, once.');
// Owner draws are posted money out for the category, but Profit & Loss does not count them.
year_totals_expect(['category_id' => 3, 'amount' => 4000, 'entry_count' => 1, 'pnl_amount' => 0], $totals[3], 'Owner draws count for the category but not for P&L.');
// Income categories total the money received.
year_totals_expect(['category_id' => 4, 'amount' => 3000, 'entry_count' => 2, 'pnl_amount' => 0], $totals[4], 'Income categories must total money received.');
// Transfers between own accounts are reported for their category.
year_totals_expect(['category_id' => 5, 'amount' => 30000, 'entry_count' => 1, 'pnl_amount' => 0], $totals[5], 'Transfers must count for the transfer category.');
year_totals_expect(false, isset($totals[6]), 'Categories without posted entries are omitted, never reported with invented values.');
year_totals_expect(false, isset($totals[0]), 'Uncategorized rows must not appear as a category.');

// Other years only see their own entries.
$previous = array_column(jg_accounting_category_year_totals($pdo, 2025)['totals'], null, 'category_id');
year_totals_expect(6666, $previous[1]['amount'] ?? null, 'Each year must only total its own business months.');

// pnl_amount is exactly what Profit & Loss counts for the same year.
$summary = jg_accounting_pnl_summary($pdo, 2026);
foreach ($summary['category_settings'] as $setting) {
    $id = (int) $setting['category_id'];
    year_totals_expect((int) $setting['year_total'], (int) ($totals[$id]['pnl_amount'] ?? 0), 'P&L amount for category ' . $id . ' must match the P&L summary.');
}

echo "accounting-category-year-totals-test: ok\n";
