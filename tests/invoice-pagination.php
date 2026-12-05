<?php

declare(strict_types=1);

use App\Models\HoaDon;
use App\Services\InvoiceService;

require __DIR__ . '/support/baseline.php';
require dirname(__DIR__) . '/vendor/autoload.php';

$pdo = baselineConnection();
$base = baselineHttpUrl();
$fixture = json_decode(file_get_contents(getenv('STRYKE_BASELINE_FIXTURE')), true, 512, JSON_THROW_ON_ERROR);
$customerA = $fixture['customers']['customerA'];
$facilityA = $fixture['facilities']['a'];
$date = '2026-01-10';
$ids = [];
$pdo->beginTransaction();
try {
    $booking = $pdo->prepare("INSERT INTO dat_san (ma_co_so, ma_khach_hang, ngay_tao, bat_dau_giu_san_luc,
        het_han_giu_san_luc, trang_thai_dat_san, tong_tien_san, tong_tien_tam_tinh)
        VALUES (?, ?, ?, ?, ?, 'DA_XAC_NHAN', 40000, 40000)");
    $payment = $pdo->prepare("INSERT INTO thanh_toan (ma_dat_san, ma_tham_chieu, so_tien, trang_thai, so_tien_thuc_nhan,
        ngay_thanh_toan, ma_giao_dich) VALUES (?, ?, 40000, 'THANH_CONG', 40000, ?, ?)");
    $invoice = $pdo->prepare('INSERT INTO hoa_don (ma_dat_san, ma_thanh_toan, so_hoa_don, ngay_lap, tien_san, tong_tien)
        VALUES (?, ?, ?, ?, 40000, 40000)');
    for ($i = 1; $i <= 23; $i++) {
        $number = 'PR1A-PAGE-' . $i;
        $booking->execute([$facilityA, $customerA, $date . ' 09:58:00', $date . ' 09:58:00', $date . ' 10:04:00']);
        $bookingId = (int) $pdo->lastInsertId();
        $payment->execute([$bookingId, $number, $date . ' 10:00:00', 'TXN-' . $number]);
        $invoice->execute([$bookingId, (int) $pdo->lastInsertId(), $number, $date . ' 10:00:00']);
        $ids[] = (int) $pdo->lastInsertId();
    }
    $pdo->commit();
} catch (Throwable $error) {
    $pdo->rollBack();
    throw new BaselineFixtureError('Could not seed invoice pagination fixtures.', 0, $error);
}
$ids = array_reverse($ids);
$paid = $fixture['invoices']['paid'];
$completed = $fixture['invoices']['completed'];
$other = $fixture['invoices']['other'];
$customerRows = [...$ids, $completed, $paid];
$allRows = [...$ids, $other, $completed, $paid];

$request = static function (CurlHandle $client, string $route, array $query = [], ?array $post = null) use ($base): array {
    curl_setopt_array($client, [
        CURLOPT_URL => $base . '/index.php?' . http_build_query(['route' => $route] + $query),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 10,
    ]);
    if ($post === null) {
        curl_setopt($client, CURLOPT_HTTPGET, true);
    } else {
        curl_setopt($client, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = curl_exec($client);
    if (!is_string($body)) {
        throw new BaselineBlocked('The isolated invoice web server did not respond.');
    }
    return [curl_getinfo($client, CURLINFO_RESPONSE_CODE), $body];
};

$guest = curl_init();
baselineAssert($request($guest, '/invoices')[0] === 303 && $request($guest, '/admin/invoices')[0] === 303,
    'guest still needs authentication for both invoice lists');
foreach (['customerA', 'customerB', 'root', 'companyA', 'companyB', 'facilityA', 'staffA', 'staffA2'] as $role) {
    $clients[$role] = $client = curl_init();
    curl_setopt($client, CURLOPT_COOKIEFILE, '');
    [, $html] = $request($client, '/login');
    preg_match('/name="_token" value="([^"]+)"/', $html, $match);
    baselineAssert(isset($match[1]) && $request($client, '/login', [], [
        '_token' => $match[1], 'username' => $fixture['users'][$role], 'password' => $fixture['password'],
    ])[0] === 303, 'HTTP invoice test login ' . $role);
}

$links = static function (string $html, string $route): array {
    preg_match_all('/href="([^"]+)"/', $html, $matches);
    $links = [];
    foreach ($matches[1] as $href) {
        parse_str(parse_url(html_entity_decode($href), PHP_URL_QUERY) ?? '', $query);
        if (($query['route'] ?? '') === $route) {
            $links[] = $query;
        }
    }
    return $links;
};
$list = static function (string $role, string $route, array $query, array $expected, string $case) use ($clients, $request, $links): string {
    [$status, $html] = $request($clients[$role], $route, $query);
    $actual = array_map('intval', array_column($links($html, $route . '/show'), 'id'));
    baselineAssert($status === 200 && $actual === $expected, "$case (HTTP $status, invoice IDs in descending order)");
    return $html;
};

foreach (['/invoices' => ['customerA', $customerRows], '/admin/invoices' => ['root', $allRows]] as $route => [$role, $rows]) {
    $list($role, $route, [], array_slice($rows, 0, 10), "$route defaults without query parameters");
    $list($role, $route, ['page' => '2'], array_slice($rows, 10, 10), "$route missing per_page on page 2");
    $list($role, $route, ['per_page' => '20'], array_slice($rows, 0, 20), "$route accepts 20 per page");
    $list($role, $route, ['per_page' => '50'], $role === 'root' ? $rows : array_slice($rows, 0, 10), "$route page-size allowlist");
    $list($role, $route, ['page' => '3'], array_slice($rows, 20), "$route last page");
    $list($role, $route, ['page' => (string) PHP_INT_MAX], array_slice($rows, 20), "$route large valid page clamps to last");
    foreach (['', 'text', '0', '-10', '20.5', '999', str_repeat('9', 30), ['10']] as $value) {
        $list($role, $route, ['per_page' => $value], array_slice($rows, 0, 10), "$route invalid page size " . json_encode($value));
    }
    foreach (['', 'text', '0', '-2', '2.5', str_repeat('9', 30), ['2']] as $value) {
        $list($role, $route, ['page' => $value], array_slice($rows, 0, 10), "$route invalid page " . json_encode($value));
    }

    $filters = ['q' => 'PR1A-PAGE-', 'date_from' => $date, 'date_to' => $date, 'per_page' => '20'];
    if ($role === 'root') {
        $filters += ['status' => 'DA_LAP', 'facility_id' => (string) $facilityA];
    }
    $html = $list($role, $route, $filters, array_slice($ids, 0, 20), "$route filtered first page");
    $sizeField = $role === 'root' ? '<option value="20" selected>' : 'type="hidden" name="per_page" value="20"';
    baselineAssert(str_contains($html, $sizeField), "$route filter form carries the selected page size");
    $next = array_values(array_filter($links($html, $route), static fn(array $link): bool => ($link['page'] ?? '') === '2'));
    baselineAssert(count($next) === 1 && !array_diff_assoc($filters, $next[0]), "$route page link preserves all filters and size");
    $list($role, $route, $next[0], array_slice($ids, 20), "$route follows filtered page link");
    $list($role, $route, array_replace($filters, ['per_page' => '10']), array_slice($ids, 0, 10), "$route changing size preserves results");
    $list($role, $route, array_replace($filters, ['date_from' => '2026-01-11', 'date_to' => '2026-01-11']), [],
        "$route date filter excludes invoices outside the range");
    if ($role === 'root') {
        $list($role, $route, array_replace($filters, ['status' => 'HUY']), [], "$route status filter excludes issued invoices");
    }

    $html = $list($role, $route, ['q' => 'PR1A-NO-MATCH', 'page' => '7'], [], "$route empty list");
    baselineAssert(!str_contains($html, 'aria-label="Phân trang hóa đơn"') && str_contains($html,
        $role === 'root' ? 'Không tìm thấy hóa đơn nào' : 'Bạn chưa có hóa đơn thanh toán nào'), "$route empty state without page links");
}

$list('customerB', '/invoices', ['page' => '2', 'per_page' => '20'], [$other], 'customer B only sees their own invoice');
$list('companyA', '/admin/invoices', ['page' => '2', 'per_page' => '20'], array_slice($customerRows, 20), 'company A sees both of its facilities only');
$list('companyB', '/admin/invoices', ['page' => '2', 'per_page' => '20'], [$other], 'company B only sees its own facilities');
$list('companyA', '/admin/invoices', ['facility_id' => $fixture['facilities']['b']], [], 'company filter cannot widen company scope');
foreach (['facilityA', 'staffA'] as $role) {
    $list($role, '/admin/invoices', ['page' => '3', 'facility_id' => $fixture['facilities']['b']],
        [...array_slice($ids, 20), $paid], "$role is restricted to the assigned facility");
}
$list('staffA2', '/admin/invoices', ['page' => '2'], [$completed], 'staff at the second facility sees its invoices only');
baselineAssert($request($clients['customerA'], '/admin/invoices')[0] === 403 && $request($clients['staffA'], '/invoices')[0] === 403,
    'invoice list routes still reject unrelated roles');

$service = new InvoiceService($pdo, new HoaDon($pdo));
$scope = ['company' => $fixture['companies']['a'], 'facility' => $facilityA];
foreach ([['q' => 'PR1A-PAGE-', 'page' => '2'], ['q' => 'PR1A-NO-MATCH', 'page' => '2']] as $query) {
    $expected = $query['q'] === 'PR1A-PAGE-' ? [23, 3, 2, 10] : [0, 1, 1, 0];
    foreach ([$service->listCustomerInvoices($customerA, $query), $service->listInvoices($query, $scope)] as $data) {
        baselineAssert([$data['total'], $data['pages'], $data['page'], count($data['items'])] === $expected,
            'filtered COUNT, page count, effective page and item count agree');
    }
}
