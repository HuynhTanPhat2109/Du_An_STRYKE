<?php

declare(strict_types=1);

final class BaselineBlocked extends RuntimeException {}
final class BaselineFixtureError extends RuntimeException {}

function baselineSandbox(): string
{
    $run = getenv('STRYKE_BASELINE_RUN');
    $root = dirname(__DIR__, 2);
    if (!$run || !preg_match('/^pr0-[a-f0-9]{20}$/D', basename($run))
        || realpath($run . '/sandbox') !== realpath($root)) {
        throw new BaselineBlocked('Run this test through tests/baseline.php.');
    }
    return $root;
}

/** Verify the selected server belongs to this run, including when a legacy test starts a worker. */
function baselineConnection(bool $selectDatabase = true): PDO
{
    static $connections = [];
    baselineSandbox();
    $run = getenv('STRYKE_BASELINE_RUN');
    $port = filter_var($_ENV['DB_PORT'] ?? null, FILTER_VALIDATE_INT);
    $database = $_ENV['DB_NAME'] ?? '';
    if (($_ENV['DB_HOST'] ?? '') !== '127.0.0.1'
        || !$port || $port !== (int) getenv('STRYKE_BASELINE_PORT')
        || ($_ENV['DB_USER'] ?? '') !== 'root'
        || !preg_match('/^[a-f0-9]{48}$/D', $_ENV['DB_PASS'] ?? '')
        || !preg_match('/^stryke_[a-z0-9_]+$/D', $database)) {
        throw new BaselineBlocked('Run database tests through tests/baseline.php (no application database fallback).');
    }

    $key = $port . '/' . ($selectDatabase ? $database : '');
    if (!isset($connections[$key])) {
        $pdo = new PDO(
            'mysql:host=127.0.0.1;port=' . $port . ';charset=utf8mb4',
            $_ENV['DB_USER'],
            $_ENV['DB_PASS'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3,
                PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        $server = $pdo->query('SELECT @@port AS port, @@datadir AS directory')->fetch();
        $owned = realpath($run . '/mysql');
        if (!$owned || realpath($server['directory']) !== $owned || (int) $server['port'] !== $port) {
            throw new BaselineBlocked('Database server identity does not match the disposable data directory.');
        }
        if ($selectDatabase) {
            $pdo->exec('USE `' . $database . '`');
        }
        $pdo->exec("SET time_zone = '+07:00', innodb_lock_wait_timeout = 12");
        $connections[$key] = $pdo;
    }
    return $connections[$key];
}

function baselinePristineFixture(PDO $pdo): array
{
    $fixture = require dirname(__DIR__) . '/fixtures/baseline.php';
    try {
        return $fixture($pdo);
    } catch (Throwable $error) {
        throw new BaselineFixtureError('Could not seed the current schema: ' . $error->getMessage(), 0, $error);
    }
}

function baselineHttpUrl(): string
{
    $url = getenv('STRYKE_BASELINE_URL');
    $key = getenv('STRYKE_BASELINE_HTTP_KEY');
    if (!$key || !$url || !baselineHttpMatches($url, $key)) {
        throw new BaselineBlocked('HTTP requests require the server provisioned by the baseline runner.');
    }
    return $url;
}

function baselineHttpMatches(string $url, string $key): bool
{
    if (!preg_match('#^http://127\.0\.0\.1:[0-9]+$#D', $url) || !preg_match('/^[a-f0-9]{32}$/D', $key)) {
        return false;
    }
    $context = stream_context_create(['http' => ['timeout' => 1, 'follow_location' => 0]]);
    $response = @file_get_contents($url . '/__baseline', false, $context, 0, 64);
    return $response === $key;
}

function baselineWaitHttp($process, array $environment): void
{
    $until = microtime(true) + 10;
    do {
        if (baselineHttpMatches($environment['STRYKE_BASELINE_URL'], $environment['STRYKE_BASELINE_HTTP_KEY'])) {
            return;
        }
        usleep(100000);
    } while (microtime(true) < $until && is_resource($process) && proc_get_status($process)['running']);
    throw new BaselineBlocked('The isolated HTTP server did not identify itself.');
}

function baselineReceiptFixture(int $booking): string
{
    $directory = baselineSandbox() . '/storage/receipts';
    if (!is_dir($directory) && !mkdir($directory, 0700, true)) {
        throw new BaselineFixtureError('Could not create the test receipt directory.');
    }
    $filename = 'receipt_' . $booking . '_' . bin2hex(random_bytes(8)) . '.png';
    $path = $directory . '/' . $filename;
    $image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aLX0AAAAASUVORK5CYII=');
    if (file_put_contents($path, $image) !== strlen($image)) {
        throw new BaselineFixtureError('Could not write the synthetic receipt.');
    }
    register_shutdown_function(static function () use ($path): void {
        if (is_file($path)) unlink($path);
    });
    return 'receipts/' . $filename;
}

function baselineSchema(PDO $pdo, ?string $sql = null): void
{
    $sql ??= file_get_contents(dirname(__DIR__, 2) . '/database/quanly_chuoi_san_the_thao.sql');
    $sql = preg_replace('/^CREATE DATABASE\b[^;]+;|^USE\s+quanly_chuoi_san_the_thao\s*;/mi', '', $sql);
    if (preg_match('/^\s*(?:USE|CREATE\s+DATABASE|DROP\s+DATABASE)\b/im', $sql)) {
        throw new BaselineFixtureError('Unexpected database selection in the SQL dump.');
    }
    baselineSqlScript($pdo, $sql);
}

function baselineSqlScript(PDO $pdo, string $sql): void
{
    $emulation = $pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
    // PDO exposes later SQL errors only when the corresponding result is consumed.
    try {
        $statement = $pdo->query($sql);
        while ($statement->nextRowset()) {
        }
        $statement->closeCursor();
    } finally {
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, $emulation);
    }
}

function baselineAssert(bool $ok, string $case): void
{
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $case);
    }
    echo 'PASS: ' . $case . PHP_EOL;
}

function baselineBrowserChild(array $args, string $log, string $completion, ?array $env = null): void
{
    $command = array_merge([getenv('STRYKE_BASELINE_NODE') ?: 'node'], $args);
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', $log, 'w'], 2 => ['redirect', 1]],
        $pipes, dirname(__DIR__, 2), $env, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new BaselineBlocked('Could not start the Chrome test process.');
    }
    fclose($pipes[0]);
    $exit = proc_close($process);
    $output = (string) file_get_contents($log);
    echo $output;
    if ($exit !== 0) {
        throw new RuntimeException('Chrome test returned exit code ' . $exit . '.');
    }
    if (!preg_match($completion, $output)) {
        throw new BaselineBlocked('Chrome exited before reporting all UI assertions.');
    }
}
