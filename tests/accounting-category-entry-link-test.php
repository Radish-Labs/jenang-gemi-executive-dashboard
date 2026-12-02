<?php
declare(strict_types=1);

// php tests/accounting-category-entry-link-test.php
// Category guide "Use in a new entry": which categories may open Daily entry preselected.

require dirname(__DIR__) . '/accounting-bootstrap.php';

function entry_link_expect(mixed $expected, mixed $actual, string $message): void
{
    if ($expected === $actual) {
        return;
    }
    fwrite(STDERR, $message . PHP_EOL);
    fwrite(STDERR, 'Expected: ' . var_export($expected, true) . PHP_EOL);
    fwrite(STDERR, 'Actual: ' . var_export($actual, true) . PHP_EOL);
    exit(1);
}

entry_link_expect('', jg_accounting_category_entry_block_reason(['id' => 12, 'parent_id' => 4, 'is_active' => 1, 'is_billable' => 1]), 'An active exact category offered for entries can be used.');
entry_link_expect('', jg_accounting_category_entry_block_reason(['id' => 12, 'parent_id' => '4', 'is_active' => '1', 'is_billable' => '1']), 'Database strings are read as numbers.');
entry_link_expect('', jg_accounting_category_entry_block_reason(['id' => 12, 'parent_id' => 4]), 'Older rows without the flags behave as active and offered.');
entry_link_expect(true, str_contains(jg_accounting_category_entry_block_reason(['id' => 4, 'parent_id' => null, 'is_active' => 1]), 'Big groups'), 'A big group cannot be chosen on an entry.');
entry_link_expect(true, str_contains(jg_accounting_category_entry_block_reason(['id' => 4, 'parent_id' => 0]), 'Big groups'), 'A zero parent is a big group too.');
entry_link_expect(true, str_contains(jg_accounting_category_entry_block_reason(['id' => 12, 'parent_id' => 4, 'is_active' => 0, 'is_billable' => 1]), 'not active'), 'An inactive category is not offered.');
entry_link_expect(true, str_contains(jg_accounting_category_entry_block_reason(['id' => 12, 'parent_id' => 4, 'is_active' => 1, 'is_billable' => 0]), 'hidden from new entries'), 'A category hidden from entry pickers is not offered.');

$page = (string) file_get_contents(dirname(__DIR__) . '/accounting-category/index.php');
entry_link_expect(true, str_contains($page, '../profit-loss/?entry_category=<?php echo (int) ($category[\'id\'] ?? 0); ?>#accounting-entry'), 'The guide must open Daily entry with the category preselected.');
$script = (string) file_get_contents(dirname(__DIR__) . '/profit-loss/accounting.js');
entry_link_expect(true, str_contains($script, "params.get('entry_category')") && str_contains($script, "category.flow === 'income' ? 'manual_income' : 'expense_paid'"), 'Accounting must preselect the category and its direction.');
entry_link_expect(true, str_contains($script, "cleanUrl.searchParams.delete('entry_category')"), 'The one-time preselection must leave the address bar.');

echo "accounting-category-entry-link-test: ok\n";
