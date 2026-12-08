<?php

declare(strict_types=1);

$suites = [];
$add = static function (string $mode, array $names, array $groups, array $args = []) use (&$suites): void {
    foreach ($names as $name) {
        $id = pathinfo($name, PATHINFO_FILENAME);
        $suites[$id] = compact('mode', 'groups', 'args') + ['file' => $name];
    }
};
$add('php', [
    'run.php', 'account-layout.php', 'admin-list-unit.php', 'admin-management-unit.php',
    'admin-navigation-unit.php', 'bank-admin-unit.php', 'booking-inventory-unit.php', 'booking-management-unit.php',
    'booking-pr6-unit.php', 'catalog-unit.php', 'court-flow-layout.php', 'courts-unit.php', 'employee-details-unit.php', 'facility-address.php',
    'facility-unit.php', 'invoice-unit.php', 'pricing-unit.php', 'service-unit.php', 'vietqr-bank-unit.php',
], ['unit']);
$add('sqlite', [
    'booking-actions-unit.php', 'booking-history.php', 'booking-pr6-contract.php', 'court-prices.php',
    'customer-management.php', 'dashboard-unit.php', 'facility-services.php', 'manual-payment-sql-unit.php',
    'payment-verification-unit.php', 'receipt-confirmation-unit.php',
], ['unit']);
$add('sqlite', ['authorization-unit.php'], ['unit', 'authorization']);
$add('node', ['booking-modal.cjs', 'payment-state.cjs', 'schedule-interaction.cjs'], ['unit']);
$add('mysql', ['schema-baseline.php'], ['database'], ['--run']);
$add('mysql', ['pre-gis-migration.php'], ['database', 'legacy'], ['--run']);
$add('mysql', ['legacy-baseline.php'], ['database', 'legacy'], ['--run']);
$add('app', ['auth-integration.php'], ['integration', 'authorization'], ['--run']);
$add('app', ['security-boundaries.php'], ['integration', 'authorization'], ['--run']);
$add('php', ['login-throttle-concurrency.php'], ['authorization', 'concurrency']);
$add('app', ['catalog-integration.php', 'system-baseline.php'], ['integration'], ['--run']);
$add('app', ['invoice-pagination.php'], ['integration'], ['--run']);
$add('mysql', ['company-create-integration.php', 'high-bug-fixes-integration.php'], ['integration'], ['--run']);
$add('mysql', ['facility-migration-integration.php'], ['integration', 'legacy'], ['--run']);
$add('mysql', ['booking-integration.php', 'booking-expiry-integration.php', 'receipt-integration.php',
    'receipt-hold-http.php', 'employee-account-integration.php', 'transaction-baseline.php'], ['integration', 'concurrency'], ['--run']);
$add('chrome', ['booking-review.cjs', 'customer-management-browser.cjs', 'facility-services-browser.cjs'], ['browser']);
$suites['payment-result-browser'] = ['file' => 'receipt-hold-http.php', 'mode' => 'mysql-chrome',
    'groups' => ['browser'], 'args' => ['--run', '--result-browser'], 'completion' => '/^PASS: payment-result Chrome viewport checks complete\.$/m'];
$add('app-chrome', ['booking-history-browser.cjs'], ['browser']);
$add('playwright', ['admin-navigation.cjs','authorization-browser.cjs','bank-admin-browser.cjs','booking-polish-browser.cjs',
    'booking-pr6-browser.cjs','dashboard-browser.cjs','operations-polish-browser.cjs'], ['browser']);
$add('app-playwright', ['ui-smoke.cjs'], ['browser']);
$add('mysql-playwright', ['employee-scope-integration.php', 'repeat-booking-integration.php'], ['integration', 'browser'], ['--run']);
$add('mysql-chrome', ['employee-account-integration.php'], ['integration', 'browser'], ['--run', '--browser']);
$suites['employee-account-browser-suite'] = $suites['employee-account-integration'];
$suites['employee-account-integration']['mode'] = 'mysql';
$suites['employee-account-integration']['args'] = ['--run'];
$suites['employee-account-integration']['groups'] = ['integration', 'authorization', 'concurrency'];
$suites['employee-account-browser-suite']['mode'] = 'mysql-chrome';
$suites['employee-account-browser-suite']['args'] = ['--run', '--browser'];
$suites['employee-account-browser-suite']['groups'] = ['browser'];
foreach (['booking-browser-suite' => 'booking-integration', 'receipt-hold-browser-suite' => 'receipt-hold-http'] as $id => $parent) {
    $suites[$id] = $suites[$parent];
    $suites[$id]['mode'] = 'mysql-chrome';
    $suites[$id]['args'][] = '--browser';
    $suites[$id]['groups'] = ['browser'];
}
$add('powershell', ['http-smoke.ps1'], ['integration']);
foreach (['booking-integration' => '/^PASS: \d+ isolated booking integration checks\.$/m',
    'booking-browser-suite' => '/^PASS: \d+ isolated booking integration checks\.$/m',
    'receipt-hold-http' => '/^PASS \d+ HTTP checks$/m', 'receipt-hold-browser-suite' => '/^PASS \d+ HTTP checks$/m',
    'employee-account-browser-suite' => '/^PASS: \d+ MySQL\/HTTP\/concurrency checks/m'] as $name => $pattern) {
    $suites[$name]['completion'] = $pattern;
}
$add('manual', ['apache-access', 'mobile-real-device', 'external-qr'], ['manual']);
$suites['apache-access']['reason'] = 'Apache rewrite and private directory checks require a dedicated XAMPP virtual host.';
$suites['mobile-real-device']['reason'] = 'Physical device and assistive technology checks are manual.';
$suites['external-qr']['reason'] = 'Live VietQR and banking transactions are out of scope.';
return $suites;
