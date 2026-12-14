-- Fresh target through PR 9. The current PHP release supports the EXPAND profile.
-- Existing databases: use the phased migration, not this installation script.
-- See database/migrations/README.md for the activation order and legacy checks.
-- PR0: BEGIN HISTORICAL BASE
-- =========================================================
-- CSDL: HỆ THỐNG QUẢN LÝ CHUỖI SÂN THỂ THAO VÀ NHƯỢNG QUYỀN
-- Công nghệ: MySQL / phpMyAdmin
-- =========================================================

CREATE DATABASE IF NOT EXISTS quanly_chuoi_san_the_thao
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE quanly_chuoi_san_the_thao;

-- QUY UOC CHO PHP BACKEND
-- Thống nhất thời gian PHP và phiên kết nối DB theo Asia/Ho_Chi_Minh (+07:00).
-- CHO_XAC_NHAN: bản nháp, không chiếm lịch.
-- CHO_THANH_TOAN: chiếm lịch tạm thời khi hiện tại < het_han_giu_san_luc.
-- DA_XAC_NHAN: chiếm lịch; HOAN_THANH: lịch sử đã sử dụng sân.
-- HET_HAN, DA_HUY: không chiếm lịch. Đúng thời điểm hết hạn là hết giữ sân,
-- kể cả khi tác vụ dọn dẹp chưa cập nhật trạng thái booking.
-- PHP kiểm tra bước 30 phút, ghép ngay_choi + gio_bat_dau và chỉ chấp nhận
-- thời điểm bắt đầu > hiện tại ở cả ba bước: chọn/khởi tạo booking,
-- xác nhận chuyển sang thanh toán, ngay trước khi bắt đầu giữ sân.
-- Frontend chỉ disabled slot quá giờ; backend luôn kiểm tra lại mọi dòng.
-- Trong transaction: khóa sân theo thứ tự thống nhất, đọc lịch hiện hành,
-- kiểm tra giao nhau, chốt giá/chi tiết, tạo thanh toán và giữ sân 6 phút.
-- Khoảng giao nhau: bat_dau_moi < ket_thuc_cu AND ket_thuc_moi > bat_dau_cu.
-- Tải lại trang/tạo lại QR không gia hạn. Hết hạn muốn đặt lại phải tạo booking mới.
-- Không sửa chi tiết/số tiền từ khi giữ sân; muốn đổi phải hủy và đặt lại.
-- PHP kiểm tra phạm vi vai trò, nhân viên-công ty-cơ sở, sân/dịch vụ cùng cơ sở,
-- giờ mở cửa, trạng thái hoạt động và cập nhật tồn dịch vụ bằng transaction.
-- PHP xác minh thanh toán từ nguồn đáng tin cậy, chống xử lý lặp mã giao dịch;
-- cập nhật thanh toán, xác nhận booking và lập hóa đơn trong cùng transaction.
-- Tiền đến muộn/sai số tiền hoặc thông báo trễ không còn đủ điều kiện xác nhận:
-- ghi CAN_DOI_SOAT, không tự phục hồi booking hay chiếm lại sân.
-- Tổng tiền từ các bảng chi tiết do PHP tính/cập nhật trong cùng transaction.
-- Không dùng trigger/stored procedure/event để thực thi các quy tắc động trên.


-- =========================================================
-- 1. VAI TRO
-- =========================================================

CREATE TABLE vai_tro (
    ma_vai_tro INT AUTO_INCREMENT PRIMARY KEY,
    ten_vai_tro VARCHAR(100) NOT NULL UNIQUE,
    mo_ta VARCHAR(255)
) ENGINE=InnoDB;


-- =========================================================
-- 2. TAI KHOAN
-- Chỉ lưu thông tin đăng nhập và phân quyền
-- =========================================================

CREATE TABLE tai_khoan (
    ma_tai_khoan INT AUTO_INCREMENT PRIMARY KEY,
    ma_vai_tro INT NOT NULL,
    ten_dang_nhap VARCHAR(100) NOT NULL UNIQUE,
    mat_khau VARCHAR(255) NOT NULL,
    trang_thai ENUM(
        'HOAT_DONG',
        'KHOA'
    ) NOT NULL DEFAULT 'HOAT_DONG',
    ngay_tao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_taikhoan_vaitro
        FOREIGN KEY (ma_vai_tro)
        REFERENCES vai_tro(ma_vai_tro)
) ENGINE=InnoDB;


-- =========================================================
-- 3. CONG TY NHUONG QUYEN
-- =========================================================

CREATE TABLE cong_ty_nhuong_quyen (
    ma_cong_ty INT AUTO_INCREMENT PRIMARY KEY,
    ten_cong_ty VARCHAR(200) NOT NULL,
    ma_so_thue VARCHAR(30) UNIQUE,
    nguoi_dai_dien VARCHAR(150),
    dia_chi VARCHAR(255) NOT NULL,
    so_dien_thoai VARCHAR(20),
    email VARCHAR(150),
    ngay_tham_gia DATE,

    trang_thai ENUM(
        'HOAT_DONG',
        'NGUNG_HOAT_DONG'
    ) NOT NULL DEFAULT 'HOAT_DONG'
) ENGINE=InnoDB;


-- =========================================================
-- 4. HOP DONG NHUONG QUYEN
-- =========================================================

CREATE TABLE hop_dong_nhuong_quyen (
    ma_hop_dong INT AUTO_INCREMENT PRIMARY KEY,
    ma_cong_ty INT NOT NULL,
    so_hop_dong VARCHAR(50) NOT NULL UNIQUE,
    ngay_ky DATE NOT NULL,
    ngay_bat_dau DATE NOT NULL,
    ngay_ket_thuc DATE NOT NULL,
    phi_nhuong_quyen DECIMAL(15,2) NOT NULL DEFAULT 0,
    ty_le_phi DECIMAL(5,2) NOT NULL DEFAULT 0,
    noi_dung TEXT,
    trang_thai ENUM(
        'HIEU_LUC',
        'HET_HAN',
        'CHAM_DUT'
    ) NOT NULL DEFAULT 'HIEU_LUC',

    CONSTRAINT fk_hopdong_congty
        FOREIGN KEY (ma_cong_ty)
        REFERENCES cong_ty_nhuong_quyen(ma_cong_ty),

    CONSTRAINT chk_hopdong_ngay
        CHECK (ngay_ket_thuc >= ngay_bat_dau),

    CONSTRAINT chk_hopdong_phi
        CHECK (phi_nhuong_quyen >= 0),

    CONSTRAINT chk_hopdong_tyle
        CHECK (ty_le_phi >= 0 AND ty_le_phi <= 100)

) ENGINE=InnoDB;


-- =========================================================
-- 5. CO SO
-- =========================================================

CREATE TABLE co_so (
    ma_tinh VARCHAR(10) NULL DEFAULT NULL,
    ten_tinh VARCHAR(150) NULL DEFAULT NULL,
    ma_phuong_xa VARCHAR(10) NULL DEFAULT NULL,
    ten_phuong_xa VARCHAR(150) NULL DEFAULT NULL,
    anh_dai_dien VARCHAR(255) NULL DEFAULT NULL,
    logo_clb VARCHAR(255) NULL DEFAULT NULL,
    INDEX idx_coso_tinh (ma_tinh),

    ma_co_so INT AUTO_INCREMENT PRIMARY KEY,
    ma_cong_ty INT NOT NULL,
    ten_co_so VARCHAR(200) NOT NULL,
    dia_chi VARCHAR(255) NOT NULL,
    so_dien_thoai VARCHAR(20),
    email VARCHAR(150),
    gio_mo_cua TIME NOT NULL,
    gio_dong_cua TIME NOT NULL,
    mo_ta TEXT,
    trang_thai ENUM(
        'HOAT_DONG',
        'TAM_NGUNG'
    ) NOT NULL DEFAULT 'HOAT_DONG',

    CONSTRAINT fk_coso_congty
        FOREIGN KEY (ma_cong_ty)
        REFERENCES cong_ty_nhuong_quyen(ma_cong_ty),

    CONSTRAINT chk_coso_gio
        CHECK (gio_dong_cua > gio_mo_cua)

) ENGINE=InnoDB;


-- =========================================================
-- 6. NHAN VIEN
-- =========================================================

CREATE TABLE nhan_vien (
    ma_nhan_vien INT AUTO_INCREMENT PRIMARY KEY,
    ma_cong_ty INT NOT NULL,
    ma_co_so INT NULL,
    ma_tai_khoan INT NULL UNIQUE,
    ho_ten VARCHAR(150) NOT NULL,
    ngay_sinh DATE,
    gioi_tinh ENUM(
        'NAM',
        'NU',
        'KHAC'
    ),
    so_dien_thoai VARCHAR(20),
    email VARCHAR(150),
    dia_chi VARCHAR(255),
    chuc_vu VARCHAR(100),
    ngay_vao_lam DATE,
    trang_thai ENUM(
        'DANG_LAM',
        'DA_NGHI'
    ) NOT NULL DEFAULT 'DANG_LAM',

    CONSTRAINT fk_nhanvien_congty
        FOREIGN KEY (ma_cong_ty)
        REFERENCES cong_ty_nhuong_quyen(ma_cong_ty),

    CONSTRAINT fk_nhanvien_coso
        FOREIGN KEY (ma_co_so)
        REFERENCES co_so(ma_co_so),

    CONSTRAINT fk_nhanvien_taikhoan
        FOREIGN KEY (ma_tai_khoan)
        REFERENCES tai_khoan(ma_tai_khoan)

) ENGINE=InnoDB;

-- =========================================================
-- 7. KHACH HANG
-- =========================================================

CREATE TABLE khach_hang (
    ma_khach_hang INT AUTO_INCREMENT PRIMARY KEY,
    ma_tai_khoan INT NOT NULL UNIQUE,
    ho_ten VARCHAR(150) NOT NULL,
    so_dien_thoai VARCHAR(20) NOT NULL,
    email VARCHAR(150),
    ngay_sinh DATE,
    gioi_tinh ENUM(
        'NAM',
        'NU',
        'KHAC'
    ),
    ngay_tao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    trang_thai ENUM(
        'HOAT_DONG',
        'KHOA'
    ) NOT NULL DEFAULT 'HOAT_DONG',

    CONSTRAINT fk_khachhang_taikhoan
        FOREIGN KEY (ma_tai_khoan)
        REFERENCES tai_khoan(ma_tai_khoan)

) ENGINE=InnoDB;


-- =========================================================
-- 8. BO MON
-- Ví dụ: Pickleball, Bóng đá, Cầu lông...
-- =========================================================

CREATE TABLE bo_mon (
    ma_bo_mon INT AUTO_INCREMENT PRIMARY KEY,
    ten_bo_mon VARCHAR(100) NOT NULL UNIQUE,
    mo_ta VARCHAR(255),
    trang_thai ENUM(
        'HOAT_DONG',
        'NGUNG'
    ) NOT NULL DEFAULT 'HOAT_DONG'

) ENGINE=InnoDB;


-- =========================================================
-- 9. LOAI SAN
-- Một bộ môn có thể có nhiều loại sân
-- =========================================================

CREATE TABLE loai_san (
    ma_loai_san INT AUTO_INCREMENT PRIMARY KEY,
    ma_bo_mon INT NOT NULL,
    ten_loai_san VARCHAR(150) NOT NULL,
    mo_ta VARCHAR(255),
    trang_thai ENUM(
        'HOAT_DONG',
        'NGUNG'
    ) NOT NULL DEFAULT 'HOAT_DONG',

    CONSTRAINT uq_loaisan_bomon_ten
        UNIQUE (ma_bo_mon, ten_loai_san),

    CONSTRAINT fk_loaisan_bomon
        FOREIGN KEY (ma_bo_mon)
        REFERENCES bo_mon(ma_bo_mon)

) ENGINE=InnoDB;


-- =========================================================
-- 10. SAN
-- =========================================================

CREATE TABLE san (
    ma_san INT AUTO_INCREMENT PRIMARY KEY,
    ma_co_so INT NOT NULL,
    ma_loai_san INT NOT NULL,
    ten_san VARCHAR(150) NOT NULL,
    vi_tri VARCHAR(150),
    mo_ta TEXT,
    trang_thai ENUM(
        'HOAT_DONG',
        'BAO_TRI',
        'TAM_NGUNG'
    ) NOT NULL DEFAULT 'HOAT_DONG',

    CONSTRAINT uq_san_coso_ten
        UNIQUE (ma_co_so, ten_san),

    CONSTRAINT fk_san_coso
        FOREIGN KEY (ma_co_so)
        REFERENCES co_so(ma_co_so),

    CONSTRAINT fk_san_loaisan
        FOREIGN KEY (ma_loai_san)
        REFERENCES loai_san(ma_loai_san)

) ENGINE=InnoDB;


-- =========================================================
-- 11. BANG GIA
-- don_gia là giá 1 giờ; CUOI_TUAN là thứ Bảy và Chủ nhật.
-- PHP kiểm tra ranh giới 30 phút, không chồng lấn giá và phủ đủ khoảng chơi.
-- =========================================================

CREATE TABLE bang_gia (
    ma_bang_gia INT AUTO_INCREMENT PRIMARY KEY,
    ma_co_so INT NOT NULL,
    ma_loai_san INT NOT NULL,
    ten_bang_gia VARCHAR(150) NOT NULL,
    loai_ngay ENUM(
        'NGAY_THUONG',
        'CUOI_TUAN'
    ) NOT NULL,
    gio_bat_dau TIME NOT NULL,
    gio_ket_thuc TIME NOT NULL,
    don_gia DECIMAL(12,2) NOT NULL,
    ngay_bat_dau DATE NOT NULL,
    ngay_ket_thuc DATE NULL,
    trang_thai ENUM(
        'DANG_AP_DUNG',
        'NGUNG'
    ) NOT NULL DEFAULT 'DANG_AP_DUNG',

    CONSTRAINT fk_banggia_coso
        FOREIGN KEY (ma_co_so)
        REFERENCES co_so(ma_co_so),

    CONSTRAINT fk_banggia_loaisan
        FOREIGN KEY (ma_loai_san)
        REFERENCES loai_san(ma_loai_san),

    CONSTRAINT chk_banggia_gio
        CHECK (gio_ket_thuc > gio_bat_dau),

    CONSTRAINT chk_banggia_dongia
        CHECK (don_gia >= 0),

    CONSTRAINT chk_banggia_ngay
        CHECK (
            ngay_ket_thuc IS NULL
            OR ngay_ket_thuc >= ngay_bat_dau
        )

) ENGINE=InnoDB;


-- =========================================================
-- 12. DAT SAN
-- =========================================================

CREATE TABLE dat_san (
    ma_dat_san INT AUTO_INCREMENT PRIMARY KEY,
    khoa_yeu_cau CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    dau_van_tay_yeu_cau CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    UNIQUE KEY uq_datsan_khoa_yeu_cau (khoa_yeu_cau),
    ma_co_so INT NOT NULL,
    ma_khach_hang INT NOT NULL,
    ma_nhan_vien INT NULL,
    ngay_tao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    bat_dau_giu_san_luc DATETIME NULL,
    het_han_giu_san_luc DATETIME NULL,
    tong_tien_san DECIMAL(12,2) NOT NULL DEFAULT 0,
    tong_tien_dich_vu DECIMAL(12,2) NOT NULL DEFAULT 0,
    tong_tien_tam_tinh DECIMAL(12,2) NOT NULL DEFAULT 0,
    trang_thai_dat_san ENUM(
        'CHO_XAC_NHAN',
        'CHO_THANH_TOAN',
        'DA_XAC_NHAN',
        'HOAN_THANH',
        'HET_HAN',
        'DA_HUY'
    ) NOT NULL DEFAULT 'CHO_XAC_NHAN',

    ghi_chu VARCHAR(500),

    INDEX idx_datsan_trangthai_hethan (trang_thai_dat_san, het_han_giu_san_luc),

    CONSTRAINT fk_datsan_coso
        FOREIGN KEY (ma_co_so)
        REFERENCES co_so(ma_co_so),

    CONSTRAINT fk_datsan_khachhang
        FOREIGN KEY (ma_khach_hang)
        REFERENCES khach_hang(ma_khach_hang),

    CONSTRAINT fk_datsan_nhanvien
        FOREIGN KEY (ma_nhan_vien)
        REFERENCES nhan_vien(ma_nhan_vien),

    CONSTRAINT chk_datsan_tiensan
        CHECK (tong_tien_san >= 0),

    CONSTRAINT chk_datsan_tiendichvu
        CHECK (tong_tien_dich_vu >= 0),

    CONSTRAINT chk_datsan_tamtinh
        CHECK (tong_tien_tam_tinh >= 0),

    CONSTRAINT chk_datsan_tongtien
        CHECK (tong_tien_tam_tinh = tong_tien_san + tong_tien_dich_vu),

    CONSTRAINT chk_datsan_mocgiusan
        CHECK (
            (bat_dau_giu_san_luc IS NULL AND het_han_giu_san_luc IS NULL)
            OR (bat_dau_giu_san_luc IS NOT NULL
                AND het_han_giu_san_luc IS NOT NULL
                AND het_han_giu_san_luc > bat_dau_giu_san_luc)
        ),

    CONSTRAINT chk_datsan_trangthai_giusan
        CHECK (
            trang_thai_dat_san IN ('CHO_XAC_NHAN', 'DA_HUY')
            OR (bat_dau_giu_san_luc IS NOT NULL AND het_han_giu_san_luc IS NOT NULL)
        )

) ENGINE=InnoDB;


-- =========================================================
-- 13. CHI TIET DAT SAN
-- Mỗi dòng là một khoảng cùng đơn giá theo giờ, trong cùng ngày.
-- Qua nhiều khung giá: PHP tách thành nhiều dòng, tính tiền theo thời lượng.
-- Ví dụ 80.000đ/giờ x 30 phút = 40.000đ; dùng số thập phân chính xác,
-- làm tròn từng dòng nhất quán rồi cộng tổng. Không tính tiền bằng float.
-- Snapshot tên/giá và chi tiết được đóng băng từ khi bắt đầu thanh toán,
-- dùng làm chi tiết tiền sân trên hóa đơn, không sửa/xóa sau thanh toán.
-- =========================================================

CREATE TABLE chi_tiet_dat_san (
    ma_chi_tiet INT AUTO_INCREMENT PRIMARY KEY,
    ma_dat_san INT NOT NULL,
    ma_san INT NOT NULL,
    ten_san_snapshot VARCHAR(150) NOT NULL,
    ngay_choi DATE NOT NULL,
    gio_bat_dau TIME NOT NULL,
    gio_ket_thuc TIME NOT NULL,
    don_gia DECIMAL(12,2) NOT NULL,
    thanh_tien DECIMAL(12,2) NOT NULL,

    CONSTRAINT fk_ctdatsan_datsan
        FOREIGN KEY (ma_dat_san)
        REFERENCES dat_san(ma_dat_san),

    INDEX idx_ctdatsan_lich (ma_san, ngay_choi, gio_bat_dau),

    CONSTRAINT fk_ctdatsan_san
        FOREIGN KEY (ma_san)
        REFERENCES san(ma_san),

    CONSTRAINT chk_ctdatsan_gio
        CHECK (gio_ket_thuc > gio_bat_dau),

    CONSTRAINT chk_ctdatsan_dongia
        CHECK (don_gia >= 0),

    CONSTRAINT chk_ctdatsan_thanhtien
        CHECK (thanh_tien >= 0)

) ENGINE=InnoDB;



-- =========================================================
-- 14. DICH VU
-- =========================================================

CREATE TABLE dich_vu (
    ma_dich_vu INT AUTO_INCREMENT PRIMARY KEY,
    ma_co_so INT NOT NULL,
    ten_dich_vu VARCHAR(150) NOT NULL,
    loai_dich_vu ENUM(
        'CHO_THUE',
        'DO_UONG',
        'HUAN_LUYEN',
        'KHAC'
    ) NOT NULL,

    don_vi_tinh VARCHAR(30) NOT NULL,
    don_gia DECIMAL(12,2) NOT NULL,
    so_luong_ton INT NULL,
    mo_ta VARCHAR(255),
    trang_thai ENUM(
        'DANG_CUNG_CAP',
        'NGUNG'
    ) NOT NULL DEFAULT 'DANG_CUNG_CAP',
    CONSTRAINT uq_dichvu_coso_ten
        UNIQUE (ma_co_so, ten_dich_vu),
    CONSTRAINT fk_dichvu_coso
        FOREIGN KEY (ma_co_so)
        REFERENCES co_so(ma_co_so),
    CONSTRAINT chk_dichvu_dongia
        CHECK (don_gia >= 0),
    CONSTRAINT chk_dichvu_soluongton
        CHECK (
            so_luong_ton IS NULL
            OR so_luong_ton >= 0
        )
) ENGINE=InnoDB;


-- =========================================================
-- 15. CHI TIET DICH VU DAT
-- Snapshot dùng cho hóa đơn; PHP đóng băng cùng chi tiết sân khi thanh toán.
-- =========================================================

CREATE TABLE chi_tiet_dich_vu_dat (
    ma_chi_tiet_dv INT AUTO_INCREMENT PRIMARY KEY,
    ma_dat_san INT NOT NULL,
    ma_dich_vu INT NOT NULL,
    ten_dich_vu_snapshot VARCHAR(150) NOT NULL,
    don_vi_tinh_snapshot VARCHAR(30) NOT NULL,
    so_luong INT NOT NULL,
    don_gia DECIMAL(12,2) NOT NULL,
    thanh_tien DECIMAL(12,2) NOT NULL,

    CONSTRAINT uq_dichvu_dat
        UNIQUE (ma_dat_san, ma_dich_vu),

    CONSTRAINT fk_ctdv_datsan
        FOREIGN KEY (ma_dat_san)
        REFERENCES dat_san(ma_dat_san),

    CONSTRAINT fk_ctdv_dichvu
        FOREIGN KEY (ma_dich_vu)
        REFERENCES dich_vu(ma_dich_vu),

    CONSTRAINT chk_ctdv_soluong
        CHECK (so_luong > 0),

    CONSTRAINT chk_ctdv_dongia
        CHECK (don_gia >= 0),

    CONSTRAINT chk_ctdv_thanhtien
        CHECK (thanh_tien >= 0),

    CONSTRAINT chk_ctdv_tinhtien
        CHECK (thanh_tien = so_luong * don_gia)

) ENGINE=InnoDB;

-- =========================================================
-- 16. HOA DON
-- Chỉ lập khi thanh toán thành công; mỗi booking tối đa một hóa đơn.
-- Chi tiết lấy từ chi_tiet_dat_san và chi_tiet_dich_vu_dat đã đóng băng.
-- Tra thông tin thanh toán qua ma_dat_san; không lưu lặp tại hóa đơn.
-- =========================================================

CREATE TABLE hoa_don (
    ma_hoa_don INT AUTO_INCREMENT PRIMARY KEY,
    so_hoa_don VARCHAR(50) NULL,
    ma_dat_san INT NOT NULL UNIQUE,
    ma_thanh_toan INT NULL,
    ma_nhan_vien INT NULL,
    ngay_lap DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    tien_san DECIMAL(12,2) NOT NULL DEFAULT 0,
    tien_dich_vu DECIMAL(12,2) NOT NULL DEFAULT 0,
    tong_tien DECIMAL(12,2) NOT NULL DEFAULT 0,
    trang_thai ENUM(
        'DA_LAP',
        'HUY'
    ) NOT NULL DEFAULT 'DA_LAP',
    ghi_chu VARCHAR(500),

    UNIQUE KEY uq_hoadon_so_hoa_don (so_hoa_don),
    UNIQUE KEY uq_hoadon_ma_thanh_toan (ma_thanh_toan),

    CONSTRAINT fk_hoadon_datsan
        FOREIGN KEY (ma_dat_san)
        REFERENCES dat_san(ma_dat_san),

    CONSTRAINT fk_hoadon_nhanvien
        FOREIGN KEY (ma_nhan_vien)
        REFERENCES nhan_vien(ma_nhan_vien),

    CONSTRAINT chk_hoadon_tiensan
        CHECK (tien_san >= 0),

    CONSTRAINT chk_hoadon_tiendichvu
        CHECK (tien_dich_vu >= 0),

    CONSTRAINT chk_hoadon_tongtien
        CHECK (tong_tien >= 0),

    CONSTRAINT chk_hoadon_tinhtien
        CHECK (tong_tien = tien_san + tien_dich_vu)

) ENGINE=InnoDB;


-- =========================================================
-- 17. THANH TOAN
-- Một yêu cầu thanh toán toàn bộ cho mỗi booking, dùng một nguồn thanh toán.
-- QR sinh từ ma_tham_chieu và so_tien; không lưu ảnh QR.
-- Hạn giữ sân lấy từ dat_san, không lưu lặp tại đây.
-- =========================================================

CREATE TABLE thanh_toan (
    ma_thanh_toan INT AUTO_INCREMENT PRIMARY KEY,
    ma_dat_san INT NOT NULL UNIQUE,
    ma_tham_chieu VARCHAR(100) NOT NULL UNIQUE,
    so_tien DECIMAL(12,2) NOT NULL,
    phuong_thuc ENUM('CHUYEN_KHOAN') NOT NULL DEFAULT 'CHUYEN_KHOAN',
    trang_thai ENUM(
        'CHO_THANH_TOAN',
        'THANH_CONG',
        'HET_HAN',
        'HUY',
        'CAN_DOI_SOAT'
    ) NOT NULL DEFAULT 'CHO_THANH_TOAN',
    ngay_tao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ngay_thanh_toan DATETIME NULL,
    ma_giao_dich VARCHAR(150) NULL UNIQUE,
    so_tien_thuc_nhan DECIMAL(12,2) NULL,
    ghi_chu VARCHAR(500),
    anh_minh_chung VARCHAR(255) NULL,
    minh_chung_gui_luc DATETIME NULL,
    ma_tai_khoan_xac_nhan INT NULL,
    xac_nhan_thu_cong_luc DATETIME NULL,

    CONSTRAINT fk_thanhtoan_nguoi_xac_nhan FOREIGN KEY (ma_tai_khoan_xac_nhan) REFERENCES tai_khoan(ma_tai_khoan),

    CONSTRAINT fk_thanhtoan_datsan
        FOREIGN KEY (ma_dat_san)
        REFERENCES dat_san(ma_dat_san),

    CONSTRAINT chk_thanhtoan_sotien
        CHECK (so_tien >= 0),

    CONSTRAINT chk_thanhtoan_thucnhan
        CHECK (so_tien_thuc_nhan IS NULL OR so_tien_thuc_nhan >= 0),

    CONSTRAINT chk_thanhtoan_thanhcong
        CHECK (
            trang_thai <> 'THANH_CONG'
            OR (so_tien_thuc_nhan IS NOT NULL AND so_tien_thuc_nhan = so_tien
                AND ((ngay_thanh_toan IS NOT NULL AND ma_giao_dich IS NOT NULL)
                    OR (anh_minh_chung IS NOT NULL AND ma_tai_khoan_xac_nhan IS NOT NULL
                        AND xac_nhan_thu_cong_luc IS NOT NULL)))
        )

) ENGINE=InnoDB;


-- =========================================================
-- FK đặt sau thanh_toan vì hoa_don được tạo trước bảng được tham chiếu.
-- Cài mới đã có cấu trúc của migration 20261102_hoa_don_fields.sql;
-- migration đó chỉ dành cho database cũ chưa có hai cột hóa đơn này.
-- =========================================================

ALTER TABLE hoa_don
    ADD CONSTRAINT fk_hoadon_thanhtoan
        FOREIGN KEY (ma_thanh_toan)
        REFERENCES thanh_toan(ma_thanh_toan);


-- =========================================================
-- 18. TAI KHOAN NGAN HANG CO SO
-- Cùng cấu trúc migration 20261101_tai_khoan_ngan_hang_co_so.sql.
-- =========================================================

CREATE TABLE tai_khoan_ngan_hang_co_so (
    ma_tk_ngan_hang INT AUTO_INCREMENT PRIMARY KEY,
    ma_co_so INT NOT NULL,
    ten_ngan_hang VARCHAR(100) NOT NULL,
    ma_bin VARCHAR(10) NOT NULL,
    so_tai_khoan VARCHAR(50) NOT NULL,
    ten_chu_tai_khoan VARCHAR(150) NOT NULL,
    la_mac_dinh TINYINT(1) NOT NULL DEFAULT 1,
    trang_thai ENUM('HOAT_DONG', 'NGUNG') NOT NULL DEFAULT 'HOAT_DONG',
    ngay_tao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_tknh_coso (ma_co_so, la_mac_dinh, trang_thai),
    UNIQUE KEY uq_coso_bin_stk (ma_co_so, ma_bin, so_tai_khoan),

    CONSTRAINT fk_tknh_coso
        FOREIGN KEY (ma_co_so)
        REFERENCES co_so(ma_co_so)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =========================================================
-- DỮ LIỆU DANH MỤC BAN ĐẦU
-- =========================================================


-- =========================================================
-- VAI TRO
-- =========================================================

INSERT INTO vai_tro (ten_vai_tro, mo_ta) VALUES
('QUAN_TRI_TAP_DOAN', 'Quản trị toàn bộ hệ thống'),
('QUAN_LY_CONG_TY', 'Quản lý công ty nhận nhượng quyền'),
('QUAN_LY_CO_SO', 'Quản lý một cơ sở sân thể thao'),
('NHAN_VIEN', 'Nhân viên tại cơ sở'),
('KHACH_HANG', 'Khách hàng sử dụng hệ thống');


-- =========================================================
-- BO MON
-- =========================================================

INSERT INTO bo_mon (ten_bo_mon, mo_ta) VALUES
('Pickleball', 'Bộ môn Pickleball'),
('Bóng đá', 'Bộ môn bóng đá'),
('Cầu lông', 'Bộ môn cầu lông'),
('Tennis', 'Bộ môn Tennis');


-- =========================================================
-- KẾT THÚC
-- =========================================================

-- PRE-GIS: EXPAND
-- Additive schema accepted by legacy writers. Migration uses the same DDL per phase.

ALTER TABLE co_so
    ADD UNIQUE KEY uq_cs_ct (ma_co_so,ma_cong_ty);

CREATE TABLE khoan_thu (
    ma_khoan_thu BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ma_dat_san INT NOT NULL,
    loai_khoan ENUM('GOC','PHAT_SINH') NOT NULL,
    trang_thai ENUM('CHO_THU','DA_THU','HET_HAN','HUY') NOT NULL DEFAULT 'CHO_THU',
    tien_san DECIMAL(12,2) NOT NULL,
    tien_dich_vu DECIMAL(12,2) NOT NULL,
    so_tien_phai_thu DECIMAL(12,2) NOT NULL,
    quy_tac_tinh ENUM('LEGACY','VND_1000_HALF_UP') NOT NULL,
    ngay_tao DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    het_han_thu_luc DATETIME(6) NULL,
    khoa_yeu_cau BINARY(32) NULL,
    ma_booking_goc INT GENERATED ALWAYS AS (CASE WHEN loai_khoan='GOC' THEN ma_dat_san END) STORED,
    UNIQUE KEY uq_kt_goc (ma_booking_goc),
    UNIQUE KEY uq_kt_yeu_cau (khoa_yeu_cau),
    UNIQUE KEY uq_kt_booking (ma_khoan_thu,ma_dat_san),
    UNIQUE KEY uq_kt_hoa_don (ma_khoan_thu,tien_san,tien_dich_vu,so_tien_phai_thu),
    KEY idx_kt_loai (ma_dat_san,loai_khoan),
    KEY idx_kt_han (trang_thai,het_han_thu_luc),
    CONSTRAINT chk_kt_expand_goc CHECK (loai_khoan='GOC'),
    CONSTRAINT fk_kt_booking FOREIGN KEY (ma_dat_san) REFERENCES dat_san(ma_dat_san),
    CONSTRAINT chk_kt_tien CHECK (tien_san>=0 AND tien_dich_vu>=0 AND so_tien_phai_thu>=0
        AND (quy_tac_tinh='LEGACY' OR (so_tien_phai_thu>0
            AND so_tien_phai_thu=1000*FLOOR((tien_san+tien_dich_vu+500)/1000)))),
    CONSTRAINT chk_kt_loai CHECK ((loai_khoan='GOC' AND het_han_thu_luc IS NULL)
        OR (loai_khoan='PHAT_SINH' AND tien_san=0 AND khoa_yeu_cau IS NOT NULL
            AND het_han_thu_luc IS NOT NULL AND het_han_thu_luc>ngay_tao
            AND het_han_thu_luc<=DATE_ADD(ngay_tao, INTERVAL 6 MINUTE)))
) ENGINE=InnoDB;

CREATE TABLE nhat_ky_nghiep_vu (
    ma_nhat_ky BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ghi_nhan_luc DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    loai_tac_nhan ENUM('TAI_KHOAN','KHACH_VANG_LAI','HE_THONG') NOT NULL,
    ma_tai_khoan INT NULL,
    ma_cong_ty INT NULL,
    ma_co_so INT NULL,
    loai_doi_tuong VARCHAR(32) NOT NULL,
    ma_doi_tuong BIGINT UNSIGNED NOT NULL,
    hanh_dong VARCHAR(48) NOT NULL,
    noi_dung JSON NULL,
    khoa_thao_tac BINARY(32) NULL,
    UNIQUE KEY uq_nk_thao_tac (khoa_thao_tac),
    KEY idx_nk_doi_tuong (loai_doi_tuong,ma_doi_tuong,ghi_nhan_luc),
    CONSTRAINT fk_nk_actor FOREIGN KEY (ma_tai_khoan) REFERENCES tai_khoan(ma_tai_khoan),
    CONSTRAINT fk_nk_ct FOREIGN KEY (ma_cong_ty) REFERENCES cong_ty_nhuong_quyen(ma_cong_ty),
    CONSTRAINT fk_nk_cs FOREIGN KEY (ma_co_so,ma_cong_ty) REFERENCES co_so(ma_co_so,ma_cong_ty),
    CONSTRAINT chk_nk_actor CHECK ((loai_tac_nhan='TAI_KHOAN')=(ma_tai_khoan IS NOT NULL)),
    CONSTRAINT chk_nk_scope CHECK (ma_co_so IS NULL OR ma_cong_ty IS NOT NULL)
) ENGINE=InnoDB;

CREATE TABLE ho_so_doi_soat (
    ma_ho_so BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ma_thanh_toan INT NOT NULL,
    ma_khoan_thu BIGINT UNSIGNED NULL,
    nguyen_nhan VARCHAR(32) NOT NULL,
    trang_thai ENUM('MO','DANG_XU_LY','CHO_DUYET','DA_DONG') NOT NULL DEFAULT 'MO',
    phai_thu_luc_mo DECIMAL(12,2) NULL,
    da_nhan_luc_mo DECIMAL(12,2) NULL,
    huong_xu_ly VARCHAR(32) NULL,
    so_tien_de_xuat DECIMAL(12,2) NULL,
    ngay_mo DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    ngay_dong DATETIME(6) NULL,
    ket_qua_xu_ly VARCHAR(500) NULL,
    UNIQUE KEY uq_ds_ly_do (ma_thanh_toan,nguyen_nhan),
    KEY idx_ds_mo (trang_thai,ngay_mo),
    CONSTRAINT fk_ds_tt FOREIGN KEY (ma_thanh_toan) REFERENCES thanh_toan(ma_thanh_toan),
    CONSTRAINT fk_ds_kt FOREIGN KEY (ma_khoan_thu) REFERENCES khoan_thu(ma_khoan_thu),
    CONSTRAINT chk_ds_tien CHECK (phai_thu_luc_mo>=0 AND da_nhan_luc_mo>=0 AND so_tien_de_xuat>=0),
    CONSTRAINT chk_ds_dong CHECK ((trang_thai='DA_DONG')=(ngay_dong IS NOT NULL)
        AND (ngay_dong IS NULL OR (ngay_dong>=ngay_mo AND COALESCE(TRIM(ket_qua_xu_ly),'')<>'')))
) ENGINE=InnoDB;

CREATE TABLE giao_dich_hoan (
    ma_giao_dich_hoan BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ma_thanh_toan_nhan INT NOT NULL,
    ma_ho_so BIGINT UNSIGNED NULL,
    so_tien_hoan DECIMAL(12,2) NOT NULL,
    trang_thai ENUM('CHO_DUYET','TU_CHOI','CHO_THUC_HIEN','DANG_XU_LY','HOAN_THANH','THAT_BAI') NOT NULL DEFAULT 'CHO_DUYET',
    khoa_yeu_cau BINARY(32) NOT NULL,
    ma_tham_chieu_hoan VARCHAR(191) COLLATE utf8mb4_bin NULL,
    chung_tu_hoan VARCHAR(255) NULL,
    ngay_tao DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    hoan_tat_luc DATETIME(6) NULL,
    UNIQUE KEY uq_hoan_yeu_cau (khoa_yeu_cau),
    UNIQUE KEY uq_hoan_tham_chieu (ma_tham_chieu_hoan),
    KEY idx_hoan_nguon (ma_thanh_toan_nhan,trang_thai),
    KEY idx_hoan_ky (trang_thai,hoan_tat_luc),
    CONSTRAINT fk_hoan_tt FOREIGN KEY (ma_thanh_toan_nhan) REFERENCES thanh_toan(ma_thanh_toan),
    CONSTRAINT fk_hoan_hs FOREIGN KEY (ma_ho_so) REFERENCES ho_so_doi_soat(ma_ho_so),
    CONSTRAINT chk_hoan_tien CHECK (so_tien_hoan>0 AND so_tien_hoan=FLOOR(so_tien_hoan)),
    CONSTRAINT chk_hoan_xong CHECK ((trang_thai='HOAN_THANH')=(hoan_tat_luc IS NOT NULL)
        AND (hoan_tat_luc IS NULL OR (hoan_tat_luc>=ngay_tao AND
            (COALESCE(TRIM(ma_tham_chieu_hoan),'')<>'' OR COALESCE(TRIM(chung_tu_hoan),'')<>''))))
) ENGINE=InnoDB;

ALTER TABLE tai_khoan
    ADD duoc_xu_ly_tai_chinh_tap_doan TINYINT NOT NULL DEFAULT 0,
    ADD CONSTRAINT chk_tk_quyen_tc CHECK (duoc_xu_ly_tai_chinh_tap_doan IN (0,1));

ALTER TABLE hop_dong_nhuong_quyen
    ADD ngay_cham_dut DATE NULL,
    ADD KEY idx_hd_cong_ty_ngay (ma_cong_ty,trang_thai,ngay_bat_dau,ngay_ket_thuc);

ALTER TABLE dat_san
    ADD ho_ten_lien_he VARCHAR(150) NULL,
    ADD so_dien_thoai_lien_he VARCHAR(20) NULL,
    ADD ma_tra_cuu_hash BINARY(32) NULL,
    ADD nguon_dat ENUM('ONLINE','TAI_QUAY','DIEN_THOAI') NULL,
    ADD ma_tai_khoan_tao INT NULL,
    ADD UNIQUE KEY uq_dat_tra_cuu (ma_tra_cuu_hash),
    ADD CONSTRAINT fk_dat_actor FOREIGN KEY (ma_tai_khoan_tao) REFERENCES tai_khoan(ma_tai_khoan);

ALTER TABLE chi_tiet_dich_vu_dat
    ADD ma_khoan_thu BIGINT UNSIGNED NULL,
    ADD loai_dich_vu_snapshot ENUM('CHO_THUE','DO_UONG','HUAN_LUYEN','KHAC') NULL,
    ADD so_luong_da_giao INT NULL,
    ADD so_luong_da_tra INT NULL,
    ADD so_luong_da_hoan_ton INT NULL,
    ADD CONSTRAINT fk_dv_khoan FOREIGN KEY (ma_khoan_thu,ma_dat_san) REFERENCES khoan_thu(ma_khoan_thu,ma_dat_san),
    ADD CONSTRAINT chk_dv_bo_dem CHECK (
        (so_luong_da_giao IS NULL AND so_luong_da_tra IS NULL AND so_luong_da_hoan_ton IS NULL)
        OR (so_luong_da_giao IS NOT NULL AND so_luong_da_tra IS NOT NULL AND so_luong_da_hoan_ton IS NOT NULL
            AND 0<=so_luong_da_hoan_ton AND so_luong_da_hoan_ton<=so_luong_da_tra
            AND so_luong_da_tra<=so_luong_da_giao AND so_luong_da_giao<=so_luong));

ALTER TABLE thanh_toan
    ADD loai_ban_ghi ENUM('LEGACY','YEU_CAU','THUC_NHAN') NOT NULL DEFAULT 'LEGACY',
    ADD ma_khoan_thu BIGINT UNSIGNED NULL,
    ADD ma_yeu_cau_goc INT NULL,
    ADD ma_cong_ty_nhan INT NULL,
    ADD ma_co_so_nhan INT NULL,
    ADD ma_bin_snapshot VARCHAR(10) NULL,
    ADD ten_ngan_hang_snapshot VARCHAR(100) NULL,
    ADD so_tai_khoan_snapshot VARCHAR(50) NULL,
    ADD ten_chu_tai_khoan_snapshot VARCHAR(150) NULL,
    ADD ten_don_vi_nhan_snapshot VARCHAR(200) NULL,
    ADD het_han_luc DATETIME NULL,
    ADD noi_dung_thuc_nhan VARCHAR(500) NULL,
    ADD pham_vi_ma_giao_dich VARCHAR(120) COLLATE utf8mb4_bin NULL,
    ADD ma_khoan_dang_cho BIGINT UNSIGNED GENERATED ALWAYS AS
        (CASE WHEN loai_ban_ghi='YEU_CAU' AND trang_thai='CHO_THANH_TOAN' THEN ma_khoan_thu END) STORED,
    ADD UNIQUE KEY uq_tt_cho (ma_khoan_dang_cho),
    ADD UNIQUE KEY uq_tt_khoan (ma_thanh_toan,ma_khoan_thu),
    ADD KEY idx_tt_loai (ma_khoan_thu,loai_ban_ghi,trang_thai),
    ADD KEY idx_tt_ky (loai_ban_ghi,ngay_thanh_toan),
    ADD CONSTRAINT chk_tt_expand_legacy CHECK (loai_ban_ghi='LEGACY'),
    ADD CONSTRAINT fk_tt_khoan FOREIGN KEY (ma_khoan_thu,ma_dat_san) REFERENCES khoan_thu(ma_khoan_thu,ma_dat_san),
    ADD CONSTRAINT fk_tt_ct_nhan FOREIGN KEY (ma_cong_ty_nhan) REFERENCES cong_ty_nhuong_quyen(ma_cong_ty),
    ADD CONSTRAINT fk_tt_cs_nhan FOREIGN KEY (ma_co_so_nhan,ma_cong_ty_nhan) REFERENCES co_so(ma_co_so,ma_cong_ty),
    ADD CONSTRAINT chk_tt_scope CHECK (ma_co_so_nhan IS NULL OR ma_cong_ty_nhan IS NOT NULL);

ALTER TABLE thanh_toan
    ADD CONSTRAINT fk_tt_yeu_cau FOREIGN KEY (ma_yeu_cau_goc,ma_khoan_thu) REFERENCES thanh_toan(ma_thanh_toan,ma_khoan_thu);

ALTER TABLE hoa_don
    ADD ma_khoan_thu BIGINT UNSIGNED NULL,
    ADD UNIQUE KEY uq_hd_khoan (ma_khoan_thu),
    ADD CONSTRAINT fk_hd_khoan FOREIGN KEY (ma_khoan_thu,ma_dat_san) REFERENCES khoan_thu(ma_khoan_thu,ma_dat_san),
    ADD CONSTRAINT fk_hd_tt_khoan FOREIGN KEY (ma_thanh_toan,ma_khoan_thu) REFERENCES thanh_toan(ma_thanh_toan,ma_khoan_thu);

-- PRE-GIS: ACTIVATE
-- Fresh installation uses the final schema. Existing installations use the gated migration.

-- PR3B
ALTER TABLE bang_gia ADD CONSTRAINT chk_gia_dang_dung_vnd
    CHECK (trang_thai<>'DANG_AP_DUNG' OR don_gia=FLOOR(don_gia));
ALTER TABLE dich_vu ADD CONSTRAINT chk_dv_dang_dung_vnd
    CHECK (trang_thai<>'DANG_CUNG_CAP' OR don_gia=FLOOR(don_gia));
ALTER TABLE hoa_don
    DROP CONSTRAINT chk_hoadon_tinhtien,
    ADD CONSTRAINT fk_hd_snapshot FOREIGN KEY (ma_khoan_thu,tien_san,tien_dich_vu,tong_tien)
        REFERENCES khoan_thu(ma_khoan_thu,tien_san,tien_dich_vu,so_tien_phai_thu),
    ADD CONSTRAINT chk_hd_lam_tron CHECK (tong_tien=tien_san+tien_dich_vu
        OR (tong_tien>0 AND tong_tien=1000*FLOOR((tien_san+tien_dich_vu+500)/1000)));

-- PR4B
ALTER TABLE hop_dong_nhuong_quyen
    MODIFY ngay_ky DATE NULL,
    MODIFY trang_thai ENUM('HIEU_LUC','HET_HAN','CHAM_DUT','NHAP','CHUA_HIEU_LUC') NOT NULL DEFAULT 'NHAP',
    ADD CONSTRAINT chk_hd_ky CHECK ((trang_thai='NHAP' OR ngay_ky IS NOT NULL)
        AND (ngay_cham_dut IS NULL OR (trang_thai='CHAM_DUT' AND ngay_cham_dut<=ngay_ket_thuc)));

-- PR5
ALTER TABLE cong_ty_nhuong_quyen
    MODIFY trang_thai ENUM('HOAT_DONG','NGUNG_HOAT_DONG','TAM_DUNG_NHAN_DAT') NOT NULL DEFAULT 'HOAT_DONG';
ALTER TABLE co_so
    MODIFY trang_thai ENUM('HOAT_DONG','TAM_NGUNG','TAM_DUNG_NHAN_DAT') NOT NULL DEFAULT 'HOAT_DONG';
ALTER TABLE san
    MODIFY trang_thai ENUM('HOAT_DONG','BAO_TRI','TAM_NGUNG','TAM_DUNG_NHAN_DAT') NOT NULL DEFAULT 'HOAT_DONG';

-- PR6A
ALTER TABLE dat_san
    MODIFY ma_khach_hang INT NULL,
    ADD CONSTRAINT chk_dat_guest CHECK ((ma_khach_hang IS NOT NULL OR
        (nguon_dat IS NOT NULL AND COALESCE(TRIM(ho_ten_lien_he),'')<>'' AND COALESCE(TRIM(so_dien_thoai_lien_he),'')<>''))
        AND (ma_tra_cuu_hash IS NULL OR ma_khach_hang IS NULL)
        AND (nguon_dat IS NULL OR nguon_dat='ONLINE' OR ma_tai_khoan_tao IS NOT NULL));

-- PR6B
ALTER TABLE thanh_toan
    MODIFY ma_dat_san INT NULL,
    MODIFY ma_tham_chieu VARCHAR(100) NULL,
    MODIFY so_tien DECIMAL(12,2) NULL,
    MODIFY phuong_thuc ENUM('CHUYEN_KHOAN','TIEN_MAT') NOT NULL DEFAULT 'CHUYEN_KHOAN',
    ADD KEY idx_tt_booking (ma_dat_san),
    DROP INDEX ma_dat_san,
    DROP CONSTRAINT chk_thanhtoan_thanhcong,
    DROP CONSTRAINT chk_tt_expand_legacy,
    ADD CONSTRAINT chk_tt_loai CHECK (
        (loai_ban_ghi='LEGACY' AND ma_khoan_thu IS NOT NULL AND ma_dat_san IS NOT NULL AND ma_tham_chieu IS NOT NULL AND so_tien IS NOT NULL
            AND (trang_thai<>'THANH_CONG' OR (so_tien_thuc_nhan IS NOT NULL AND so_tien_thuc_nhan=so_tien AND
                ((ngay_thanh_toan IS NOT NULL AND ma_giao_dich IS NOT NULL)
                    OR (anh_minh_chung IS NOT NULL AND ma_tai_khoan_xac_nhan IS NOT NULL AND xac_nhan_thu_cong_luc IS NOT NULL)))))
        OR (loai_ban_ghi='YEU_CAU' AND ma_khoan_thu IS NOT NULL AND ma_dat_san IS NOT NULL
            AND ma_tham_chieu IS NOT NULL AND so_tien IS NOT NULL AND so_tien>0 AND so_tien=FLOOR(so_tien)
            AND ma_yeu_cau_goc IS NULL AND so_tien_thuc_nhan IS NULL AND ma_giao_dich IS NULL
            AND het_han_luc IS NOT NULL AND ma_cong_ty_nhan IS NOT NULL AND ma_co_so_nhan IS NOT NULL
            AND (phuong_thuc='TIEN_MAT' OR (COALESCE(TRIM(ma_bin_snapshot),'')<>'' AND COALESCE(TRIM(so_tai_khoan_snapshot),'')<>''
                AND COALESCE(TRIM(ten_chu_tai_khoan_snapshot),'')<>'' AND COALESCE(TRIM(ten_ngan_hang_snapshot),'')<>''
                AND COALESCE(TRIM(ten_don_vi_nhan_snapshot),'')<>'')))
        OR (loai_ban_ghi='THUC_NHAN' AND (ma_dat_san IS NULL)=(ma_khoan_thu IS NULL)
            AND (ma_yeu_cau_goc IS NULL OR ma_khoan_thu IS NOT NULL)
            AND (ma_khoan_thu IS NOT NULL OR trang_thai='CAN_DOI_SOAT')
            AND trang_thai IN ('THANH_CONG','CAN_DOI_SOAT') AND so_tien IS NULL AND ma_tham_chieu IS NULL
            AND so_tien_thuc_nhan IS NOT NULL AND so_tien_thuc_nhan>0 AND so_tien_thuc_nhan=FLOOR(so_tien_thuc_nhan)
            AND ngay_thanh_toan IS NOT NULL AND COALESCE(TRIM(ma_giao_dich),'')<>'' AND COALESCE(TRIM(pham_vi_ma_giao_dich),'')<>''
            AND (phuong_thuc<>'TIEN_MAT' OR (ma_tai_khoan_xac_nhan IS NOT NULL AND ma_co_so_nhan IS NOT NULL))));

-- PR8
ALTER TABLE hoa_don
    MODIFY ma_khoan_thu BIGINT UNSIGNED NOT NULL,
    ADD KEY idx_hd_booking (ma_dat_san),
    DROP INDEX ma_dat_san;
ALTER TABLE chi_tiet_dich_vu_dat
    MODIFY ma_khoan_thu BIGINT UNSIGNED NOT NULL,
    ADD KEY idx_ctdv_booking (ma_dat_san),
    ADD UNIQUE KEY uq_dv_khoan (ma_khoan_thu,ma_dich_vu),
    DROP INDEX uq_dichvu_dat;

-- Release supplemental charges only after the PR 8 invoice and detail keys are ready.
ALTER TABLE khoan_thu DROP CONSTRAINT chk_kt_expand_goc;

-- PR9
-- Provider-scoped transaction identities.
ALTER TABLE thanh_toan
    ADD UNIQUE KEY uq_tt_giao_dich (pham_vi_ma_giao_dich,ma_giao_dich),
    DROP INDEX ma_giao_dich,
    ADD CONSTRAINT chk_tt_ma_nguon CHECK (ma_giao_dich IS NULL OR COALESCE(TRIM(pham_vi_ma_giao_dich),'')<>'');
