<?php
declare(strict_types=1);

/*
 * SKUs are hidden (hidden_at) instead of deleted. This adds the columns
 * itself instead of relying on the cached schema check, and tells callers
 * whether they exist, so a missing column can never break a SKU query.
 */
function jg_sku_hidden_supported(PDO $pdo): bool
{
    static $supported = [];
    $id = spl_object_id($pdo);
    if (isset($supported[$id])) {
        return $supported[$id];
    }

    $hasColumn = static function (string $column) use ($pdo): bool {
        try {
            if (strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite') {
                foreach ($pdo->query('PRAGMA table_info("sku_skus")')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    if (strcasecmp((string) ($row['name'] ?? ''), $column) === 0) return true;
                }
                return false;
            }
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "sku_skus" AND COLUMN_NAME = :column_name'
            );
            $stmt->execute([':column_name' => $column]);
            return (int) $stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    };

    try {
        if (!$hasColumn('hidden_at')) {
            $pdo->exec('ALTER TABLE sku_skus ADD COLUMN hidden_at DATETIME NULL DEFAULT NULL');
        }
        if (!$hasColumn('hidden_by')) {
            $pdo->exec('ALTER TABLE sku_skus ADD COLUMN hidden_by VARCHAR(160) NULL DEFAULT NULL');
        }
    } catch (Throwable $throwable) {
        error_log('SKU hidden columns unavailable: ' . $throwable->getMessage());
    }

    return $supported[$id] = $hasColumn('hidden_at') && $hasColumn('hidden_by');
}

/** SQL condition that keeps visible SKUs, or an always-true one if hiding is unavailable. */
function jg_sku_visible_condition(PDO $pdo, string $alias = 's'): string
{
    return jg_sku_hidden_supported($pdo) ? $alias . '.hidden_at IS NULL' : '1 = 1';
}
