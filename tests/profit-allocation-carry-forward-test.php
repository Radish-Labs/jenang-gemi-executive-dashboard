<?php
declare(strict_types=1);

// php tests/profit-allocation-carry-forward-test.php
// A month without its own saved split uses the most recent earlier month's split, across years
// too (December -> January), before the old yearly fallback and the defaults. Saving a month
// changes only that month. /api/profit-share/ (Arus) resolves the same split the P&L page shows.

foreach (['JG_ARUS_PROFIT_SHARE_TOKEN'] as $key) {
    putenv($key);
    unset($_SERVER[$key], $_ENV[$key]);
}

require_once dirname(__DIR__) . '/profit-loss-bootstrap.php';
require_once dirname(__DIR__) . '/profit-share-bootstrap.php';

function expect_carry(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** A tree whose only distinguishing mark is its name and the Branch share inside BNG. */
function carry_tree(string $label, float $branchPct): array
{
    return [
        ['id' => 'reinvested', 'name' => 'Re-invested ' . $label, 'percentage' => 30, 'children' => []],
        ['id' => 'owners', 'name' => 'Owners', 'percentage' => 70, 'children' => [
            ['id' => 'director', 'name' => 'Director', 'percentage' => 40, 'children' => []],
            ['id' => 'bng', 'name' => 'BNG', 'percentage' => 60, 'children' => [
                ['id' => 'branch', 'name' => 'Branch', 'percentage' => $branchPct, 'children' => []],
                ['id' => 'loan', 'name' => 'Loan to BNG', 'percentage' => 100 - $branchPct, 'children' => []],
            ]],
        ]],
    ];
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE profit_loss_settings (
    year INTEGER PRIMARY KEY, reinvest_pct REAL, offering_pct REAL, ownership_pct REAL, director_pct REAL,
    bng_loan_pct REAL, commissioner_pct REAL, advisor_pct REAL, allocation_tree_json TEXT, updated_at TEXT
)');
$pdo->exec('CREATE TABLE profit_loss_allocation_settings (
    year INTEGER NOT NULL, month INTEGER NOT NULL, allocation_tree_json TEXT NOT NULL, updated_at TEXT NOT NULL,
    PRIMARY KEY (year, month)
)');

// Same write as api/profit-loss save_allocation_tree (one row per year and month), in SQLite syntax.
$save = static function (int $year, int $month, mixed $tree, string $at) use ($pdo): void {
    $json = is_string($tree) ? $tree : json_encode(jg_profit_loss_normalize_allocation_tree($tree));
    $pdo->prepare('INSERT INTO profit_loss_allocation_settings (year, month, allocation_tree_json, updated_at)
        VALUES (:year, :month, :tree, :at)
        ON CONFLICT(year, month) DO UPDATE SET allocation_tree_json = excluded.allocation_tree_json, updated_at = excluded.updated_at')
        ->execute([':year' => $year, ':month' => $month, ':tree' => $json, ':at' => $at]);
};
$saveYear = static function (int $year, array $tree) use ($pdo): void {
    $pdo->prepare('INSERT INTO profit_loss_settings (year, allocation_tree_json, updated_at) VALUES (:year, :tree, "yearly")')
        ->execute([':year' => $year, ':tree' => json_encode($tree)]);
};
$name = static fn (array $settings): string => $settings['allocation_tree'][0]['name'];
$settings = static fn (int $year, int $month): array => jg_profit_loss_settings($pdo, $year, $month);

// 1. Nothing saved: defaults, then the old yearly split once it exists.
expect_carry($settings(2025, 6)['allocation_source'] === 'default', 'With nothing saved the defaults apply.');
expect_carry($settings(2025, 6)['allocation_tree'] === jg_profit_loss_default_allocation_tree(), 'The default tree is the built-in split.');
$saveYear(2025, carry_tree('2025 yearly', 10));
$saveYear(2026, carry_tree('2026 yearly', 10));
expect_carry($settings(2025, 6)['allocation_source'] === 'year_fallback' && $name($settings(2025, 6)) === 'Re-invested 2025 yearly', 'Before any monthly split the yearly split still applies.');

// 2. A saved month, then later months carry it forward instead of using the yearly split.
$save(2025, 11, carry_tree('Nov 2025', 20), '2025-11-03 02:00:00');
$nov = $settings(2025, 11);
expect_carry($nov['allocation_source'] === 'month' && $nov['allocation_source_year'] === 2025 && $nov['allocation_source_month'] === 11, 'A saved month reports itself as its source.');
$dec = $settings(2025, 12);
expect_carry($dec['allocation_source'] === 'carried' && $name($dec) === 'Re-invested Nov 2025', 'December without a split carries November forward, not the 2025 yearly split.');
expect_carry($dec['allocation_source_year'] === 2025 && $dec['allocation_source_month'] === 11, 'A carried month names the month its split came from.');
expect_carry($settings(2025, 10)['allocation_source'] === 'year_fallback', 'Months before the first saved split are unchanged.');

// 3. Across the year boundary: January 2026 uses December 2025, not the 2026 yearly split.
$save(2025, 12, carry_tree('Dec 2025', 25), '2025-12-02 02:00:00');
$jan = $settings(2026, 1);
expect_carry($jan['allocation_source'] === 'carried', 'January without a split is carried, not the yearly fallback.');
expect_carry($name($jan) === 'Re-invested Dec 2025' && $jan['allocation_source_year'] === 2025 && $jan['allocation_source_month'] === 12, 'January carries December of the previous year.');
expect_carry($name($settings(2026, 2)) === 'Re-invested Dec 2025', 'February keeps carrying December until a month is saved.');
expect_carry($name($settings(2025, 11)) === 'Re-invested Nov 2025', 'Saving December does not change November.');

// 4. Saving a month changes only that month; later unsaved months follow it; saved months keep theirs.
$save(2026, 3, carry_tree('Mar 2026', 30), '2026-03-04 02:00:00');
$save(2026, 8, carry_tree('Aug 2026', 40), '2026-08-05 02:00:00');
expect_carry($name($settings(2026, 5)) === 'Re-invested Mar 2026' && $settings(2026, 5)['allocation_source_month'] === 3, 'May carries March.');
expect_carry($name($settings(2026, 9)) === 'Re-invested Aug 2026', 'September carries August.');
$save(2026, 3, carry_tree('Mar 2026 edited', 35), '2026-09-10 02:00:00');
expect_carry($name($settings(2026, 3)) === 'Re-invested Mar 2026 edited' && $settings(2026, 3)['allocation_source'] === 'month', 'Re-saving March changes March.');
expect_carry($name($settings(2026, 5)) === 'Re-invested Mar 2026 edited', 'Later months without a split follow the edited March split.');
expect_carry($name($settings(2026, 8)) === 'Re-invested Aug 2026' && $settings(2026, 8)['allocation_source'] === 'month', 'A month with its own saved split is not overwritten by an earlier save.');
expect_carry($name($settings(2026, 9)) === 'Re-invested Aug 2026', 'Months after a saved month still follow that month, not the earlier edit.');
expect_carry($name($settings(2026, 2)) === 'Re-invested Dec 2025', 'Months before the edited month are unchanged.');
$rowCount = (int) $pdo->query('SELECT COUNT(*) FROM profit_loss_allocation_settings')->fetchColumn();
expect_carry($rowCount === 4, 'Carrying forward never writes rows for the months that inherit (got ' . $rowCount . ').');

// 5. An invalid stored split is skipped in favour of the most recent valid earlier one.
$save(2026, 10, '{not json', '2026-10-01 02:00:00');
$oct = $settings(2026, 10);
expect_carry($oct['allocation_source'] === 'carried' && $oct['allocation_source_month'] === 8, 'An unreadable October row falls back to August.');
$save(2026, 10, json_encode([['id' => 'x', 'name' => 'Half', 'percentage' => 50, 'children' => []]]), '2026-10-02 02:00:00');
expect_carry($settings(2026, 10)['allocation_source_month'] === 8, 'A split that does not total 100% is skipped too.');
$pdo->exec('DELETE FROM profit_loss_allocation_settings WHERE year = 2026 AND month = 10');

// 6. Into the next year and beyond the last saved month.
expect_carry($name($settings(2026, 12)) === 'Re-invested Aug 2026', 'December carries the latest saved month of the year.');
expect_carry($name($settings(2027, 1)) === 'Re-invested Aug 2026' && $settings(2027, 1)['allocation_source_year'] === 2026, 'The next January carries it across the year boundary.');

// 7. Without a month only the yearly split and defaults apply (the yearly P&L load is unchanged).
expect_carry(jg_profit_loss_settings($pdo, 2026)['allocation_source'] === 'year_fallback', 'A yearly read without a month keeps the yearly split.');

// 8. The "Split by month" list uses the same resolver as each month's settings.
$months = jg_profit_loss_allocation_months($pdo, 2026);
expect_carry(count($months) === 12, 'The month list covers the whole year.');
foreach ($months as $row) {
    $one = $settings(2026, $row['month']);
    expect_carry($row['source'] === $one['allocation_source'] && $row['source_year'] === $one['allocation_source_year'] && $row['source_month'] === $one['allocation_source_month'], 'Month ' . $row['month'] . ' must match its own settings.');
    expect_carry(($row['allocation_tree'] !== null) === ($row['source'] === 'month'), 'Only saved months carry their tree in the list.');
}
expect_carry(array_column($months, 'source') === ['carried', 'carried', 'month', 'carried', 'carried', 'carried', 'carried', 'month', 'carried', 'carried', 'carried', 'carried'], 'The 2026 list must read carried, carried, saved March, carried … saved August …');
expect_carry($months[2]['previous_allocation_tree'][0]['name'] === 'Re-invested Dec 2025', 'A saved month knows the split it replaced (March replaced the carried December split).');
expect_carry($months[7]['previous_allocation_tree'][0]['name'] === 'Re-invested Mar 2026 edited', 'August replaced the March split.');

// 9. Arus: /api/profit-share/ reads jg_profit_loss_settings per month, so carried months pay the carried share.
$fixtures = __DIR__ . '/fixtures/profit-share';
$readFixture = static fn (string $file): array => json_decode((string) file_get_contents($fixtures . '/' . $file), true, 512, JSON_THROW_ON_ERROR);
$sales = [2025 => $readFixture('sales-2025.json'), 2026 => $readFixture('sales-2026.json')];
$books = [2025 => $readFixture('accounting-2025.json'), 2026 => $readFixture('accounting-2026.json')];
$treeFor = static fn (int $year, int $month): array => jg_profit_loss_settings($pdo, $year, $month)['allocation_tree'] ?? [];
$pageShare = static function (int $year, int $month) use ($settings): float {
    // What the P&L page shows for Branch: the product of percentages down its path in that month's tree.
    $match = jg_profit_share_find_recipient($settings($year, $month)['allocation_tree'], 'Branch');
    $effective = 100.0;
    foreach ($match['percentages'] ?? [] as $pct) $effective = $effective * $pct / 100;
    return round($effective, 6);
};
$response = jg_profit_share_build('Branch', 2026, new DateTimeImmutable('2026-10-19T05:30:00Z'), static fn (int $y): ?array => $sales[$y] ?? null, static fn (int $y): array => $books[$y] ?? ['months' => []], $treeFor);
foreach ($response['months'] as $row) {
    [$y, $m] = array_map('intval', explode('-', $row['month']));
    expect_carry(abs($row['percentage_of_net_profit'] - $pageShare($y, $m)) < 0.000001, 'Arus share for ' . $row['month'] . ' must equal the page (' . $row['percentage_of_net_profit'] . ' vs ' . $pageShare($y, $m) . ').');
}
// September 2026 is carried from August: 70% x 60% x 40% = 16.8%.
expect_carry($response['months'][8]['month'] === '2026-09' && abs($response['months'][8]['percentage_of_net_profit'] - 16.8) < 0.000001, 'Carried September pays the August share to Arus.');
$january = jg_profit_share_build('Branch', 2026, new DateTimeImmutable('2026-01-10T00:00:00Z'), static fn (int $y): ?array => $sales[$y] ?? null, static fn (int $y): array => $books[$y] ?? ['months' => []], $treeFor);
expect_carry(array_column($january['months'], 'month') === ['2025-12', '2026-01'], 'January reports the previous December too.');
// Both months use the December 2025 split: 70% x 60% x 25% = 10.5%.
expect_carry(abs($january['months'][0]['percentage_of_net_profit'] - 10.5) < 0.000001 && abs($january['months'][1]['percentage_of_net_profit'] - 10.5) < 0.000001, 'Arus pays January 2026 with the carried December 2025 split.');

echo "Profit allocation carry-forward checks passed.\n";
