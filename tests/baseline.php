<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require __DIR__ . '/support/runner.php';

$catalogue = require __DIR__ . '/support/suites.php';
$groups = ['unit', 'integration', 'authorization', 'database', 'legacy', 'concurrency', 'browser', 'manual'];
$selection = array_slice($argv, 1);
$serve = $selection === ['--serve'];
if ($selection === ['--list']) {
    foreach ($catalogue as $name => $suite) {
        echo $name . ' [' . implode(', ', $suite['groups']) . '] ' . $suite['mode'] . PHP_EOL;
    }
    exit;
}
if ($serve) {
    $selection = [];
} elseif (!$selection || $selection === ['--all']) {
    $selection = array_keys($catalogue);
} else {
    $suites = [];
    foreach ($selection as $selector) {
        if (isset($catalogue[$selector])) {
            $suites[] = $selector;
        } elseif (in_array($selector, $groups, true)) {
            foreach ($catalogue as $name => $suite) {
                if (in_array($selector, $suite['groups'], true)) {
                    $suites[] = $name;
                }
            }
        } else {
            fwrite(STDERR, "Unknown suite or group. Use --list.\n");
            exit(2);
        }
    }
    $selection = array_values(array_unique($suites));
}

try {
    exit((new BaselineRunner(dirname(__DIR__)))->run(array_intersect_key($catalogue, array_flip($selection)), $serve));
} catch (Throwable $exception) {
    fwrite(STDERR, 'BLOCKED [environment] ' . $exception->getMessage() . PHP_EOL);
    exit(2);
}
