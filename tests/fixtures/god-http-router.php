<?php
declare(strict_types=1);

// Router for PHP's built-in server in tests/god-key-http-test.php. It applies the one rewrite the
// real server has for the GOD key (.htaccess: /api/god/apis) and serves everything else as is.
if (PHP_SAPI !== 'cli-server') {
    exit;
}
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if (preg_match('#^/api/god/apis/?$#', $path) === 1) {
    // The built-in server does not run auto_prepend_file for the router itself.
    require __DIR__ . '/god-http-prepend.php';
    $_GET['action'] = 'apis';
    chdir(dirname(__DIR__, 2) . '/api/god');
    require dirname(__DIR__, 2) . '/api/god/index.php';
    return true;
}
return false;
