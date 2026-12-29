<?php
declare(strict_types=1);

/* Every page has to load the files of the functions that it calls. A missing one ends the page in the middle. */

$root = dirname(__DIR__);
$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
    $path = $file->getPathname();
    if ($file->getExtension() === 'php' && !preg_match('#/(\.git|tests|node_modules)/#', $path)) $files[$path] = (string) file_get_contents($path);
}
$made = array_map(static fn (string $text): array => preg_match_all('/function\s+&?(\w+)\s*\(/', $text, $found) ? $found[1] : [], $files);
$loads = [];
foreach ($files as $path => $text) {
    $loads[$path] = [];
    preg_match_all('/(?:require|include)(?:_once)?\s*\(?\s*([^;]+);/', $text, $found);
    foreach ($found[1] as $place) {
        if (!preg_match("/'([^']+\.php)'\)?\s*$/", $place, $name)) continue;
        $up = preg_match('/dirname\(__DIR__,\s*(\d+)\)/', $place, $count) ? (int) $count[1] : substr_count($place, 'dirname(');
        $target = realpath(($up > 0 ? dirname($path, $up + 1) : dirname($path)) . '/' . ltrim($name[1], '/'));
        if ($target !== false && isset($files[$target])) $loads[$path][] = $target;
    }
}
$everything = array_flip(array_merge(...array_values($made)));
$pages = 0;
$missing = [];
foreach ($files as $path => $text) {
    if (basename($path) !== 'index.php') continue;
    $pages++;
    $seen = [$path => true];
    for ($next = [$path]; $next !== [];) {
        foreach ($loads[array_pop($next)] as $target) {
            if (!isset($seen[$target])) { $seen[$target] = true; $next[] = $target; }
        }
    }
    $have = array_flip(array_merge(...array_map(static fn (string $one): array => $made[$one], array_keys($seen))));
    preg_match_all('/(?<![\w>:$\'"\\\\])((?:jg|ed4|render)_\w+)\s*\(/', $text, $calls);
    foreach (array_unique($calls[1]) as $call) {
        if (isset($everything[$call]) && !isset($have[$call])) $missing[] = substr($path, strlen($root) + 1) . ' calls ' . $call . '()';
    }
}
if ($pages < 50 || $missing !== []) {
    fwrite(STDERR, "Pages: $pages\n" . implode("\n", $missing) . "\n");
    exit(1);
}
echo "ok $pages pages load every function they call\n";
