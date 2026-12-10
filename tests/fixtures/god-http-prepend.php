<?php
declare(strict_types=1);

// Test-only: points the GOD key at a throwaway SQLite file. Loaded with -d auto_prepend_file by
// tests/god-key-http-test.php; does nothing anywhere else.
if (in_array(PHP_SAPI, ['cli', 'cli-server'], true) && is_string(getenv('JG_GOD_TEST_SQLITE')) && getenv('JG_GOD_TEST_SQLITE') !== '') {
    $GLOBALS['jg_god_test_pdo'] = new PDO('sqlite:' . getenv('JG_GOD_TEST_SQLITE'), null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $GLOBALS['jg_god_test_pdo']->exec('PRAGMA busy_timeout = 5000');
}
