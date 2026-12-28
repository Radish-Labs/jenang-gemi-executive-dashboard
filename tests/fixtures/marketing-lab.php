<?php
declare(strict_types=1);

// A private Executive for tests that need a real MySQL server: a copy of the code without the live configuration, an
// empty MariaDB and PHP's own web server, all on this computer. Every outside address points to a closed port.
// The tests stop everything they started and delete their folder, also when a check fails.

function lab_check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function lab_same(mixed $expected, mixed $actual, string $message): void
{
    if ($expected === $actual) return;
    $show = static fn (mixed $value): string => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    throw new RuntimeException($message . "\n  expected " . $show($expected) . "\n  but got  " . $show($actual));
}

final class MarketingLab
{
    /** The only login code that works in the lab. */
    public const CODE = 'lab-code';

    public readonly string $dir;
    public readonly string $root;
    public readonly PDO $db;
    public readonly PDO $sku;
    public readonly PDO $partner;
    /** @var array<string,string> */
    private array $databases = [];
    private int $dbPort;
    private int $httpPort = 0;
    private string $cookie = '';
    /** @var array<string,resource> */
    private array $processes = [];

    /** Starts the lab, or ends the test with a clear message on a computer without MariaDB. */
    public static function start(string $test): self
    {
        foreach (['mariadbd', 'mariadb-install-db'] as $program) {
            if (self::program($program) !== '') continue;
            fwrite(STDOUT, $test . ': skipped (needs ' . $program . "; install the mariadb-server package)\n");
            exit(0);
        }
        return new self();
    }

    private function __construct()
    {
        $this->dir = sys_get_temp_dir() . '/jg-lab-' . bin2hex(random_bytes(4));
        $this->root = $this->dir . '/app';
        lab_check(strlen($this->dir . '/m.sock') < 104, 'The name of the temp folder is too long for a database socket. Set TMPDIR to a shorter one.');
        foreach (['', '/app', '/tmp', '/sessions'] as $folder) mkdir($this->dir . $folder, 0700);
        register_shutdown_function([$this, 'stop']);
        // New names every time: the code remembers per database which tables it has already prepared.
        foreach (['JG_DB' => 'exec', 'JG_PARTNER_DB' => 'partner', 'JG_SKU_DB' => 'sku'] as $prefix => $name) {
            $this->databases[$prefix] = 'lab_' . bin2hex(random_bytes(4)) . '_' . $name;
        }
        self::copyCode(dirname(__DIR__, 2), $this->root);

        $asRoot = function_exists('posix_geteuid') && posix_geteuid() === 0 ? ['--user=root'] : [];
        // Its own folder for temporary files, because two databases that are made at the same moment would use the same names.
        $temp = '--tmpdir=' . $this->dir . '/tmp';
        $install = $this->run('install', [self::program('mariadb-install-db'), '--no-defaults', '--auth-root-authentication-method=normal', '--skip-test-db',
            '--datadir=' . $this->dir . '/db', $temp, ...$asRoot]);
        while (($state = proc_get_status($install))['running']) usleep(50000);
        lab_check($state['exitcode'] === 0, 'MariaDB could not be prepared: ' . file_get_contents($this->dir . '/install.log'));

        $this->dbPort = self::freePort();
        $this->run('mariadb', [self::program('mariadbd'), '--no-defaults', '--datadir=' . $this->dir . '/db', '--socket=' . $this->dir . '/m.sock',
            '--port=' . $this->dbPort, '--bind-address=127.0.0.1', '--sql-mode=STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION', '--innodb-flush-log-at-trx-commit=0', $temp, ...$asRoot]);
        $admin = self::waitFor(fn (): PDO => new PDO('mysql:unix_socket=' . $this->dir . '/m.sock', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]), 'MariaDB did not start');
        $admin->exec("CREATE USER 'lab'@'127.0.0.1' IDENTIFIED BY 'lab-only'");
        foreach ($this->databases as $name) {
            $admin->exec('CREATE DATABASE ' . $name . ' CHARACTER SET utf8mb4');
            $admin->exec('GRANT ALL ON ' . $name . ".* TO 'lab'@'127.0.0.1'");
        }
        foreach ($this->environment() as $key => $value) putenv($key . '=' . $value); // for code that runs inside the test itself
        [$this->db, $this->partner, $this->sku] = array_map(fn (string $name): PDO => new PDO(
            'mysql:host=127.0.0.1;port=' . $this->dbPort . ';dbname=' . $name . ';charset=utf8mb4',
            'lab',
            'lab-only',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        ), array_values($this->databases));
    }

    /** @return array<string,string> every address and password that the code reads, so that nothing falls back to a live default */
    private function environment(): array
    {
        $values = ['TMPDIR' => $this->dir . '/tmp', 'JG_LAB_ROOT' => $this->root, 'JG_MARKETPLACE_API_SETUP_TOKEN' => 'lab-token'];
        foreach ($this->databases as $prefix => $name) {
            foreach (['HOST' => '127.0.0.1', 'PORT' => (string) $this->dbPort, 'NAME' => $name, 'USER' => 'lab', 'PASSWORD' => 'lab-only', 'CHARSET' => 'utf8mb4'] as $key => $value) {
                $values[$prefix . '_' . $key] = $value;
            }
        }
        foreach (['JG_MARKETPLACE_API_BASE_URL', 'JG_API_INGEST_BASE_URL', 'JG_PARTNER_PORTAL_URL', 'JG_ANALYTICS_BASE_URL', 'JG_PRIMARY_SITE_URL'] as $key) {
            $values[$key] = 'http://127.0.0.1:9';
        }
        return $values;
    }

    /** Starts the web server, or starts it again with other settings. @param array<string,string> $settings */
    public function serve(array $settings = []): void
    {
        $this->end('php');
        file_put_contents($this->dir . '/router.php', <<<'PHP'
            <?php
            $root = (string) getenv('JG_LAB_ROOT');
            $path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
            if ($path === '/lab-sign-in') {
                require $root . '/auth.php';
                jg_admin_start_session();
                $_SESSION['jg_admin_authenticated'] = true;
                $_SESSION['jg_admin_login_at'] = time();
                return true;
            }
            if ($path === '/lab-ingest/sales/summary' && is_file(dirname($root) . '/ingest.json')) { // stands in for the marketplace service
                header('Content-Type: application/json');
                readfile(dirname($root) . '/ingest.json');
                return true;
            }
            $file = realpath($root . $path . (str_ends_with($path, '/') ? 'index.php' : ''));
            if ($file === false || !str_starts_with($file, $root) || !str_ends_with($file, '.php')) { http_response_code(404); return true; }
            $_SERVER['SCRIPT_FILENAME'] = $file;
            $_SERVER['SCRIPT_NAME'] = substr($file, strlen($root));
            chdir(dirname($file));
            require $file;
            return true;
            PHP);
        $this->httpPort = self::freePort();
        $this->run('php', [PHP_BINARY, '-d', 'variables_order=EGPCS', '-d', 'session.save_path=' . $this->dir . '/sessions', '-d', 'sys_temp_dir=' . $this->dir . '/tmp',
            '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' . $this->dir . '/php-error.log',
            '-S', '127.0.0.1:' . $this->httpPort, '-t', $this->root, $this->dir . '/router.php'],
            // Several workers, because the sales page asks the stand-in on this same server.
            $settings + ['PHP_CLI_SERVER_WORKERS' => '4', 'JG_MARKETPLACE_API_BASE_URL' => 'http://127.0.0.1:' . $this->httpPort . '/lab-ingest']);
        self::waitFor(function (): bool {
            $socket = @fsockopen('127.0.0.1', $this->httpPort, $code, $message, 0.2);
            if (!is_resource($socket)) throw new RuntimeException($message);
            return fclose($socket);
        }, 'The web server did not start');
    }

    public function signIn(): void
    {
        $headers = $this->request('GET', '/lab-sign-in')['headers'];
        lab_check(preg_match('/^set-cookie: ([^;]+)/mi', $headers, $match) === 1, 'The lab could not sign in.');
        $this->cookie = $match[1];
    }

    /** @return array{status:int,headers:string,text:string,json:mixed} */
    public function request(string $method, string $path, mixed $body = null, array $headers = []): array
    {
        if ($this->cookie !== '') $headers[] = 'Cookie: ' . $this->cookie;
        if ($body !== null && preg_grep('/^Content-Type:/i', $headers) === []) $headers[] = 'Content-Type: application/json';
        $text = file_get_contents('http://127.0.0.1:' . $this->httpPort . $path, false, stream_context_create(['http' => [
            'method' => $method, 'header' => implode("\r\n", $headers), 'timeout' => 60, 'ignore_errors' => true, 'follow_location' => 0,
            'content' => $body === null ? '' : (is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR)),
        ]]));
        $answer = $http_response_header ?? [];
        lab_check(is_string($text) && preg_match('#^HTTP/\S+ (\d{3})#', $answer[0] ?? '', $match) === 1, $method . ' ' . $path . ' gave no answer.');
        return ['status' => (int) $match[1], 'headers' => implode("\n", $answer), 'text' => $text, 'json' => json_decode($text, true)];
    }

    /** Sends several things to Accounting at the same moment, like several people do. @param list<array> $bodies @return list<int> how each was answered */
    public function together(array $bodies): array
    {
        $sockets = array_map(function (array $body) {
            $json = json_encode($body, JSON_THROW_ON_ERROR);
            $socket = stream_socket_client('tcp://127.0.0.1:' . $this->httpPort, $code, $message, 5);
            lab_check(is_resource($socket), 'No connection: ' . $message);
            stream_set_timeout($socket, 60);
            fwrite($socket, "POST /api/accounting/ HTTP/1.0\r\nHost: 127.0.0.1\r\nCookie: {$this->cookie}\r\nContent-Type: application/json\r\nContent-Length: " . strlen($json) . "\r\n\r\n" . $json);
            return $socket;
        }, $bodies);
        return array_map(static function ($socket): int {
            $answer = (string) stream_get_contents($socket);
            fclose($socket);
            return (int) substr($answer, 9, 3);
        }, $sockets);
    }

    /** Runs a piece of code inside the copy, with the settings of the lab, and returns what it returns. */
    public function php(string $code): mixed
    {
        $file = $this->dir . '/snippet.php';
        file_put_contents($file, '<?php $result = (function () { chdir(' . var_export($this->root, true) . '); ' . $code . ' })(); echo "\n--result--", json_encode($result, JSON_THROW_ON_ERROR);');
        $process = proc_open([PHP_BINARY, '-d', 'sys_temp_dir=' . $this->dir . '/tmp', '-d', 'display_errors=stderr', '-d', 'log_errors=0', $file],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $this->dir . '/snippet.log', 'w']], $pipes, $this->root, [...getenv(), ...$this->environment()]);
        lab_check(is_resource($process), 'Could not run PHP.');
        $output = explode("\n--result--", (string) stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        $status = proc_close($process);
        $problems = (string) file_get_contents($this->dir . '/snippet.log');
        lab_check($status === 0 && count($output) === 2 && $problems === '', 'The code in the lab failed: ' . $output[0] . $problems);
        return json_decode($output[1], true, 512, JSON_THROW_ON_ERROR);
    }

    /** What PHP wrote to its error log since the last call. */
    public function phpErrors(): string
    {
        $file = $this->dir . '/php-error.log';
        $text = is_file($file) ? (string) file_get_contents($file) : '';
        if ($text !== '') file_put_contents($file, '');
        return $text;
    }

    public function stop(): void
    {
        foreach (array_keys($this->processes) as $name) $this->end($name);
        self::remove($this->dir);
    }

    private function end(string $name): void
    {
        $process = $this->processes[$name] ?? null;
        unset($this->processes[$name]);
        if (!is_resource($process)) return;
        proc_terminate($process);
        for ($wait = 0; $wait < 200 && proc_get_status($process)['running']; $wait++) usleep(50000);
        if (proc_get_status($process)['running']) proc_terminate($process, 9);
        proc_close($process);
    }

    /** @return resource */
    private function run(string $name, array $command, array $settings = [])
    {
        $log = ['file', $this->dir . '/' . $name . '.log', 'a'];
        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => $log, 2 => $log], $pipes, $this->dir,
            [...getenv(), ...(isset($this->dbPort) ? $this->environment() : []), ...$settings]);
        lab_check(is_resource($process), 'Could not start ' . $command[0]);
        return $this->processes[$name] = $process;
    }

    private static function program(string $name): string
    {
        foreach ([...explode(PATH_SEPARATOR, (string) getenv('PATH')), '/usr/sbin', '/usr/local/sbin', '/opt/homebrew/bin'] as $folder) {
            if ($folder !== '' && is_executable($folder . '/' . $name)) return $folder . '/' . $name;
        }
        return '';
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        lab_check(is_resource($socket), 'No free port.');
        $port = (int) substr(strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        return $port;
    }

    private static function waitFor(callable $try, string $message): mixed
    {
        for ($attempt = 0; ; $attempt++) {
            try {
                return $try();
            } catch (Throwable $error) {
                if ($attempt >= 200) throw new RuntimeException($message . ': ' . $error->getMessage());
                usleep(100000);
            }
        }
    }

    /** The code only. Files with live settings are never copied, and the login file gets a code of its own. */
    private static function copyCode(string $from, string $to): void
    {
        foreach (scandir($from) ?: [] as $name) {
            if ($name[0] === '.' || str_ends_with($name, '.local.php') || in_array($name, ['config.runtime.php', 'node_modules', 'assets', 'tests'], true)) continue;
            $source = $from . '/' . $name;
            if (is_link($source)) continue;
            if (is_dir($source)) {
                mkdir($to . '/' . $name, 0700);
                self::copyCode($source, $to . '/' . $name);
            } elseif ($name === 'auth.php') {
                $code = preg_replace('/^const JG_ADMIN_CODE_HASH = .*$/m', "const JG_ADMIN_CODE_HASH = '" . hash('sha256', self::CODE) . "';", (string) file_get_contents($source), 1, $count);
                lab_check($count === 1, 'The login code could not be replaced.');
                file_put_contents($to . '/' . $name, $code);
            } elseif (preg_match('/\.(php|json|sql)$/', $name) === 1) {
                copy($source, $to . '/' . $name);
            }
        }
    }

    private static function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $name) self::remove($path . '/' . $name);
            @rmdir($path);
        } elseif (file_exists($path) || is_link($path)) {
            @unlink($path);
        }
    }
}
