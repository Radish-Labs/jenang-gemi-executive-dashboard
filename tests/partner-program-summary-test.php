<?php
declare(strict_types=1);

require dirname(__DIR__) . '/partner-program-summary.php';

function program_expect(mixed $expected, mixed $actual, string $message): void
{
    if ($expected === $actual) return;
    fwrite(STDERR, $message . PHP_EOL);
    fwrite(STDERR, 'Expected: ' . var_export($expected, true) . PHP_EOL);
    fwrite(STDERR, 'Actual: ' . var_export($actual, true) . PHP_EOL);
    exit(1);
}

$now = new DateTimeImmutable('2026-12-02 10:30:00', new DateTimeZone('Asia/Jakarta'));
$profiles = [
    'ACME' => ['code' => 'ACME', 'name' => 'ACME Store', 'partner_class' => 'B', 'billing_period_type' => 'calendar_month'],
    'MGSOLO' => ['code' => 'MGSOLO', 'name' => 'Mitra Gemi Solo', 'partner_class' => 'A', 'billing_period_type' => 'calendar_week'],
    'QUIET' => ['code' => 'QUIET', 'name' => 'Quiet Partner', 'partner_class' => 'A', 'billing_period_type' => 'calendar_week'],
];
$rows = [
    // 30 Nov 18:00 UTC is 1 Dec in Jakarta: counts for December.
    ['id' => 'A-1', 'partner_code' => 'ACME', 'status' => 'COMPLETED', 'order_timestamp' => '2026-11-30 18:00:00', 'revenue_total' => 100000],
    ['id' => 'A-2', 'partner_code' => 'ACME', 'status' => 'COMPLETED', 'order_timestamp' => '2026-11-10 03:00:00', 'revenue_total' => 50000],
    ['id' => 'A-3', 'partner_code' => 'ACME', 'status' => 'CANCELLED', 'order_timestamp' => '2026-12-01 03:00:00', 'revenue_total' => 900000],
    ['id' => 'M-1', 'partner_code' => 'mgsolo', 'status' => 'COMPLETED', 'order_timestamp' => '2026-12-01 03:00:00',
        'items_json' => json_encode([['sku_code' => 'JG-1', 'quantity' => 2, 'line_revenue' => 40000], ['sku_code' => 'JG-2', 'quantity' => 1, 'unit_revenue' => 20000]], JSON_THROW_ON_ERROR)],
    ['id' => 'M-2', 'partner_code' => 'MGSOLO', 'status' => 'COMPLETED', 'order_timestamp' => '2025-12-20 03:00:00', 'revenue_total' => 70000],
    ['id' => 'X-1', 'partner_code' => 'NEW', 'status' => 'COMPLETED', 'order_timestamp' => '2026-10-05 03:00:00', 'revenue_total' => 30000],
];
$payments = [
    'ACME|A-1' => [['amount' => 100000]],
    'ACME|A-2' => [['amount' => 20000]],
    'ACME|A-3' => [['amount' => 5000]],
    'MGSOLO|M-1' => [['amount' => 10000], ['amount' => 5000]],
];

$summary = jg_partner_program_summary($rows, $payments, $profiles, 2026, $now);
$months = array_column($summary['months'], null, 'month');
$partners = array_column($summary['partners'], null, 'code');

program_expect(12, count($summary['months']), 'The chart must have every month of the year.');
program_expect(160000.0, $months[12]['order_value'], 'December must add active orders by Jakarta month; cancelled orders are not sales.');
program_expect(100000.0, $months[12]['stock_partner_value'], 'Class B partner sales are stock partner sales.');
program_expect(60000.0, $months[12]['dropshipper_value'], 'Class A partner sales are dropshipper sales, using line items when no total is stored.');
program_expect(50000.0, $months[11]['order_value'], 'November must not include the order that falls on 1 December in Jakarta.');
program_expect(30000.0, $months[11]['outstanding_amount'], 'Monthly outstanding comes from the same settlement rules as Partner Sales.');
program_expect(30000.0, $months[10]['order_value'], 'Orders from partners without a profile still count, as Class B.');
program_expect(0.0, $months[1]['order_value'], 'Orders from another year are not in this year\'s chart.');

program_expect(2, $summary['this_month']['orders'], 'This month counts active December orders.');
program_expect(160000.0, $summary['this_month']['order_value'], 'This month adds active December order values.');
program_expect(50000.0, $summary['this_month']['previous_order_value'], 'Previous month is November in Jakarta time.');
program_expect(220.0, $summary['this_month']['change_percent'], 'The change compares this month with the previous month.');

program_expect(['amount' => 175000.0, 'orders' => 4, 'partners' => 3], $summary['unpaid'], 'Unpaid bills add every outstanding balance across years; paid and cancelled orders owe nothing.');
program_expect(30000.0, $partners['ACME']['outstanding_amount'], 'A partially paid order owes the rest.');
program_expect(115000.0, $partners['MGSOLO']['outstanding_amount'], 'Partner codes are matched case-insensitively.');
program_expect(1, $partners['ACME']['month_orders'], 'Partner rows count this month\'s active orders.');
program_expect(0.0, $partners['QUIET']['month_order_value'], 'Partners without orders are still listed.');
program_expect('Quiet Partner', $partners['QUIET']['name'], 'Partner rows use the profile name.');
program_expect('2026-11-30T18:00:00Z', $partners['ACME']['last_order_at'], 'Last order is the latest active order; a cancelled order is not one.');
program_expect('2026-12-01T03:00:00Z', $partners['MGSOLO']['last_order_at'], 'Last order looks across every year.');
program_expect('', $partners['QUIET']['last_order_at'], 'A partner without orders has no last order.');
program_expect(['ACME', 'MGSOLO', 'NEW', 'QUIET'], array_column($summary['partners'], 'code'), 'Partners rank by this month\'s order value, then by what they owe.');

program_expect('2026-12', jg_partner_program_month_key(['order_timestamp' => '2026-11-30 17:00:00']), 'UTC timestamps must use the Jakarta month.');
program_expect('', jg_partner_program_month_key(['order_timestamp' => '']), 'Orders without a timestamp have no month.');

// Loaders read the same tables Partner Sales reads, without Class B stock orders or voided payments.
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE partner_orders (id TEXT, partner_code TEXT, customer_name TEXT, brand_name TEXT, product_name TEXT, sku_code TEXT, sku_label TEXT, quantity INTEGER, status TEXT, order_timestamp TEXT, revenue_total REAL, items_json TEXT, created_at TEXT, order_type TEXT)');
$pdo->exec("INSERT INTO partner_orders (id, partner_code, status, order_timestamp, revenue_total, created_at, order_type) VALUES
    ('D-1', 'MGSOLO', 'COMPLETED', '2026-12-01 03:00:00', 10000, '2026-12-01 03:00:00', 'class_a_dropship'),
    ('S-1', 'ACME', 'COMPLETED', '2026-12-01 03:00:00', 99000, '2026-12-01 03:00:00', 'class_b_stock'),
    ('L-1', 'ACME', 'COMPLETED', '2026-11-01 03:00:00', 20000, '2026-11-01 03:00:00', NULL)");
$pdo->exec('CREATE TABLE partner_order_payments (partner_code TEXT, order_id TEXT, amount REAL, voided_at TEXT)');
$pdo->exec("INSERT INTO partner_order_payments VALUES ('acme', 'L-1', 5000, NULL), ('ACME', 'L-1', 7000, '2026-11-02 00:00:00')");
$pdo->exec('CREATE TABLE partner_profiles (code TEXT, name TEXT, partner_class TEXT, billing_period_type TEXT)');
$pdo->exec("INSERT INTO partner_profiles VALUES ('ACME', 'ACME Store', 'B', 'calendar_month')");

program_expect(['D-1', 'L-1'], array_column(jg_partner_program_order_rows($pdo), 'id'), 'Class B stock orders are not partner sales.');
program_expect(['ACME|L-1' => [['amount' => 5000.0]]], jg_partner_program_payments($pdo), 'Voided payments are excluded and codes are normalised.');
program_expect(['ACME'], array_keys(jg_partner_program_profiles($pdo)), 'Profiles are keyed by partner code.');

$api = (string) file_get_contents(dirname(__DIR__) . '/api/partner-sales/index.php');
program_expect(true, str_contains($api, "=== 'program_summary'") && str_contains($api, 'jg_partner_program_summary('), 'Partner Sales must expose the program_summary action.');
program_expect(true, strpos($api, "=== 'program_summary'") < strpos($api, "'Partner code is required.'"), 'The program summary must not require a partner code; per-partner requests are unchanged.');

echo 'partner-program-summary-test: ok' . PHP_EOL;
