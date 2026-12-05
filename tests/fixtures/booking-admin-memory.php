<?php

// In-memory PDO fixture shared by the booking and invoice unit suites.
final class BookingAdminMemoryPDO extends PDO
{
    public array $bookings = [];
    public array $payments = [];
    public array $facilities = [];
    public array $services = [];
    public array $bookingServices = [];
    public array $courts = [];
    public array $invoices = [];
    public int $lastId = 100;
    public bool $transaction = false;
    public bool $simulateBookingUpdateFailure = false;
    public bool $simulateInvoiceCreationFailure = false;
    private array $snapshot = [];

    public function __construct()
    {
        $now = time();

        // Facility 1 (Company 1)
        $this->facilities[1] = [
            'ma_co_so' => 1,
            'ma_cong_ty' => 1,
            'ten_co_so' => 'Cơ sở Quận 7',
            'dia_chi' => '123 Nguyễn Thị Thập, Q.7, TP.HCM',
            'trang_thai' => 'HOAT_DONG',
        ];

        // Facility 2 (Company 2)
        $this->facilities[2] = [
            'ma_co_so' => 2,
            'ma_cong_ty' => 2,
            'ten_co_so' => 'Cơ sở Bình Thạnh',
            'dia_chi' => '456 Điện Biên Phủ, Bình Thạnh, TP.HCM',
            'trang_thai' => 'HOAT_DONG',
        ];

        // Booking 1: CHO_THANH_TOAN còn hạn
        $this->bookings[1] = [
            'ma_dat_san' => 1,
            'ma_co_so' => 1,
            'ma_khach_hang' => 10,
            'ma_nhan_vien' => null,
            'ngay_tao' => date('Y-m-d H:i:s', $now - 60),
            'bat_dau_giu_san_luc' => date('Y-m-d H:i:s', $now - 60),
            'het_han_giu_san_luc' => date('Y-m-d H:i:s', $now + 300), // còn 5 phút
            'tong_tien_san' => '200000.00',
            'tong_tien_dich_vu' => '20000.00',
            'tong_tien_tam_tinh' => '220000.00',
            'trang_thai_dat_san' => 'CHO_THANH_TOAN',
            'ghi_chu' => 'Đơn test 1',
        ];
        $this->payments[1] = [
            'ma_thanh_toan' => 1,
            'ma_dat_san' => 1,
            'ma_tham_chieu' => 'PAY261102B0001TEST',
            'so_tien' => '220000.00',
            'so_tien_thuc_nhan' => null,
            'ma_giao_dich' => null,
            'phuong_thuc' => 'CHUYEN_KHOAN',
            'trang_thai' => 'CHO_THANH_TOAN',
            'ngay_tao' => date('Y-m-d H:i:s', $now - 60),
            'ngay_thanh_toan' => null,
            'ghi_chu' => null,
        ];

        // Booking 2: Đã hết hạn giữ sân
        $this->bookings[2] = [
            'ma_dat_san' => 2,
            'ma_co_so' => 1,
            'ma_khach_hang' => 11,
            'ma_nhan_vien' => null,
            'ngay_tao' => date('Y-m-d H:i:s', $now - 600),
            'bat_dau_giu_san_luc' => date('Y-m-d H:i:s', $now - 600),
            'het_han_giu_san_luc' => date('Y-m-d H:i:s', $now - 60), // đã hết hạn 1 phút trước
            'tong_tien_san' => '150000.00',
            'tong_tien_dich_vu' => '0.00',
            'tong_tien_tam_tinh' => '150000.00',
            'trang_thai_dat_san' => 'HET_HAN',
            'ghi_chu' => 'Đơn hết hạn',
        ];
        $this->payments[2] = [
            'ma_thanh_toan' => 2,
            'ma_dat_san' => 2,
            'ma_tham_chieu' => 'PAY261102B0002EXPD',
            'so_tien' => '150000.00',
            'so_tien_thuc_nhan' => null,
            'ma_giao_dich' => null,
            'phuong_thuc' => 'CHUYEN_KHOAN',
            'trang_thai' => 'HET_HAN',
            'ngay_tao' => date('Y-m-d H:i:s', $now - 600),
            'ngay_thanh_toan' => null,
            'ghi_chu' => null,
        ];

        // Dịch vụ của Booking 1 (Có 2 chai nước khoáng, tồn ban đầu: 10)
        $this->services[101] = [
            'ma_dich_vu' => 101,
            'ma_co_so' => 1,
            'ten_dich_vu' => 'Nước khoáng Lavie',
            'don_vi_tinh' => 'Chai',
            'don_gia' => '10000.00',
            'so_luong_ton' => 10,
        ];
        $this->bookingServices[] = [
            'ma_dat_san' => 1,
            'ma_dich_vu' => 101,
            'don_vi_tinh_snapshot' => 'Chai',
            'so_luong' => 2,
        ];
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return (string) $this->lastId;
    }

    public function beginTransaction(): bool
    {
        if ($this->transaction) {
            throw new RuntimeException('Nested transaction not supported');
        }
        $this->snapshot = [$this->bookings, $this->payments, $this->services, $this->invoices];
        return $this->transaction = true;
    }

    public function commit(): bool
    {
        $this->transaction = false;
        return true;
    }

    public function rollBack(): bool
    {
        [$this->bookings, $this->payments, $this->services, $this->invoices] = $this->snapshot;
        $this->transaction = false;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->transaction;
    }

    public function exec(string $statement): int|false
    {
        if ($statement !== 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED') {
            throw new RuntimeException('Unexpected exec in booking management fixture.');
        }
        return 0;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new BookingAdminMemoryStatement($this, $query);
    }
}

final class BookingAdminMemoryStatement extends PDOStatement
{
    private BookingAdminMemoryPDO $db;
    private string $sql;
    private array $bound = [];
    private $result = false;
    private int $affectedRows = 0;

    public function __construct(BookingAdminMemoryPDO $db, string $sql)
    {
        $this->db = $db;
        $this->sql = $sql;
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->bound[(string)$param] = $value;
        return true;
    }

    public function rowCount(): int
    {
        return $this->affectedRows;
    }

    public function execute(?array $params = null): bool
    {
        $params = $params ?? $this->bound;
        $this->affectedRows = 0;

        // 1. SELECT * FROM dat_san
        if (str_contains($this->sql, 'FROM dich_vu WHERE ma_dich_vu = ?')) {
            $this->result = isset($this->db->services[(int) $params[0]]) ? [$this->db->services[(int) $params[0]]] : [];
            return true;
        }
        if (str_contains($this->sql, 'FROM dat_san')) {
            $id = (int) ($params[':id'] ?? $params['id'] ?? $params[0] ?? 0);
            $this->result = isset($this->db->bookings[$id]) ? [$this->db->bookings[$id]] : [];
            return true;
        }

        // 2. SELECT ma_cong_ty FROM co_so
        if (str_contains($this->sql, 'FROM co_so WHERE ma_co_so = :co_so') || str_contains($this->sql, 'FROM co_so WHERE ma_co_so = :fid')) {
            $id = (int) ($params[':co_so'] ?? $params['co_so'] ?? $params[':fid'] ?? $params['fid'] ?? $params[0] ?? 0);
            $fac = $this->db->facilities[$id] ?? null;
            $this->result = $fac ? [['ma_cong_ty' => $fac['ma_cong_ty'], 'ma_co_so' => $id]] : [];
            return true;
        }

        if (str_contains($this->sql, 'FROM co_so cs')) {
            $id = (int) ($params[':fac_id'] ?? $params['fac_id'] ?? $params[0] ?? 1);
            $fac = $this->db->facilities[$id] ?? ['ma_co_so' => $id, 'ten_co_so' => 'Cơ sở Quận 7', 'dia_chi' => '123 Q7', 'so_dien_thoai' => '0901234567'];
            $this->result = [$fac];
            return true;
        }

        // 3. Parent lock statements
        if (str_contains($this->sql, 'FROM cong_ty_nhuong_quyen')) {
            $this->result = [['ma_cong_ty' => 1]];
            return true;
        }
        if (str_contains($this->sql, 'FROM bo_mon')) {
            $this->result = [['ma_bo_mon' => 1]];
            return true;
        }
        if (str_contains($this->sql, 'FROM loai_san')) {
            $this->result = [['ma_loai_san' => 1]];
            return true;
        }
        if (str_contains($this->sql, 'FROM san WHERE ma_san = :id')) {
            $this->result = [['ma_san' => 1]];
            return true;
        }
        if (str_contains($this->sql, 'FROM dich_vu WHERE ma_dich_vu = :id')) {
            $this->result = [['ma_dich_vu' => 1]];
            return true;
        }
        if (str_contains($this->sql, 'FROM chi_tiet_dat_san')) {
            $this->result = [];
            return true;
        }

        // 4. SELECT * FROM thanh_toan
        if (str_contains($this->sql, 'FROM thanh_toan WHERE ma_dat_san = :id') || str_contains($this->sql, 'FROM thanh_toan WHERE ma_dat_san = ?') || str_contains($this->sql, 'FROM thanh_toan WHERE ma_thanh_toan = :pid')) {
            $id = (int) ($params[':id'] ?? $params['id'] ?? $params[':pid'] ?? $params['pid'] ?? $params[0] ?? 0);
            $found = null;
            foreach ($this->db->payments as $p) {
                if ($p['ma_dat_san'] === $id || $p['ma_thanh_toan'] === $id) {
                    $found = $p;
                    break;
                }
            }
            $this->result = $found ? [$found] : [];
            return true;
        }

        // 5. Check ma_giao_dich uniqueness
        if (str_contains($this->sql, 'FROM thanh_toan WHERE ma_giao_dich = :txn_id')) {
            $txn = (string) ($params[':txn_id'] ?? $params['txn_id'] ?? '');
            $paymentId = (int) ($params[':payment_id'] ?? $params['payment_id'] ?? 0);
            $exists = false;
            foreach ($this->db->payments as $p) {
                if ($p['ma_giao_dich'] !== null && $p['ma_giao_dich'] === $txn && $p['ma_thanh_toan'] !== $paymentId) {
                    $exists = true;
                    break;
                }
            }
            $this->result = $exists ? [['ma_thanh_toan' => 999]] : [];
            return true;
        }

        // 6. UPDATE thanh_toan
        if (str_starts_with($this->sql, 'UPDATE thanh_toan')) {
            $id = (int) ($params[':id'] ?? $params['id'] ?? $params[0] ?? 0);
            if (isset($this->db->payments[$id])) {
                $status = $params[':status'] ?? $params['status'] ?? null;
                $actual = $params[':actual_amount'] ?? $params['actual_amount'] ?? $params[':actual'] ?? $params['actual'] ?? null;
                $txn = $params[':bank_txn'] ?? $params['bank_txn'] ?? $params[':txn'] ?? $params['txn'] ?? null;
                $note = $params[':note'] ?? $params['note'] ?? null;
                $paidAt = $params[':paid_at'] ?? $params['paid_at'] ?? null;

                if ($status !== null) $this->db->payments[$id]['trang_thai'] = $status;
                if ($actual !== null) $this->db->payments[$id]['so_tien_thuc_nhan'] = $actual;
                if ($txn !== null) $this->db->payments[$id]['ma_giao_dich'] = $txn;
                if ($note !== null) $this->db->payments[$id]['ghi_chu'] = $note;
                if ($paidAt !== null) $this->db->payments[$id]['ngay_thanh_toan'] = $paidAt;
            }
            $this->affectedRows = 1;
            return true;
        }

        // 7. UPDATE dat_san
        if (str_starts_with($this->sql, 'UPDATE dat_san')) {
            if ($this->db->simulateBookingUpdateFailure) {
                throw new PDOException('Simulated database error updating dat_san');
            }
            $id = (int) ($params[':id'] ?? $params['id'] ?? $params[0] ?? 0);
            $current = $this->db->bookings[$id]['trang_thai_dat_san'] ?? '';
            if (isset($params['pending']) && $current !== 'CHO_XAC_NHAN' && ($current !== $params['pending']
                || ($this->db->bookings[$id]['het_han_giu_san_luc'] ?? '') <= $params['confirmed_at'])) return true;
            if (isset($this->db->bookings[$id])) {
                $status = $params[':status'] ?? $params['status'] ?? null;
                $staffId = $params[':staff_id'] ?? $params['staff_id'] ?? null;

                if ($status !== null) $this->db->bookings[$id]['trang_thai_dat_san'] = $status;
                if ($staffId !== null) $this->db->bookings[$id]['ma_nhan_vien'] = $staffId;
                $note = $params[':note'] ?? $params['note'] ?? null;
                if ($note !== null) $this->db->bookings[$id]['ghi_chu'] = $note;
            }
            $this->affectedRows = 1;
            return true;
        }

        // 8. SELECT chi_tiet_dich_vu_dat
        if (str_contains($this->sql, 'FROM chi_tiet_dich_vu_dat')) {
            $id = (int) ($params[':id'] ?? $params['id'] ?? $params[0] ?? 0);
            $lines = [];
            foreach ($this->db->bookingServices as $bs) {
                if ($bs['ma_dat_san'] === $id) {
                    $svc = $this->db->services[$bs['ma_dich_vu']] ?? [];
                    $lines[] = [
                        'ma_dich_vu' => $bs['ma_dich_vu'],
                        'so_luong' => $bs['so_luong'],
                        'don_vi_tinh_snapshot' => $bs['don_vi_tinh_snapshot'],
                        'ten_dich_vu' => $svc['ten_dich_vu'] ?? ('Dịch vụ #' . $bs['ma_dich_vu']),
                        'so_luong_ton' => $svc['so_luong_ton'] ?? null,
                    ];
                }
            }
            $this->result = $lines;
            return true;
        }

        // 9. Stock deduction uses distinct quantity/minimum named bindings.
        if (str_starts_with($this->sql, 'UPDATE dich_vu')) {
            $serviceId = (int) ($params[':service_id'] ?? $params['service_id'] ?? $params[1] ?? 0);
            $qty = (int) ($params[':qty_deduct'] ?? $params['qty_deduct'] ?? $params[0] ?? 0);
            $minimum = (int) ($params[':qty_min'] ?? $params['qty_min'] ?? $params[3] ?? 0);
            if ($qty <= 0 || $minimum !== $qty) throw new RuntimeException('Invalid stock quantity/minimum bindings');
            $this->affectedRows = 0;
            if (isset($this->db->services[$serviceId])) {
                $cur = $this->db->services[$serviceId]['so_luong_ton'];
                if ($cur !== null && $cur >= $minimum) {
                    $this->db->services[$serviceId]['so_luong_ton'] -= $qty;
                    $this->affectedRows = 1;
                }
            }
            return true;
        }

        // 10. INSERT INTO hoa_don (PR4)
        if (str_starts_with($this->sql, 'INSERT INTO hoa_don')) {
            if ($this->db->simulateInvoiceCreationFailure) {
                throw new PDOException('Simulated database error creating invoice');
            }
            $invId = ++$this->db->lastId;
            $this->db->invoices[$invId] = [
                'ma_hoa_don' => $invId,
                'so_hoa_don' => (string) ($params[':so_hoa_don'] ?? $params['so_hoa_don'] ?? ''),
                'ma_dat_san' => (int) ($params[':ma_dat_san'] ?? $params['ma_dat_san'] ?? 0),
                'ma_thanh_toan' => (int) ($params[':ma_thanh_toan'] ?? $params['ma_thanh_toan'] ?? 0),
                'ma_nhan_vien' => $params[':ma_nhan_vien'] ?? $params['ma_nhan_vien'] ?? null,
                'ngay_lap' => $params[':ngay_lap'] ?? $params['ngay_lap'] ?? date('Y-m-d H:i:s'),
                'tien_san' => $params[':tien_san'] ?? $params['tien_san'] ?? '0.00',
                'tien_dich_vu' => $params[':tien_dich_vu'] ?? $params['tien_dich_vu'] ?? '0.00',
                'tong_tien' => $params[':tong_tien'] ?? $params['tong_tien'] ?? '0.00',
                'trang_thai' => $params[':trang_thai'] ?? $params['trang_thai'] ?? 'DA_LAP',
                'ghi_chu' => $params[':ghi_chu'] ?? $params['ghi_chu'] ?? null,
            ];
            $this->affectedRows = 1;
            return true;
        }

        // 11. COUNT(*) FROM hoa_don (PR4)
        if (str_contains($this->sql, 'COUNT(*)') && str_contains($this->sql, 'FROM hoa_don')) {
            $cnt = 0;
            if (str_contains($this->sql, 'ma_dat_san = :id')) {
                $bid = (int) ($params[':id'] ?? $params['id'] ?? 0);
                foreach ($this->db->invoices as $inv) {
                    if ($inv['ma_dat_san'] === $bid) $cnt++;
                }
            } elseif (str_contains($this->sql, 'ma_thanh_toan = :id')) {
                $pid = (int) ($params[':id'] ?? $params['id'] ?? 0);
                foreach ($this->db->invoices as $inv) {
                    if ($inv['ma_thanh_toan'] === $pid) $cnt++;
                }
            } elseif (str_contains($this->sql, 'so_hoa_don = :num')) {
                $num = (string) ($params[':num'] ?? $params['num'] ?? '');
                foreach ($this->db->invoices as $inv) {
                    if ($inv['so_hoa_don'] === $num) $cnt++;
                }
            }
            $this->result = [[$cnt]];
            return true;
        }

        // 12. SELECT ... FROM hoa_don (PR4)
        if (str_contains($this->sql, 'FROM hoa_don')) {
            $id = (int) ($params[':id'] ?? $params['id'] ?? $params[':booking_id'] ?? $params['booking_id'] ?? 0);
            $found = null;
            if (isset($this->db->invoices[$id])) {
                $found = $this->db->invoices[$id];
            } else {
                foreach ($this->db->invoices as $inv) {
                    if ($inv['ma_dat_san'] === $id || $inv['ma_hoa_don'] === $id) {
                        $found = $inv;
                        break;
                    }
                }
            }
            if ($found) {
                $b = $this->db->bookings[$found['ma_dat_san']] ?? [];
                $fac = $this->db->facilities[$b['ma_co_so'] ?? 1] ?? [];
                $found = array_merge($found, [
                    'ma_khach_hang' => $b['ma_khach_hang'] ?? 10,
                    'ma_co_so' => $b['ma_co_so'] ?? 1,
                    'ma_cong_ty' => $fac['ma_cong_ty'] ?? 1,
                    'ten_co_so' => $fac['ten_co_so'] ?? 'Cơ sở Quận 7',
                    'ten_khach_hang' => 'Nguyễn Văn Test',
                    'sdt_khach_hang' => '0901234567',
                    'email_khach_hang' => 'test@stryke.vn',
                ]);
            }
            $this->result = $found ? [$found] : [];
            return true;
        }

        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (is_array($this->result) && !empty($this->result)) {
            return array_shift($this->result);
        }
        return false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (is_array($this->result)) {
            $all = $this->result;
            $this->result = [];
            return $all;
        }
        return [];
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if (is_array($this->result) && !empty($this->result)) {
            $row = reset($this->result);
            if (is_array($row)) {
                $values = array_values($row);
                return $values[$column] ?? false;
            }
        }
        return false;
    }
}

