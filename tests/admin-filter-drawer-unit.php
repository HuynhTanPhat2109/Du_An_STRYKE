<?php

declare(strict_types=1);

use App\Models\{AdminBooking, HoaDon, LoaiSan};
use App\Services\{AdminListService, BookingManagementService, InvoiceService};
use Core\HttpException;

require dirname(__DIR__) . '/vendor/autoload.php';

$checks = 0;
$check = static function (bool $ok, string $description) use (&$checks): void {
    if (!$ok) throw new RuntimeException($description);
    ++$checks;
};

// Cơ sở dữ liệu độc lập trong RAM. Chỉ điều chỉnh GROUP_CONCAT để chạy trên SQLite.
$pdo = new class('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]) extends PDO {
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace(
            "GROUP_CONCAT(DISTINCT ct.ten_san_snapshot ORDER BY ct.ten_san_snapshot SEPARATOR ', ')",
            'GROUP_CONCAT(DISTINCT ct.ten_san_snapshot)',
            $query
        ), $options);
    }
};
$pdo->exec(<<<'SQL'
    CREATE TABLE bo_mon (ma_bo_mon INTEGER, ten_bo_mon TEXT);
    CREATE TABLE loai_san (ma_loai_san INTEGER, ma_bo_mon INTEGER, ten_loai_san TEXT, trang_thai TEXT);
    INSERT INTO bo_mon VALUES (1, 'Badminton'), (2, 'Tennis'), (3, 'Football');
    INSERT INTO loai_san VALUES (1,1,'Court A','HOAT_DONG'), (2,2,'Court B','HOAT_DONG'),
        (3,2,'Court C','NGUNG'), (4,3,'Court D','HOAT_DONG');
    CREATE TABLE co_so (ma_co_so INTEGER, ma_cong_ty INTEGER, ten_co_so TEXT);
    INSERT INTO co_so VALUES (1,1,'Facility A'), (2,1,'Facility B'), (3,2,'Facility C');
    CREATE TABLE khach_hang (ma_khach_hang INTEGER, ho_ten TEXT, so_dien_thoai TEXT, email TEXT);
    INSERT INTO khach_hang VALUES (1,'Customer','0900000000',NULL);
    CREATE TABLE dat_san (ma_dat_san INTEGER, ma_co_so INTEGER, ma_khach_hang INTEGER, ma_nhan_vien INTEGER,
        ngay_tao TEXT, bat_dau_giu_san_luc TEXT, het_han_giu_san_luc TEXT, tong_tien_san NUMERIC,
        tong_tien_dich_vu NUMERIC, tong_tien_tam_tinh NUMERIC, trang_thai_dat_san TEXT, ghi_chu TEXT);
    INSERT INTO dat_san (ma_dat_san,ma_co_so,ma_khach_hang,ngay_tao,tong_tien_tam_tinh,trang_thai_dat_san) VALUES
        (1,1,1,'2026-12-01 09:00:00',0,'DA_XAC_NHAN'), (2,1,1,'2026-12-01 09:00:00',1000.75,'DA_XAC_NHAN'),
        (3,2,1,'2026-12-01 09:00:00',2000.25,'DA_XAC_NHAN'), (4,3,1,'2026-12-01 09:00:00',9000,'DA_XAC_NHAN');
    CREATE TABLE thanh_toan (ma_thanh_toan INTEGER, ma_dat_san INTEGER, ma_tham_chieu TEXT,
        so_tien NUMERIC, so_tien_thuc_nhan NUMERIC, ma_giao_dich TEXT, ngay_thanh_toan TEXT,
        ngay_tao TEXT, trang_thai TEXT, ghi_chu TEXT, anh_minh_chung TEXT);
    CREATE TABLE chi_tiet_dat_san (ma_dat_san INTEGER, ma_san INTEGER, ngay_choi TEXT,
        gio_bat_dau TEXT, gio_ket_thuc TEXT, ten_san_snapshot TEXT);
    INSERT INTO chi_tiet_dat_san (ma_dat_san, ten_san_snapshot) VALUES (2,'A'), (2,'B');
    CREATE TABLE nhan_vien (ma_nhan_vien INTEGER, ho_ten TEXT);
    CREATE TABLE hoa_don (ma_hoa_don INTEGER, ma_dat_san INTEGER, ma_thanh_toan INTEGER, ma_nhan_vien INTEGER,
        so_hoa_don TEXT, ngay_lap TEXT, tong_tien NUMERIC, trang_thai TEXT);
    INSERT INTO hoa_don (ma_hoa_don,ma_dat_san,ngay_lap,tong_tien,trang_thai)
        SELECT ma_dat_san,ma_dat_san,ngay_tao,tong_tien_tam_tinh,'DA_LAP' FROM dat_san;
    SQL);

$query = ['ma_bo_mon' => ['1', ' 2 ', '1', '', ['3'], '0', '2,3'], 'trang_thai' => 'HOAT_DONG', 'q' => 'Court'];
$filters = AdminListService::courtTypeFilters($query);
$check($filters['ma_bo_mon'] === ['1', '2'], 'Normalize flat IDs and remove duplicates');
$check(AdminListService::courtTypeFilters(['ma_bo_mon' => '2'])['ma_bo_mon'] === ['2'], 'Legacy scalar URL');
$list = (new LoaiSan($pdo))->page($filters);
$check($list['total'] === 2 && array_column($list['items'], 'ma_loai_san') === [2, 1], 'OR within chips, AND with status and search');
$check((new LoaiSan($pdo))->page(AdminListService::courtTypeFilters([]))['total'] === 4, 'Empty selection');
$href = admin_context_url('/admin/loai-san/edit', $filters);
parse_str((string) parse_url($href, PHP_URL_QUERY), $_GET);
$check(str_contains(admin_context_url('/admin/loai-san'), 'ma_bo_mon%5B1%5D=2'), 'Back navigation keeps array');
$_GET = [];

$scope = ['company' => 1, 'facility' => null];
$facilityScope = ['company' => 1, 'facility' => 1];
$bookingService = new BookingManagementService($pdo);
$invoiceService = new InvoiceService($pdo);
foreach ([[new AdminBooking($pdo), $bookingService], [new HoaDon($pdo), $invoiceService]] as [$model, $service]) {
    $bounds = $model->amountBounds($scope);
    $check((float) $bounds['min'] === 0.0 && (float) $bounds['max'] === 2000.25, 'Bounds exclude another company');
    $check((float) $model->amountBounds($facilityScope)['max'] === 1000.75, 'Bounds exclude another facility');
    $check($model->amountBounds(['company' => 9, 'facility' => null]) === ['min' => null, 'max' => null], 'No rows');
    foreach ([
        [['amount_min' => '1000.75', 'amount_max' => '1000.75'], 1],
        [['amount_max' => '0'], 1],
        [['amount_min' => '1000.76', 'amount_max' => '2000.24'], 0],
        [['amount_min' => '9000'], 0],
        [['amount_min' => '0', 'amount_max' => '2000.25', 'q' => 'Customer', 'date_from' => '2026-12-01', 'date_type' => 'ngay_tao'], 3],
        [[], 3],
    ] as [$query, $expected]) {
        $page = $model->page($service->validateFilters($query, $scope), $scope);
        $check($page['total'] === $expected && count($page['items']) === $expected,
            $model::class . ' page and COUNT use same scoped range: ' . json_encode($query));
    }
    foreach ([['amount_min' => ['0']], ['amount_min' => '1e3'], ['amount_min' => '100.01', 'amount_max' => '100'],
        ['date_from' => '2026-02-30'], ['date_from' => '2026-12-01', 'date_to' => '2026-11-30']] as $query) {
        try {
            $service->validateFilters($query, $scope);
            $check(false, 'Invalid query accepted');
        } catch (HttpException $e) {
            $check($e->status === 422, 'Invalid query rejected');
        }
    }
}

echo "PASS: $checks Admin Filter Drawer assertions (SQLite in memory).\n";
