<?php
declare(strict_types=1);

// Wallets: money released per week (Shopee from its wallet ledger, TikTok / Tokopedia from released
// orders), this month against last month's pace, and the oldest order still waiting for its money.
define('JG_WALLET_API_NO_DISPATCH', true);
require dirname(__DIR__) . '/api/wallet/index.php';

function release_expect(mixed $expected, mixed $actual, string $message): void
{
    if ($expected === $actual) return;
    fwrite(STDERR, $message . PHP_EOL . 'Expected: ' . var_export($expected, true) . PHP_EOL . 'Actual: ' . var_export($actual, true) . PHP_EOL);
    exit(1);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE dashboard_wallet_platform_transactions (
    id INTEGER PRIMARY KEY, platform TEXT, account_key TEXT, transaction_id TEXT, transaction_type TEXT,
    money_flow TEXT, amount REAL, current_balance REAL NULL, transaction_at TEXT, raw_json TEXT NULL
)');
$pdo->exec('CREATE TABLE dashboard_order_mirror (
    platform TEXT, account_key TEXT, order_id TEXT, order_item_hash TEXT, company TEXT, order_net_revenue REAL,
    funds_released INTEGER, funds_released_amount REAL, funds_released_at TEXT, order_create_time TEXT,
    status TEXT, funds_release_status TEXT, funds_release_source TEXT, source_updated_at TEXT, mirrored_at TEXT,
    deleted_at TEXT NULL
)');

// "Now" is Wednesday 2 December 2026, 10:00 WIB (03:00 UTC). This week starts Monday 30 November.
$now = new DateTimeImmutable('2026-12-02 03:00:00', new DateTimeZone('UTC'));

// Shopee ledger: two credits this week, one credit in the week of 23 November, a withdrawal
// (not a release) and a credit 1 November WIB (31 October 17:30 UTC).
$pdo->exec("INSERT INTO dashboard_wallet_platform_transactions VALUES
    (1, 'shopee', 'jenang-gemi-shopee', 'a', 'ESCROW_VERIFIED_ADD', 'MONEY_IN', 100000, NULL, '2026-11-30 01:00:00.000000', '{}'),
    (2, 'shopee', 'jenang-gemi-shopee', 'b', 'ESCROW_VERIFIED_ADD', 'MONEY_IN', 50000, NULL, '2026-12-01 09:00:00.000000', '{}'),
    (3, 'shopee', 'jenang-gemi-shopee', 'c', 'ESCROW_VERIFIED_ADD', 'MONEY_IN', 70000, NULL, '2026-11-24 05:00:00.000000', '{}'),
    (4, 'shopee', 'jenang-gemi-shopee', 'd', 'WITHDRAWAL_CREATED', 'MONEY_OUT', -90000, NULL, '2026-12-01 10:00:00.000000', '{}'),
    (5, 'shopee', 'zero-shopee', 'e', 'ESCROW_VERIFIED_ADD', 'MONEY_IN', 40000, NULL, '2026-10-31 17:30:00.000000', '{}')");

// TikTok orders: one released this week, one released 1 November, one canceled (never settles),
// one still waiting from 25 days ago and one waiting from 3 days ago.
$pdo->exec("INSERT INTO dashboard_order_mirror VALUES
    ('tiktok', 'jenang-gemi-tiktok', 'T1', '', 'Jenang Gemi', 80000, 1, 75000, '2026-12-01 02:00:00', '2026-11-20 02:00:00', 'COMPLETED', 'RELEASED', 'settlement', '', '', NULL),
    ('tiktok', 'zero-tiktok', 'T2', '', 'ZERO', 30000, 1, 0, '2026-11-01 04:00:00', '2026-10-20 02:00:00', 'COMPLETED', 'RELEASED', 'settlement', '', '', NULL),
    ('tiktok', 'zero-tiktok', 'T3', '', 'ZERO', 60000, 0, 0, NULL, '2026-11-01 02:00:00', 'CANCELLED', '', '', '', '', NULL),
    ('tiktok', 'jenang-gemi-tiktok', 'T4', '', 'Jenang Gemi', 45000, 0, 0, NULL, '2026-11-07 02:00:00', 'DELIVERED', 'UNSETTLED', '', '', '', NULL),
    ('shopee', 'jenang-gemi-shopee', 'S5', '', 'Jenang Gemi', 25000, 0, 0, NULL, '2026-11-29 02:00:00', 'SHIPPED', '', '', '', '', NULL)");

$history = jg_wallet_release_history($pdo, 12, $now);
release_expect(12, count($history['weeks']), 'The chart covers twelve weeks.');
release_expect('2026-11-30', $history['weeks'][11]['start_date'], 'The last week is the current Monday-to-Sunday week in WIB.');
release_expect('2026-09-14', $history['weeks'][0]['start_date'], 'The first week is eleven weeks before the current one.');

$byKey = [];
foreach ($history['accounts'] as $account) $byKey[$account['account_key']] = $account;
release_expect(4, count($byKey), 'Every active wallet has a series, even with no releases.');
release_expect(150000, $byKey['jenang-gemi-shopee']['values'][11], 'Shopee releases this week come from its ledger credits only (withdrawals are not releases).');
release_expect(70000, $byKey['jenang-gemi-shopee']['values'][10], 'A Shopee credit lands in the WIB week it happened.');
release_expect(75000, $byKey['jenang-gemi-tiktok']['values'][11], 'TikTok releases use the released amount of each released order.');
release_expect(40000, $byKey['zero-shopee']['values'][6], 'A credit at 31 Oct 17:30 UTC is Sunday 1 Nov in WIB, in the week of 26 October.');
release_expect(30000, $byKey['zero-tiktok']['values'][6], 'With no released amount recorded, the order amount is used.');

release_expect(125000, $history['month']['released_to_date'], 'Released this month counts from 1 December 00:00 WIB (30 Nov 08:00 WIB is still November).');
release_expect(70000, $history['month']['previous_same_point'], 'Last month at the same point: 1 November to 2 November 10:00 WIB.');
release_expect(78.6, $history['month']['change_percent'], 'The change against last month\'s pace is a percentage.');

$oldest = $history['oldest_unreleased'];
release_expect(25, $oldest['days'], 'The oldest unreleased order is 25 days old (canceled orders never settle and are ignored).');
release_expect('T4', $oldest['order_id'], 'The oldest unreleased order is named.');
release_expect(1, $oldest['overdue']['orders'], 'Only orders waiting longer than the threshold count as overdue.');
release_expect(['tiktok' => 1], $oldest['overdue']['by_platform'], 'Overdue orders are counted per marketplace.');

$empty = new PDO('sqlite::memory:');
$empty->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$empty->exec('CREATE TABLE dashboard_wallet_platform_transactions (id INTEGER PRIMARY KEY, platform TEXT, account_key TEXT, transaction_type TEXT, money_flow TEXT, amount REAL, transaction_at TEXT)');
$empty->exec('CREATE TABLE dashboard_order_mirror (platform TEXT, account_key TEXT, order_id TEXT, order_item_hash TEXT, order_net_revenue REAL, funds_released INTEGER, funds_released_amount REAL, funds_released_at TEXT, order_create_time TEXT, status TEXT, funds_release_status TEXT, funds_release_source TEXT, deleted_at TEXT NULL)');
$quiet = jg_wallet_release_history($empty, 12, $now);
release_expect(null, $quiet['month']['change_percent'], 'With nothing released last month there is no percentage to show.');
release_expect(null, $quiet['oldest_unreleased']['days'], 'With no waiting orders there is no oldest order.');

echo "wallet-release-history-test: ok\n";
