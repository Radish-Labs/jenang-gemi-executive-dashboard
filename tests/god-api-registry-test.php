<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Fails when an API file or an action the code routes on has no entry in data/god-api-registry.json,
// or when any listed route has no method or no description.
require_once dirname(__DIR__) . '/god-api-registry.php';

$problems = jg_god_api_registry_problems();
if ($problems !== []) {
    fwrite(STDERR, "god-api-registry-test: " . count($problems) . " problem(s)\n  - " . implode("\n  - ", $problems) . "\n");
    exit(1);
}

// The checker itself must notice gaps.
$detected = jg_god_api_code_actions(<<<'PHP'
<?php
if ($action === 'one') {}
switch ($x) { case 'two': break; }
if (in_array($action, ['three', 'four'], true)) {}
$r = match ($action) {
    'five' => f(['nested' => 1]),
    'six', 'seven' => g(),
    default => null,
};
PHP);
$expected = ['five', 'four', 'one', 'seven', 'six', 'three', 'two'];
if ($detected !== $expected) {
    fwrite(STDERR, 'god-api-registry-test: action discovery is wrong: ' . json_encode($detected) . "\n");
    exit(1);
}

$registry = jg_god_api_registry();
$registry['files'][0]['routes'][0]['description'] = '';
$broken = jg_god_api_registry_problems($registry);
if (!array_filter($broken, static fn (string $p): bool => str_contains($p, 'has no description'))) {
    fwrite(STDERR, "god-api-registry-test: an empty description was not reported\n");
    exit(1);
}
$registry = jg_god_api_registry();
array_pop($registry['files']);
if (jg_god_api_registry_problems($registry) === []) {
    fwrite(STDERR, "god-api-registry-test: a missing API file was not reported\n");
    exit(1);
}

$routes = jg_god_api_routes();
echo 'god-api-registry-test: ok (' . count($routes) . " routes)\n";
