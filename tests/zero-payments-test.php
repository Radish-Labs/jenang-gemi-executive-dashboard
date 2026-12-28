<?php
declare(strict_types=1);

// The money of online payments: who holds it, what arrived, what it cost, and that nothing is counted twice.
// Runs on a small database in memory, with made-up orders.

require dirname(__DIR__) . '/zero-payments-bootstrap.php';
require dirname(__DIR__) . '/accounting-export.php';

putenv('JG_ZERO_TEST_PAYMENTS_COUNT=false');
putenv('JG_ZERO_PAYMENT_HELD_BY=EZkart');

function same(mixed $expected, mixed $actual, string $message): void
{
    if ($expected === $actual) return;
    fwrite(STDERR, $message . PHP_EOL . 'Expected: ' . var_export($expected, true) . PHP_EOL . 'Actual: ' . var_export($actual, true) . PHP_EOL);
    exit(1);
}

/** Runs something that must be refused, and gives back the refusal. */
function refused(callable $work, string $field, string $message): JGZeroPaymentsRefused
{
    try {
        $work();
    } catch (JGZeroPaymentsRefused $refusal) {
        same($field, $refusal->field, $message);
        return $refusal;
    }
    fwrite(STDERR, $message . ' (it was not refused)' . PHP_EOL);
    exit(1);
}

// ------------------------------------------------------------------------------------------------------ sharing the fee

same(['a' => 34, 'b' => 33, 'c' => 33], jg_zero_payments_split(100, ['a' => 50000, 'b' => 50000, 'c' => 50000]), 'The rupiah that is left must go to one payment.');
same(['small' => 0, 'large' => 1], jg_zero_payments_split(1, ['small' => 1, 'large' => 999999]), 'One rupiah must go to the largest remainder.');
same([0, 0, 0], jg_zero_payments_split(0, [10, 20, 30]), 'No fee means no fee for every payment.');
mt_srand(20260315);
for ($round = 0; $round < 3000; $round++) {
    $sizes = [];
    for ($count = mt_rand(1, 60); $count > 0; $count--) $sizes[] = mt_rand(1, 25_000_000);
    $amount = mt_rand(0, intdiv(array_sum($sizes), mt_rand(1, 40)));
    $shares = jg_zero_payments_split($amount, $sizes);
    same($amount, array_sum($shares), 'The shares must add up to exactly the fee.');
    foreach ($shares as $index => $share) {
        $exact = $amount * $sizes[$index] / array_sum($sizes);
        if ($share < floor($exact) || $share > ceil($exact)) same($exact, $share, 'A share must never be more than one rupiah away from its exact part.');
    }
}

// ------------------------------------------------------------------------------------------------------ the small world

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->sqliteCreateFunction('UTC_TIMESTAMP', static fn (): string => gmdate('Y-m-d H:i:s'));
foreach ([
    'accounting_accounts (id INTEGER PRIMARY KEY, account_key TEXT UNIQUE, name TEXT, type TEXT, platform TEXT, brand TEXT, opening_balance REAL DEFAULT 0,
        current_balance_manual REAL NULL, is_spendable INTEGER, balance_class TEXT, can_pay INTEGER, can_receive INTEGER, receives_automatic INTEGER,
        is_active INTEGER, sort_order INTEGER, created_at TEXT)',
    'accounting_categories (id INTEGER PRIMARY KEY, category_key TEXT, name TEXT, type TEXT, parent_id INTEGER NULL)',
    'accounting_pnl_category_settings (category_id INTEGER PRIMARY KEY, include_in_net_profit INTEGER, pnl_bucket TEXT, updated_at TEXT)',
    'accounting_counterparties (id INTEGER PRIMARY KEY, counterparty_key TEXT, name TEXT, type TEXT, is_active INTEGER, created_at TEXT)',
    'accounting_transactions (id INTEGER PRIMARY KEY, transaction_key TEXT UNIQUE, transaction_date TEXT, business_month TEXT, type TEXT, direction TEXT,
        status TEXT, account_id INTEGER NULL, to_account_id INTEGER NULL, counterparty_id INTEGER NULL, category_id INTEGER NULL, bill_id INTEGER NULL,
        brand TEXT, channel TEXT, amount INTEGER, transfer_fee_amount INTEGER DEFAULT 0, currency TEXT, payment_method TEXT, reference_no TEXT,
        invoice_no TEXT, order_no TEXT, receipt_url TEXT, receipt_status TEXT, description TEXT, notes TEXT, review_status TEXT, review_reason TEXT,
        created_by INTEGER NULL, created_at TEXT, voided_at TEXT NULL, void_reason TEXT NULL)',
    'accounting_audit_log (id INTEGER PRIMARY KEY, entity_type TEXT, entity_id INTEGER, action TEXT, old_value_json TEXT, new_value_json TEXT, created_by INTEGER, created_at TEXT)',
    'accounting_review_queue (id INTEGER PRIMARY KEY, entity_type TEXT, entity_id INTEGER, issue_key TEXT, status TEXT, resolved_at TEXT NULL,
        UNIQUE (entity_type, entity_id, issue_key, status))',
    'website_orders (id INTEGER PRIMARY KEY, platform TEXT, order_id TEXT, status TEXT, customer_name TEXT, customer_address TEXT, customer_phone TEXT, gross_revenue REAL, net_revenue REAL,
        paid_at TEXT NULL, created_at TEXT)',
    'website_order_dismissals (id INTEGER PRIMARY KEY, order_id TEXT)',
    'store_ops_walkin_invoices (invoice_number TEXT, invoice_type TEXT, customer_name TEXT, payment_method TEXT, total REAL, analytics_visible INTEGER, created_by TEXT, created_at TEXT)',
    'zero_commerce_orders (id INTEGER PRIMARY KEY, website_order_id INTEGER, courier_name TEXT DEFAULT "", courier_service_name TEXT DEFAULT "",
        payment_total REAL, payment_status TEXT DEFAULT "PENDING", payment_provider TEXT DEFAULT "", payment_mode TEXT DEFAULT "", payment_held_by TEXT DEFAULT "",
        payment_channel TEXT DEFAULT "", payment_fee REAL NULL, payment_transfer_id INTEGER NULL, paid_at TEXT NULL, biteship_order_id TEXT DEFAULT "",
        biteship_status TEXT DEFAULT "", shipment_error TEXT DEFAULT "", updated_at TEXT)',
    'zero_payment_attempts (id INTEGER PRIMARY KEY, order_id TEXT, provider TEXT, mode TEXT, invoice_number TEXT, amount REAL, held_by TEXT, state TEXT,
        channel TEXT DEFAULT "", expires_at TEXT NULL, created_at TEXT, updated_at TEXT NULL)',
    'zero_payment_events (id INTEGER PRIMARY KEY, provider TEXT, invoice_number TEXT, order_id TEXT, status TEXT, amount REAL, outcome TEXT,
        needs_attention INTEGER, payload_json TEXT DEFAULT "", received_at TEXT, resolved_at TEXT NULL, resolved_note TEXT DEFAULT "")',
    'zero_payment_transfers (id INTEGER PRIMARY KEY, transfer_key TEXT UNIQUE, held_by TEXT, received_on TEXT, bank_account_key TEXT, gross REAL, provider_fee REAL,
        other_deduction REAL, other_reason TEXT, amount_received REAL, reference TEXT, note TEXT, orders_json TEXT, fee_transaction_id INTEGER NULL,
        state TEXT DEFAULT "posted", created_at TEXT, voided_at TEXT NULL, void_reason TEXT DEFAULT "")',
] as $table) {
    $pdo->exec('CREATE TABLE ' . $table);
}
$pdo->exec("INSERT INTO accounting_accounts VALUES
    (1, 'bca-main', 'BCA Main', 'bank', '', '', 1000000, NULL, 1, 'bank', 1, 1, 1, 1, 10, '2026-01-01 00:00:00'),
    (2, 'cash-office', 'Cash Office', 'cash', '', '', 0, 50000, 1, 'cash', 1, 1, 0, 1, 20, '2026-01-01 00:00:00'),
    (3, 'bca-closed', 'Closed account', 'bank', '', '', 0, NULL, 1, 'bank', 1, 1, 0, 0, 30, '2026-01-01 00:00:00')");
$pdo->exec("INSERT INTO accounting_categories VALUES (1, 'refund-paid', 'Refund paid', 'income', NULL), (2, 'payment-fees', 'Payment fees', 'operations', NULL)");

/** An order that a customer paid. $heldBy '' = the way it was before online payments had a holder. */
$order = static function (string $id, int $goods, int $shipping, string $paidAt, string $heldBy = 'EZkart', string $mode = 'production', string $channel = 'VIRTUAL_ACCOUNT_BCA') use ($pdo): void {
    $pdo->prepare('INSERT INTO website_orders (platform, order_id, status, customer_name, gross_revenue, net_revenue, paid_at, created_at) VALUES ("zero_website", ?, "PAID", "Contoh Pembeli", ?, ?, ?, ?)')
        ->execute([$id, $goods, $goods, $paidAt, $paidAt]);
    $pdo->prepare('INSERT INTO zero_commerce_orders (website_order_id, payment_total, payment_status, payment_provider, payment_mode, payment_held_by, payment_channel, paid_at, biteship_order_id)
        VALUES (?, ?, "PAID", ?, ?, ?, ?, ?, "TEST-1")')
        ->execute([$pdo->lastInsertId(), $goods + $shipping, $heldBy === '' ? '' : 'doku', $heldBy === '' ? '' : $mode, $heldBy, $heldBy === '' ? '' : $channel, $paidAt]);
};
$refund = static function (int $amount, string $orderNo, string $date, int $accountId) use ($pdo): int {
    $pdo->prepare('INSERT INTO accounting_transactions (transaction_key, transaction_date, business_month, type, direction, status, account_id, category_id, amount, transfer_fee_amount, order_no, created_at)
        VALUES (?, ?, ?, "refund", "money_out", "posted", ?, 1, ?, 0, ?, ?)')->execute(['refund-' . bin2hex(random_bytes(4)), $date, substr($date, 0, 7), $accountId, $amount, $orderNo, $date . ' 03:00:00']);
    return (int) $pdo->lastInsertId();
};
/** Everything the books say about March 2026. */
$books = static function () use ($pdo): array {
    $history = jg_accounting_cash_history($pdo)['summary'];
    $records = jg_accounting_website_cash_records($pdo, ['month' => '2026-03', 'start_at' => '2026-02-28 17:00:00', 'end_at' => '2026-03-31 17:00:00']);
    $march = jg_accounting_pnl_summary($pdo, 2026)['months'][2];
    $holder = jg_zero_payments_balance($pdo)[0];
    return [
        'bank' => $history['bank_balance'], 'cash' => $history['cash_available'], 'website_in' => array_sum(array_column($records, 'usable_cash_amount')),
        'fees' => $march['fees'], 'expenses' => $march['operating_expenses'], 'refunds' => $march['manual_refunds'],
        'there' => $holder['still_there'], 'payments' => $holder['payments'], 'oldest' => $holder['oldest_day'],
    ];
};
$transfer = static fn (array $change = []): array => $change + [
    'transfer_key' => 'march-transfer-0001', 'held_by' => 'EZkart', 'received_on' => '2026-03-14', 'bank_account_key' => 'bca-main',
    'order_ids' => ['ZEROWEB-20260310-AAA', 'ZEROWEB-20260312-BBB'], 'amount_received' => '550.123', 'provider_fee' => 'Rp 8.877',
    'other_deduction' => '2000', 'other_reason' => 'Bank transfer fee', 'reference' => 'TRF-1',
];

// ------------------------------------------------------------------------------------------------- before the transfer

$order('ZEROWEB-20260301-OLD', 100000, 15000, '2026-03-01 03:00:00', '');
$records = jg_accounting_website_cash_records($pdo);
same(1, count($records), 'An order from before online payments must stay one cash record.');
same(
    ['website_order:zero_website:ZEROWEB-20260301-OLD', 'website_payment', 'website_orders', 100000, 'zero_website', '2026-03-01 03:00:00'],
    [$records[0]['source_key'], $records[0]['source_type'], $records[0]['source_table'], $records[0]['usable_cash_amount'], $records[0]['account_key'], $records[0]['occurred_at']],
    'An order without a holder must count exactly as before: its goods, on the day it was paid.'
);
same([], jg_zero_payments_balance($pdo), 'Nobody holds the money of an old order.');

$order('ZEROWEB-20260310-AAA', 200000, 20000, '2026-03-10 02:05:00');
$order('ZEROWEB-20260312-BBB', 330000, 11000, '2026-03-12 13:05:00', 'EZkart', 'production', 'QRIS');
$order('ZEROWEB-20260313-TST', 900000, 0, '2026-03-13 02:00:00', 'EZkart', 'sandbox');
$before = $books();
same(
    ['bank' => 1100000, 'cash' => 50000, 'website_in' => 100000, 'fees' => 0, 'expenses' => 0, 'refunds' => 0, 'there' => 561000, 'payments' => 2, 'oldest' => '2026-03-10'],
    $before,
    'Money that is still with EZkart must not be in the bank, and a test payment must not be anywhere.'
);

// ----------------------------------------------------------------------------------------- transfers that are not right

$wrong = refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer(['amount_received' => '550.000'])), 'amount_received', 'A transfer that does not add up must be refused.');
same([-123, 550123, 561000], [$wrong->details['difference'], $wrong->details['expected'], $wrong->details['gross']], 'The refusal must say how much is missing.');
same(true, str_contains($wrong->getMessage(), 'Rp 123 more than what arrived'), 'The refusal must name the difference in words.');
refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer(['amount_received' => 550124])), 'amount_received', 'One rupiah too much must be refused as well.');
refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer(['amount_received' => '550123,50'])), 'amount_received', 'Half rupiah do not exist here.');
refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer(['provider_fee' => ''])), 'provider_fee', 'An empty fee must be refused, because it is not known to be 0.');
refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer(['provider_fee' => '-100'])), 'provider_fee', 'A fee below 0 must be refused.');
refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer(['other_reason' => ' '])), 'other_reason', 'Other deductions need a reason.');
refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer(['order_ids' => []])), 'order_ids', 'A transfer must cover at least one payment.');
refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer(['received_on' => '2026-03-11'])), 'received_on', 'Money cannot arrive before the customer paid.');
refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer(['received_on' => '2026-02-30'])), 'received_on', 'A day that does not exist must be refused.');
refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer(['received_on' => date('Y-m-d', time() + 3 * 86400)])), 'received_on', 'A day in the future must be refused.');
foreach (['cash-office', 'bca-closed', 'held-by-ezkart', ''] as $account) {
    refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer(['bank_account_key' => $account])), 'bank_account_key', 'Only a bank account in use can receive a transfer.');
}
refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer(['transfer_key' => 'short'])), '', 'A transfer without a proper key must be refused.');
foreach (['ZEROWEB-20260313-TST' => 'test payment', 'ZEROWEB-20260301-OLD' => 'was not paid through EZkart', 'ZEROWEB-20260399-XXX' => 'was not found'] as $id => $reason) {
    $refusal = refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer(['order_ids' => [$id]])), 'order_ids', $id . ' must not be in a transfer.');
    same(true, str_contains($refusal->getMessage(), $reason), 'The refusal must say why: ' . $refusal->getMessage());
}
same([0, 0], [(int) $pdo->query('SELECT COUNT(*) FROM zero_payment_transfers')->fetchColumn(), (int) $pdo->query('SELECT COUNT(*) FROM accounting_transactions')->fetchColumn()], 'A refused transfer must leave nothing behind.');
same($before, $books(), 'A refused transfer must not change the books.');

// ----------------------------------------------------------------------------------------------------- a transfer that fits

$first = jg_zero_payments_record_transfer($pdo, $transfer());
same([false, 561000, 550123, 'booked'], [$first['already_saved'], $first['gross'], $first['amount_received'], $first['fee_booking']], 'The transfer must be saved as it was entered.');
$again = jg_zero_payments_record_transfer($pdo, $transfer());
same([true, $first['id']], [$again['already_saved'], $again['id']], 'A double click must give back the same transfer.');
foreach ([['provider_fee' => 9877, 'amount_received' => 551123], ['received_on' => '2026-03-19'], ['order_ids' => ['ZEROWEB-20260310-AAA']]] as $corrected) {
    $refusal = refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer($corrected)), '', 'A corrected form must not seem saved when only the first try was.');
    same(true, str_contains($refusal->getMessage(), 'already saved once'), 'The refusal must say that the first try was saved: ' . $refusal->getMessage());
}
same(1, (int) $pdo->query('SELECT COUNT(*) FROM zero_payment_transfers')->fetchColumn(), 'A double click must not make a second transfer.');
$booked = $pdo->query('SELECT * FROM accounting_transactions')->fetchAll();
same(1, count($booked), 'The cost must be booked exactly once.');
same(
    ['website-transfer-fee-' . $first['id'], 'expense', 'posted', 10877, 'receivable', 'payment-fees', '2026-03-14'],
    [$booked[0]['transaction_key'], $booked[0]['type'], $booked[0]['status'], (int) $booked[0]['amount'],
        $pdo->query('SELECT type FROM accounting_accounts WHERE id = ' . (int) $booked[0]['account_id'])->fetchColumn(),
        $pdo->query('SELECT category_key FROM accounting_categories WHERE id = ' . (int) $booked[0]['category_id'])->fetchColumn(), $booked[0]['transaction_date']],
    'The cost must be an ordinary expense on the account for money held by others.'
);
$fees = array_map('intval', array_column($pdo->query('SELECT o.order_id, z.payment_fee FROM zero_commerce_orders z JOIN website_orders o ON o.id = z.website_order_id WHERE z.payment_transfer_id = ' . $first['id'])->fetchAll(), 'payment_fee', 'order_id'));
same(['ZEROWEB-20260310-AAA' => 4265, 'ZEROWEB-20260312-BBB' => 6612], $fees, 'Fee and other deductions must be shared by size and add up to 10.877.');
$after = $books();
same(
    ['bank' => 1650123, 'cash' => 50000, 'website_in' => 650123, 'fees' => 10877, 'expenses' => 10877, 'refunds' => 0, 'there' => 0, 'payments' => 0, 'oldest' => null],
    $after,
    'After the transfer the bank has what arrived, and Profit and Loss has the cost once.'
);
$record = array_values(array_filter(jg_accounting_website_cash_records($pdo), static fn (array $row): bool => $row['source_table'] === 'zero_payment_transfers'));
same(
    [1, 'website_transfer:' . $first['id'], 'website_payment', '2026-03-14', '2026-03', 'bca-main', 550123, 10877],
    [count($record), $record[0]['source_key'], $record[0]['source_type'], $record[0]['record_date'], $record[0]['business_month'], $record[0]['account_key'], $record[0]['usable_cash_amount'], $record[0]['kept_back_amount']],
    'The transfer must be one cash record, on the day it arrived, in the account it arrived in.'
);
$bankName = (string) $pdo->query('SELECT name FROM accounting_accounts WHERE account_key = "bca-main"')->fetchColumn();
same([true, $bankName], [$bankName !== '', $record[0]['account_name']], 'Cash flow shows the name of the bank account, not its key.');
foreach ([['2026-03', 1], ['2026-02', 0], ['2026-04', 0]] as [$month, $count]) {
    same($count, count(jg_accounting_website_transfer_cash_records($pdo, ['month' => $month])), 'The transfer must count in its own month only: ' . $month);
}
same(1, count(jg_accounting_website_transfer_cash_records($pdo, ['date_from' => '2026-03-14', 'date_to' => '2026-03-14'])), 'The transfer must count on its own day.');
same(0, count(jg_accounting_website_transfer_cash_records($pdo, ['date_from' => '2026-03-15'])), 'The transfer must not count after its day.');
$twice = refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer([
    'transfer_key' => 'march-transfer-0002', 'order_ids' => ['ZEROWEB-20260312-BBB'], 'amount_received' => 341000, 'provider_fee' => 0, 'other_deduction' => 0,
])), 'order_ids', 'A payment can be in one transfer only.');
same(true, str_contains($twice->getMessage(), 'already in another transfer (number ' . $first['id'] . ')'), 'The refusal must name the other transfer.');

// ---------------------------------------------------------------------------------------------------------------- void

refused(static fn () => jg_zero_payments_void_transfer($pdo, $first['id'], '  '), 'reason', 'A transfer cannot be voided without a reason.');
foreach (['resolved', 'open'] as $status) $pdo->exec('INSERT INTO accounting_review_queue (entity_type, entity_id, issue_key, status) SELECT "transaction", id, "missing_vendor", "' . $status . '" FROM accounting_transactions');
$void = jg_zero_payments_void_transfer($pdo, $first['id'], 'Wrong amount typed');
same(['void', 'Wrong amount typed', 2], [$void['state'], $void['void_reason'], count($void['payments'])], 'A voided transfer must stay readable, with its reason.');
same($before, $books(), 'Voiding must put every number back.');
same(0, (int) $pdo->query('SELECT COUNT(*) FROM zero_commerce_orders WHERE payment_fee IS NOT NULL OR payment_transfer_id IS NOT NULL')->fetchColumn(), 'After voiding, the fee of a payment is unknown again.');
same(['void', 'Transfer ' . $first['id'] . ' of online payments was voided: Wrong amount typed'], array_values($pdo->query('SELECT status, void_reason FROM accounting_transactions')->fetch()), 'The booked cost must be voided, not deleted.');
same(['resolved'], array_column($pdo->query('SELECT status FROM accounting_review_queue')->fetchAll(), 'status'), 'A warning about the booked cost must end with it, also when it came back after it was resolved.');
same(['create', 'void'], array_column($pdo->query('SELECT action FROM accounting_audit_log ORDER BY id')->fetchAll(), 'action'), 'Both steps must be in the change history of Accounting.');
same('Wrong amount typed', jg_zero_payments_void_transfer($pdo, $first['id'], 'Once more')['void_reason'], 'Voiding twice must change nothing.');
refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer()), '', 'A form whose transfer was voided in the meantime must not seem saved.');

// --------------------------------------------------------------------------------------------- refunds paid by the holder

$holding = (int) $pdo->query("SELECT id FROM accounting_accounts WHERE account_key = 'held-by-ezkart'")->fetchColumn();
$refund(41000, 'zeroweb-20260312-bbb ', '2026-03-13', $holding);
same(
    ['there' => 520000, 'refunds' => 41000] + $before,
    ['there' => $books()['there'], 'refunds' => $books()['refunds']] + $books(),
    'A refund paid by EZkart must lower what EZkart owes us, and must not touch the bank.'
);
$open = jg_zero_payments_open($pdo, 'EZkart');
same([[220000, 0], [300000, 41000]], array_map(static fn (array $payment): array => [$payment['amount'], $payment['refunded']], $open['payments']), 'The refund must be taken off its own payment.');
refused(static fn () => jg_zero_payments_record_transfer($pdo, $transfer(['transfer_key' => 'march-transfer-0003'])), 'amount_received', 'The refund must be part of the sum.');
$second = jg_zero_payments_record_transfer($pdo, $transfer(['transfer_key' => 'march-transfer-0003', 'amount_received' => 509123]));
same([520000, 1], [$second['gross'], count($second['refunds'])], 'The transfer must remember the refund it took off.');
same([1609123, 0, 10877, 41000], [$books()['bank'], $books()['there'], $books()['fees'], $books()['refunds']], 'After this transfer nothing is left with EZkart.');

$late = $refund(20000, 'ZEROWEB-20260310-AAA', '2026-03-16', $holding);
same([1609123, -20000, 0], [$books()['bank'], $books()['there'], $books()['payments']], 'A refund after the transfer comes off the next one.');
$order('ZEROWEB-20260320-CCC', 90000, 10000, '2026-03-20 02:00:00');
$choices = jg_zero_payments_transfer_choices($pdo, 'EZkart');
same([1, [$late], ['bca-main']], [count($choices['payments']), array_column($choices['refunds'], 'id'), array_column($choices['banks'], 'key')], 'The form must offer the open payment, the refund, and bank accounts in use.');
$third = jg_zero_payments_record_transfer($pdo, $transfer([
    'transfer_key' => 'march-transfer-0004', 'received_on' => '2026-03-22', 'order_ids' => ['zeroweb-20260320-ccc'], 'refund_ids' => [$late],
    'amount_received' => 78500, 'provider_fee' => 1500, 'other_deduction' => 0, 'other_reason' => 'left over',
]));
same([80000, '', 0], [$third['gross'], $third['other_reason'], $books()['there']], 'The next transfer must take the refund off once.');
same([], jg_zero_payments_open($pdo, 'EZkart')['refunds'], 'A refund that was taken off must not be offered again.');
$pdo->exec('UPDATE accounting_transactions SET status = "void" WHERE id = ' . $late);
same([20000, -20000], [$books()['there'], jg_zero_payments_open($pdo, 'EZkart')['refunds'][0]['open']], 'A refund that is removed later must come back with the next transfer.');
$pdo->exec('UPDATE accounting_transactions SET status = "posted" WHERE id = ' . $late);

// ------------------------------------------------------------------------------------------------- the bookkeeping export

$automatic = array_map(static fn (array $row): array => $row + ['destination_account_id' => 1], jg_accounting_website_cash_records($pdo));
$report = jg_pembukuan_build([
    'period' => jg_pembukuan_period(['month' => '2026-03']),
    'profile' => jg_pembukuan_entity_profile(['accounting_entity_id' => 'entity-1', 'accounting_entity_name' => 'PT Contoh', 'accounting_trade_name' => 'Contoh', 'accounting_currency' => 'IDR', 'application_version' => 'test']),
    'accounts' => array_column($pdo->query('SELECT * FROM accounting_accounts')->fetchAll(), null, 'id'),
    'categories' => array_column($pdo->query('SELECT * FROM accounting_categories')->fetchAll(), null, 'id'),
    'transactions' => $pdo->query('SELECT * FROM accounting_transactions WHERE status = "posted"')->fetchAll(),
    'automatic' => $automatic, 'bills' => [], 'audit' => [],
]);
$journal = [];
foreach ($report['journal'] as $line) {
    $journal[$line['account_code']] = ($journal[$line['account_code']] ?? 0) + (int) $line['debit'] - (int) $line['credit'];
}
ksort($journal);
same('valid', $report['validation']['status'], 'The export must be in balance.');
same(
    ['1110' => 100000 + 509123 + 78500, '1140' => 0, '4100' => -(100000 + 220000 + 341000 + 100000), '4300' => 61000, '6190' => 12377],
    $journal,
    'The export must show the whole sale, the refunds and the fees, and nothing left with EZkart.'
);

// ------------------------------------------------------------------------------------- the account for money held by others

$pdo->exec("UPDATE accounting_accounts SET type = 'bank', balance_class = 'bank', is_spendable = 1, can_receive = 1, is_active = 0 WHERE id = $holding");
$account = jg_zero_payments_holding_account($pdo, 'EZkart');
same(['receivable', 'other', 0, 0, 1], [$account['type'], $account['balance_class'], (int) $account['is_spendable'], (int) $account['can_receive'], (int) $account['is_active']], 'The holding account must never become a bank account.');
same(1, (int) $pdo->query("SELECT COUNT(*) FROM accounting_accounts WHERE account_key LIKE 'held-by-%'")->fetchColumn(), 'There must be one account per holder.');
same($holding, (int) jg_accounting_account_for_role($pdo, $holding, 'pay', 'refund')['id'], 'Money held by others can pay a customer back.');
// Accounting answers a refusal itself and stops, so this runs in a PHP of its own.
$inAccounting = static function (string $call): string {
    $code = 'require ' . var_export(dirname(__DIR__) . '/accounting-bootstrap.php', true) . ';
        $pdo = new PDO("sqlite::memory:", null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec("CREATE TABLE accounting_accounts (id INTEGER, account_key TEXT, name TEXT, type TEXT, balance_class TEXT, can_pay INTEGER, can_receive INTEGER, receives_automatic INTEGER, is_active INTEGER)");
        $pdo->exec("INSERT INTO accounting_accounts VALUES (7, \'held-by-ezkart\', \'Money held by EZkart\', \'receivable\', \'other\', 1, 0, 0, 1)");
        ' . $call . ';
        echo "allowed";';
    return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1');
};
foreach (['expense', 'transfer', 'bill_payment'] as $type) {
    $answer = $inAccounting('jg_accounting_account_for_role($pdo, 7, "pay", ' . var_export($type, true) . ')');
    same(true, str_contains($answer, 'recorded under Online payments'), 'Money held by others must not pay anything but refunds (' . $type . '): ' . $answer);
}
$answer = $inAccounting('jg_accounting_save_account($pdo, ["account_id" => 7, "name" => "Our bank", "balance_class" => "bank", "can_receive" => 1, "receives_automatic" => 1])');
same(true, str_contains($answer, 'cannot become a payment account'), 'Nobody can make a bank account of it, or let automatic deposits land there: ' . $answer);

// ------------------------------------------------------------------------------- needs attention, lists, a test installation

$pdo->exec("INSERT INTO zero_payment_attempts (order_id, provider, mode, invoice_number, amount, held_by, state, expires_at, created_at) VALUES
    ('ZEROWEB-20260324-DDD', 'doku', 'production', 'ZEROWEB-20260324-DDD', 150000, 'EZkart', 'open', '2026-03-24 05:00:00', '2026-03-24 04:00:00'),
    ('ZEROWEB-20260324-EEE', 'doku', 'sandbox', 'ZEROWEB-20260324-EEE', 150000, 'EZkart', 'open', '2026-03-24 05:00:00', '2026-03-24 04:00:00')");
$pdo->exec("INSERT INTO website_orders (platform, order_id, status, customer_name, net_revenue, paid_at, created_at) VALUES
    ('zero_website', 'ZEROWEB-20260324-DDD', 'PENDING_PAYMENT', 'Contoh Pembeli', 150000, NULL, '2026-03-24 04:00:00')");
$pdo->exec("INSERT INTO zero_payment_events (provider, invoice_number, order_id, status, amount, outcome, needs_attention, received_at) VALUES
    ('doku', 'ZEROWEB-20260324-DDD', 'ZEROWEB-20260324-DDD', 'SUCCESS', 140000, 'amount_differs', 1, '2026-03-24 04:10:00'),
    ('doku', 'ZEROWEB-20260324-DDD', 'ZEROWEB-20260324-DDD', 'SUCCESS', 140000, 'amount_differs', 1, '2026-03-24 04:12:00'),
    ('doku', 'ZEROWEB-20260324-ZZZ', 'ZEROWEB-20260324-ZZZ', 'SUCCESS', 99000, 'order_missing', 1, '2026-03-24 04:20:00')");
$pdo->exec("UPDATE zero_commerce_orders SET biteship_order_id = '', shipment_error = 'No answer', courier_name = 'JNE' WHERE website_order_id = (SELECT id FROM website_orders WHERE order_id = 'ZEROWEB-20260320-CCC')");
$pdo->exec("UPDATE website_orders SET status = 'AWAITING_FULFILLMENT_SETUP' WHERE order_id = 'ZEROWEB-20260320-CCC'");
$attention = jg_zero_payments_attention($pdo);
same(['Different amount paid', 'Paid, but the order is gone', 'No courier booked'], array_column($attention, 'title'), 'A repeated message must be one item, and a paid order without a courier must be listed.');
same(true, str_contains($attention[0]['happened'], 'Rp 140.000 for an order of Rp 150.000'), 'A different amount must show both amounts.');
$courierItems = static fn (): array => array_column(array_filter(jg_zero_payments_attention($pdo), static fn (array $item): bool => $item['kind'] === 'courier'), 'order_id');
$pdo->exec("UPDATE website_orders SET status = 'PAID_MANUAL_ERA' WHERE order_id = 'ZEROWEB-20260320-CCC'");
same(['ZEROWEB-20260320-CCC'], $courierItems(), 'While staff send orders themselves, an order that was paid online must still show that its courier is missing.');
$pdo->exec("UPDATE zero_commerce_orders SET payment_status = 'PENDING' WHERE shipment_error = 'No answer'");
same([], $courierItems(), 'An order that was paid another way is sent by staff, so its courier is not missing.');
$pdo->exec("UPDATE zero_commerce_orders SET payment_status = 'PAID' WHERE shipment_error = 'No answer'");
refused(static fn () => jg_zero_payments_sent_another_way($pdo, 'ZEROWEB-20260320-CCC', ' '), 'note', 'Sent another way needs a note.');
refused(static fn () => jg_zero_payments_sent_another_way($pdo, 'ZEROWEB-20260312-BBB', 'By motorbike'), '', 'An order with a courier cannot be sent another way.');
refused(static fn () => jg_zero_payments_sent_another_way($pdo, 'ZEROWEB-20260324-DDD', 'By motorbike'), '', 'An unpaid order cannot be sent another way.');
jg_zero_payments_sent_another_way($pdo, 'ZEROWEB-20260320-CCC', 'By motorbike');
same([], $courierItems(), 'An order that staff sent another way must leave the list.');
try {
    jg_zero_book_courier($pdo, 'ZEROWEB-20260320-CCC');
    same('refused', 'booked', 'An order that was sent another way must not get a courier as well.');
} catch (RuntimeException $error) {
    same('Somebody already sent this order another way.', $error->getMessage(), 'Booking must say why it is refused.');
}
$pdo->exec("UPDATE zero_commerce_orders SET biteship_status = '', shipment_error = 'No answer' WHERE biteship_status = 'sent_another_way'");
$pdo->exec("UPDATE website_orders SET status = 'AWAITING_FULFILLMENT_SETUP' WHERE order_id = 'ZEROWEB-20260320-CCC'");
same(
    'Rp 150.000 arrived at EZkart, but Executive could not mark the order as paid.',
    jg_zero_payments_event_words(['outcome' => 'paid', 'amount' => 150000, 'held_by' => 'EZkart', 'invoice_number' => 'A', 'order_id' => 'A', 'status' => 'SUCCESS'])['happened'],
    'A payment that stopped half way must be named.'
);
refused(static fn () => jg_zero_payments_resolve($pdo, $attention[0]['id'], ' '), 'note', 'Done needs a note.');
jg_zero_payments_resolve($pdo, $attention[0]['id'], 'EZkart paid it back');
same(2, count(jg_zero_payments_attention($pdo)), 'Done must close the message and its repeats.');
$pdo->exec("UPDATE zero_payment_attempts SET state = 'amount_differs' WHERE order_id = 'ZEROWEB-20260324-DDD'");
jg_zero_payments_resolve($pdo, $attention[0]['id'], 'EZkart paid it back');
same('settled', $pdo->query("SELECT state FROM zero_payment_attempts WHERE order_id = 'ZEROWEB-20260324-DDD'")->fetchColumn(), 'After Done, the customer must be able to pay this order again.');
$pdo->exec("UPDATE zero_payment_attempts SET state = 'open' WHERE order_id = 'ZEROWEB-20260324-DDD'");

// Money that goes back to a customer comes off the books only when it was in the books.
$pdo->exec("INSERT INTO zero_payment_events (provider, invoice_number, order_id, status, amount, outcome, needs_attention, received_at) VALUES
    ('doku', 'ZEROWEB-20260310-AAA', 'ZEROWEB-20260310-AAA', 'SUCCESS', 220000, 'paid', 0, '2026-03-10 02:05:00'),
    ('doku', 'ZEROWEB-20260310-AAA', 'ZEROWEB-20260310-AAA', 'REFUNDED', 220000, 'refund_reported', 1, '2026-03-25 02:05:00'),
    ('doku', 'ZEROWEB-20260310-AAA-2', 'ZEROWEB-20260310-AAA', 'REFUNDED', 220000, 'refund_reported', 1, '2026-03-25 02:06:00')");
$toDo = array_column(array_slice(jg_zero_payments_attention($pdo), 1, 2), 'to_do');
same(true, str_starts_with($toDo[0], 'Record it in Accounting'), 'The refund of a counted payment must be recorded.');
same('That payment was never counted here, so there is nothing to record in Accounting.', $toDo[1], 'The refund of a second payment must not be recorded.');
$byHand = ['outcome' => 'refund_reported', 'amount' => 1, 'invoice_number' => 'A', 'order_id' => 'A', 'status' => 'REFUNDED', 'was_counted' => 0, 'order_paid_at' => '2026-03-01 01:00:00', 'online_paid_at' => '2026-03-01 02:00:00'];
foreach ([$byHand, ['was_counted' => 1, 'paid_on_another_page' => 1, 'order_paid_at' => null] + $byHand] as $event) {
    same(true, str_starts_with(jg_zero_payments_event_words($event)['to_do'], 'Did the customer pay twice, and get one payment back? Then there is nothing to record.'), 'When there may be two payments, one of them going back is no refund in the books.');
}
$pdo->exec("DELETE FROM zero_payment_events WHERE order_id = 'ZEROWEB-20260310-AAA'");

// A customer can get the money back in parts. Every part has to be recorded, so every part is an item of its own.
$pdo->exec("INSERT INTO zero_payment_events (provider, invoice_number, order_id, status, amount, outcome, needs_attention, payload_json, received_at) VALUES
    ('doku', 'ZEROWEB-20260310-AAA', 'ZEROWEB-20260310-AAA', 'REFUNDED', 20000, 'refund_reported', 1, '{\"date\":\"2026-03-25T02:00:00Z\"}', '2026-03-25 02:01:00'),
    ('doku', 'ZEROWEB-20260310-AAA', 'ZEROWEB-20260310-AAA', 'REFUNDED', 20000, 'refund_reported', 1, '{\"date\":\"2026-03-25T02:00:00Z\"}', '2026-03-25 02:31:00'),
    ('doku', 'ZEROWEB-20260310-AAA', 'ZEROWEB-20260310-AAA', 'REFUNDED', 30000, 'refund_reported', 1, '{\"date\":\"2026-03-25T03:00:00Z\"}', '2026-03-25 03:01:00'),
    ('doku', 'ZEROWEB-20260310-AAA', 'ZEROWEB-20260310-AAA', 'REFUNDED', 30000, 'refund_reported', 1, '{\"date\":\"2026-03-25T04:00:00Z\"}', '2026-03-25 04:01:00')");
$parts = static fn (): array => array_values(array_filter(jg_zero_payments_attention($pdo), static fn (array $item): bool => $item['order_id'] === 'ZEROWEB-20260310-AAA'));
same(['Rp 20.000', 'Rp 30.000', 'Rp 30.000'], array_map(static fn (array $item): string => substr($item['happened'], 15, 9), $parts()), 'Two parts and one more with the same amount are three items, a repeated message is none.');
jg_zero_payments_resolve($pdo, $parts()[1]['id'], 'Recorded');
same(['Rp 20.000', 'Rp 30.000'], array_map(static fn (array $item): string => substr($item['happened'], 15, 9), $parts()), 'Done must close only the part it was pressed for.');
jg_zero_payments_resolve($pdo, $parts()[0]['id'], 'Recorded');
same(1, count($parts()), 'Done must also close the repeated message.');
$pdo->exec("DELETE FROM zero_payment_events WHERE order_id = 'ZEROWEB-20260310-AAA'");
same(['held' => 0, 'transferred' => 3, 'waiting' => 1, 'refunded' => 0, 'test' => 1], jg_zero_payments_counts($pdo), 'Every payment must be in one list.');
same(['ZEROWEB-20260320-CCC', 'ZEROWEB-20260312-BBB', 'ZEROWEB-20260310-AAA'], array_column(jg_zero_payments_list($pdo, 'transferred')['rows'], 'order_id'), 'Payments must be listed newest first.');
same([1, 41000, 6612], [($found = jg_zero_payments_list($pdo, 'transferred', '-bbb'))['total'], $found['rows'][0]['refunded'], $found['rows'][0]['fee']], 'A search must find an order by a part of its number.');
same(0, jg_zero_payments_list($pdo, 'transferred', '%')['total'], 'A percent sign is a letter, not "everything".');
same(['BCA virtual account', 'QRIS', 'Card', 'OVO', 'Mandiri virtual account', ''], array_map('jg_zero_payments_method', ['VIRTUAL_ACCOUNT_BCA', 'QRIS', 'CREDIT_CARD', 'EMONEY_OVO', 'VIRTUAL_ACCOUNT_BANK_MANDIRI', '']), 'Payment methods must read like words.');

// Paid into our bank and marked by hand, then paid online as well. What the page tells staff to do must lead to the right numbers.
$start = $books();
$order('ZEROWEB-20260326-HND', 100000, 15000, '2026-03-26 03:00:00', '');
$pdo->exec("UPDATE zero_commerce_orders SET payment_provider = 'doku', payment_mode = 'production', payment_held_by = 'EZkart', paid_at = '2026-03-26 09:00:00'
    WHERE website_order_id = (SELECT id FROM website_orders WHERE order_id = 'ZEROWEB-20260326-HND')");
$pdo->exec("INSERT INTO zero_payment_events (provider, invoice_number, order_id, status, amount, outcome, needs_attention, received_at) VALUES
    ('doku', 'ZEROWEB-20260326-HND', 'ZEROWEB-20260326-HND', 'SUCCESS', 115000, 'paid_twice', 1, '2026-03-26 09:00:00')");
$toDo = array_column(jg_zero_payments_attention($pdo), 'to_do', 'order_id')['ZEROWEB-20260326-HND'];
same(true, str_contains($toDo, 'record a transfer of Rp 115.000 for only this order, without a fee'), 'Staff must be told how to put both payments right.');
jg_zero_payments_record_transfer($pdo, $transfer([
    'transfer_key' => 'march-transfer-hand', 'received_on' => '2026-03-26', 'order_ids' => ['ZEROWEB-20260326-HND'], 'amount_received' => 115000, 'provider_fee' => 0, 'other_deduction' => 0,
]));
$end = $books();
same([$start['bank'] + 115000, $start['there'], $start['fees'], $start['refunds']], [$end['bank'], $end['there'], $end['fees'], $end['refunds']], 'One payment is in our bank, and EZkart owes nothing for this order.');

refused(static fn () => jg_zero_payments_void_transfer($pdo, 0, 'No number came along'), '', 'Without a number there is no transfer to void.');

$normal = $books();
putenv('JG_ZERO_TEST_PAYMENTS_COUNT=true');
same(900000, $books()['there'], 'On a test installation, a test payment counts.');
$test = jg_zero_payments_record_transfer($pdo, $transfer([
    'transfer_key' => 'march-transfer-test', 'order_ids' => ['ZEROWEB-20260313-TST'], 'amount_received' => 895000, 'provider_fee' => 5000, 'other_deduction' => 0,
]));
same($normal['bank'] + 895000, $books()['bank'], 'On a test installation, the transfer of a test payment counts.');
putenv('JG_ZERO_TEST_PAYMENTS_COUNT=false');
same([$normal['bank'], 0], [$books()['bank'], $books()['there']], 'Without that setting, money from test payments must be nowhere in the bank.');

echo "zero-payments-test: ok\n";
