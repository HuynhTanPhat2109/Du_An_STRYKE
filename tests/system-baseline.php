<?php

declare(strict_types=1);

require __DIR__ . '/support/baseline.php';
require dirname(__DIR__) . '/vendor/autoload.php';

$pdo = baselineConnection();
$base = baselineHttpUrl();
baselineAssert(!baselineHttpMatches($base, str_repeat('0', 32)), 'HTTP identity rejects a mismatched run key');
$fixture = json_decode(file_get_contents(getenv('STRYKE_BASELINE_FIXTURE')), true, 512, JSON_THROW_ON_ERROR);

$request = static function ($client, string $route, array $query = [], ?array $post = null) use ($base): array {
    curl_setopt_array($client, [
        CURLOPT_URL => $base . '/index.php?' . http_build_query(['route' => $route] + $query),
        CURLOPT_POST => $post !== null,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 10,
    ]);
    if ($post !== null) {
        curl_setopt($client, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = curl_exec($client);
    if (!is_string($body)) {
        throw new BaselineBlocked('The isolated web server did not respond.');
    }
    return [curl_getinfo($client, CURLINFO_RESPONSE_CODE), $body];
};
$session = static function () {
    $client = curl_init();
    curl_setopt($client, CURLOPT_COOKIEFILE, '');
    return $client;
};
$guest = $session();
baselineAssert($request($guest, '/courts')[0] === 200 && $request($guest, '/booking/history')[0] === 303, 'guest can browse but booking history needs login');
foreach ($fixture['users'] as $role => $user) {
    $clients[$role] = $client = $session();
    [, $login] = $request($client, '/login');
    preg_match('/name="_token" value="([^"]+)"/', $login, $matches);
    baselineAssert(isset($matches[1]) && $request($client, '/login', [], [
        '_token' => $matches[1], 'username' => $user, 'password' => $fixture['password'],
    ])[0] === 303, 'real HTTP login ' . $role);
}

$booking = $fixture['bookings']['paid'];
$invoice = $fixture['invoices']['paid'];
foreach (['/booking/wait' => ['id' => $booking], '/payment/status' => ['booking_id' => $booking],
    '/invoices/show' => ['id' => $invoice]] as $route => $query) {
    $owner = $request($clients['customerA'], $route, $query)[0];
    $foreign = $request($clients['customerB'], $route, $query)[0];
    baselineAssert($owner === 200 && in_array($foreign, [403, 404], true), $route . ' checks customer ownership');
}
$roles = [
    'root' => [true, true, true],
    'companyA' => [true, true, false], 'companyB' => [false, false, true],
    'facilityA' => [true, false, false], 'facilityB' => [false, false, true],
    'staffA' => [true, false, false], 'staffA2' => [false, true, false], 'staffB' => [false, false, true],
];
foreach ($roles as $role => $expected) {
    foreach (['paid', 'completed', 'other'] as $index => $key) {
        $status = $request($clients[$role], '/admin/bookings/show', ['id' => $fixture['bookings'][$key]])[0];
        baselineAssert($expected[$index] ? $status === 200 : in_array($status, [403, 404], true),
            'backend admin booking scope ' . $role . '/' . $key . ' (HTTP ' . $status . ')');
    }
}
foreach (['/admin/companies', '/admin/contracts', '/admin/employees'] as $route) {
    baselineAssert($request($clients['root'], $route)[0] === 200 && $request($clients['customerA'], $route)[0] === 403,
        'admin route and role gate ' . $route);
}
$contracts = new App\Services\ContractService($pdo);
$before = count($contracts->byCompany($fixture['companies']['a']));
try {
    $contracts->create(['ma_cong_ty' => (string) $fixture['companies']['a'], 'so_hop_dong' => 'FIXTURE-INVALID-DATES',
        'ngay_ky' => '2026-01-01', 'ngay_bat_dau' => '2026-03-01', 'ngay_ket_thuc' => '2026-02-01',
        'phi_nhuong_quyen' => '1000', 'ty_le_phi' => '5', 'trang_thai' => 'HIEU_LUC']);
    baselineAssert(false, 'reversed contract dates are rejected');
} catch (App\Services\ValidationException $error) {
    baselineAssert(isset($error->errors['ngay_ket_thuc']) && count($contracts->byCompany($fixture['companies']['a'])) === $before,
        'reversed contract dates rejected without writes');
}
$bookingService = new App\Services\BookingService($pdo);
$selection = ['facility' => $fixture['facilities']['a'], 'date' => $fixture['date'], 'slots' => [
    ['court' => $fixture['courts']['second'], 'start' => '11:30', 'end' => '12:00'],
    ['court' => $fixture['courts']['second'], 'start' => '12:00', 'end' => '12:30'],
]];
$quote = $bookingService->quote($selection, ['services' => [$fixture['services']['water'] => 1], 'note' => '']);
baselineAssert($quote['court_total'] === '90000.00' && $quote['service_total'] === '10000.00' && $quote['total'] === '100000.00',
    'quote crosses price boundary and includes stock-backed service');
$rejectQuote = static function (array $selection, array $extras, string $label) use ($bookingService): void {
    try {
        $bookingService->quote($selection, $extras);
        baselineAssert(false, $label);
    } catch (Core\HttpException $error) {
        baselineAssert(in_array($error->status, [409, 422], true), $label);
    }
};
$rejectQuote($selection, ['services' => [$fixture['services']['empty'] => 1], 'note' => ''], 'out-of-stock service rejected on real SQL');
$selection['slots'] = [['court' => $fixture['courts']['unpriced'], 'start' => '11:30', 'end' => '12:00']];
$rejectQuote($selection, ['services' => [], 'note' => ''], 'current backend rejects a slot without a price (BK-03 display tracked separately)');
$customers = ['companyA', 'facilityA', 'staffA'];
foreach ($customers as $role) {
    baselineAssert($request($clients[$role], '/admin/customers')[0] === 200, 'scoped customer list serves ' . $role);
}
$model = new App\Models\Dashboard($pdo);
$scopes = [
    [null, null, 3],
    [$fixture['companies']['a'], null, 2],
    [$fixture['companies']['a'], $fixture['facilities']['a'], 1],
    [null, PHP_INT_MAX, 0],
];
foreach ($scopes as [$company, $facility, $count]) {
    $row = $model->revenue(compact('company', 'facility'), null)[0];
    baselineAssert((int) $row['bookings'] === $count && (int) $row['total'] === $count * 40000,
        'dashboard paid amounts and scope => ' . $count . ' bookings');
}
$paid = $fixture['bookings']['paid'];
$pdo->exec("INSERT INTO chi_tiet_dat_san (ma_dat_san,ma_san,ten_san_snapshot,ngay_choi,gio_bat_dau,gio_ket_thuc,don_gia,thanh_tien)
    SELECT ma_dat_san,ma_san,ten_san_snapshot,ngay_choi,'18:00:00','18:30:00',don_gia,0 FROM chi_tiet_dat_san WHERE ma_dat_san=$paid");
$row = $model->revenue(['company' => null, 'facility' => null], null)[0];
baselineAssert((int) $row['bookings'] === 3 && (int) $row['total'] === 120000, 'extra detail rows do not multiply revenue');
$checks = [];
$expiredId = $fixture['bookings']['expired'];
$modelBooking = new App\Models\Booking($pdo);
$modelPayment = new App\Models\ThanhToan($pdo);
$expiredBefore = $modelBooking->find($expiredId);
$paymentBefore = $modelPayment->findByBookingId($expiredId);
try {
    $actor = (new App\Models\TaiKhoan($pdo))->identity($fixture['accounts']['root']);
    (new App\Services\BookingManagementService($pdo))->cancelBookingByAdmin($expiredId, 'Synthetic review of a terminal booking', $actor);
    $checks[] = 'OPS-EXPIRY: admin service accepted cancellation of an already expired booking';
} catch (App\Services\ValidationException $error) {
    baselineAssert(isset($error->errors['booking']), 'only booking-state rejection satisfies the expired cancellation guard');
}
$expiredAfter = $modelBooking->find($expiredId);
$paymentAfter = $modelPayment->findByBookingId($expiredId);
if ($expiredAfter !== $expiredBefore || $paymentAfter !== $paymentBefore) {
    $checks[] = 'OPS-EXPIRY: persisted booking/payment changed from '
        . $expiredBefore['trang_thai_dat_san'] . '/' . $paymentBefore['trang_thai'] . ' to '
        . $expiredAfter['trang_thai_dat_san'] . '/' . $paymentAfter['trang_thai'];
}
baselineAssert($request($clients['customerA'], '/invoices', ['per_page' => 10])[0] === 200,
    'customer invoice list opens with explicit per_page');
[$status, $html] = $request($clients['customerA'], '/invoices');
if ($status === 500) {
    $checks[] = 'INV-01 invoice listing without per_page returned HTTP 500 (target PR 1A)';
} else {
    baselineAssert($status === 200 && !str_contains($html, '500 Internal Server Error'), 'invoice list opens with default per_page');
}
foreach ($checks as $error) {
    echo 'FAIL: ' . $error . PHP_EOL;
}
exit($checks ? 1 : 0);
