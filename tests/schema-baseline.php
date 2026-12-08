<?php

declare(strict_types=1);

require __DIR__ . '/support/baseline.php';

$pdo = baselineConnection(false);
$schema = 'stryke_install_' . bin2hex(random_bytes(6));
$pdo->exec("CREATE DATABASE $schema CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec('USE ' . $schema);
baselineSchema($pdo);

$tables = $pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")
    ->fetchAll(PDO::FETCH_KEY_PAIR);
baselineAssert(count($tables) === 22 && array_unique(array_values($tables)) === ['InnoDB'], 'expansion creates 22 InnoDB tables with the legacy writer constraints');
$keys = $pdo->query("SELECT CONCAT(TABLE_NAME, '.', INDEX_NAME), GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)
    FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() GROUP BY TABLE_NAME, INDEX_NAME")->fetchAll(PDO::FETCH_KEY_PAIR);
foreach (['dat_san.uq_datsan_khoa_yeu_cau' => 'khoa_yeu_cau', 'dat_san.idx_datsan_trangthai_hethan' => 'trang_thai_dat_san,het_han_giu_san_luc',
    'chi_tiet_dat_san.idx_ctdatsan_lich' => 'ma_san,ngay_choi,gio_bat_dau', 'chi_tiet_dich_vu_dat.uq_dichvu_dat' => 'ma_dat_san,ma_dich_vu',
    'hoa_don.uq_hoadon_ma_thanh_toan' => 'ma_thanh_toan', 'hoa_don.uq_hoadon_so_hoa_don' => 'so_hoa_don',
    'tai_khoan_ngan_hang_co_so.uq_coso_bin_stk' => 'ma_co_so,ma_bin,so_tai_khoan'] as $name => $columns) {
    baselineAssert(($keys[$name] ?? '') === $columns, 'index ' . $name);
}
$fk = $pdo->query('SELECT CONSTRAINT_NAME, REFERENCED_TABLE_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()')
    ->fetchAll(PDO::FETCH_KEY_PAIR);
foreach (['fk_hoadon_thanhtoan' => 'thanh_toan', 'fk_thanhtoan_datsan' => 'dat_san', 'fk_tknh_coso' => 'co_so',
    'fk_ctdv_dichvu' => 'dich_vu', 'fk_ctdatsan_san' => 'san', 'fk_hopdong_congty' => 'cong_ty_nhuong_quyen'] as $name => $table) {
    baselineAssert(($fk[$name] ?? '') === $table, 'foreign key ' . $name);
}

$fixture = baselinePristineFixture($pdo);
baselineAssert((int) $pdo->query('SELECT COUNT(*) FROM dat_san')->fetchColumn() === count($fixture['bookings']), 'fixture creates exact booking count');
try {
    baselinePristineFixture($pdo);
    baselineAssert(false, 'fixture rejects duplicate seed');
} catch (BaselineFixtureError $error) {
    baselineAssert(str_contains($error->getMessage(), 'empty account table'), 'fixture rejects duplicate seed before writing');
}
$rejectWrite = static function (string $sql, int $expected, string $label) use ($pdo): void {
    $actual = null;
    try {
        $pdo->exec($sql);
    } catch (PDOException $error) {
        $actual = (int) $error->errorInfo[1];
    }
    baselineAssert($actual === $expected, $label);
};
$rejectWrite('INSERT INTO san(ma_co_so, ma_loai_san, ten_san) VALUES (2147483647, 1, "Orphan")', 1452, 'invalid facility foreign key rejected');
$rejectWrite("INSERT INTO thanh_toan(ma_dat_san, ma_tham_chieu, so_tien) VALUES ({$fixture['bookings']['paid']}, 'DUP', 40000)", 1062,
    'second payment for current booking rejected by unique index');
$rejectWrite("INSERT INTO hoa_don(ma_dat_san, tien_san, tong_tien) VALUES ({$fixture['bookings']['paid']}, 40000, 40000)", 1062,
    'second invoice rejected by unique index');
