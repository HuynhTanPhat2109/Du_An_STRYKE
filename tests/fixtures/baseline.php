<?php

declare(strict_types=1);

// Synthetic accounts and data, only for an empty schema in the disposable server.
return static function (PDO $pdo): array {
    if ((int) $pdo->query('SELECT COUNT(*) FROM tai_khoan')->fetchColumn() !== 0) {
        throw new LogicException('Fixture requires an empty account table.');
    }
    $pdo->beginTransaction();
    try {
        $insert = static function (string $table, array $row) use ($pdo): int {
            $pdo->prepare('INSERT INTO ' . $table . ' (' . implode(',', array_keys($row)) . ') VALUES ('
                . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
            return (int) $pdo->lastInsertId();
        };
        $today = $pdo->query('SELECT CURRENT_DATE')->fetchColumn();
        $date = (new DateTimeImmutable($today))->modify('+2 days')->format('Y-m-d');
        $password = 'Fixture9!Local';
        $roles = $pdo->query('SELECT ten_vai_tro,ma_vai_tro FROM vai_tro')->fetchAll(PDO::FETCH_KEY_PAIR);
        $users = $accounts = $staff = $customers = $companies = $facilities = $courts = $bookings = [];
        foreach (['a', 'b'] as $key) {
            $company = $companies[$key] = $insert('cong_ty_nhuong_quyen', ['ten_cong_ty' => "Fixture $key", 'dia_chi' => 'Fixture only']);
            $insert('hop_dong_nhuong_quyen', ['ma_cong_ty' => $company, 'so_hop_dong' => "FIXTURE-$key",
                'ngay_ky' => $today, 'ngay_bat_dau' => $today, 'ngay_ket_thuc' => (new DateTimeImmutable($today))->modify('+1 year')->format('Y-m-d')]);
            foreach ($key === 'a' ? ['a', 'a2'] : ['b'] as $site) {
                $facilities[$site] = $insert('co_so', ['ma_cong_ty' => $company, 'ten_co_so' => "Fixture site $site",
                    'dia_chi' => 'Fixture only', 'gio_mo_cua' => '06:00', 'gio_dong_cua' => '23:00']);
            }
        }

        $actors = ['root' => ['QUAN_TRI_TAP_DOAN'], 'customerA' => ['KHACH_HANG'], 'customerB' => ['KHACH_HANG'],
            'companyA' => ['QUAN_LY_CONG_TY', 'a'], 'companyB' => ['QUAN_LY_CONG_TY', 'b'],
            'facilityA' => ['QUAN_LY_CO_SO', 'a', 'a'], 'facilityB' => ['QUAN_LY_CO_SO', 'b', 'b'],
            'staffA' => ['NHAN_VIEN', 'a', 'a'], 'staffA2' => ['NHAN_VIEN', 'a', 'a2'], 'staffB' => ['NHAN_VIEN', 'b', 'b']];
        $hash = password_hash($password, PASSWORD_DEFAULT);
        foreach ($actors as $key => [$role]) {
            $users[$key] = 'qa.' . strtolower($key);
            $accounts[$key] = $insert('tai_khoan', ['ma_vai_tro' => $roles[$role], 'ten_dang_nhap' => $users[$key], 'mat_khau' => $hash]);
            if ($role === 'KHACH_HANG') {
                $customers[$key] = $insert('khach_hang', ['ma_tai_khoan' => $accounts[$key], 'ho_ten' => "Fixture $key",
                    'so_dien_thoai' => '0900000000', 'email' => $users[$key] . '@example.test']);
            } elseif (isset($actors[$key][1])) {
                $staff[$key] = $insert('nhan_vien', ['ma_tai_khoan' => $accounts[$key], 'ma_cong_ty' => $companies[$actors[$key][1]],
                    'ma_co_so' => isset($actors[$key][2]) ? $facilities[$actors[$key][2]] : null, 'ho_ten' => "Fixture $key"]);
            }
        }

        $sport = (int) $pdo->query('SELECT MIN(ma_bo_mon) FROM bo_mon')->fetchColumn();
        $type = $insert('loai_san', ['ma_bo_mon' => $sport, 'ten_loai_san' => 'Fixture standard']);
        $unpriced = $insert('loai_san', ['ma_bo_mon' => $sport, 'ten_loai_san' => 'Fixture missing price']);
        foreach (['a' => 'a', 'a2' => 'a2', 'b' => 'b', 'second' => 'a', 'unpriced' => 'a'] as $key => $site) {
            $courts[$key] = $insert('san', ['ma_co_so' => $facilities[$site], 'ma_loai_san' => $key === 'unpriced' ? $unpriced : $type,
                'ten_san' => "Fixture court $key"]);
        }
        foreach ($facilities as $facility) {
            foreach (['NGAY_THUONG', 'CUOI_TUAN'] as $day) {
                foreach ([['06:00', '12:00', 80000], ['12:00', '22:00', 100000]] as [$from, $to, $price]) {
                    $insert('bang_gia', ['ma_co_so' => $facility, 'ma_loai_san' => $type, 'ten_bang_gia' => "Fixture $day $from",
                        'loai_ngay' => $day, 'gio_bat_dau' => $from, 'gio_ket_thuc' => $to, 'don_gia' => $price, 'ngay_bat_dau' => $today]);
                }
            }
        }
        foreach (['water' => 4, 'empty' => 0] as $key => $amount) {
            $services[$key] = $insert('dich_vu', ['ma_co_so' => $facilities['a'], 'ten_dich_vu' => "Fixture $key", 'loai_dich_vu' => 'DO_UONG',
                'don_vi_tinh' => 'chai', 'don_gia' => 10000, 'so_luong_ton' => $amount]);
        }

        $states = [
            'pending' => ['a', 'customerA', 'CHO_THANH_TOAN', 'CHO_THANH_TOAN'],
            'review' => ['a', 'customerA', 'CHO_XAC_NHAN', 'CHO_THANH_TOAN'],
            'paid' => ['a', 'customerA', 'DA_XAC_NHAN', 'THANH_CONG'],
            'completed' => ['a2', 'customerA', 'HOAN_THANH', 'THANH_CONG'],
            'expired' => ['a', 'customerA', 'HET_HAN', 'HET_HAN'],
            'cancelled' => ['a2', 'customerA', 'DA_HUY', 'HUY'],
            'other' => ['b', 'customerB', 'DA_XAC_NHAN', 'THANH_CONG'],
            'legacy' => ['a2', 'customerB', 'CHO_THANH_TOAN', 'CHO_THANH_TOAN'],
            'reconcile' => ['b', 'customerB', 'HET_HAN', 'CAN_DOI_SOAT'],
            'overdue' => ['a', 'customerA', 'CHO_THANH_TOAN', 'CHO_THANH_TOAN'],
        ];
        $clock = new DateTimeImmutable((string) $pdo->query('SELECT NOW()')->fetchColumn());
        $index = 0;
        foreach ($states as $key => [$site, $customer, $bookingState, $paymentState]) {
            $old = in_array($key, ['legacy', 'expired', 'review', 'reconcile', 'overdue'], true);
            $start = $clock->modify($old ? '-7 minutes' : '-1 minute');
            $bookings[$key] = $booking = $insert('dat_san', ['ma_co_so' => $facilities[$site], 'ma_khach_hang' => $customers[$customer],
                'ngay_tao' => $start->format('Y-m-d H:i:s'), 'trang_thai_dat_san' => $bookingState, 'bat_dau_giu_san_luc' => $start->format('Y-m-d H:i:s'),
                'het_han_giu_san_luc' => $start->modify('+6 minutes')->format('Y-m-d H:i:s'), 'tong_tien_san' => 40000,
                'tong_tien_tam_tinh' => 40000]);
            $hour = 6 + $index++;
            $insert('chi_tiet_dat_san', ['ma_dat_san' => $booking, 'ma_san' => $courts[$site], 'ten_san_snapshot' => "Snapshot $site",
                'ngay_choi' => $key === 'completed' ? (new DateTimeImmutable($date))->modify('-3 days')->format('Y-m-d') : $date,
                'gio_bat_dau' => sprintf('%02d:00', $hour), 'gio_ket_thuc' => sprintf('%02d:30', $hour),
                'don_gia' => 80000, 'thanh_tien' => 40000]);
            $payment = ['ma_dat_san' => $booking, 'ma_tham_chieu' => "FIXTURE-$key", 'so_tien' => 40000, 'trang_thai' => $paymentState];
            if ($paymentState === 'THANH_CONG' || $paymentState === 'CAN_DOI_SOAT') {
                $payment += ['so_tien_thuc_nhan' => $paymentState === 'THANH_CONG' ? 40000 : 39000, 'ma_giao_dich' => "FIXTURE-TXN-$key",
                    'ngay_thanh_toan' => $start->format('Y-m-d H:i:s')];
            }
            if ($key === 'review' || $key === 'legacy') {
                $payment += ['anh_minh_chung' => 'uploads/receipts/receipt_' . $booking . '_0123456789abcdef.png',
                    'minh_chung_gui_luc' => $start->modify('+1 minute')->format('Y-m-d H:i:s')];
            }
            $payments[$key] = $insert('thanh_toan', $payment);
            if ($paymentState === 'THANH_CONG') {
                $invoices[$key] = $insert('hoa_don', ['ma_dat_san' => $booking, 'ma_thanh_toan' => $payments[$key], 'so_hoa_don' => "FIXTURE-$key",
                    'tien_san' => 40000, 'tong_tien' => 40000]);
            }
        }
        $pdo->commit();
        return compact('password', 'users', 'accounts', 'staff', 'customers', 'companies', 'facilities', 'courts',
            'services', 'bookings', 'payments', 'invoices', 'date');
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
};
