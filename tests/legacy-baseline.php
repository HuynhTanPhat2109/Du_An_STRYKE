<?php

declare(strict_types=1);

require __DIR__ . '/support/baseline.php';
require dirname(__DIR__) . '/vendor/autoload.php';

$pdo = baselineConnection(false);
$schema = 'stryke_upgrade_' . bin2hex(random_bytes(6));
$pdo->exec("CREATE DATABASE $schema CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec('USE ' . $schema);
$expanded = file_get_contents(dirname(__DIR__) . '/database/quanly_chuoi_san_the_thao.sql');
baselineSchema($pdo, explode('-- PRE-GIS: EXPAND', $expanded)[0]);
$fixture = baselinePristineFixture($pdo);
$legacy = $fixture['bookings']['legacy'];
$paid = $fixture['bookings']['paid'];
$invoice = $fixture['invoices']['paid'];
$receipt = baselineReceiptFixture($legacy);
$legacyNote = App\Services\ReceiptImage::appendReceiptToNote('Legacy fixture', $receipt);
$pdo->prepare('UPDATE thanh_toan SET ghi_chu=? WHERE ma_dat_san=?')->execute([$legacyNote, $legacy]);

// Reconstruct the pre-migration shapes of these six scripts only. This is
// a synthetic legacy fixture, not a claim that this is a full historical dump.
$ddl = [
    'ALTER TABLE co_so DROP INDEX idx_coso_tinh, DROP COLUMN ma_tinh, DROP COLUMN ten_tinh, DROP COLUMN ma_phuong_xa,
        DROP COLUMN ten_phuong_xa, DROP COLUMN anh_dai_dien, DROP COLUMN logo_clb',
    'ALTER TABLE dat_san DROP INDEX uq_datsan_khoa_yeu_cau, DROP COLUMN khoa_yeu_cau, DROP COLUMN dau_van_tay_yeu_cau',
    'DROP TABLE tai_khoan_ngan_hang_co_so',
    'ALTER TABLE hoa_don DROP FOREIGN KEY fk_hoadon_thanhtoan, DROP INDEX uq_hoadon_so_hoa_don,
        DROP INDEX uq_hoadon_ma_thanh_toan, DROP COLUMN so_hoa_don, DROP COLUMN ma_thanh_toan',
    'ALTER TABLE thanh_toan DROP FOREIGN KEY fk_thanhtoan_nguoi_xac_nhan, DROP CONSTRAINT chk_thanhtoan_thanhcong,
        DROP COLUMN anh_minh_chung, DROP COLUMN minh_chung_gui_luc, DROP COLUMN ma_tai_khoan_xac_nhan, DROP COLUMN xac_nhan_thu_cong_luc,
        ADD CONSTRAINT chk_thanhtoan_thanhcong CHECK (trang_thai <> "THANH_CONG" OR
            (so_tien_thuc_nhan IS NOT NULL AND so_tien_thuc_nhan = so_tien AND ngay_thanh_toan IS NOT NULL AND ma_giao_dich IS NOT NULL))',
];
foreach ($ddl as $sql) {
    $pdo->exec($sql);
}
$before = $pdo->query("SELECT ma_dat_san, trang_thai_dat_san, tong_tien_tam_tinh FROM dat_san ORDER BY ma_dat_san")->fetchAll();
$predecessors = [
    '20261023_co_so_address_image.sql', '20261023_co_so_logo.sql', '20261031_booking_request_key.sql',
    '20261101_tai_khoan_ngan_hang_co_so.sql', '20261102_hoa_don_fields.sql', '20261105_manual_receipt_confirmation.sql',
];
foreach ($predecessors as $name) {
    $file = dirname(__DIR__) . '/database/migrations/' . $name;
    baselineSqlScript($pdo, file_get_contents($file));
    baselineAssert(true, 'applies ' . basename($file) . ' on reconstructed predecessor');
}
baselineAssert($before === $pdo->query("SELECT ma_dat_san, trang_thai_dat_san, tong_tien_tam_tinh FROM dat_san ORDER BY ma_dat_san")->fetchAll(),
    'migration preserves booking IDs, states and snapshot totals');
baselineAssert($pdo->query("SELECT khoa_yeu_cau FROM dat_san WHERE ma_dat_san=$legacy")->fetchColumn() === null, 'legacy booking has no invented idempotency key');
$row = $pdo->query("SELECT ma_thanh_toan, so_hoa_don, tong_tien FROM hoa_don WHERE ma_hoa_don=$invoice")->fetch();
baselineAssert((int) $row['ma_thanh_toan'] === $fixture['payments']['paid'] && str_ends_with($row['so_hoa_don'], 'INIT')
    && $row['tong_tien'] === '40000.00', 'invoice migration backfills existing payment and invoice number without changing money');
$legacyPayment = (new App\Models\ThanhToan($pdo))->findByBookingId($legacy);
baselineAssert($legacyPayment['ghi_chu'] === $legacyNote && $legacyPayment['anh_minh_chung'] === null
    && ((new App\Services\BookingReceiptService($pdo))->info($legacyPayment)['path'] ?? '') === $receipt,
    'migration keeps the pre-existing note and real fixture file readable through the legacy receipt resolver');
$model = new App\Models\Booking($pdo);
baselineAssert($model->find($paid)['trang_thai_dat_san'] === 'DA_XAC_NHAN', 'current model reads confirmed legacy row');
baselineAssert($model->find($legacy)['trang_thai_dat_san'] === 'CHO_THANH_TOAN', 'no automatic raw state rewrite during legacy migration');
