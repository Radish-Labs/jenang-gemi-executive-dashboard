<?php
declare(strict_types=1);

/*
 * Schema checks ("create the table if it is missing", "add the column if it is missing", seed rows,
 * one-off corrections) used to run at the start of every request: up to a hundred statements and
 * information_schema reads before the first real query, several times in one request. They are
 * idempotent, so on MySQL each check now runs at most once per database every 10 minutes, and at
 * once again whenever the file that holds it changes (a deploy). SQLite (the test suite) always runs
 * them, so every test database is still prepared from scratch.
 *
 *   function jg_x_ensure_schema(PDO $pdo): void
 *   {
 *       if (jg_schema_checked_recently($pdo, 'x', __FILE__)) return;
 *       ... the checks ...
 *       jg_schema_mark_checked($pdo, 'x', __FILE__);
 *   }
 *
 * A check that throws is not marked, so the next request runs it again.
 */

const JG_SCHEMA_CHECK_TTL_SECONDS = 600;

function jg_schema_check_key(PDO $pdo, string $name, string $definingFile): ?string
{
    static $databases = null;
    $databases ??= new WeakMap();
    try {
        if (strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) !== 'mysql') return null;
    } catch (Throwable) {
        return null;
    }
    if (!isset($databases[$pdo])) {
        try {
            $databases[$pdo] = (string) $pdo->query('SELECT DATABASE()')->fetchColumn()
                . '@' . (string) @$pdo->getAttribute(PDO::ATTR_CONNECTION_STATUS);
        } catch (Throwable) {
            return null;
        }
    }
    return hash('sha256', implode('|', [$name, $databases[$pdo], (string) @filemtime($definingFile), (string) @filesize($definingFile)]));
}

function jg_schema_check_marker(string $key): string
{
    $dir = sys_get_temp_dir() . '/jg-dashboard-schema';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    return $dir . '/' . $key;
}

function jg_schema_checked_recently(PDO $pdo, string $name, string $definingFile): bool
{
    $key = jg_schema_check_key($pdo, $name, $definingFile);
    if ($key === null) return false;
    if (isset($GLOBALS['jg_schema_checked'][$key])) return true;
    $checkedAt = @filemtime(jg_schema_check_marker($key));
    if ($checkedAt === false || $checkedAt < time() - JG_SCHEMA_CHECK_TTL_SECONDS) {
        $GLOBALS['jg_schema_check_started'][$key] = microtime(true);
        return false;
    }
    $GLOBALS['jg_schema_checked'][$key] = true;
    return true;
}

function jg_schema_mark_checked(PDO $pdo, string $name, string $definingFile): void
{
    $key = jg_schema_check_key($pdo, $name, $definingFile);
    if ($key === null) return;
    $GLOBALS['jg_schema_checked'][$key] = true;
    if (isset($GLOBALS['jg_schema_check_started'][$key])) {
        // Reported in the Server-Timing header as "schema".
        $GLOBALS['jg_schema_check_ms'] = (float) ($GLOBALS['jg_schema_check_ms'] ?? 0) + (microtime(true) - (float) $GLOBALS['jg_schema_check_started'][$key]) * 1000;
        unset($GLOBALS['jg_schema_check_started'][$key]);
    }
    @touch(jg_schema_check_marker($key));
}
