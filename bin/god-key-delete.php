<?php
declare(strict_types=1);

/*
 * Deletes the GOD key when it has been lost. Run on the server, on purpose:
 *
 *     php bin/god-key-delete.php --yes
 *
 * Without --yes it only shows whether a key exists. Afterwards a new key can be made from the
 * dashboard's GOD page (Branch tier + Branch password).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/god-key.php';

$confirmed = in_array('--yes', array_slice($argv, 1), true);

try {
    $row = jg_god_key_row();
    if ($row === null) {
        fwrite(STDOUT, "No GOD key exists. Nothing to delete.\n");
        exit(0);
    }
    fwrite(STDOUT, sprintf(
        "GOD key %s exists (created %s by %s, last used %s).\n",
        $row['key_hint'],
        $row['created_at'],
        $row['created_by'],
        $row['last_used_at'] ?: 'never'
    ));
    if (!$confirmed) {
        fwrite(STDOUT, "Run again with --yes to delete it.\n");
        exit(1);
    }
    $user = get_current_user() ?: 'unknown';
    $deleted = jg_god_force_delete('deleted from the server command line by ' . $user);
    fwrite(STDOUT, $deleted ? "Deleted. Make a new key from the dashboard's GOD page.\n" : "No key was deleted.\n");
    exit($deleted ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, 'Could not reach the database: ' . $error->getMessage() . "\n");
    exit(2);
}
