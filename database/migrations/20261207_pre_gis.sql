-- STRYKE pre-GIS. MariaDB 10.4+ anonymous compound statement, no installed routine.
-- Select database and session variables explicitly (see README). Run on one connection.
DELIMITER $$
BEGIN NOT ATOMIC
    DECLARE phase_name VARCHAR(32) DEFAULT COALESCE(@stryke_phase,'');
    DECLARE approved VARCHAR(200) DEFAULT COALESCE(@stryke_approve,'');
    DECLARE lock_name VARCHAR(64);
    DECLARE locked INT DEFAULT 0;
    DECLARE in_backfill BOOLEAN DEFAULT FALSE;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        IF in_backfill THEN ROLLBACK; END IF;
        IF locked=1 THEN DO RELEASE_LOCK(lock_name); END IF;
        RESIGNAL;
    END;

    SET @stryke_approve=NULL;
    IF DATABASE() IS NULL OR DATABASE() IN ('mysql','information_schema','performance_schema','sys')
        OR NOT (BINARY DATABASE() <=> BINARY @stryke_database) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Select and independently name the intended STRYKE database.';
    END IF;
    IF phase_name NOT IN ('inventory','expand','backfill','pr3b','pr4b','pr5','pr6a','pr6b','pr8','pr9') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Select exactly one documented migration phase.';
    END IF;
    IF @@in_transaction OR @@autocommit<>1 OR @@foreign_key_checks<>1 OR @@check_constraint_checks<>1
        OR @@unique_checks<>1 OR FIND_IN_SET('STRICT_TRANS_TABLES',@@sql_mode)+FIND_IN_SET('STRICT_ALL_TABLES',@@sql_mode)=0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Require a fresh autocommit session, strict mode and enabled integrity checks.';
    END IF;
    IF phase_name<>'inventory' AND BINARY approved<>BINARY CONCAT(DATABASE(),':',phase_name,':WRITERS_PAUSED') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Backup, stop all writers and authorize this exact database and phase.';
    END IF;
    SET lock_name=CONCAT('stryke:',LEFT(SHA2(DATABASE(),256),52));
    SET locked=GET_LOCK(lock_name,0);
    IF COALESCE(locked,0)<>1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Another migration owns this database.'; END IF;
    IF (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND engine='InnoDB'
        AND table_name IN ('vai_tro','tai_khoan','cong_ty_nhuong_quyen','hop_dong_nhuong_quyen','co_so','nhan_vien',
        'khach_hang','bo_mon','loai_san','san','bang_gia','dat_san','chi_tiet_dat_san','dich_vu','chi_tiet_dich_vu_dat',
        'hoa_don','thanh_toan','tai_khoan_ngan_hang_co_so'))<>18
        OR (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND
          ((table_name='co_so' AND column_name IN ('ma_tinh','ten_tinh','ma_phuong_xa','ten_phuong_xa','anh_dai_dien','logo_clb'))
          OR (table_name='dat_san' AND column_name IN ('khoa_yeu_cau','dau_van_tay_yeu_cau'))
          OR (table_name='hoa_don' AND column_name IN ('so_hoa_don','ma_thanh_toan'))
          OR (table_name='thanh_toan' AND column_name IN ('anh_minh_chung','minh_chung_gui_luc','ma_tai_khoan_xac_nhan','xac_nhan_thu_cong_luc'))))<>14 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Unexpected schema. Inventory the six predecessor migrations before proceeding.';
    END IF;

    IF phase_name='inventory' THEN
        SELECT DATABASE() AS db_name, VERSION() AS server_version,
            (SELECT COUNT(*) FROM dat_san) AS bookings, (SELECT COUNT(*) FROM thanh_toan) AS payments,
            (SELECT COUNT(*) FROM hoa_don) AS invoices,
            (SELECT COUNT(*) FROM bang_gia WHERE don_gia<>FLOOR(don_gia)) AS fractional_court_prices,
            (SELECT COUNT(*) FROM dich_vu WHERE don_gia<>FLOOR(don_gia)) AS fractional_service_prices;
        SELECT h.ma_hoa_don AS invoice_with_wrong_booking FROM hoa_don h JOIN thanh_toan p USING(ma_thanh_toan)
            WHERE NOT (p.ma_dat_san <=> h.ma_dat_san);
        -- Before PR 3B, the legacy booking total is the amount due.
        IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE()
            AND table_name='hoa_don' AND constraint_name='chk_hd_lam_tron' AND constraint_type='CHECK') THEN
            SELECT b.ma_dat_san AS legacy_booking_to_review, p.ma_thanh_toan, h.ma_hoa_don,
                b.tong_tien_tam_tinh AS booking_amount, p.so_tien AS payment_amount
            FROM dat_san b
            LEFT JOIN thanh_toan p ON p.ma_dat_san=b.ma_dat_san
            LEFT JOIN hoa_don h ON h.ma_dat_san=b.ma_dat_san
            WHERE (p.so_tien IS NOT NULL AND p.so_tien<>b.tong_tien_tam_tinh)
                OR ((b.trang_thai_dat_san IN ('DA_XAC_NHAN','HOAN_THANH') OR h.trang_thai='DA_LAP')
                    AND COALESCE(p.trang_thai,'')<>'THANH_CONG');
        END IF;
        IF EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='hoa_don'
                AND column_name='ma_khoan_thu') THEN
            SELECT h.ma_hoa_don AS invoice_amount_mismatch FROM hoa_don h JOIN dat_san b USING(ma_dat_san)
                LEFT JOIN khoan_thu k ON k.ma_khoan_thu=h.ma_khoan_thu
                WHERE h.tong_tien<>COALESCE(k.so_tien_phai_thu,b.tong_tien_tam_tinh)
                    OR h.tien_san<>COALESCE(k.tien_san,b.tong_tien_san) OR h.tien_dich_vu<>COALESCE(k.tien_dich_vu,b.tong_tien_dich_vu);
        ELSE
            SELECT h.ma_hoa_don AS invoice_amount_mismatch FROM hoa_don h JOIN dat_san b USING(ma_dat_san)
                WHERE h.tong_tien<>b.tong_tien_tam_tinh OR h.tien_san<>b.tong_tien_san OR h.tien_dich_vu<>b.tong_tien_dich_vu;
        END IF;
        SELECT ma_bang_gia AS active_fractional_price FROM bang_gia WHERE trang_thai='DANG_AP_DUNG' AND don_gia<>FLOOR(don_gia);
        SELECT ma_dich_vu AS active_fractional_service FROM dich_vu WHERE trang_thai='DANG_CUNG_CAP' AND don_gia<>FLOOR(don_gia);
        SELECT a.ma_hop_dong AS contract_a,b.ma_hop_dong AS contract_b
            FROM hop_dong_nhuong_quyen a JOIN hop_dong_nhuong_quyen b ON a.ma_cong_ty=b.ma_cong_ty AND a.ma_hop_dong<b.ma_hop_dong
            WHERE a.trang_thai IN ('HIEU_LUC','CHUA_HIEU_LUC') AND b.trang_thai IN ('HIEU_LUC','CHUA_HIEU_LUC')
              AND GREATEST(a.ngay_bat_dau,b.ngay_bat_dau,CURRENT_DATE)<=LEAST(a.ngay_ket_thuc,b.ngay_ket_thuc);
        SELECT b.ma_dat_san AS pending_with_receipt FROM dat_san b JOIN thanh_toan p USING(ma_dat_san)
            WHERE b.trang_thai_dat_san='CHO_THANH_TOAN' AND
              (NULLIF(TRIM(p.anh_minh_chung),'') IS NOT NULL OR p.ghi_chu LIKE '%[BIEN_LAI:%');
        SELECT table_name,index_name,non_unique,GROUP_CONCAT(column_name ORDER BY seq_in_index) AS columns_in_order
            FROM information_schema.statistics WHERE table_schema=DATABASE()
            GROUP BY table_name,index_name,non_unique ORDER BY table_name,index_name;
    END IF;

    -- The legacy reader/writer relies on these single-column unique keys until its own cutover.
    IF phase_name<>'inventory' AND NOT EXISTS (SELECT 1 FROM information_schema.table_constraints
            WHERE constraint_schema=DATABASE() AND table_name='thanh_toan' AND constraint_name='chk_tt_loai')
        AND NOT EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE()
            AND table_name='thanh_toan' AND index_name='ma_dat_san' AND non_unique=0 GROUP BY index_name
            HAVING GROUP_CONCAT(column_name ORDER BY seq_in_index)='ma_dat_san') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Unexpected legacy payment booking key. Inspect SHOW CREATE TABLE.';
    END IF;
    IF phase_name<>'inventory' AND NOT EXISTS (SELECT 1 FROM information_schema.statistics
            WHERE table_schema=DATABASE() AND table_name='hoa_don' AND index_name='idx_hd_booking')
        AND NOT EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE()
            AND table_name='hoa_don' AND index_name='ma_dat_san' AND non_unique=0 GROUP BY index_name
            HAVING GROUP_CONCAT(column_name ORDER BY seq_in_index)='ma_dat_san') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Unexpected legacy invoice booking key. Inspect SHOW CREATE TABLE.';
    END IF;

    IF phase_name='expand' THEN
        IF NOT EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='co_so' AND index_name='uq_cs_ct') THEN
            ALTER TABLE co_so
                ADD UNIQUE KEY uq_cs_ct (ma_co_so,ma_cong_ty);
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='khoan_thu' AND engine='InnoDB') THEN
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
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='nhat_ky_nghiep_vu' AND engine='InnoDB') THEN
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
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='ho_so_doi_soat' AND engine='InnoDB') THEN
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
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='giao_dich_hoan' AND engine='InnoDB') THEN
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
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='tai_khoan' AND constraint_name='chk_tk_quyen_tc' AND constraint_type='CHECK') THEN
            ALTER TABLE tai_khoan
                ADD duoc_xu_ly_tai_chinh_tap_doan TINYINT NOT NULL DEFAULT 0,
                ADD CONSTRAINT chk_tk_quyen_tc CHECK (duoc_xu_ly_tai_chinh_tap_doan IN (0,1));
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='hop_dong_nhuong_quyen' AND column_name='ngay_cham_dut') THEN
            ALTER TABLE hop_dong_nhuong_quyen
                ADD ngay_cham_dut DATE NULL,
                ADD KEY idx_hd_cong_ty_ngay (ma_cong_ty,trang_thai,ngay_bat_dau,ngay_ket_thuc);
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='dat_san' AND constraint_name='fk_dat_actor' AND constraint_type='FOREIGN KEY') THEN
            ALTER TABLE dat_san
                ADD ho_ten_lien_he VARCHAR(150) NULL,
                ADD so_dien_thoai_lien_he VARCHAR(20) NULL,
                ADD ma_tra_cuu_hash BINARY(32) NULL,
                ADD nguon_dat ENUM('ONLINE','TAI_QUAY','DIEN_THOAI') NULL,
                ADD ma_tai_khoan_tao INT NULL,
                ADD UNIQUE KEY uq_dat_tra_cuu (ma_tra_cuu_hash),
                ADD CONSTRAINT fk_dat_actor FOREIGN KEY (ma_tai_khoan_tao) REFERENCES tai_khoan(ma_tai_khoan);
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='chi_tiet_dich_vu_dat' AND constraint_name='fk_dv_khoan' AND constraint_type='FOREIGN KEY') THEN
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
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='thanh_toan' AND index_name='uq_tt_cho') THEN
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
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='thanh_toan' AND constraint_name='fk_tt_yeu_cau') THEN
            ALTER TABLE thanh_toan
                ADD CONSTRAINT fk_tt_yeu_cau FOREIGN KEY (ma_yeu_cau_goc,ma_khoan_thu) REFERENCES thanh_toan(ma_thanh_toan,ma_khoan_thu);
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='hoa_don' AND constraint_name='fk_hd_khoan' AND constraint_type='FOREIGN KEY') THEN
            ALTER TABLE hoa_don
                ADD ma_khoan_thu BIGINT UNSIGNED NULL,
                ADD UNIQUE KEY uq_hd_khoan (ma_khoan_thu),
                ADD CONSTRAINT fk_hd_khoan FOREIGN KEY (ma_khoan_thu,ma_dat_san) REFERENCES khoan_thu(ma_khoan_thu,ma_dat_san),
                ADD CONSTRAINT fk_hd_tt_khoan FOREIGN KEY (ma_thanh_toan,ma_khoan_thu) REFERENCES thanh_toan(ma_thanh_toan,ma_khoan_thu);
        END IF;
    END IF;

    IF phase_name<>'inventory' AND NOT (EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='co_so' AND index_name='uq_cs_ct')
        AND EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='khoan_thu' AND engine='InnoDB')
        AND EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='nhat_ky_nghiep_vu' AND engine='InnoDB')
        AND EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='ho_so_doi_soat' AND engine='InnoDB')
        AND EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='giao_dich_hoan' AND engine='InnoDB')
        AND EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='tai_khoan' AND constraint_name='chk_tk_quyen_tc' AND constraint_type='CHECK')
        AND EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='hop_dong_nhuong_quyen' AND column_name='ngay_cham_dut')
        AND EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='dat_san' AND constraint_name='fk_dat_actor' AND constraint_type='FOREIGN KEY')
        AND EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='chi_tiet_dich_vu_dat' AND constraint_name='fk_dv_khoan' AND constraint_type='FOREIGN KEY')
        AND EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='thanh_toan' AND index_name='uq_tt_cho')
        AND EXISTS (SELECT 1 FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE()
            AND table_name='thanh_toan' AND constraint_name='fk_tt_yeu_cau' AND referenced_table_name='thanh_toan')
        AND EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='hoa_don' AND constraint_name='fk_hd_khoan' AND constraint_type='FOREIGN KEY')) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Expansion is incomplete.';
    END IF;

    IF phase_name<>'inventory' AND (
        (SELECT COUNT(*) FROM (
            SELECT table_name,index_name FROM information_schema.statistics
            WHERE table_schema=DATABASE() AND non_unique=0
            GROUP BY table_name,index_name
            HAVING (table_name,index_name,GROUP_CONCAT(column_name ORDER BY seq_in_index)) IN (
                ('co_so','uq_cs_ct','ma_co_so,ma_cong_ty'),('khoan_thu','uq_kt_goc','ma_booking_goc'),
                ('khoan_thu','uq_kt_booking','ma_khoan_thu,ma_dat_san'),
                ('khoan_thu','uq_kt_hoa_don','ma_khoan_thu,tien_san,tien_dich_vu,so_tien_phai_thu'),
                ('nhat_ky_nghiep_vu','uq_nk_thao_tac','khoa_thao_tac'),
                ('thanh_toan','uq_tt_cho','ma_khoan_dang_cho'),('hoa_don','uq_hd_khoan','ma_khoan_thu'),
                ('ho_so_doi_soat','uq_ds_ly_do','ma_thanh_toan,nguyen_nhan'),
                ('giao_dich_hoan','uq_hoan_yeu_cau','khoa_yeu_cau'))
        ) AS verified_keys)<>9 OR
        (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE()
            AND table_name IN ('khoan_thu','nhat_ky_nghiep_vu','ho_so_doi_soat','giao_dich_hoan'))<>45) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Unexpected expansion definition. Compare SHOW CREATE TABLE before proceeding.';
    END IF;

    -- A previous backfill alone is insufficient if the legacy writer subsequently changed state.
    IF phase_name IN ('pr3b','pr6b') AND NOT EXISTS (SELECT 1 FROM information_schema.table_constraints
        WHERE constraint_schema=DATABASE() AND constraint_name='chk_tt_loai') THEN
        IF EXISTS (SELECT 1 FROM khoan_thu k JOIN dat_san b ON b.ma_dat_san=k.ma_booking_goc
            LEFT JOIN thanh_toan p ON p.ma_dat_san=b.ma_dat_san WHERE k.quy_tac_tinh='LEGACY' AND
                (k.tien_san<>b.tong_tien_san OR k.tien_dich_vu<>b.tong_tien_dich_vu OR k.so_tien_phai_thu<>b.tong_tien_tam_tinh
                OR k.trang_thai<>CASE WHEN p.trang_thai='THANH_CONG' THEN 'DA_THU' WHEN b.trang_thai_dat_san='HET_HAN' THEN 'HET_HAN'
                    WHEN b.trang_thai_dat_san='DA_HUY' THEN 'HUY' ELSE 'CHO_THU' END)) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Stale legacy charge. Review snapshots and repeat backfill with writers paused.';
        END IF;
    END IF;

    IF phase_name='backfill' THEN
        IF EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='thanh_toan' AND constraint_name='chk_tt_loai' AND constraint_type='CHECK') THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Legacy backfill is sealed after PR 6B. Use typed writers.';
        END IF;
        -- Snapshot the original obligation. Do not infer cash receipt from a booking, image or invoice alone.
        START TRANSACTION;
        SET in_backfill=TRUE;
        IF EXISTS (SELECT 1 FROM dat_san b LEFT JOIN khoan_thu k ON k.ma_booking_goc=b.ma_dat_san
            LEFT JOIN thanh_toan p ON p.ma_dat_san=b.ma_dat_san LEFT JOIN hoa_don h ON h.ma_dat_san=b.ma_dat_san
            WHERE (k.ma_khoan_thu IS NULL OR k.quy_tac_tinh='LEGACY') AND
              ((p.so_tien IS NOT NULL AND p.so_tien<>b.tong_tien_tam_tinh)
               OR (h.ma_thanh_toan IS NOT NULL AND NOT (h.ma_thanh_toan <=> p.ma_thanh_toan))
               OR (h.ma_hoa_don IS NOT NULL AND (h.tong_tien<>b.tong_tien_tam_tinh OR h.tien_san<>b.tong_tien_san
                   OR h.tien_dich_vu<>b.tong_tien_dich_vu))
               OR ((b.trang_thai_dat_san IN ('DA_XAC_NHAN','HOAN_THANH') OR h.trang_thai='DA_LAP')
                   AND COALESCE(p.trang_thai,'')<>'THANH_CONG')
               OR (k.ma_khoan_thu IS NOT NULL AND (k.tien_san<>b.tong_tien_san OR k.tien_dich_vu<>b.tong_tien_dich_vu
                   OR k.so_tien_phai_thu<>b.tong_tien_tam_tinh)))) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Conflicting legacy financial evidence. Review affected IDs before backfill.';
        END IF;
        INSERT INTO khoan_thu(ma_dat_san,loai_khoan,trang_thai,tien_san,tien_dich_vu,so_tien_phai_thu,quy_tac_tinh,ngay_tao)
        SELECT b.ma_dat_san,'GOC',CASE WHEN p.trang_thai='THANH_CONG' THEN 'DA_THU'
                WHEN b.trang_thai_dat_san='HET_HAN' THEN 'HET_HAN' WHEN b.trang_thai_dat_san='DA_HUY' THEN 'HUY' ELSE 'CHO_THU' END,
            b.tong_tien_san,b.tong_tien_dich_vu,b.tong_tien_tam_tinh,'LEGACY',b.ngay_tao
        FROM dat_san b LEFT JOIN thanh_toan p ON p.ma_dat_san=b.ma_dat_san
        LEFT JOIN khoan_thu k ON k.ma_booking_goc=b.ma_dat_san WHERE k.ma_khoan_thu IS NULL;
        -- Catch up a legacy writer that confirmed/cancelled between two maintenance windows.
        UPDATE khoan_thu k JOIN dat_san b ON b.ma_dat_san=k.ma_booking_goc
        LEFT JOIN thanh_toan p ON p.ma_dat_san=b.ma_dat_san
        SET k.trang_thai=CASE WHEN p.trang_thai='THANH_CONG' THEN 'DA_THU' WHEN b.trang_thai_dat_san='HET_HAN' THEN 'HET_HAN'
                WHEN b.trang_thai_dat_san='DA_HUY' THEN 'HUY' ELSE 'CHO_THU' END
        WHERE k.quy_tac_tinh='LEGACY';
        UPDATE thanh_toan t JOIN khoan_thu k ON k.ma_booking_goc=t.ma_dat_san
        SET t.ma_khoan_thu=k.ma_khoan_thu WHERE t.ma_khoan_thu IS NULL;
        UPDATE chi_tiet_dich_vu_dat t JOIN khoan_thu k ON k.ma_booking_goc=t.ma_dat_san
        SET t.ma_khoan_thu=k.ma_khoan_thu WHERE t.ma_khoan_thu IS NULL;
        UPDATE hoa_don t JOIN khoan_thu k ON k.ma_booking_goc=t.ma_dat_san
        SET t.ma_khoan_thu=k.ma_khoan_thu WHERE t.ma_khoan_thu IS NULL;
        COMMIT;
        SET in_backfill=FALSE;
    END IF;

    IF phase_name='pr3b' THEN
        IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='hoa_don' AND constraint_name='chk_hd_lam_tron' AND constraint_type='CHECK') AND (EXISTS (SELECT 1 FROM dat_san b LEFT JOIN khoan_thu k ON k.ma_booking_goc=b.ma_dat_san WHERE k.ma_khoan_thu IS NULL)
            OR EXISTS (SELECT 1 FROM thanh_toan WHERE ma_khoan_thu IS NULL)
            OR EXISTS (SELECT 1 FROM chi_tiet_dich_vu_dat WHERE ma_khoan_thu IS NULL) OR EXISTS (SELECT 1 FROM hoa_don WHERE ma_khoan_thu IS NULL)) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Incomplete backfill or incompatible writers. Stop before cutover.';
        END IF;
        IF EXISTS (SELECT 1 FROM bang_gia WHERE trang_thai='DANG_AP_DUNG' AND don_gia<>FLOOR(don_gia))
            OR EXISTS (SELECT 1 FROM dich_vu WHERE trang_thai='DANG_CUNG_CAP' AND don_gia<>FLOOR(don_gia)) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Active fractional prices require review. Preserve historical prices and snapshots.';
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE()
            AND table_name='bang_gia' AND constraint_name='chk_gia_dang_dung_vnd') THEN
            ALTER TABLE bang_gia ADD CONSTRAINT chk_gia_dang_dung_vnd
                CHECK (trang_thai<>'DANG_AP_DUNG' OR don_gia=FLOOR(don_gia));
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE()
            AND table_name='dich_vu' AND constraint_name='chk_dv_dang_dung_vnd') THEN
            ALTER TABLE dich_vu ADD CONSTRAINT chk_dv_dang_dung_vnd
                CHECK (trang_thai<>'DANG_CUNG_CAP' OR don_gia=FLOOR(don_gia));
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='hoa_don' AND constraint_name='chk_hd_lam_tron' AND constraint_type='CHECK') THEN
            ALTER TABLE hoa_don
                DROP CONSTRAINT chk_hoadon_tinhtien,
                ADD CONSTRAINT fk_hd_snapshot FOREIGN KEY (ma_khoan_thu,tien_san,tien_dich_vu,tong_tien)
                    REFERENCES khoan_thu(ma_khoan_thu,tien_san,tien_dich_vu,so_tien_phai_thu),
                ADD CONSTRAINT chk_hd_lam_tron CHECK (tong_tien=tien_san+tien_dich_vu
                    OR (tong_tien>0 AND tong_tien=1000*FLOOR((tien_san+tien_dich_vu+500)/1000)));
        END IF;
    END IF;

    IF phase_name='pr4b' THEN
        IF EXISTS (SELECT 1 FROM hop_dong_nhuong_quyen a JOIN hop_dong_nhuong_quyen b
            ON a.ma_cong_ty=b.ma_cong_ty AND a.ma_hop_dong<b.ma_hop_dong
            WHERE a.trang_thai IN ('HIEU_LUC','CHUA_HIEU_LUC') AND b.trang_thai IN ('HIEU_LUC','CHUA_HIEU_LUC')
              AND GREATEST(a.ngay_bat_dau,b.ngay_bat_dau,CURRENT_DATE)<=LEAST(a.ngay_ket_thuc,b.ngay_ket_thuc)) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Overlapping current/future contracts. Review inventory before enabling PR 4B.';
        END IF;
        IF NOT (EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='hoa_don' AND constraint_name='chk_hd_lam_tron' AND constraint_type='CHECK')) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Complete pr3b before pr4b.';
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='hop_dong_nhuong_quyen' AND constraint_name='chk_hd_ky' AND constraint_type='CHECK') THEN
            ALTER TABLE hop_dong_nhuong_quyen
                MODIFY ngay_ky DATE NULL,
                MODIFY trang_thai ENUM('HIEU_LUC','HET_HAN','CHAM_DUT','NHAP','CHUA_HIEU_LUC') NOT NULL DEFAULT 'NHAP',
                ADD CONSTRAINT chk_hd_ky CHECK ((trang_thai='NHAP' OR ngay_ky IS NOT NULL)
                    AND (ngay_cham_dut IS NULL OR (trang_thai='CHAM_DUT' AND ngay_cham_dut<=ngay_ket_thuc)));
        END IF;
    END IF;

    IF phase_name='pr5' THEN
        IF NOT (EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='hop_dong_nhuong_quyen' AND constraint_name='chk_hd_ky' AND constraint_type='CHECK')) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Complete pr4b before pr5.';
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='cong_ty_nhuong_quyen' AND column_name='trang_thai' AND LOCATE('''TAM_DUNG_NHAN_DAT''',column_type)>0) THEN
            ALTER TABLE cong_ty_nhuong_quyen
                MODIFY trang_thai ENUM('HOAT_DONG','NGUNG_HOAT_DONG','TAM_DUNG_NHAN_DAT') NOT NULL DEFAULT 'HOAT_DONG';
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='co_so' AND column_name='trang_thai' AND LOCATE('''TAM_DUNG_NHAN_DAT''',column_type)>0) THEN
            ALTER TABLE co_so
                MODIFY trang_thai ENUM('HOAT_DONG','TAM_NGUNG','TAM_DUNG_NHAN_DAT') NOT NULL DEFAULT 'HOAT_DONG';
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='san' AND column_name='trang_thai' AND LOCATE('''TAM_DUNG_NHAN_DAT''',column_type)>0) THEN
            ALTER TABLE san
                MODIFY trang_thai ENUM('HOAT_DONG','BAO_TRI','TAM_NGUNG','TAM_DUNG_NHAN_DAT') NOT NULL DEFAULT 'HOAT_DONG';
        END IF;
    END IF;

    IF phase_name='pr6a' THEN
        IF NOT (EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='cong_ty_nhuong_quyen' AND column_name='trang_thai' AND LOCATE('''TAM_DUNG_NHAN_DAT''',column_type)>0) AND EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='co_so' AND column_name='trang_thai' AND LOCATE('''TAM_DUNG_NHAN_DAT''',column_type)>0) AND EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='san' AND column_name='trang_thai' AND LOCATE('''TAM_DUNG_NHAN_DAT''',column_type)>0)) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Complete pr5 before pr6a.';
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='dat_san' AND constraint_name='chk_dat_guest' AND constraint_type='CHECK') THEN
            ALTER TABLE dat_san
                MODIFY ma_khach_hang INT NULL,
                ADD CONSTRAINT chk_dat_guest CHECK ((ma_khach_hang IS NOT NULL OR
                    (nguon_dat IS NOT NULL AND COALESCE(TRIM(ho_ten_lien_he),'')<>'' AND COALESCE(TRIM(so_dien_thoai_lien_he),'')<>''))
                    AND (ma_tra_cuu_hash IS NULL OR ma_khach_hang IS NULL)
                    AND (nguon_dat IS NULL OR nguon_dat='ONLINE' OR ma_tai_khoan_tao IS NOT NULL));
        END IF;
    END IF;

    IF phase_name='pr6b' THEN
        IF NOT (EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='dat_san' AND constraint_name='chk_dat_guest' AND constraint_type='CHECK')) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Complete pr6a before pr6b.';
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='thanh_toan' AND constraint_name='chk_tt_loai' AND constraint_type='CHECK') AND (EXISTS (SELECT 1 FROM dat_san b LEFT JOIN khoan_thu k ON k.ma_booking_goc=b.ma_dat_san WHERE k.ma_khoan_thu IS NULL)
            OR EXISTS (SELECT 1 FROM thanh_toan WHERE ma_khoan_thu IS NULL)
            OR EXISTS (SELECT 1 FROM chi_tiet_dich_vu_dat WHERE ma_khoan_thu IS NULL) OR EXISTS (SELECT 1 FROM hoa_don WHERE ma_khoan_thu IS NULL)) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Incomplete backfill or incompatible writers. Stop before cutover.';
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='thanh_toan' AND constraint_name='chk_tt_loai' AND constraint_type='CHECK') THEN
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
        END IF;
    END IF;

    IF phase_name='pr8' THEN
        IF EXISTS (SELECT 1 FROM hoa_don WHERE ma_khoan_thu IS NULL) OR
            EXISTS (SELECT 1 FROM chi_tiet_dich_vu_dat WHERE ma_khoan_thu IS NULL) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Unlinked invoice or service line. Review before enabling add-ons.';
        END IF;
        IF NOT (EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='thanh_toan' AND constraint_name='chk_tt_loai' AND constraint_type='CHECK')) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Complete pr6b before pr8.';
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='hoa_don' AND index_name='idx_hd_booking') THEN
            ALTER TABLE hoa_don
                MODIFY ma_khoan_thu BIGINT UNSIGNED NOT NULL,
                ADD KEY idx_hd_booking (ma_dat_san),
                DROP INDEX ma_dat_san;
        END IF;
        IF NOT EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='chi_tiet_dich_vu_dat' AND index_name='uq_dv_khoan') THEN
            ALTER TABLE chi_tiet_dich_vu_dat
                MODIFY ma_khoan_thu BIGINT UNSIGNED NOT NULL,
                ADD KEY idx_ctdv_booking (ma_dat_san),
                ADD UNIQUE KEY uq_dv_khoan (ma_khoan_thu,ma_dich_vu),
                DROP INDEX uq_dichvu_dat;
        END IF;
        IF EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE()
            AND table_name='khoan_thu' AND constraint_name='chk_kt_expand_goc') THEN
            ALTER TABLE khoan_thu DROP CONSTRAINT chk_kt_expand_goc;
        END IF;
    END IF;

    IF phase_name='pr9' THEN
        IF EXISTS (SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema=DATABASE()
            AND table_name='khoan_thu' AND constraint_name='chk_kt_expand_goc') THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Complete PR 8 before enabling provider identities.';
        END IF;
        IF NOT (EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='hoa_don' AND index_name='idx_hd_booking') AND EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='chi_tiet_dich_vu_dat' AND index_name='uq_dv_khoan')) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Complete pr8 before pr9.';
        END IF;
        -- Technical namespace only. Never invent bank transaction IDs or receiving accounts.
        UPDATE thanh_toan SET pham_vi_ma_giao_dich='LEGACY'
        WHERE loai_ban_ghi='LEGACY' AND ma_giao_dich IS NOT NULL AND pham_vi_ma_giao_dich IS NULL;
        IF NOT EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='thanh_toan' AND index_name='uq_tt_giao_dich') THEN
            ALTER TABLE thanh_toan
                ADD UNIQUE KEY uq_tt_giao_dich (pham_vi_ma_giao_dich,ma_giao_dich),
                DROP INDEX ma_giao_dich,
                ADD CONSTRAINT chk_tt_ma_nguon CHECK (ma_giao_dich IS NULL OR COALESCE(TRIM(pham_vi_ma_giao_dich),'')<>'');
        END IF;
    END IF;

    DO RELEASE_LOCK(lock_name);
END$$
DELIMITER ;
