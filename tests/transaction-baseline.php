<?php

declare(strict_types=1);

require __DIR__ . '/support/baseline.php';
require dirname(__DIR__) . '/vendor/autoload.php';
date_default_timezone_set('Asia/Ho_Chi_Minh');

if (($argv[1] ?? '') === '--worker') {
    $path = $argv[2];
    $input = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $_ENV['DB_NAME'] = $input['schema'];
    $pdo = baselineConnection();
    file_put_contents($path . '.ready', (string) $pdo->query('SELECT CONNECTION_ID()')->fetchColumn());
    try {
        $result = match ($input['action']) {
            'book' => (new App\Services\BookingService($pdo))->confirm(...$input['args']),
            'settle' => (new App\Services\BookingManagementService($pdo))->confirmBookingAndPayment(...$input['args']),
            'expire' => (new App\Models\Booking($pdo))->expire(...$input['args']),
            'invoice' => (static function () use ($pdo, $input) {
                $pdo->beginTransaction();
                $result = (new App\Services\InvoiceService($pdo))->createInvoice(...$input['args']);
                $pdo->commit();
                return $result;
            })(),
        };
        echo json_encode(['ok' => true, 'result' => $result], JSON_THROW_ON_ERROR);
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['ok' => false, 'error' => get_class($error), 'message' => $error->getMessage(),
            'status' => $error instanceof Core\HttpException ? $error->status : null], JSON_THROW_ON_ERROR);
    }
    exit;
}

$pdo = baselineConnection(false);
$schema = 'stryke_race_' . bin2hex(random_bytes(6));
$pdo->exec("CREATE DATABASE $schema CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE $schema");
baselineSchema($pdo);
$fixture = baselinePristineFixture($pdo);

$observer = baselineConnection(); // Autocommit connection for fresh InnoDB metadata while $pdo holds the blocker.
$race = static function (string $block, array $requests) use ($pdo, $observer, $schema): array {
    $directory = dirname(__DIR__) . '/storage/temp/race-' . bin2hex(random_bytes(6));
    mkdir($directory, 0700);
    $workers = [];
    $pdo->beginTransaction();
    try {
        $pdo->query($block)->fetchAll();
        foreach ($requests as $i => [$action, $args]) {
            $input = $directory . '/' . $i;
            file_put_contents($input, json_encode(compact('schema', 'action', 'args'), JSON_THROW_ON_ERROR));
            $process = proc_open([PHP_BINARY, '-d', 'variables_order=EGPCS', __FILE__, '--worker', $input],
                [0 => ['pipe', 'r'], 1 => ['file', $input . '.out', 'w'], 2 => ['file', $input . '.err', 'w']], $pipes,
                dirname(__DIR__), null, ['bypass_shell' => true]);
            if (!is_resource($process)) {
                throw new BaselineBlocked('Could not launch an independent SQL worker.');
            }
            fclose($pipes[0]);
            $workers[] = [$process, $input];
        }
        $waiting = $observer->prepare("SELECT COUNT(*) FROM information_schema.PROCESSLIST
            WHERE ID IN (?, ?) AND COMMAND = 'Execute' AND INFO LIKE '%FOR UPDATE%'");
        // Some MariaDB builds expose an incomplete INNODB_TRX snapshot while
        // both prepared locking statements are still waiting in Statistics.
        // Observe both workers inside locking SQL twice while holding the blocker.
        $until = microtime(true) + 8;
        $count = 0;
        $observations = 0;
        do {
            $ids = array_map(static fn(array $worker): int => is_file($worker[1] . '.ready')
                ? (int) file_get_contents($worker[1] . '.ready') : 0, $workers);
            if (!in_array(0, $ids, true)) {
                $waiting->execute($ids);
                $count = (int) $waiting->fetchColumn();
            }
            $observations = $count === count($workers) ? $observations + 1 : 0;
            if ($observations >= 2) {
                break;
            }
            usleep(50000);
        } while (microtime(true) < $until);
        if ($observations < 2) {
            $states = $observer->prepare('SELECT ID, COMMAND, STATE, INFO FROM information_schema.PROCESSLIST WHERE ID IN (?, ?)');
            $states->execute($ids);
            fwrite(STDERR, json_encode($states->fetchAll()) . PHP_EOL);
            foreach ($workers as [, $input]) {
                $stderr = trim((string) file_get_contents($input . '.err'));
                $stdout = trim((string) file_get_contents($input . '.out'));
                if ($stderr !== '' || $stdout !== '') {
                    fwrite(STDERR, 'SQL worker: ' . ($stderr ?: $stdout) . PHP_EOL);
                }
            }
            throw new BaselineBlocked('Concurrent locking SQL evidence: ' . $count . '/' . count($workers) . ' workers, connections ' . implode(',', $ids) . '.');
        }
        $pdo->commit();
        $result = [];
        foreach ($workers as [$process, $input]) {
            $until = microtime(true) + 12;
            do {
                $status = proc_get_status($process);
                if (!$status['running']) {
                    break;
                }
                usleep(50000);
            } while (microtime(true) < $until);
            if ($status['running']) {
                throw new BaselineBlocked('Timed out waiting for an independent worker.');
            }
            $output = trim((string) file_get_contents($input . '.out'));
            $result[] = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        }
        return $result;
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($workers as [$process]) {
            if (proc_get_status($process)['running']) {
                proc_terminate($process);
            }
            proc_close($process);
        }
    }
};

$service = new App\Services\BookingService($pdo);
$facility = $fixture['facilities']['a'];
$company = $fixture['companies']['a'];
$companyLock = "SELECT ma_cong_ty FROM cong_ty_nhuong_quyen WHERE ma_cong_ty=$company FOR UPDATE";
$pick = static function (string $from, string $to, string $court = 'a') use ($fixture, $facility): array {
    return ['facility' => $facility, 'date' => $fixture['date'], 'slots' => [['court' => $fixture['courts'][$court], 'start' => $from, 'end' => $to]]];
};
$none = ['services' => [], 'note' => ''];
$make = static function (string $customer, array $slot, array $extras) use ($fixture, $service): array {
    return [$fixture['customers'][$customer], bin2hex(random_bytes(32)), $slot, $extras, $service->quote($slot, $extras)['fingerprint']];
};
$extras = ['services' => [$fixture['services']['water'] => 3], 'note' => ''];
$wide = $pick('20:00', '20:30');
$wide['slots'][] = $pick('20:30', '21:00')['slots'][0];
$cases = [
    ['same court and slot', $pick('16:00', '16:30'), $pick('16:00', '16:30'), $none, 1],
    ['different courts', $pick('16:30', '17:00'), $pick('16:30', '17:00', 'second'), $none, 2],
    ['adjacent slots', $pick('17:00', '17:30'), $pick('17:30', '18:00'), $none, 2],
    ['different courts with limited shared stock', $pick('18:00', '18:30'), $pick('18:00', '18:30', 'second'), $extras, 1],
    ['partially overlapping selections', $wide, $pick('20:30', '21:00'), $none, 1],
];
$stockBooking = null;
foreach ($cases as [$case, $a, $b, $services, $expected]) {
    $responses = $race($companyLock, [['book', $make('customerA', $a, $services)], ['book', $make('customerB', $b, $services)]]);
    $success = array_values(array_filter($responses, static fn(array $result): bool => $result['ok']));
    $rejected = array_filter($responses, static fn(array $result): bool => isset($result['status']));
    baselineAssert(count($success) === $expected && count($rejected) === 2 - $expected
        && array_filter($rejected, static fn(array $result): bool => $result['status'] !== 409) === [],
        'two SQL workers observed executing locking statements, then ' . $case);
    if ($services !== $none) {
        $stockBooking = $success[0]['result'];
    }
}

$payments = new App\Services\PaymentService($pdo);
$total = $service->quote($pick('19:00', '19:30'))['total'];
$booking = $service->confirm(...$make('customerA', $pick('19:00', '19:30'), $none));
$payment = $payments->createPaymentRequest($booking, $total);
$actor = (new App\Models\TaiKhoan($pdo))->identity($fixture['accounts']['root']);
$settle = [$booking, 'FIXTURE-RACE-TXN', $total, null, null, $actor];
$bookingLock = "SELECT ma_dat_san FROM dat_san WHERE ma_dat_san=$booking FOR UPDATE";
$responses = $race($bookingLock, [['settle', $settle], ['settle', $settle]]);
baselineAssert(count(array_filter($responses, static fn(array $result): bool => $result['ok'] && ($result['result']['success'] ?? false))) === 1
    && count(array_filter($responses, static fn(array $result): bool => ($result['status'] ?? null) === 409)) === 1,
    'one worker completes settlement and the competing request explicitly conflicts');
baselineAssert((int) $pdo->query("SELECT COUNT(*) FROM hoa_don WHERE ma_dat_san=$booking")->fetchColumn() === 1,
    'concurrent approval of the same payment creates one invoice');
baselineAssert($payments->getPayment($payment['payment_id'])['trang_thai'] === 'THANH_CONG'
    && $pdo->query("SELECT trang_thai_dat_san FROM dat_san WHERE ma_dat_san=$booking")->fetchColumn() === 'DA_XAC_NHAN',
    'concurrent settlement persists the matching booking and payment');

$invoiceBooking = $fixture['bookings']['paid'];
$invoicePayment = $fixture['payments']['paid'];
$pdo->exec("DELETE FROM hoa_don WHERE ma_dat_san=$invoiceBooking");
$invoiceRequest = ['invoice', [$invoiceBooking, $invoicePayment]];
$responses = $race("SELECT ma_dat_san FROM dat_san WHERE ma_dat_san=$invoiceBooking FOR UPDATE", [$invoiceRequest, $invoiceRequest]);
baselineAssert(count(array_filter($responses, static fn(array $result): bool => $result['ok'])) === 1
    && (int) $pdo->query("SELECT COUNT(*) FROM hoa_don WHERE ma_dat_san=$invoiceBooking")->fetchColumn() === 1, 'two direct invoice requests persist exactly one invoice');

$rollbackTotal = $pdo->query("SELECT tong_tien_tam_tinh FROM dat_san WHERE ma_dat_san=$stockBooking")->fetchColumn();
$stockPayment = $payments->createPaymentRequest($stockBooking, $rollbackTotal);
$stockId = $fixture['services']['water'];
try {
    $pdo->exec("CREATE TRIGGER fixture_invoice_failure BEFORE INSERT ON hoa_don FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='PR0 rollback checkpoint'");
    try {
        (new App\Services\BookingManagementService($pdo))->confirmBookingAndPayment($stockBooking, 'FIXTURE-ROLLBACK-TXN', $rollbackTotal, null, null, $actor);
        baselineAssert(false, 'forced invoice failure reaches rollback');
    } catch (PDOException $error) {
        baselineAssert(str_contains($error->getMessage(), 'PR0 rollback checkpoint'), 'simulated invoice failure came from the database trigger');
    }
} finally {
    $pdo->exec('DROP TRIGGER IF EXISTS fixture_invoice_failure');
}
baselineAssert($payments->getPayment($stockPayment['payment_id'])['trang_thai'] === 'CHO_THANH_TOAN'
    && $pdo->query("SELECT trang_thai_dat_san FROM dat_san WHERE ma_dat_san=$stockBooking")->fetchColumn() === 'CHO_THANH_TOAN'
    && (int) $pdo->query("SELECT so_luong_ton FROM dich_vu WHERE ma_dich_vu=$stockId")->fetchColumn() === 4
    && (int) $pdo->query("SELECT COUNT(*) FROM hoa_don WHERE ma_dat_san=$stockBooking")->fetchColumn() === 0, 'invoice failure rolls back payment, booking and inventory');
