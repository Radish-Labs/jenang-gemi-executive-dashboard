<?php
declare(strict_types=1);

// Removing a SKU must hide it, never delete the row: orders, purchases,
// stock lots and COGS history reference the SKU code.
$root = dirname(__DIR__);
$api = (string) file_get_contents($root . '/api/sku-db/index.php');
$bootstrap = (string) file_get_contents($root . '/sku-db-bootstrap.php');
$js = (string) file_get_contents($root . '/sku-db.js');

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$check(!preg_match('/DELETE\s+FROM\s+sku_skus/i', $api), 'SKU DB API must not delete SKU rows.');
$check(str_contains($api, "UPDATE sku_skus SET hidden_at = :hidden_at"), 'delete_sku hides the SKU.');
$check(str_contains($api, "\$action === 'restore_sku'"), 'restore_sku action exists.');
$check(str_contains($api, "'hidden_skus' => \$hiddenSkus"), 'Hidden SKUs are returned separately from the catalog.');
$check(str_contains($api, 'jg_sku_restore_hidden_sku($pdo, $parts[\'sku\'])'), 'Recreating a hidden SKU restores the original row.');
$check(str_contains($bootstrap, "'sku_skus', 'hidden_at'"), 'hidden_at column is migrated.');
$check(str_contains($js, "action: 'restore_sku'"), 'SKU DB page can restore hidden SKUs.');
foreach (['whatsapp-orders-bootstrap.php', 'api/jenang-gemi-store/index.php'] as $file) {
    $check(str_contains((string) file_get_contents($root . '/' . $file), 'jg_sku_visible_condition('), "{$file} leaves hidden SKUs out of its options.");
}
$check(str_contains((string) file_get_contents($root . '/inventory-recap-bootstrap.php'), 'hidden_at IS NULL'), 'Restock recap leaves hidden SKUs out.');

// The hidden columns must not depend on the cached schema check, and a
// missing column must never break a SKU query.
require_once $root . '/sku-hidden.php';
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "SKU hide-not-delete tests passed (sqlite checks skipped: no pdo_sqlite).\n";
    exit(0);
}
$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE sku_skus (sku TEXT PRIMARY KEY, tag TEXT)');
$check(jg_sku_hidden_supported($pdo), 'Hidden columns are added on demand.');
$pdo->exec("INSERT INTO sku_skus (sku, tag, hidden_at) VALUES ('A', 'A', NULL), ('B', 'B', '2026-12-21 00:00:00')");
$visible = $pdo->query('SELECT sku FROM sku_skus s WHERE ' . jg_sku_visible_condition($pdo))->fetchAll(PDO::FETCH_COLUMN);
$check($visible === ['A'], 'Visible condition leaves hidden SKUs out.');

echo "SKU hide-not-delete tests passed.\n";
