<?php

declare(strict_types=1);

final class BaselineRunner
{
    private string $run;
    private string $sandbox;
    private array $environment;
    private array $config;
    private $database = null;
    private $web = null;
    private ?string $databaseError = null;
    private ?PDO $pdo = null;
    private ?bool $chromeReady = null;
    private string $reference = 'stryke_baseline_reference';

    public function __construct(private string $root)
    {
        $defaults = require $root . '/tests/baseline.config.example.php';
        $override = $root . '/tests/baseline.local.php';
        $this->config = is_file($override) ? (require $override) + $defaults : $defaults;
        $this->environment = getenv();
        foreach (array_keys($this->environment) as $key) {
            if (preg_match('/^(?:DB_|STRYKE_|LOCAL_ADMIN_|AUTH_TEST_URL$|CATALOG_TEST_URL$|UI_BASE_URL$)/i', $key)) {
                unset($this->environment[$key]);
            }
        }
        $this->environment['PHP_BINARY'] = PHP_BINARY;
        $this->environment['CHROME_BINARY'] = $this->config['chrome'];
        unset($this->environment['APP_BASE_PATH']);
        // Application cURL calls may use loopback fixtures only. A pipe-free loopback
        // listener acts as a sink for any attempt to reach an external HTTP host.
        $this->environment['NO_PROXY'] = $this->environment['no_proxy'] = '127.0.0.1,localhost,::1';
        if ($this->config['playwright']) {
            $this->environment['PLAYWRIGHT_PATH'] = $this->config['playwright'];
        }
    }

    public function run(array $suites, bool $serve = false): int
    {
        if (!is_file($this->root . '/vendor/autoload.php')) {
            throw new RuntimeException('Composer autoload is missing. Install existing project dependencies before running tests.');
        }
        if (!function_exists('proc_open')) {
            throw new RuntimeException('PHP proc_open is unavailable.');
        }
        $temp = realpath($this->root . '/storage/temp');
        if ($temp !== realpath($this->root) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'temp') {
            throw new RuntimeException('storage/temp must be a local directory inside the checkout.');
        }
        $this->run = $temp . '/pr0-' . bin2hex(random_bytes(10));
        $this->sandbox = $this->run . '/sandbox';
        mkdir($this->sandbox . '/storage/temp', 0700, true);
        mkdir($this->run . '/logs', 0700);
        $this->environment['STRYKE_BASELINE_RUN'] = $this->run;
        $proxy = null;
        $counts = array_fill_keys(['PASS', 'FAIL', 'SKIP', 'BLOCKED'], 0);
        $results = [];
        echo 'Run logs: ' . $this->run . '/logs' . PHP_EOL;
        try {
            mkdir($this->sandbox . '/tmp', 0700);
            file_put_contents($this->sandbox . '/.env', "APP_BASE_PATH=/\n");
            foreach (['app', 'bin', 'config', 'core', 'database', 'public', 'resources', 'routes', 'tests', 'vendor'] as $directory) {
                $this->copy($this->root . '/' . $directory, $this->sandbox . '/' . $directory);
            }
            // Existing application suites exercise the supported deployment phase.
            // Keep the complete install script for the explicit fresh-vs-upgrade test.
            $schemaFile = $this->sandbox . '/database/quanly_chuoi_san_the_thao.sql';
            $target = file_get_contents($schemaFile);
            $activation = strpos($target, '-- PRE-GIS: ACTIVATE');
            if ($activation === false || file_put_contents($this->sandbox . '/tmp/pre-gis-target.sql', $target) === false
                || file_put_contents($schemaFile, substr($target, 0, $activation)) === false) {
                throw new RuntimeException('Could not prepare isolated expansion and target schema profiles.');
            }
            echo 'Application regression schema: expand. Full installation: pre-gis-migration suite.' . PHP_EOL;
            $proxy = stream_socket_server('tcp://127.0.0.1:0');
            if (!$proxy) {
                throw new RuntimeException('Cannot reserve the local proxy sink.');
            }
            $sink = 'http://' . stream_socket_get_name($proxy, false);
            foreach (['http_proxy', 'https_proxy', 'all_proxy', 'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY'] as $variable) {
                $this->environment[$variable] = $sink;
            }
            $this->environment['STRYKE_BASELINE_NODE'] = $this->config['node'];

            if ($serve) {
                $this->startDatabase();
                $env = $this->startWeb('manual', $this->environment);
                $fixture = json_decode(file_get_contents($env['STRYKE_BASELINE_FIXTURE']), true, 512, JSON_THROW_ON_ERROR);
                echo 'Manual test URL: ' . $env['STRYKE_BASELINE_URL'] . '/index.php' . PHP_EOL;
                echo 'Local fixture password: ' . $fixture['password'] . PHP_EOL;
                echo 'Fixture logins: ' . implode(', ', $fixture['users']) . PHP_EOL;
                echo 'Press Enter to stop and clean up.' . PHP_EOL;
                fgets(STDIN);
            }
            foreach ($suites as $name => $suite) {
                [$status, $kind, $reason] = $this->suite($name, $suite);
                $counts[$status]++;
                $results[$name] = compact('status', 'kind', 'reason');
                printf("%-7s %-31s [%s] %s\n", $status, $name, $kind, $reason);
            }
        } finally {
            $this->stop($this->web);
            $this->stop($this->database);
            if (is_resource($proxy)) fclose($proxy);
            $removedSandbox = $this->removeOwnedDirectory('sandbox');
            $removedDatabase = $this->removeOwnedDirectory('mysql');
            $cleanup = $removedSandbox && $removedDatabase;
            $results['cleanup'] = $cleanup;
            if (!$cleanup) {
                fwrite(STDERR, "BLOCKED cleanup: one or more owned run directories were retained; inspect this run only.\n");
            }
            file_put_contents($this->run . '/results.json',
                json_encode(['counts' => $counts, 'suites' => $results], JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
        }

        printf("Executed %d | PASS %d | FAIL %d | SKIP %d | BLOCKED %d\n",
            $counts['PASS'] + $counts['FAIL'], $counts['PASS'], $counts['FAIL'], $counts['SKIP'], $counts['BLOCKED']);
        return $counts['FAIL'] ? 1 : ($counts['BLOCKED'] || !$cleanup ? 2 : 0);
    }

    private function suite(string $name, array $suite): array
    {
        try {
            $mode = $suite['mode'];
            if ($mode === 'manual') {
                return ['SKIP', 'manual', $suite['reason']];
            }
            $this->preflight($name, $mode);
            $needsApp = $mode === 'app' || str_starts_with($mode, 'app-') || $mode === 'powershell';
            if ($needsApp || str_starts_with($mode, 'mysql')) {
                $this->startDatabase();
            }
            $env = $this->environment;
            if ($needsApp) {
                $env = $this->startWeb($name, $env);
            }

            $file = 'tests/' . $suite['file'];
            $command = match (true) {
                str_ends_with($file, '.cjs') => [$this->config['node'], $file],
                $mode === 'powershell' => ['powershell.exe', '-NoProfile', '-File', $file, '-BaseUrl', $env['STRYKE_BASELINE_URL']],
                default => array_merge($this->php(), [$file], $suite['args']),
            };
            $log = $this->run . '/logs/' . $name . '.log';
            $timeout = match ($mode) {
                'php', 'sqlite', 'node' => 45,
                'chrome', 'app-chrome', 'playwright', 'app-playwright' => 65,
                default => 150,
            };
            $exit = $this->execute($command, $log, $env, $timeout);
            $output = (string) file_get_contents($log);
            if (isset($suite['completion']) && $exit === 0 && !preg_match($suite['completion'], $output)) {
                return ['BLOCKED', 'environment', 'The suite ended without its required completion marker; see log.'];
            }
            if ($exit === 0 && preg_match('/^(?:PASS\b|OK:)/m', $output) && !preg_match('/^FAIL\b/m', $output)) {
                return ['PASS', 'executed', $this->lastMatching($output, '/^(?:PASS\b|OK:).*$/m')];
            }
            $kind = preg_match('/BaselineFixtureError|fixture .*failed|fixture .*missing|no such (?:column|table)|constraint.*fixtures|PDO object is not initialized|Reservation query lost|near .SET.: syntax error/i', $output)
                ? 'fixture' : 'assertion/diagnosis';
            if (preg_match('/INV-01 invoice listing|BK-02 PR 1B|FAIL: OPS-EXPIRY/', $output)) {
                $kind = 'product';
            }
            if ($exit === 124 || preg_match('/BaselineBlocked|Cannot find module|could not find driver|failed to (?:open stream|listen)|PermissionDenied|ExecutionPolicy|running scripts is disabled|CDP timeout|status: 2147483651|Error: Page\.enable/i', $output)) {
                return ['BLOCKED', 'environment', $exit === 124 ? 'Process timed out; see log.' : $this->failureLine($output)];
            }
            return ['FAIL', $kind, $this->failureLine($output)];
        } catch (BaselineFixtureError $error) {
            return ['FAIL', 'fixture', $error->getMessage()];
        } catch (Throwable $error) {
            return ['BLOCKED', 'environment', $error->getMessage()];
        } finally {
            $this->stop($this->web);
        }
    }

    private function preflight(string $name, string $mode): void
    {
        if ($mode === 'sqlite' && !extension_loaded('pdo_sqlite')) {
            throw new RuntimeException('PHP pdo_sqlite is required.');
        }
        if (($mode === 'app' || str_starts_with($mode, 'mysql') || str_starts_with($mode, 'app-') || $mode === 'powershell')
            && (!extension_loaded('pdo_mysql') || !extension_loaded('curl'))) {
            throw new RuntimeException('PHP pdo_mysql and curl are required.');
        }
        if ($mode === 'powershell' && PHP_OS_FAMILY !== 'Windows') {
            throw new RuntimeException('This legacy HTTP smoke script requires Windows PowerShell.');
        }
        if (str_contains($mode, 'chrome') || str_contains($mode, 'playwright')) {
            if (!is_file($this->config['chrome'])) {
                throw new RuntimeException('Chrome is missing. Set chrome in tests/baseline.local.php.');
            }
            if (!extension_loaded('pdo_sqlite') && $mode !== 'mysql-chrome') {
                throw new RuntimeException('Browser fixtures require PHP pdo_sqlite.');
            }
        }
        if (str_contains($mode, 'playwright')) {
            $module = $this->config['playwright'] ?: 'playwright-core';
            $log = $this->run . '/logs/' . $name . '.log';
            if ($this->execute([$this->config['node'], '-e',
                'console.log(require.resolve(process.argv[1], {paths: [process.argv[2]]}))', $module, $this->root],
                $log, $this->environment, 10) !== 0) {
                throw new RuntimeException('Playwright module unavailable. Set playwright to an installed module path.');
            }
            $this->environment['PLAYWRIGHT_PATH'] = trim((string) file_get_contents($log));
        }
        if (str_contains($mode, 'chrome') || str_contains($mode, 'playwright')) {
            if ($this->chromeReady === null) {
                $log = $this->run . '/logs/chrome-preflight.log';
                $exit = $this->execute([$this->config['chrome'], '--headless', '--disable-gpu', '--no-first-run',
                    '--user-data-dir=' . $this->sandbox . '/tmp/chrome-preflight', '--dump-dom', 'about:blank'],
                    $log, $this->environment, 20);
                $this->chromeReady = $exit === 0 && str_contains((string) file_get_contents($log), '<html');
            }
            if (!$this->chromeReady) {
                throw new RuntimeException('Chrome cannot render about:blank in this environment. See chrome-preflight.log.');
            }
        }
        $legacyPort = ['booking-integration' => 18989, 'booking-browser-suite' => 18989,
            'facility-migration-integration' => 18987, 'receipt-hold-http' => 18993, 'receipt-hold-browser-suite' => 18993,
            'payment-result-browser' => 18993][$name] ?? null;
        if ($legacyPort !== null) {
            $socket = @stream_socket_server('tcp://127.0.0.1:' . $legacyPort);
            if (!$socket) {
                throw new RuntimeException('Local port ' . $legacyPort . ' is busy.');
            }
            fclose($socket);
        }
    }

    private function startDatabase(): void
    {
        if ($this->pdo) {
            return;
        }
        if ($this->databaseError !== null) {
            throw new RuntimeException($this->databaseError);
        }
        try {
            $bin = rtrim($this->config['mysql_bin'], '/\\');
            $windows = PHP_OS_FAMILY === 'Windows';
            $installer = $bin . ($windows ? '/mysql_install_db.exe' : '/mysql_install_db');
            $daemon = $bin . ($windows ? '/mysqld.exe' : '/mysqld');
            if (!is_file($installer) || !is_file($daemon) || !$windows) {
                throw new RuntimeException('The disposable server launcher requires XAMPP/Windows MariaDB mysql_install_db.exe and mysqld.exe.');
            }
            $directory = $this->run . '/mysql';
            $port = $this->port();
            $secret = bin2hex(random_bytes(24));
            if ($this->execute([$installer, '--datadir=' . $directory, '--password=' . $secret, '--port=' . $port],
                $this->run . '/logs/mysql-init.log', $this->environment, 80) !== 0) {
                throw new RuntimeException('MariaDB initialization failed. See mysql-init.log.');
            }
            $this->database = $this->spawn([$daemon, '--no-defaults', '--basedir=' . dirname($bin), '--datadir=' . $directory,
                '--bind-address=127.0.0.1', '--port=' . $port, '--innodb-lock-wait-timeout=8', '--local-infile=0'],
                $this->run . '/logs/mysql-server.log', $this->environment);
            $this->environment += [
                'STRYKE_BASELINE_RUN' => $this->run,
                'STRYKE_BASELINE_PORT' => (string) $port,
                'DB_HOST' => '127.0.0.1',
                'DB_PORT' => (string) $port,
                'DB_NAME' => $this->reference,
                'DB_USER' => 'root',
                'DB_PASS' => $secret,
            ];
            putenv('STRYKE_BASELINE_RUN=' . $this->run);
            putenv('STRYKE_BASELINE_PORT=' . $port);
            foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $name) {
                $_ENV[$name] = $this->environment[$name];
            }
            require $this->sandbox . '/tests/support/baseline.php';
            $until = microtime(true) + 15;
            while (true) {
                try {
                    $server = baselineConnection(false);
                    break;
                } catch (PDOException $error) {
                    if (microtime(true) >= $until || !proc_get_status($this->database)['running']) {
                        throw new RuntimeException('Disposable MariaDB did not accept the test connection. See mysql-server.log.');
                    }
                    usleep(150000);
                }
            }
            $unexpected = array_diff($server->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN),
                ['mysql', 'information_schema', 'performance_schema', 'sys', 'test']);
            if ($unexpected) {
                throw new RuntimeException('The disposable server is not pristine.');
            }
            $this->createSchema($server, $this->reference);
            $this->pdo = $server;
            file_put_contents($this->sandbox . '/.env', implode("\n", array_map(
                fn(string $key): string => $key . '=' . $this->environment[$key],
                ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS']
            )) . "\n");
            echo 'Isolated MariaDB verified by data directory and port: ' . $server->query('SELECT VERSION()')->fetchColumn() . PHP_EOL;
        } catch (Throwable $error) {
            $this->databaseError = $error->getMessage();
            $this->stop($this->database);
            throw $error;
        }
    }

    private function createSchema(PDO $server, string $name): void
    {
        $server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $server->exec("USE `$name`");
        baselineSchema($server);
    }

    private function startWeb(string $name, array $env): array
    {
        $schema = 'stryke_app_' . bin2hex(random_bytes(6));
        $this->createSchema($this->pdo, $schema);
        require_once $this->sandbox . '/vendor/autoload.php';
        $fixture = baselinePristineFixture($this->pdo);
        $env['DB_NAME'] = $schema;
        $env['APP_BASE_PATH'] = '/';
        $env['LOCAL_ADMIN_USERNAME'] = $fixture['users']['root'];
        $env['LOCAL_ADMIN_PASSWORD'] = $fixture['password'];
        $env['STRYKE_BASELINE_FIXTURE'] = $this->sandbox . '/storage/temp/' . $schema . '.json';
        file_put_contents($env['STRYKE_BASELINE_FIXTURE'], json_encode($fixture, JSON_THROW_ON_ERROR));
        $port = $this->port();
        $env['STRYKE_BASELINE_URL'] = $env['CATALOG_TEST_URL'] = $env['AUTH_TEST_URL'] = $env['UI_BASE_URL'] = 'http://127.0.0.1:' . $port;
        $env['STRYKE_BASELINE_HTTP_KEY'] = bin2hex(random_bytes(16));
        $this->web = $this->spawn(array_merge($this->php(), ['-S', '127.0.0.1:' . $port, '-t', 'public', 'tests/support/http.php']),
            $this->run . '/logs/' . $name . '-server.log', $env);
        baselineWaitHttp($this->web, $env);
        return $env;
    }

    private function php(): array
    {
        return [PHP_BINARY, '-d', 'variables_order=EGPCS', '-d', 'display_errors=stderr', '-d', 'zend.exception_ignore_args=1',
            '-d', 'session.save_path=' . $this->sandbox . '/storage/temp', '-d', 'upload_tmp_dir=' . $this->sandbox . '/tmp'];
    }

    private function port(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if (!$socket) {
            throw new RuntimeException('Cannot reserve a loopback port.');
        }
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        return $port;
    }

    private function spawn(array $command, string $log, array $env)
    {
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', $log, 'w'], 2 => ['redirect', 1]],
            $pipes, $this->sandbox, $env, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start test process.');
        }
        fclose($pipes[0]);
        return $process;
    }

    private function execute(array $command, string $log, array $env, int $timeout): int
    {
        $process = $this->spawn($command, $log, $env);
        $end = microtime(true) + $timeout;
        do {
            $status = proc_get_status($process);
            if (!$status['running']) {
                $close = proc_close($process);
                return $status['exitcode'] >= 0 ? $status['exitcode'] : $close;
            }
            usleep(50000);
        } while (microtime(true) < $end);
        $this->stop($process);
        return 124;
    }

    private function stop(&$process): void
    {
        if (!is_resource($process)) {
            return;
        }
        $status = proc_get_status($process);
        if ($status['running']) {
            if (PHP_OS_FAMILY === 'Windows') {
                $kill = proc_open(['taskkill.exe', '/PID', (string) $status['pid'], '/T', '/F'],
                    [0 => ['file', 'NUL', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes);
                if (is_resource($kill)) {
                    proc_close($kill);
                }
            }
            proc_terminate($process);
        }
        proc_close($process);
        $process = null;
    }

    private function copy(string $source, string $target): void
    {
        $name = basename($source);
        if (is_link($source) || str_starts_with($name, '.env') || in_array($name, ['baseline.local.php', 'node_modules'], true)) {
            return;
        }
        if (is_dir($source)) {
            if (!mkdir($target, 0700, true) && !is_dir($target)) {
                throw new RuntimeException('Unable to create sandbox directory.');
            }
            if (basename($source) === 'uploads') {
                mkdir($target . '/co-so', 0700); // Application upload code expects this directory to exist.
                return; // Never copy customer photos and receipts.
            }
            foreach (new FilesystemIterator($source) as $item) {
                $this->copy($item->getPathname(), $target . '/' . $item->getFilename());
            }
        } elseif (!copy($source, $target)) {
            throw new RuntimeException('Unable to copy test input ' . basename($source));
        }
    }

    private function removeOwnedDirectory(string $name): bool
    {
        $target = $this->run . '/' . $name;
        if (!is_dir($target)) {
            return true;
        }
        $run = realpath($this->run);
        if (!$run || realpath($target) !== $run . DIRECTORY_SEPARATOR . $name
            || dirname($run) !== realpath($this->root . '/storage/temp')) {
            return false;
        }
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $children = new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
                static fn(SplFileInfo $item): bool => !$item->isDir()
                    || str_starts_with((string) $item->getRealPath(), realpath($target) . DIRECTORY_SEPARATOR)
            );
            foreach (new RecursiveIteratorIterator($children, RecursiveIteratorIterator::CHILD_FIRST) as $item) {
                if ($item->isDir() && !$item->isLink()) {
                    @rmdir($item->getPathname());
                } else {
                    @unlink($item->getPathname());
                }
            }
            if (@rmdir($target)) {
                return true;
            }
            usleep(200000);
        }
        return false;
    }

    private function lastMatching(string $output, string $pattern): string
    {
        preg_match_all($pattern, $output, $matches);
        return trim((string) end($matches[0]));
    }

    private function failureLine(string $output): string
    {
        $line = $this->lastMatching($output, '/^.*(?:FAIL[: ]|Fatal error:|Error:|Warning:|Exception:|BaselineBlocked).*$/m');
        return substr($line ?: (trim($output) ?: 'No success marker or process output.'), 0, 320);
    }
}
