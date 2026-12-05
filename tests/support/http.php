<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    return;
}
require __DIR__ . '/baseline.php';
baselineConnection();
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/__baseline') {
    echo getenv('STRYKE_BASELINE_HTTP_KEY');
    return;
}
if (str_starts_with($_SERVER['REQUEST_URI'], '/assets/')) {
    return false;
}
$_SERVER['REMOTE_ADDR'] = 'baseline-' . getenv('STRYKE_BASELINE_HTTP_KEY');
require dirname(__DIR__, 2) . '/public/index.php';
