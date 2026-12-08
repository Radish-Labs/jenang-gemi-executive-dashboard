<?php
declare(strict_types=1);

/*
 * An API file that handles the request near its top (`if (!defined('..._NO_DISPATCH')) { ..._handle_request(); }`)
 * runs before PHP reaches anything below that block. A top-level `const` written further down does not
 * exist yet during a real request, though every test that loads the file with *_NO_DISPATCH sees it.
 * That is how JG_WALLET_BACKGROUND_SYNC_MIN_SECONDS (written at line 904) made every automatic wallet
 * sync fail from 4 to 8 December 2026: Shopee wallet transactions and TikTok withdrawals stopped importing.
 */

$root = dirname(__DIR__);
$failures = [];
$checked = 0;
foreach (glob($root . '/api/*/index.php') ?: [] as $file) {
    $source = (string) file_get_contents($file);
    if (!preg_match('/^if \(!defined\(\'(JG_[A-Z_]+_NO_DISPATCH)\'\)\) \{\s*\n\s*[a-z_]+\(\);/m', $source, $match, PREG_OFFSET_CAPTURE)) {
        continue;
    }
    $checked++;
    $dispatchAt = $match[0][1];
    $dispatchLine = substr_count(substr($source, 0, $dispatchAt), "\n") + 1;
    if (preg_match_all('/^(?:const\s+([A-Z0-9_]+)|define\(\s*[\'"]([A-Z0-9_]+)[\'"])/m', $source, $constants, PREG_OFFSET_CAPTURE)) {
        foreach ($constants[0] as $index => $constant) {
            if ($constant[1] <= $dispatchAt) continue;
            $name = $constants[1][$index][0] ?? '';
            if ($name === '') $name = $constants[2][$index][0] ?? '';
            if ($name === $match[1][0]) continue;
            $line = substr_count(substr($source, 0, $constant[1]), "\n") + 1;
            $failures[] = sprintf('%s: %s is defined at line %d, after the request is handled at line %d.', substr($file, strlen($root) + 1), $name, $line, $dispatchLine);
        }
    }
}

if ($checked === 0) {
    fwrite(STDERR, "No API file with an early dispatch was found; the check did not run.\n");
    exit(1);
}
$wallet = (string) file_get_contents($root . '/api/wallet/index.php');
$walletDispatch = strpos($wallet, "if (!defined('JG_WALLET_API_NO_DISPATCH'))");
$walletConstant = strpos($wallet, 'const JG_WALLET_BACKGROUND_SYNC_MIN_SECONDS');
if ($walletDispatch === false || $walletConstant === false || $walletConstant > $walletDispatch) {
    $failures[] = 'api/wallet/index.php: JG_WALLET_BACKGROUND_SYNC_MIN_SECONDS must be defined above the dispatch.';
}
if ($failures) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}
echo "api-constants-before-dispatch: ok ({$checked} API files)\n";
