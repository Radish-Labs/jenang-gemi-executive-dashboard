<?php
declare(strict_types=1);

/*
 * The list of every dashboard API route (data/god-api-registry.json), served by GET /api/god/apis and
 * the /god/ page. jg_god_api_registry_problems() compares it with the code: tests/god-api-registry-test.php
 * fails when an API file or an action found in the code is missing, or a route has no description.
 */

const JG_GOD_API_REGISTRY_FILE = __DIR__ . '/data/god-api-registry.json';
const JG_GOD_API_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

function jg_god_api_registry(?string $file = null): array
{
    $raw = @file_get_contents($file ?? JG_GOD_API_REGISTRY_FILE);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($data) || !is_array($data['files'] ?? null)) {
        throw new RuntimeException('data/god-api-registry.json is missing or not valid JSON.');
    }
    return $data;
}

function jg_god_api_base_url(): string
{
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if (preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $host) !== 1) {
        return 'https://admin.jenanggemi.com';
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    return ($https ? 'https://' : 'http://') . $host;
}

/** Flat list: one entry per method + action, with the URL to call. */
function jg_god_api_routes(?array $registry = null): array
{
    $registry ??= jg_god_api_registry();
    $routes = [];
    foreach ($registry['files'] as $file) {
        foreach ((array) ($file['routes'] ?? []) as $route) {
            $action = (string) ($route['action'] ?? '');
            $routes[] = [
                'method' => (string) ($route['method'] ?? ''),
                'path' => (string) $file['path'],
                'action' => $action,
                'url' => (string) $file['path'] . ($action !== '' ? '?action=' . rawurlencode($action) : ''),
                'inputs' => array_values(array_map('strval', (array) ($route['inputs'] ?? []))),
                'description' => (string) ($route['description'] ?? ''),
                'auth' => (string) ($file['auth'] ?? ''),
                'group' => (string) ($file['description'] ?? ''),
                'file' => (string) $file['file'],
            ];
        }
    }
    return $routes;
}

/** Every API entry file in the code, relative to the dashboard root. */
function jg_god_api_code_files(?string $root = null): array
{
    $root = rtrim($root ?? __DIR__, '/');
    $found = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/api', FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $item) {
        if ($item->isFile() && $item->getFilename() === 'index.php') {
            $found[] = substr($item->getPathname(), strlen($root) + 1);
        }
    }
    sort($found);
    return $found;
}

/**
 * Action names the code routes on, found by reading the source: `$action === 'x'`, `case 'x':`,
 * `in_array($action, ['x', 'y'])` and the arms of `match ($action) { 'x' => ... }`.
 * @return list<string>
 */
function jg_god_api_code_actions(string $source): array
{
    $actions = [];
    if (preg_match_all('/\$action\s*===\s*\'([a-z0-9_-]+)\'/', $source, $m)) {
        array_push($actions, ...$m[1]);
    }
    if (preg_match_all('/\bcase\s+\'([a-z0-9_-]+)\'\s*:/', $source, $m)) {
        array_push($actions, ...$m[1]);
    }
    if (preg_match_all('/in_array\(\s*\$action\s*,\s*\[([^\]]*)\]/', $source, $m)) {
        foreach ($m[1] as $list) {
            if (preg_match_all('/\'([a-z0-9_-]+)\'/', $list, $names)) {
                array_push($actions, ...$names[1]);
            }
        }
    }
    $offset = 0;
    while (preg_match('/match\s*\(\s*\$action\s*\)\s*\{/', $source, $m, PREG_OFFSET_CAPTURE, $offset)) {
        $start = $m[0][1] + strlen($m[0][0]);
        $depth = 1;
        $i = $start;
        $length = strlen($source);
        while ($i < $length && $depth > 0) {
            $ch = $source[$i];
            if ($ch === '{' || $ch === '(' || $ch === '[') {
                $depth++;
            } elseif ($ch === '}' || $ch === ')' || $ch === ']') {
                $depth--;
            }
            $i++;
        }
        $body = substr($source, $start, $i - $start - 1);
        // Arms sit at the first indentation level of the match block.
        if (preg_match('/^([ \t]*)\'/m', $body, $indent)) {
            $pad = preg_quote($indent[1], '/');
            if (preg_match_all('/^' . $pad . '((?:\'[a-z0-9_-]+\'\s*,\s*)*\'[a-z0-9_-]+\')\s*=>/m', $body, $arms)) {
                foreach ($arms[1] as $arm) {
                    preg_match_all('/\'([a-z0-9_-]+)\'/', $arm, $names);
                    array_push($actions, ...$names[1]);
                }
            }
        }
        $offset = $i;
    }
    $actions = array_values(array_unique($actions));
    sort($actions);
    return $actions;
}

/** @return list<string> Human-readable problems; empty when the registry matches the code. */
function jg_god_api_registry_problems(?array $registry = null, ?string $root = null): array
{
    $root = rtrim($root ?? __DIR__, '/');
    $registry ??= jg_god_api_registry();
    $problems = [];
    $byFile = [];
    foreach ($registry['files'] as $index => $file) {
        $name = (string) ($file['file'] ?? '');
        if ($name === '') {
            $problems[] = "Registry entry #{$index} has no file.";
            continue;
        }
        if (isset($byFile[$name])) {
            $problems[] = "{$name} is listed twice.";
        }
        $byFile[$name] = $file;
        if (trim((string) ($file['description'] ?? '')) === '') {
            $problems[] = "{$name} has no description.";
        }
        if (trim((string) ($file['auth'] ?? '')) === '') {
            $problems[] = "{$name} does not say how callers are signed in.";
        }
        if (!is_file($root . '/' . $name)) {
            $problems[] = "{$name} is listed but does not exist.";
        }
        $routes = (array) ($file['routes'] ?? []);
        if ($routes === []) {
            $problems[] = "{$name} has no routes.";
        }
        $seen = [];
        foreach ($routes as $route) {
            $method = (string) ($route['method'] ?? '');
            $action = (string) ($route['action'] ?? '');
            $label = $name . ' ' . $method . ' ' . ($action === '' ? '(no action)' : $action);
            if (!in_array($method, JG_GOD_API_METHODS, true)) {
                $problems[] = "{$label} has no valid method.";
            }
            if (trim((string) ($route['description'] ?? '')) === '') {
                $problems[] = "{$label} has no description.";
            }
            if (!is_array($route['inputs'] ?? null)) {
                $problems[] = "{$label} has no inputs list (use [] for none).";
            }
            if (isset($seen[$method . ' ' . $action])) {
                $problems[] = "{$label} is listed twice.";
            }
            $seen[$method . ' ' . $action] = true;
        }
    }

    foreach (jg_god_api_code_files($root) as $codeFile) {
        if (!isset($byFile[$codeFile])) {
            $problems[] = "{$codeFile} is an API file with no entry in data/god-api-registry.json.";
            continue;
        }
        $described = [];
        foreach ((array) ($byFile[$codeFile]['routes'] ?? []) as $route) {
            $described[(string) ($route['action'] ?? '')] = true;
        }
        foreach ((array) ($byFile[$codeFile]['not_routes'] ?? []) as $name => $reason) {
            $described[(string) $name] = true;
        }
        $source = (string) file_get_contents($root . '/' . $codeFile);
        foreach (jg_god_api_code_actions($source) as $action) {
            if (!isset($described[$action])) {
                $problems[] = "{$codeFile} routes action \"{$action}\" but it has no description in data/god-api-registry.json.";
            }
        }
    }
    return $problems;
}
