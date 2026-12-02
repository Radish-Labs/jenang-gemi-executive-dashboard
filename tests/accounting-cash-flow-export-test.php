<?php
declare(strict_types=1);

// php tests/accounting-cash-flow-export-test.php
// Cash Flow "Export CSV": every movement in the month that matches the page's filters.

require dirname(__DIR__) . '/accounting-bootstrap.php';

function cash_flow_export_expect(mixed $expected, mixed $actual, string $message): void
{
    if ($expected === $actual) {
        return;
    }
    fwrite(STDERR, $message . PHP_EOL);
    fwrite(STDERR, 'Expected: ' . var_export($expected, true) . PHP_EOL);
    fwrite(STDERR, 'Actual: ' . var_export($actual, true) . PHP_EOL);
    exit(1);
}

$movement = static fn (string $id, string $flow, string $transaction, string $category, int $amount, array $extra = []): array => $extra + [
    'id' => $id, 'date' => '2026-11-' . substr('0' . (strlen($id) + 10), -2), 'flow' => $flow, 'transaction' => $transaction,
    'category' => $category, 'source_label' => $flow === 'income' ? 'Wallet withdrawal' : 'Daily entry',
    'counterparty' => '', 'account' => 'BCA operational', 'reference' => 'REF-' . $id, 'notes' => '', 'receipt_url' => '', 'amount' => $amount,
];
$transactions = [
    $movement('1', 'cost', 'Gaji November', 'Salaries', 21600000, ['notes' => '6 employees', 'receipt_url' => 'https://example.test/slip.pdf']),
    $movement('2', 'income', 'TikTok withdrawal', 'Marketplace', 9800000),
    $movement('3', 'income', 'ACME Store payment', 'Partners', 8400000, ['counterparty' => 'ACME Store']),
    $movement('4', 'cost', '=HYPERLINK("http://evil.test")', 'Meta ads', 5000000, ['notes' => '+62 812', 'reference' => '@ref']),
];
// 250 more cost rows: an export is not limited to what fits on screen.
for ($index = 0; $index < 250; $index++) {
    $transactions[] = $movement('x' . $index, 'cost', 'Courier pickup ' . $index, 'Shipping', 10000 + $index);
}
$report = ['month' => '2026-11', 'transactions' => $transactions];

$all = jg_accounting_cash_flow_csv_rows($report);
cash_flow_export_expect(['Date', 'Flow', 'Transaction', 'Counterparty', 'Category', 'Source', 'Account', 'Reference', 'Notes', 'Receipt', 'Amount'], $all[0], 'The CSV must start with its header.');
cash_flow_export_expect(255, count($all), 'Every movement in the month must be exported, not only the visible rows.');
cash_flow_export_expect(['Money out', 'Gaji November', 'Salaries', '6 employees', 'https://example.test/slip.pdf', 21600000], [$all[1][1], $all[1][2], $all[1][4], $all[1][8], $all[1][9], $all[1][10]], 'Rows must carry the direction, category, notes, receipt and the whole-rupiah amount.');

$income = jg_accounting_cash_flow_csv_rows($report, 'income');
cash_flow_export_expect(3, count($income), 'The income filter must export income only.');
cash_flow_export_expect(['Money in', 'Money in'], [$income[1][1], $income[2][1]], 'Income rows are labelled money in.');
cash_flow_export_expect(253, count(jg_accounting_cash_flow_csv_rows($report, 'cost')), 'The cost filter must export every cost.');
cash_flow_export_expect(255, count(jg_accounting_cash_flow_csv_rows($report, 'nonsense')), 'An unknown flow falls back to every movement.');

$search = jg_accounting_cash_flow_csv_rows($report, 'all', '  acme ');
cash_flow_export_expect(2, count($search), 'Search must match the counterparty, case-insensitively, like the page.');
cash_flow_export_expect('ACME Store payment', $search[1][2], 'The matching movement must be exported.');
cash_flow_export_expect(2, count(jg_accounting_cash_flow_csv_rows($report, 'income', 'REF-2')), 'Search must match references.');
cash_flow_export_expect(1, count(jg_accounting_cash_flow_csv_rows($report, 'cost', 'acme')), 'Flow and search filters combine (header only).');
cash_flow_export_expect(251, count(jg_accounting_cash_flow_csv_rows($report, 'cost', 'shipping')), 'Search must match categories.');

$unsafe = jg_accounting_cash_flow_csv_rows($report, 'all', 'meta ads')[1];
cash_flow_export_expect("'=HYPERLINK(\"http://evil.test\")", $unsafe[2], 'Cells a spreadsheet would run as a formula must be neutralised.');
cash_flow_export_expect("'+62 812", $unsafe[8], 'Leading plus signs in text must be neutralised.');
cash_flow_export_expect("'@ref", $unsafe[7], 'Leading at signs in text must be neutralised.');
cash_flow_export_expect(5000000, $unsafe[10], 'Amounts stay numbers.');

cash_flow_export_expect(1, count(jg_accounting_cash_flow_csv_rows(['transactions' => []])), 'An empty month exports the header only.');

echo "accounting-cash-flow-export-test: ok\n";
