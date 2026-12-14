<?php
declare(strict_types=1);

require __DIR__ . '/support/baseline.php';
require dirname(__DIR__) . '/vendor/autoload.php';

$root = baselineSandbox();
$pdo = baselineConnection(false);
$target = file_get_contents($root . '/tmp/pre-gis-target.sql');
[$legacy] = explode('-- PRE-GIS: EXPAND', $target);
$historical = explode("-- PR0: BEGIN HISTORICAL BASE\n", str_replace("\r\n", "\n", $legacy), 2)[1];
baselineAssert(hash('sha256', rtrim($historical)) === '43542768bbba71fc72dd29fb47c907b6d10b980b2beed75f24b75e435f709e5b',
    'legacy fixture matches the install SQL from ab59835');
$upgrade = file_get_contents($root . '/database/migrations/20261207_pre_gis.sql');
if (!preg_match('/^DELIMITER \$\$\R(.*?END)\$\$\RDELIMITER ;/ms', $upgrade, $match)) {
    throw new BaselineFixtureError('Missing MariaDB migration block.');
}
$block = $match[1];
$create = static function (string $prefix, string $script) use ($pdo): string {
    $name = 'stryke_' . $prefix . '_' . bin2hex(random_bytes(6));
    $pdo->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$name`");
    baselineSchema($pdo, $script);
    return $name;
};
$shape = static function () use ($pdo): array {
    $result = [];
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $ddl = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
        $result[$table] = preg_replace('/ AUTO_INCREMENT=\d+/', '', $ddl);
    }
    ksort($result);
    return $result;
};
$reject = static function (callable $operation, array $codes, string $label): void {
    try {
        $operation();
    } catch (PDOException $error) {
        if (!in_array((int) $error->errorInfo[1], $codes, true)) throw $error;
        baselineAssert(true, $label);
        return;
    }
    throw new RuntimeException('Expected database to reject: ' . $label);
};
$runClient = static function (string $name, string $script, ?string $database = null) use ($pdo, $root): string {
    $bin = rtrim($pdo->query('SELECT @@basedir')->fetchColumn(), '/\\') . '/bin/mysql';
    $client = $bin . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
    $port = (int) $pdo->query('SELECT @@port')->fetchColumn();
    $input = "$root/tmp/pre-gis-$name.sql";
    $output = "$root/tmp/pre-gis-$name.log";
    if (file_put_contents($input, $script) === false) throw new BaselineFixtureError('Cannot write isolated CLI input.');
    $args = [$client, '--no-defaults', '--protocol=tcp', '--host=127.0.0.1', "--port=$port",
        '--user=' . $_ENV['DB_USER'], '--batch'];
    if ($database !== null) $args[] = "--database=$database";
    $process = proc_open($args, [0=>['file',$input,'r'], 1=>['file',$output,'w'], 2=>['redirect',1]], $pipes, $root,
        array_merge(getenv(), ['MYSQL_PWD'=>$_ENV['DB_PASS']]), ['bypass_shell'=>true]);
    if (!is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException('MariaDB client failed: ' . file_get_contents($output));
    }
    return (string) file_get_contents($output);
};
// Use the full install SQL as shipped, including its fixed CREATE DATABASE and USE.
if ($pdo->query("SELECT 1 FROM information_schema.schemata WHERE schema_name='quanly_chuoi_san_the_thao'")->fetchColumn()) {
    throw new BaselineFixtureError('The fresh install database must not exist on the isolated server.');
}
$runClient('fresh', $target);
$pdo->exec('USE quanly_chuoi_san_the_thao');
baselineAssert($pdo->query('SELECT DATABASE()')->fetchColumn() === 'quanly_chuoi_san_the_thao',
    'stock MariaDB client installs the complete, unmodified SQL dump');
$expected = $shape();
$columns = static function () use ($pdo): array {
    return $pdo->query("SELECT CONCAT(table_name,'.',column_name),
        CONCAT_WS('|',column_type,is_nullable,COALESCE(column_default,'<none>'),extra)
        FROM information_schema.columns WHERE table_schema=DATABASE()")->fetchAll(PDO::FETCH_KEY_PAIR);
};
$targetDefinitions = $columns();
baselineAssert(count($expected) === 22, 'fresh target installs 22 tables');
$freshColumns = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE()')->fetchColumn();
$expandSql = explode('-- PRE-GIS: ACTIVATE', $target, 2)[0];
$create('expand_reference', $expandSql);
$expectedExpand = $shape();
$db = $create('legacy', $legacy);
$baseDefinitions = $columns();
$modified = array_keys(array_diff_assoc($baseDefinitions, $targetDefinitions));
sort($modified);
baselineAssert(!array_diff_key($baseDefinitions, $targetDefinitions) && $modified === [
    'co_so.trang_thai','cong_ty_nhuong_quyen.trang_thai','dat_san.ma_khach_hang','hop_dong_nhuong_quyen.ngay_ky',
    'hop_dong_nhuong_quyen.trang_thai','san.trang_thai','thanh_toan.ma_dat_san','thanh_toan.ma_tham_chieu',
    'thanh_toan.phuong_thuc','thanh_toan.so_tien',
], 'all historical columns retained and only the ten approved definitions adjusted');
$baseColumns = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE()')->fetchColumn();
baselineAssert(count($shape()) === 18 && $freshColumns - $baseColumns === 72, '18 to 22 tables and exactly 72 additional columns');
$phase = static function (string $name, bool $authorize = true) use ($db, $pdo, $block): void {
    $pdo->prepare('SET @stryke_database=?, @stryke_phase=?, @stryke_approve=?')
        ->execute([$db, $name, $authorize ? "$db:$name:WRITERS_PAUSED" : null]);
    baselineSqlScript($pdo, $block);
};
$fixture = baselinePristineFixture($pdo);
$booking = $fixture['bookings']['paid'];
$payment = $fixture['payments']['paid'];
$invoice = $fixture['invoices']['paid'];
$other = $fixture['payments']['pending'];
$service = $fixture['services']['water'];
$pdo->exec("INSERT INTO chi_tiet_dich_vu_dat(ma_dat_san,ma_dich_vu,ten_dich_vu_snapshot,don_vi_tinh_snapshot,so_luong,don_gia,thanh_tien)
    VALUES ($booking,$service,'Fixture complimentary water','chai',1,0,0)");
$originalRows = static function () use ($pdo): array {
    return [
        $pdo->query('SELECT ma_dat_san,trang_thai_dat_san,tong_tien_tam_tinh,het_han_giu_san_luc FROM dat_san ORDER BY ma_dat_san')->fetchAll(),
        $pdo->query('SELECT ma_thanh_toan,ma_dat_san,ma_tham_chieu,ma_giao_dich,so_tien,so_tien_thuc_nhan,trang_thai,ghi_chu,anh_minh_chung,minh_chung_gui_luc
            FROM thanh_toan ORDER BY ma_thanh_toan')->fetchAll(),
        $pdo->query('SELECT ma_hoa_don,ma_dat_san,ma_thanh_toan,tong_tien,so_hoa_don FROM hoa_don ORDER BY ma_hoa_don')->fetchAll(),
    ];
};
$before = $originalRows();
$historicalData = static function () use ($pdo, $baseDefinitions): array {
    $columnsByTable = [];
    foreach (array_keys($baseDefinitions) as $column) {
        [$table, $field] = explode('.', $column, 2);
        $columnsByTable[$table][] = "`$field`";
    }
    $rows = [];
    foreach ($columnsByTable as $table => $columns) {
        $fields = implode(',', $columns);
        $rows[$table] = $pdo->query("SELECT $fields FROM `$table` ORDER BY " . $columns[0])->fetchAll();
    }
    return $rows;
};
$originalData = $historicalData();
$phase('inventory', false);
$inventory = $runClient('inventory', "SET @stryke_database='$db', @stryke_phase='inventory';\n" . $upgrade, $db);
baselineAssert(str_contains($inventory, 'fractional_court_prices'), 'stock MariaDB client executes migration file with explicit inventory phase');
$pdo->exec("SET @stryke_database='wrong_schema'");
$reject(fn() => baselineSqlScript($pdo, $block), [1644], 'wrong database name fails closed');
$reject(fn() => $phase('expand', false), [1644], 'expansion requires explicit one-use authorization');
$reject(fn() => $phase('pr6b'), [1644], 'cutover cannot skip expansion');
$runClient('expand', "SET @stryke_database='$db', @stryke_phase='expand', @stryke_approve='$db:expand:WRITERS_PAUSED';\n" . $upgrade, $db);
$phase('expand');
baselineAssert($shape() === $expectedExpand, 'legacy expansion matches the fresh expansion profile for all 22 tables');
$reject(fn() => $pdo->exec("UPDATE thanh_toan SET loai_ban_ghi='YEU_CAU' WHERE ma_thanh_toan=$other"),
    [4025], 'expansion physically prevents typed payment writes');
$reject(fn() => $pdo->exec("INSERT INTO khoan_thu(ma_dat_san,loai_khoan,tien_san,tien_dich_vu,so_tien_phai_thu,
    quy_tac_tinh,khoa_yeu_cau,het_han_thu_luc) VALUES ($booking,'PHAT_SINH',0,1000,1000,'VND_1000_HALF_UP',
    UNHEX(SHA2('early',256)),NOW(6)+INTERVAL 6 MINUTE)"), [4025], 'expansion physically prevents supplemental charges');
baselineAssert($before === $originalRows(), 'expansion preserves all legacy financial values and states');
baselineAssert((int) (new App\Models\HoaDon($pdo))->find($invoice)['ma_dat_san'] === $booking, 'current invoice reader works during expansion');
$reject(fn() => $pdo->exec("INSERT INTO thanh_toan(ma_dat_san,ma_tham_chieu,so_tien) VALUES ($booking,'SECOND',40000)"),
    [1062], 'old one-payment constraint intact during expansion');
$reject(fn() => $phase('pr3b'), [1644], 'activation rejects incomplete backfill');
$pdo->exec("UPDATE hoa_don SET ma_thanh_toan=$other WHERE ma_hoa_don=$invoice");
$reject(fn() => $phase('backfill'), [1644], 'backfill rejects a historical cross-booking payment');
baselineAssert((int) $pdo->query('SELECT COUNT(*) FROM khoan_thu')->fetchColumn() === 0, 'failed backfill makes no partial charges');
$pdo->exec("UPDATE hoa_don SET ma_thanh_toan=$payment WHERE ma_hoa_don=$invoice");
$pdo->exec("CREATE TRIGGER fixture_stop_backfill BEFORE UPDATE ON hoa_don FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture interrupt after payment links'");
$reject(fn() => $phase('backfill'), [1644], 'mid-backfill SQL failure is reported');
baselineAssert((int) $pdo->query('SELECT COUNT(*) FROM khoan_thu')->fetchColumn() === 0
    && (int) $pdo->query('SELECT COUNT(*) FROM thanh_toan WHERE ma_khoan_thu IS NOT NULL')->fetchColumn() === 0,
    'mid-backfill interruption rolls back charges and payment links');
$pdo->exec('DROP TRIGGER fixture_stop_backfill');
$phase('backfill');
$phase('backfill');
baselineAssert($historicalData() === $originalData, 'inventory, expansion and repeated backfill preserve every pre-existing column in all 18 tables');
baselineAssert((int) $pdo->query('SELECT COUNT(*) FROM khoan_thu')->fetchColumn() === count($fixture['bookings']), 'replay creates exactly one original per booking');
baselineAssert((int) $pdo->query("SELECT COUNT(*) FROM thanh_toan WHERE loai_ban_ghi<>'LEGACY' OR ma_khoan_thu IS NULL
    OR ma_bin_snapshot IS NOT NULL OR ma_cong_ty_nhan IS NOT NULL")->fetchColumn() === 0, 'legacy facts linked without invented receipts or payee snapshots');
baselineAssert($pdo->query('SELECT so_luong_da_giao FROM chi_tiet_dich_vu_dat')->fetchColumn() === null, 'historical delivery remains unknown');
$pending = $fixture['bookings']['pending'];
$pdo->exec("UPDATE dat_san SET trang_thai_dat_san='DA_HUY' WHERE ma_dat_san=$pending");
$reject(fn() => $phase('pr3b'), [1644], 'cutover rejects a charge made stale by the legacy writer');
$phase('backfill');
baselineAssert($pdo->query("SELECT trang_thai FROM khoan_thu WHERE ma_booking_goc=$pending")->fetchColumn() === 'HUY',
    'catch-up backfill refreshes the charge state from a known legacy cancellation');
$pdo->exec("UPDATE dat_san SET trang_thai_dat_san='CHO_THANH_TOAN' WHERE ma_dat_san=$pending");
$phase('backfill');
$rate = (int) $pdo->query('SELECT MIN(ma_bang_gia) FROM bang_gia')->fetchColumn();
$pdo->exec("UPDATE bang_gia SET don_gia=41000.25 WHERE ma_bang_gia=$rate");
$reject(fn() => $phase('pr3b'), [1644], 'fractional active prices stop activation without rounding old data');
$pdo->exec("UPDATE bang_gia SET trang_thai='NGUNG' WHERE ma_bang_gia=$rate");
foreach (['pr3b','pr4b','pr5','pr6a','pr6b','pr8','pr9'] as $step) {
    if ($step === 'pr4b') {
        $pdo->exec("INSERT INTO hop_dong_nhuong_quyen(ma_cong_ty,so_hop_dong,ngay_ky,ngay_bat_dau,ngay_ket_thuc)
            SELECT ma_cong_ty,'TEST-OVERLAP',ngay_ky,ngay_bat_dau,ngay_ket_thuc FROM hop_dong_nhuong_quyen LIMIT 1");
        $reject(fn() => $phase('pr4b'), [1644], 'cutover detects overlapping franchise contracts');
        $pdo->exec("DELETE FROM hop_dong_nhuong_quyen WHERE so_hop_dong='TEST-OVERLAP'");
    }
    $phase($step);
    $phase($step);
    if ($step === 'pr6b') {
        $reject(fn() => $phase('pr9'), [1644], 'provider identity cutover cannot skip PR 8');
        $reject(fn() => $pdo->exec("INSERT INTO khoan_thu(ma_dat_san,loai_khoan,tien_san,tien_dich_vu,so_tien_phai_thu,
            quy_tac_tinh,khoa_yeu_cau,het_han_thu_luc) VALUES ($booking,'PHAT_SINH',0,1000,1000,'VND_1000_HALF_UP',
            UNHEX(SHA2('early-pr6b',256)),NOW(6)+INTERVAL 6 MINUTE)"), [4025], 'PR 6B keeps supplementary charges disabled');
    }
}
baselineAssert($before === $originalRows(), 'activation and replay preserve original booking, payment and invoice evidence');
baselineAssert($shape() === $expected, 'SHOW CREATE TABLE matches fresh installation for all 22 upgraded tables');
baselineAssert($pdo->query("SELECT don_gia FROM bang_gia WHERE ma_bang_gia=$rate")->fetchColumn()==='41000.25',
    'archived fractional price preserved exactly');
$reject(fn() => $pdo->exec("UPDATE bang_gia SET trang_thai='DANG_AP_DUNG' WHERE ma_bang_gia=$rate"),
    [4025], 'fractional price cannot be reactivated');
$reject(fn() => $pdo->exec("INSERT INTO khoan_thu(ma_dat_san,loai_khoan,tien_san,tien_dich_vu,so_tien_phai_thu,quy_tac_tinh)
    VALUES ($booking,'GOC',40000,0,40000,'LEGACY')"), [1062], 'duplicate original charge rejected');
$addon = fn(int $due) => $pdo->exec("INSERT INTO khoan_thu(ma_dat_san,loai_khoan,tien_san,tien_dich_vu,so_tien_phai_thu,quy_tac_tinh,het_han_thu_luc,khoa_yeu_cau)
    VALUES ($booking,'PHAT_SINH',0,20500,$due,'VND_1000_HALF_UP',NOW(6)+INTERVAL 6 MINUTE,UNHEX(SHA2('fixture-addon',256)))");
$reject(fn() => $addon(20000), [4025], 'invalid rounded obligation rejected');
$addon(21000);
$extra = (int) $pdo->lastInsertId();
$reject(fn() => $pdo->exec("INSERT INTO hoa_don(ma_dat_san,ma_khoan_thu,tien_dich_vu,tong_tien) VALUES ($booking,$extra,20500,20500)"),
    [1452], 'invoice must match the exact charge snapshot, including rounding');
$pdo->exec("INSERT INTO hoa_don(ma_dat_san,ma_khoan_thu,tien_dich_vu,tong_tien) VALUES ($booking,$extra,20500,21000)");
$reject(fn() => $pdo->exec("INSERT INTO hoa_don(ma_dat_san,ma_khoan_thu,tien_dich_vu,tong_tien) VALUES ($booking,$extra,20500,21000)"),
    [1062], 'one invoice per charge');
$reject(fn() => $pdo->exec("UPDATE hoa_don SET ma_thanh_toan=$other WHERE ma_khoan_thu=$extra"),
    [1452], 'unrelated payment cannot be attached to the add-on invoice');
$pdo->exec("INSERT INTO chi_tiet_dich_vu_dat(ma_dat_san,ma_khoan_thu,ma_dich_vu,ten_dich_vu_snapshot,don_vi_tinh_snapshot,
    so_luong,don_gia,thanh_tien,so_luong_da_giao,so_luong_da_tra,so_luong_da_hoan_ton)
    VALUES ($booking,$extra,$service,'Fixture addon','chai',1,20500,20500,1,0,0)");
$reject(fn() => $pdo->exec("UPDATE chi_tiet_dich_vu_dat SET so_luong_da_hoan_ton=1 WHERE ma_khoan_thu=$extra"),
    [4025], 'same service can recur across charges, restock may not exceed returns');
$company = $fixture['companies']['a'];
$site = $fixture['facilities']['a'];
$cashRequest = fn(string $ref) => $pdo->exec("INSERT INTO thanh_toan(loai_ban_ghi,ma_dat_san,ma_khoan_thu,ma_tham_chieu,
    so_tien,phuong_thuc,ma_cong_ty_nhan,ma_co_so_nhan,het_han_luc) VALUES
    ('YEU_CAU',$booking,$extra,'$ref',21000,'TIEN_MAT',$company,$site,NOW()+INTERVAL 6 MINUTE)");
$cashRequest('CASH-A');
$reject(fn() => $cashRequest('CASH-B'), [1062], 'only one pending request for a charge');
$reject(fn() => $pdo->exec("INSERT INTO dat_san(ma_co_so,nguon_dat) VALUES ($site,'ONLINE')"),
    [4025], 'guest booking must have contact snapshots');
$pdo->exec("INSERT INTO dat_san(ma_co_so,nguon_dat,ho_ten_lien_he,so_dien_thoai_lien_he,ma_tra_cuu_hash)
    VALUES ($site,'ONLINE','Fixture guest','0900000000',UNHEX(SHA2('fixture-token',256)))");
$guest = (int) $pdo->lastInsertId();
baselineAssert($pdo->query("SELECT ma_khach_hang FROM dat_san WHERE ma_dat_san=$guest")->fetchColumn() === null,
    'guest with a matching fixture phone retains independent ownership');
$receive = fn(string $ref) => $pdo->exec("INSERT INTO thanh_toan(loai_ban_ghi,ma_dat_san,ma_khoan_thu,so_tien_thuc_nhan,ngay_thanh_toan,
    trang_thai,ma_giao_dich,pham_vi_ma_giao_dich) VALUES ('THUC_NHAN',$booking,$extra,10000,NOW(),'CAN_DOI_SOAT','$ref','fixture-source')");
$receive('transfer-A');
$receive('transfer-B');
$reject(fn() => $receive('transfer-A'), [1062], 'separate real transfers accepted and duplicate identity rejected');
$pdo->exec("INSERT INTO thanh_toan(loai_ban_ghi,trang_thai,ma_giao_dich,pham_vi_ma_giao_dich,so_tien_thuc_nhan,ngay_thanh_toan)
    VALUES ('THUC_NHAN','CAN_DOI_SOAT','unidentified','fixture-source',80000,NOW())");
$unidentified = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO ho_so_doi_soat(ma_thanh_toan,nguyen_nhan,da_nhan_luc_mo) VALUES ($unidentified,'CHUA_NHAN_DIEN',80000)");
$reject(fn() => $pdo->exec("UPDATE ho_so_doi_soat SET trang_thai='DA_DONG' WHERE ma_thanh_toan=$unidentified"),
    [4025], 'unidentified receipt can open reconciliation; closing requires a conclusion and timestamp');
$pdo->exec("INSERT INTO giao_dich_hoan(ma_thanh_toan_nhan,so_tien_hoan,trang_thai,khoa_yeu_cau)
    VALUES ($payment,1000,'TU_CHOI',UNHEX(SHA2('fixture-refund',256)))");
$reject(fn() => $pdo->exec("UPDATE giao_dich_hoan SET trang_thai='HOAN_THANH',hoan_tat_luc=NOW(6)"), [4025], 'completed refund requires evidence');
$reject(fn() => $phase('backfill'), [1644], 'legacy backfill sealed after multi-payment cutover');
