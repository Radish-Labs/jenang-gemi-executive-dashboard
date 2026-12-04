<?php
declare(strict_types=1);

// Schema checks run once per database per 10 minutes on MySQL, again at once when their file
// changes, and always on SQLite.

require dirname(__DIR__) . '/schema-check-cache.php';

function schema_cache_expect(bool $condition, string $message): void
{
    if ($condition) return;
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

/** A SQLite connection that reports itself as MySQL database $name. */
final class SchemaCacheMysqlLike extends PDO
{
    public function __construct(private string $database)
    {
        parent::__construct('sqlite::memory:');
    }

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_DRIVER_NAME) return 'mysql';
        if ($attribute === PDO::ATTR_CONNECTION_STATUS) return 'test via TCP/IP';
        return parent::getAttribute($attribute);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($query === 'SELECT DATABASE()') return parent::query('SELECT ' . $this->quote($this->database));
        return parent::query($query);
    }
}

$definingFile = tempnam(sys_get_temp_dir(), 'schema-check-');
file_put_contents($definingFile, "<?php // version 1\n");
$runs = 0;
$ensure = static function (PDO $pdo) use (&$runs, $definingFile): void {
    if (jg_schema_checked_recently($pdo, 'test_schema', $definingFile)) return;
    $runs++;
    jg_schema_mark_checked($pdo, 'test_schema', $definingFile);
};
$forgetThisRequest = static function (): void { unset($GLOBALS['jg_schema_checked']); };

$pdo = new SchemaCacheMysqlLike('db_' . bin2hex(random_bytes(4)));
$ensure($pdo);
$ensure($pdo);
schema_cache_expect($runs === 1, 'A check runs once in a request.');

$forgetThisRequest();
$ensure($pdo);
schema_cache_expect($runs === 1, 'The next request skips a check that ran less than 10 minutes ago.');

$other = new SchemaCacheMysqlLike('other_' . bin2hex(random_bytes(4)));
$ensure($other);
schema_cache_expect($runs === 2, 'Another database runs its own check.');

$key = jg_schema_check_key($pdo, 'test_schema', $definingFile);
touch(jg_schema_check_marker((string) $key), time() - JG_SCHEMA_CHECK_TTL_SECONDS - 5);
$forgetThisRequest();
$ensure($pdo);
schema_cache_expect($runs === 3, 'A check runs again once 10 minutes have passed.');

$forgetThisRequest();
file_put_contents($definingFile, "<?php // version 2, a deploy changed the checks\n");
clearstatcache();
$ensure($pdo);
schema_cache_expect($runs === 4, 'A changed file runs its checks at once.');

$failing = static function (PDO $pdo) use ($definingFile): void {
    if (jg_schema_checked_recently($pdo, 'failing_schema', $definingFile)) return;
    throw new RuntimeException('cannot alter');
};
try { $failing($pdo); } catch (RuntimeException) {}
$forgetThisRequest();
schema_cache_expect(!jg_schema_checked_recently($pdo, 'failing_schema', $definingFile), 'A check that failed is not remembered.');

$sqlite = new PDO('sqlite::memory:');
$sqliteRuns = 0;
for ($i = 0; $i < 3; $i++) {
    if (!jg_schema_checked_recently($sqlite, 'test_schema', $definingFile)) $sqliteRuns++;
    jg_schema_mark_checked($sqlite, 'test_schema', $definingFile);
}
schema_cache_expect($sqliteRuns === 3, 'SQLite (the tests) always runs its checks.');

@unlink($definingFile);
fwrite(STDOUT, "schema-check-cache-test: ok\n");
