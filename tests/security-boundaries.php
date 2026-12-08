<?php

declare(strict_types=1);

use App\Services\LoginThrottle;
use App\Services\ReceiptImage;

require __DIR__ . '/support/baseline.php';
require dirname(__DIR__) . '/vendor/autoload.php';

$pdo = baselineConnection();
$base = baselineHttpUrl();
$fixture = json_decode(file_get_contents(getenv('STRYKE_BASELINE_FIXTURE')), true, 512, JSON_THROW_ON_ERROR);
$booking = $fixture['bookings']['review'];
$path = baselineReceiptFixture($booking);
$image = file_get_contents(baselineSandbox() . '/storage/' . $path);
$pdo->prepare('UPDATE thanh_toan SET anh_minh_chung=NULL, ghi_chu=? WHERE ma_dat_san=?')
    ->execute([ReceiptImage::appendReceiptToNote(null, 'uploads/' . $path), $booking]);

$client = static function (): CurlHandle {
    $curl = curl_init();
    curl_setopt_array($curl, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 10]);
    return $curl;
};
$request = static function (CurlHandle $curl, string $route, array $query = [], ?array $post = null, array $headers = []) use ($base): array {
    curl_setopt($curl, CURLOPT_URL, $base . '/index.php?' . http_build_query(['route' => $route] + $query));
    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
    if ($post === null) {
        curl_setopt($curl, CURLOPT_HTTPGET, true);
    } else {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $result = curl_exec($curl);
    if ($result === false) throw new BaselineBlocked('Sandbox HTTP server unavailable.');
    $offset = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), substr($result, 0, $offset), substr($result, $offset)];
};
$token = static function (string $body): string {
    if (!preg_match('/name="_token" value="([a-f0-9]{64})"/', $body, $parts)) throw new RuntimeException('Missing CSRF field.');
    return $parts[1];
};

$guest = $client();
baselineAssert($request($guest, '/booking/receipt', ['id' => $booking])[0] === 303
    && $request($guest, '/payment/qr', ['booking_id' => $booking])[0] === 303, 'guest cannot access payment images');
foreach (['customerA' => 200, 'customerB' => 404, 'staffA' => 200, 'staffA2' => 404, 'facilityA' => 200,
    'facilityB' => 404, 'companyA' => 200, 'companyB' => 404, 'root' => 200] as $role => $expected) {
    $clients[$role] = $curl = $client();
    [, $headers, $form] = $request($curl, '/login');
    if ($role === 'customerA') {
        baselineAssert(preg_match('/^Set-Cookie: sports_session=.*HttpOnly.*SameSite=Lax/im', $headers) === 1
            && !preg_match('/^Set-Cookie: sports_session=.*; secure(?:;|\r?$)/im', $headers), 'HTTP localhost session cookie uses HttpOnly and Lax');
    }
    baselineAssert($request($curl, '/login', [], ['_token' => $token($form), 'username' => $fixture['users'][$role],
        'password' => $fixture['password']])[0] === 303, 'fixture login ' . $role);
    [$status, $headers, $body] = $request($curl, '/booking/receipt', ['id' => $booking]);
    baselineAssert($status === $expected && ($expected === 200
        ? $body === $image && str_contains($headers, 'Cache-Control: private, no-store')
        : $body !== $image), 'legacy receipt authorization ' . $role);
}

$owner = $clients['customerA'];
baselineAssert($request($owner, '/booking/history/receipt', ['id' => $booking])[2] === $image
    && $request($clients['customerB'], '/booking/history/receipt', ['id' => $booking])[0] === 404, 'history receipt uses the same owner boundary');
$otherToken = $token($request($clients['customerB'], '/account')[2]);
baselineAssert($request($clients['customerB'], '/booking/receipt', [], ['id' => $booking, '_token' => $otherToken])[0] === 404,
    'upload is rejected before file processing when the booking belongs to another customer');
baselineAssert($request($owner, '/payment/qr', ['ref' => 'FIXTURE-other'])[0] === 404
    && $request($owner, '/payment/qr', ['booking_id' => [$booking]])[0] === 404
    && $request($clients['staffA'], '/payment/qr', ['booking_id' => $booking])[0] === 403, 'QR rejects other customers, non-scalar IDs and staff without QR access');
baselineAssert(ReceiptImage::file('receipts/../' . basename($path), $booking) === null
    && ReceiptImage::file($path, $booking + 1) === null, 'receipt resolver rejects paths outside its filename contract and other booking IDs');

$oldSession = '';
foreach (curl_getinfo($owner, CURLINFO_COOKIELIST) as $entry) {
    $fields = explode("\t", $entry);
    if (($fields[5] ?? '') === 'sports_session') $oldSession = $fields[6];
}
$logoutToken = $token($request($owner, '/account')[2]);
baselineAssert($oldSession !== '' && $request($owner, '/logout', [], ['_token' => $logoutToken])[0] === 303, 'POST logout succeeds with CSRF');
baselineAssert($request($client(), '/account', [], null, ['Cookie: sports_session=' . $oldSession])[0] === 303, 'previous authenticated session cannot be reused after logout');

$role = $pdo->query("SELECT ma_vai_tro FROM vai_tro WHERE ten_vai_tro='QUAN_TRI_TAP_DOAN'")->fetchColumn();
$otherAccount = $fixture['accounts']['customerB'];
$pdo->prepare('UPDATE tai_khoan SET ma_vai_tro=? WHERE ma_tai_khoan=?')->execute([$role, $otherAccount]);
baselineAssert($request($clients['customerB'], '/admin')[0] === 303, 'role change invalidates old authentication instead of elevating it');

$form = $token($request($guest, '/login')[2]);
$failed = ['_token' => $form, 'username' => $fixture['users']['customerA'], 'password' => 'WrongFixturePassword'];
$status = 0;
for ($attempt = 0; $attempt <= LoginThrottle::LIMIT; $attempt++) {
    [$status, $headers, $body] = $request($guest, '/login', [], $failed, ['X-Forwarded-For: 192.0.2.' . ($attempt + 1)]);
    if ($status === 429) break;
    baselineAssert($status === 422 && str_contains($body, 'Tên đăng nhập hoặc mật khẩu không chính xác'), 'invalid credentials use generic response');
}
baselineAssert($status === 429 && str_contains($headers, 'Retry-After:'), 'varying forwarded headers cannot bypass the per-address limiter');
