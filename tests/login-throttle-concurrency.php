<?php

declare(strict_types=1);

use App\Services\LoginThrottle;

require __DIR__ . '/support/baseline.php';
require dirname(__DIR__) . '/vendor/autoload.php';

$root = baselineSandbox() . '/storage/temp';
if (($argv[1] ?? '') === '--cookie') {
    unset($_SERVER['HTTPS'], $_ENV['SESSION_COOKIE_SECURE']);
    $_ENV['APP_BASE_PATH'] = '/';
    $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
    if ($argv[2] === 'native') $_SERVER['HTTPS'] = 'on';
    if ($argv[2] === 'proxy') $_ENV['SESSION_COOKIE_SECURE'] = '1';
    Core\Session::start();
    $cookie = session_get_cookie_params();
    Core\Session::logout();
    echo json_encode($cookie);
    exit;
}
if (($argv[1] ?? '') === '--worker') {
    if (!preg_match('/\Apr2-throttle-[0-9a-f]{16}\z/', $argv[2] ?? '')) throw new LogicException('Invalid fixture directory.');
    $directory = $root . '/' . $argv[2];
    $until = microtime(true) + 5;
    while (!is_file($directory . '/start') && microtime(true) < $until) usleep(10000);
    if (!is_file($directory . '/start')) throw new RuntimeException('Fixture barrier timed out.');
    $throttle = new LoginThrottle($directory);
    $allowed = 0;
    for ($i = 0; $i < LoginThrottle::LIMIT; $i++) {
        if ($throttle->consume('fixture-address', 10000) === 0) $allowed++;
    }
    echo $allowed;
    exit;
}

$name = 'pr2-throttle-' . bin2hex(random_bytes(8));
$directory = $root . '/' . $name;
mkdir($directory, 0700);
$jobs = [];
try {
    for ($i = 0; $i < 2; $i++) {
        $process = proc_open([PHP_BINARY, __FILE__, '--worker', $name], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        if (!is_resource($process)) throw new BaselineBlocked('Concurrent PHP workers unavailable.');
        $jobs[] = [$process, $pipes[1]];
    }
    touch($directory . '/start');
    $allowed = 0;
    while ($jobs) {
        [$process, $output] = array_shift($jobs);
        $result = stream_get_contents($output);
        fclose($output);
        if (proc_close($process) !== 0 || !ctype_digit($result)) throw new RuntimeException('Throttle worker failed.');
        $allowed += (int) $result;
    }
    $throttle = new LoginThrottle($directory);
    baselineAssert($allowed === LoginThrottle::LIMIT && $throttle->consume('fixture-address', 10001) === LoginThrottle::WINDOW - 1,
        'two PHP processes share one atomic attempt budget');
    baselineAssert($throttle->consume('fixture-address', 10000 + LoginThrottle::WINDOW) === 0, 'expired limit allows a subsequent attempt');
    foreach (['http' => false, 'native' => true, 'proxy' => true] as $mode => $secure) {
        $process = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $root, __FILE__, '--cookie', $mode],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        if (!is_resource($process)) throw new BaselineBlocked('PHP cookie configuration worker unavailable.');
        $result = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $status = proc_close($process);
        $cookie = json_decode($result, true, 512, JSON_THROW_ON_ERROR);
        baselineAssert($status === 0 && $cookie['secure'] === $secure && $cookie['httponly'] && $cookie['samesite'] === 'Lax',
            'cookie policy for ' . $mode . ' transport and untrusted forwarded header');
    }
} finally {
    foreach ($jobs as [$process, $output]) {
        proc_terminate($process);
        fclose($output);
        proc_close($process);
    }
    foreach (glob($directory . '/*') as $file) unlink($file);
    rmdir($directory);
}
