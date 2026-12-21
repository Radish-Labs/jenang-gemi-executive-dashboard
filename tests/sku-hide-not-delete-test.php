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
foreach (['whatsapp-orders-bootstrap.php', 'api/jenang-gemi-store/index.php', 'inventory-recap-bootstrap.php'] as $file) {
    $check(str_contains((string) file_get_contents($root . '/' . $file), 'hidden_at IS NULL'), "{$file} leaves hidden SKUs out of its options.");
}

echo "SKU hide-not-delete tests passed.\n";
