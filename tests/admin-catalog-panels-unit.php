<?php

declare(strict_types=1);

use App\Models\TaiKhoan;
use App\Services\AuthService;
use Core\{Application, HttpException, Router};

require dirname(__DIR__) . '/vendor/autoload.php';
$_ENV['APP_BASE_PATH'] = '';

// Fixture chỉ chạy trong bộ nhớ, không đọc cấu hình kết nối của ứng dụng.
$pdo = new class('sqlite::memory:', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]) extends PDO {
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(preg_replace('/\s+FOR UPDATE\b/i', '', $query), $options);
    }
};
$pdo->sqliteCreateFunction('NOW', static fn() => '2026-12-14 12:00:00', 0);
$pdo->sqliteCreateFunction('TIMESTAMP', static fn($date, $time) => "$date $time", 2);
$pdo->exec(<<<'SQL'
    CREATE TABLE cong_ty_nhuong_quyen (ma_cong_ty INTEGER PRIMARY KEY, ten_cong_ty TEXT, trang_thai TEXT);
    CREATE TABLE co_so (ma_co_so INTEGER PRIMARY KEY, ma_cong_ty INTEGER, ten_co_so TEXT, trang_thai TEXT);
    CREATE TABLE bo_mon (ma_bo_mon INTEGER PRIMARY KEY, ten_bo_mon TEXT, mo_ta TEXT, trang_thai TEXT);
    CREATE TABLE loai_san (ma_loai_san INTEGER PRIMARY KEY, ma_bo_mon INTEGER, ten_loai_san TEXT, mo_ta TEXT, trang_thai TEXT);
    CREATE TABLE san (ma_san INTEGER PRIMARY KEY, ma_co_so INTEGER, ma_loai_san INTEGER, ten_san TEXT, trang_thai TEXT, mo_ta TEXT);
    CREATE TABLE bang_gia (ma_bang_gia INTEGER PRIMARY KEY, ma_co_so INTEGER, ma_loai_san INTEGER, ten_bang_gia TEXT,
        loai_ngay TEXT, gio_bat_dau TEXT, gio_ket_thuc TEXT, don_gia NUMERIC, ngay_bat_dau TEXT, ngay_ket_thuc TEXT, trang_thai TEXT);
    CREATE TABLE dich_vu (ma_dich_vu INTEGER PRIMARY KEY, ma_co_so INTEGER, ten_dich_vu TEXT, loai_dich_vu TEXT,
        don_vi_tinh TEXT, don_gia NUMERIC, so_luong_ton INTEGER, mo_ta TEXT, trang_thai TEXT);
    CREATE TABLE dat_san (ma_dat_san INTEGER PRIMARY KEY, trang_thai_dat_san TEXT, het_han_giu_san_luc TEXT);
    CREATE TABLE chi_tiet_dat_san (ma_chi_tiet INTEGER PRIMARY KEY, ma_dat_san INTEGER, ma_san INTEGER, ngay_choi TEXT, gio_ket_thuc TEXT);
    INSERT INTO cong_ty_nhuong_quyen VALUES (1,'Company A','HOAT_DONG'), (2,'Company B','HOAT_DONG');
    INSERT INTO co_so VALUES (1,1,'Facility A','HOAT_DONG'), (2,1,'Facility B','HOAT_DONG'), (3,2,'Private Facility','HOAT_DONG');
    INSERT INTO bo_mon VALUES (1,'Sport A','','HOAT_DONG'), (2,'Sport B','','NGUNG');
    INSERT INTO loai_san VALUES (1,1,'Type A','','HOAT_DONG'), (2,2,'Type B','','NGUNG'), (3,1,'Type C','','HOAT_DONG');
    INSERT INTO san VALUES (1,1,1,'Court <A>','HOAT_DONG',''), (2,2,1,'Court B','BAO_TRI',''), (3,3,2,'Private Court','HOAT_DONG','');
    INSERT INTO bang_gia VALUES
        (1,1,1,'Price A','NGAY_THUONG','07:00','08:00',200,'2026-12-01',NULL,'DANG_AP_DUNG'),
        (2,2,1,'Price B','CUOI_TUAN','07:00','08:00',100,'2026-12-01',NULL,'NGUNG'),
        (3,3,2,'Private Price','CUOI_TUAN','07:00','08:00',50,'2026-12-01',NULL,'NGUNG');
    INSERT INTO dich_vu VALUES
        (1,1,'Service A','DO_UONG','chai',100,3,NULL,'DANG_CUNG_CAP'),
        (2,2,'Service B','CHO_THUE','bo',200,NULL,NULL,'NGUNG'),
        (3,3,'Private Service','DO_UONG','private-unit',50,0,NULL,'DANG_CUNG_CAP');
    INSERT INTO dat_san VALUES (1,'DA_HUY','2026-12-12 12:00:00');
    INSERT INTO chi_tiet_dat_san VALUES (1,1,1,'2026-12-12','14:00');
    SQL);

$accounts = new class extends TaiKhoan {
    public string $role = 'QUAN_TRI_TAP_DOAN';
    public function __construct() {}

    public function identity(int $id): ?array
    {
        return ['ten_dang_nhap' => 'fixture', 'ten_vai_tro' => $this->role, 'trang_thai' => 'HOAT_DONG',
            'ma_nhan_vien' => 1, 'trang_thai_nhan_vien' => 'DANG_LAM', 'ma_cong_ty' => 1,
            'ma_co_so' => $this->role === 'QUAN_LY_CONG_TY' ? null : 1, 'cong_ty_cua_co_so' => 1,
            'trang_thai_cong_ty' => 'HOAT_DONG', 'trang_thai_co_so' => 'HOAT_DONG'];
    }
};
$app = new Application($pdo);
(new ReflectionProperty(Application::class, 'auth'))->setValue($app, new AuthService($accounts));
$router = new Router();
foreach (['catalog', 'facilities', 'prices', 'services'] as $routes) require dirname(__DIR__) . "/routes/$routes.php";
$_SESSION = ['_csrf' => 'fixture', 'account_id' => 1, 'authenticated_at' => time(), 'last_active_at' => time()];

$request = static function (string $path, array $query = [], string $fragment = '', ?array $body = null) use ($router): array {
    $_GET = ['route' => $path] + $query;
    $_POST = $body ?? [];
    unset($_SERVER['HTTP_X_ADMIN_LIST_FRAGMENT'], $_SERVER['HTTP_X_ADMIN_FORM_FRAGMENT']);
    if ($fragment !== '') $_SERVER['HTTP_X_ADMIN_' . strtoupper($fragment) . '_FRAGMENT'] = '1';
    http_response_code(200);
    ob_start();
    try {
        $router->dispatch($body === null ? 'GET' : 'POST', $path);
        return [http_response_code(), ob_get_contents()];
    } catch (HttpException $error) {
        return [$error->status, $error->getMessage()];
    } finally {
        ob_end_clean();
    }
};
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

foreach (['loai-san' => 'Type', 'san' => 'Court', 'bang-gia' => 'Price', 'dich-vu' => 'Service'] as $module => $keyword) {
    $path = '/admin/' . $module;
    $query = ['q' => $keyword, 'per_page' => '20', 'sort' => 'name_asc'];
    [$status, $html] = $request($path, $query + ['page' => '90'], 'list');
    $check($status === 200 && !str_contains($html, '<!doctype') && str_contains($html, 'data-list-search-region="rows"'), "$module returns a usable list fragment");
    $check(str_contains($html, 'data-list-search-region="total">3</strong>') && str_contains($html, 'data-list-search-region="pagination"'), "$module renders filtered totals and pagination");
    $check(str_contains($html, 'list-action--view') && str_contains($html, 'data-form-modal-open'), "$module keeps Show and modal edit");
    [$status, $edit] = $request($path . '/edit', ['id' => '1'], 'form');
    $check($status === 200 && str_contains($edit, 'name="id" value="1"') && str_contains($edit, $keyword), "$module loads the selected edit record");
    $check($request($path, ['sort' => 'unknown'], 'list')[0] === 422, "$module enforces the sort allowlist");
    [, $empty] = $request($path, ['q' => 'No matching result'], 'list');
    $check(str_contains($empty, 'data-list-search-region="total">0</strong>') && str_contains($empty, 'ui-empty'), "$module renders the empty state");
    [$status, $html] = $request($path . '/create', [], 'form');
    $check($status === 200 && str_contains($html, 'data-form-fragment') && str_contains($html, 'name="_token" value="fixture"')
        && !str_contains($html, '<!doctype'), "$module retains CSRF in its create fragment");
    [$status, $html] = $request($path . '/store', [], 'form', ['_token' => 'fixture']);
    $check($status === 422 && str_contains($html, 'data-form-fragment'), "$module returns invalid input to its form");
    [$status, $html] = $request($path, $query);
    $check($status === 200 && str_contains($html, '<!doctype html>') && str_contains($html, 'data-form-modal-title'), "$module retains full-page navigation and a shared modal");
}

foreach (['loai-san', 'san'] as $module) {
    $path = '/admin/' . $module . '/delete';
    [$status, $html] = $request($path, ['id' => '1'], 'form');
    $check($status === 200 && str_contains($html, 'data-delete-blocked') && !str_contains($html, '<form'), "$module blocks deletion with references");
    [$status, $html] = $request($path, [], 'form', ['id' => '1', '_token' => 'fixture']);
    $check($status === 409 && str_contains($html, 'data-delete-blocked'), "$module rechecks references on POST");
    $check($request($path, [], 'form', ['id' => '1', '_token' => 'wrong'])[0] === 403, "$module rejects invalid CSRF");
}

$context = url('/admin/loai-san') . '&q=Type&ma_bo_mon%5B0%5D=1&ma_bo_mon%5B1%5D=2&sort=name_desc&per_page=20';
[$status, $json] = $request('/admin/loai-san/delete', ['return_to' => $context], 'form', ['id' => '3', '_token' => 'fixture']);
$check($status === 200 && !$pdo->query('SELECT 1 FROM loai_san WHERE ma_loai_san = 3')->fetchColumn(), 'Allowed delete writes only the selected row');
parse_str((string) parse_url(json_decode($json, true, 512, JSON_THROW_ON_ERROR)['redirect'], PHP_URL_QUERY), $back);
$expectedContext = ['route' => '/admin/loai-san', 'q' => 'Type', 'sort' => 'name_desc', 'ma_bo_mon' => ['1', '2'], 'per_page' => '20'];
ksort($back);
ksort($expectedContext);
$check($back === $expectedContext,
    'Successful modal save preserves search, multi-value filters, sort and page size');

$accounts->role = 'QUAN_LY_CONG_TY';
unset($_SESSION['auth_scope']);
foreach (['san', 'bang-gia', 'dich-vu'] as $module) {
    $path = '/company/' . $module;
    [$status, $html] = $request($path, [], 'list');
    $check($status === 200 && str_contains($html, 'data-list-search-region="total">2</strong>')
        && !str_contains($html, 'Private') && !str_contains($html, 'private-unit'), "$module company scope includes both facilities and excludes other companies");
    $check($request($path, ['ma_co_so' => '3'], 'list')[0] === 403, "$module rejects an out-of-scope facility filter");
}
[, $prices] = $request('/company/bang-gia', ['sort' => 'price_asc'], 'list');
$check(str_contains($prices, '>Price B<') && str_contains($prices, '>Price A<')
    && strpos($prices, '>Price B<') < strpos($prices, '>Price A<'), 'Price sort uses the amount inside the authorized scope');
[, $services] = $request('/company/dich-vu', ['q' => 'Service A']);
$check(str_contains($services, 'ui-stat-card--info') && preg_match('/ui-stat-card--info">\s*<h2>[^<]+<\/h2>\s*<p>2<\/p>/', $services) === 1
    && str_contains($services, 'data-list-search-region="total">1</strong>'), 'Service cards count authorized inventory independently from search');
[, $services] = $request('/company/dich-vu', ['q' => 'Service A'], 'list');
$check(!str_contains($services, 'ui-stat-grid'), 'Live Search does not reload scope statistics');
[$status, $html] = $request('/company/dich-vu/update', [], 'form', [
    '_token' => 'fixture', 'id' => '1', 'version' => str_repeat('0', 64), 'ma_co_so' => '1',
    'ten_dich_vu' => 'Unsaved service edit', 'loai_dich_vu' => 'DO_UONG', 'don_vi_tinh' => 'chai',
    'don_gia' => '100.00', 'theo_doi_ton' => '1', 'so_luong_ton' => '2', 'mo_ta' => '', 'trang_thai' => 'DANG_CUNG_CAP',
]);
$check($status === 409 && str_contains($html, 'data-form-fragment') && str_contains($html, 'value="Unsaved service edit"')
    && (int) $pdo->query('SELECT so_luong_ton FROM dich_vu WHERE ma_dich_vu = 1')->fetchColumn() === 3,
    'A stale service form returns the conflict fragment with submitted values and leaves stock unchanged');

$accounts->role = 'NHAN_VIEN';
unset($_SESSION['auth_scope']);
foreach (['san', 'bang-gia', 'dich-vu'] as $module) {
    $path = '/staff/' . $module;
    [$status, $html] = $request($path, [], 'list');
    $check($status === 200 && str_contains($html, 'data-list-search-region="total">1</strong>')
        && !str_contains($html, 'data-form-modal-open') && !str_contains($html, 'list-action--delete')
        && str_contains($html, 'list-action--view'), "$module staff sees only the assigned facility and has read-only actions");
    $check($request($path . '/create', [], 'form')[0] === 404, "$module has no staff write route");
}

echo "PASS: $checks Admin catalog panel assertions (SQLite in memory).\n";
