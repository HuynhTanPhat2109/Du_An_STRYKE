# Nâng cấp database đã có

## Trước GIS · PR 3A–11

`20261207_pre_gis.sql` nâng baseline 18 bảng (đã có sáu migration năm 2026 bên dưới) lên 22 bảng.
Script dùng khối lệnh ẩn danh của **MariaDB**, đã kiểm tra với XAMPP 10.4.32. Oracle MySQL không hỗ trợ
cú pháp khối này. Cần thẩm định riêng trước khi triển khai trên engine/phiên bản khác.

### Chọn profile phù hợp

- **DB cũ trên phiên bản PHP hiện hành.** Duyệt `inventory` trước. Sau khi sao lưu và dừng writer,
  chạy `expand`, rồi `backfill` sau khi đối chiếu dữ liệu legacy. Các khóa một payment, một hóa đơn
  cho một booking và khóa dịch vụ cũ tiếp tục hoạt động. Dừng ở đây cho tới khi source PR 3B sẵn sàng.
- **DB trống chạy bản phát hành đích:** SQL cài mới `database/quanly_chuoi_san_the_thao.sql` chứa toàn bộ schema đích.
  Phần đầu là baseline lịch sử; DDL sau các mốc `PRE-GIS: EXPAND` và `PRE-GIS: ACTIVATE` hoàn thiện cấu trúc.
  File có `CREATE DATABASE` và `USE` cố định; chỉ dùng khi cài mới đúng đích. PHP hiện hành chưa ghi
  hóa đơn và dòng dịch vụ theo khóa khoản thu bắt buộc của PR 8.
- **DB trống cần chạy PHP hiện hành ngoài runner:** dùng SQL cài mới của bản nền `ab59835` trên DB trống,
  sau đó chạy `inventory` và `expand`. Chỉ chọn các pha kích hoạt khi phiên bản ứng dụng tương ứng đã sẵn sàng.
- **Kiểm thử PHP hiện hành:** runner PR 0 dùng bản sao SQL đến trước `PRE-GIS: ACTIVATE` trong sandbox dùng một lần.
  Suite `pre-gis-migration` đồng thời import toàn bộ file đích và nâng một DB riêng từ baseline có dữ liệu.

### Chạy một pha

Sao lưu và thử phục hồi. Kiểm tra `SELECT DATABASE(), VERSION(), @@hostname, @@port;` trên máy đích.
Mở MariaDB CLI (PowerShell/XAMPP) và chọn chính xác database đã được phê duyệt. Ví dụ dưới dùng tên DB thử.

```powershell
& C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 --host=127.0.0.1 --user=DBA_USER -p stryke_upgrade_review
```

Trong **cùng kết nối**, thực hiện:

```sql
SET SESSION time_zone = '+07:00';
SET @stryke_database = 'stryke_upgrade_review';
SET @stryke_phase = 'inventory';
SOURCE C:/xampp/htdocs/BaiTapNhomPHP/database/migrations/20261207_pre_gis.sql
```

Sau khi duyệt inventory, dừng toàn bộ writer kể cả PHP, CLI, scheduler và worker, chọn **một** pha ghi.
Chuỗi xác nhận có tên DB và tên pha, chỉ có hiệu lực một lần. Thay cả hai giá trị mỗi lần thực hiện pha khác.

```sql
SET @stryke_phase = 'expand';
SET @stryke_approve = 'stryke_upgrade_review:expand:WRITERS_PAUSED';
SOURCE C:/xampp/htdocs/BaiTapNhomPHP/database/migrations/20261207_pre_gis.sql
```

`SOURCE` là lệnh của client, kết thúc bằng xuống dòng. Chạy mỗi pha riêng và kiểm tra mọi lỗi trước khi tiếp tục.
Script yêu cầu strict mode, autocommit, kiểm tra FK/CHECK/UNIQUE đang bật và không có transaction mở.
Khóa `GET_LOCK` ngăn hai phiên migration chạy chồng. Nó không thể dừng tiến trình PHP; xác nhận
`WRITERS_PAUSED` thuộc trách nhiệm vận hành. Chụp số lượng dòng, tổng tiền và `SHOW CREATE TABLE`
trước/sau. Nếu cấu trúc lệch baseline, đối chiếu trên bản sao trước khi cho chạy DDL.

| Pha | Điều kiện và tác dụng |
|---|---|
| `inventory` | Chỉ đọc. Kiểm kê engine, index, số dòng, giá có phần lẻ, hóa đơn lệch booking/tiền và booking pending có minh chứng. Các ID là đầu mối kiểm tra, không phải lệnh xử lý dữ liệu. |
| `expand` (3A) | Thêm bốn bảng, các cột, index và FK bổ sung. CHECK chuyển tiếp chỉ cho khoản gốc và payment LEGACY. Source cũ tiếp tục ghi được. |
| `backfill` (3A, chạy bù trước cutover) | Trong một transaction, kiểm tra chứng cứ, sao chép snapshot số tiền gốc, gắn payment/dòng dịch vụ/hóa đơn vào khoản đúng booking. Dừng nếu tiền hoặc liên kết mâu thuẫn. Giữ nguyên trạng thái, mã và số tiền trên bảng cũ. Booking thành công không kèm bằng chứng payment thành công cần được rà riêng. |
| `pr3b` | Writer tiền/snapshot sẵn sàng. Kiểm tra đã backfill; giá đang áp dụng phải nguyên VND. Giá lẻ lưu trữ đã ngừng giữ nguyên. Kiểm tra HALF_UP và khớp cả ba số tiền của hóa đơn với khoản thu. |
| PR 4A | Không có DDL. Schedule Grid và backend quyết định slot có bảng giá hợp lệ. |
| `pr4b` | Writer hợp đồng sẵn sàng. Cho lưu nháp và hợp đồng chưa hiệu lực, ngày ký có thể trống ở nháp. Chặn chồng lấn, khóa công ty, kiểm tra theo ngày và cảnh báo 30/7 thuộc service. |
| `pr5` | Source đã tách quyền nhận mới và giải quyết nghĩa vụ cũ. Cho trạng thái tạm dừng nhận đặt ở ba cấp. |
| `pr6a` | Reader guest, tra cứu, quyền và session đã sẵn sàng. Cho FK khách NULL, bắt buộc liên hệ trên đơn guest. |
| `pr6b` | Dừng writer cũ, chạy bù backfill và đối chiếu. Tất cả reader/worker đã phân loại payment. Gỡ singleton payment, bật tiền mặt, yêu cầu và thực nhận riêng. Sau mốc này backfill legacy bị khóa để tránh gắn nhầm giao dịch chưa nhận diện. |
| PR 7 | Dùng bảng hồ sơ/hoàn đã mở rộng. Kiểm tra vai trò, khóa giao dịch nguồn trước khi tính trần hoàn, đối chiếu giao dịch đã thực nhận và bằng chứng hoàn thực tế trong service. |
| `pr8` | Invoice/inventory writer đã xử lý theo khoản. Bắt buộc liên kết các hóa đơn/dòng dịch vụ, gỡ singleton cũ và mở nhiều phiếu. Cho phép cùng dịch vụ lặp ở phiếu khác. |
| `pr9` | Provider đã xác minh miền định danh. Chuyển unique mã giao dịch sang cặp miền/mã. Miền `LEGACY` chỉ phân loại mã cũ đã có, không đại diện ngân hàng/provider. |
| PR 10, 11 | Dùng cấu trúc trên cho KPI, job và UI. GIS có migration riêng sau này. |

### Kiểm tra kết quả từng pha

- Từ 18 bảng lên 22 bảng, thêm 72 cột, điều chỉnh định nghĩa 10 cột và giữ toàn bộ cột cũ.
  Đối chiếu `SHOW CREATE TABLE` của bản nâng cấp với bản cài mới sau pha `pr9`.
- Sau `expand`, kiểm tra các khóa UNIQUE legacy và hai CHECK chuyển tiếp
  `chk_tt_expand_legacy`, `chk_kt_expand_goc`. Sau `backfill`, đối chiếu mỗi booking có đúng một
  khoản thu gốc và các dòng được liên kết đúng. Nếu có lỗi dữ liệu, dùng kết quả `inventory` và
  bản sao đã xác minh để đối chiếu trước khi chạy lại.
- `pr3b` giữ `dat_san.tong_tien_tam_tinh` bằng tổng hai thành phần trước làm tròn.
  Writer mới dùng `khoan_thu.so_tien_phai_thu` làm số tiền cuối của giao dịch và hóa đơn.
- Sau `pr6b`, chỉ sử dụng writer tương thích nhiều payment. Sau `pr8`, writer hóa đơn và
  dịch vụ phải ghi mã khoản thu. Chạy lại pha đã hoàn tất với xác nhận tương ứng khi cần kiểm tra
  tính lặp, riêng `backfill` dừng từ `pr6b`.

### Bảo toàn dữ liệu và xử lý sự cố

- Backfill không đọc danh mục hiện tại để tạo snapshot ngân hàng, không gán người tạo, nguồn đặt,
  bộ đếm giao/trả, thời gian chuyển tiền hay ảnh khi thiếu chứng cứ. Bản ghi thanh toán cũ giữ loại
  `LEGACY`, kể cả giao dịch đang đối soát. Không sửa booking #84/#86 hoặc booking quá hạn bằng suy đoán.
- Snapshot khoản gốc lấy nguyên các số tiền đã lưu. Khi các số đã lưu mâu thuẫn, kiểm tra thủ công
  trước khi chạy lại. Nếu source cũ tiếp tục hoạt động giữa hai cửa sổ bảo trì, chạy lại backfill
  sau khi dừng writer và trước khi mở ghi nhiều payment. Pha này đồng bộ trạng thái của **khoản gốc legacy**
  với chứng cứ đã có; không đổi trạng thái booking hoặc payment.
- Backfill dùng transaction InnoDB. Ước lượng thời gian khóa, dung lượng undo/redo và thử với kích thước
  bản sao thật trước khi chọn cửa sổ bảo trì. MariaDB DDL có implicit commit. Sau gián đoạn, đối chiếu
  từng bảng/index/FK rồi chạy lại đúng pha; không dùng `--force` hoặc tắt kiểm tra toàn vẹn.
- Chỉ cho truy cập guest khi có slot và thời gian DB còn nhỏ hơn **MAX(TIMESTAMP(ngay_choi,gio_ket_thuc))**
  của chính booking. Kiểm tra lại cả khi dùng quyền trong session. Dòng có mã hết hạn vẫn giữ lịch sử tài chính.
  Không gắn booking vãng lai vào tài khoản theo điện thoại. Quy tắc đọc và bất biến chủ sở hữu thuộc PR 6A.
- PR 3B phải kiểm tra cả giá mới nhập ở trạng thái chưa áp dụng. CHECK catalog bảo vệ giá đang dùng
  để bảo toàn số liệu lưu trữ cũ. Các pha SQL giữ nguyên trạng thái booking và payment lịch sử.
- `thanh_toan.ma_tham_chieu` giữ khóa UNIQUE và giá trị legacy. Kể từ `pr6b`, cột này cho phép NULL ở
  giao dịch thực nhận. Yêu cầu thanh toán và bản ghi legacy tiếp tục cần mã tham chiếu.
- PR 6B–9 phải kiểm tra loại bản ghi nguồn của FK, cùng đơn vị nhận và định danh khi gắn giao dịch.
  Các giao dịch thu/hoàn chạy lặp phải được khóa theo nguồn tiền. FK không kiểm tra được tổng hoàn
  qua nhiều dòng, bằng chứng ngân hàng, quyền người duyệt hoặc việc một đơn đã được giao hàng.
  Giá trị NULL của FK ghép trên hóa đơn cho phép chứng từ legacy thiếu mã payment. Khi có mã,
  payment phải khớp khoản; vẫn giữ FK cũ và UNIQUE mã hóa đơn/payment.
- Khi đã có nhiều giao dịch/phiếu thực tế, không đưa riêng PHP cũ trở lại. Dừng ghi, dùng bản tương thích
  để sửa tiến hoặc thực hiện quy trình phục hồi đã thử. Các giao dịch phát sinh sau backup phải được đối chiếu.

Chạy lại bằng MariaDB tạm của PR 0 (thư mục dữ liệu và cổng được runner xác minh):

```powershell
php tests/baseline.php schema-baseline legacy-baseline pre-gis-migration
php tests/baseline.php invoice-pagination booking-expiry-integration transaction-baseline booking-integration receipt-hold-http
```

Suite upload cần PHP GD ở cả tiến trình CLI và web server con. Kiểm tra bằng `php --ri gd`.

## Xác nhận thủ công bằng minh chứng (05/11/2026)

Sau khi review/sao lưu, chọn đúng database và Import `20261105_manual_receipt_confirmation.sql`
đúng một lần. Không import lại schema chính trên dữ liệu đang dùng. Migration thêm4 cột nullable,
FK người xác nhận và thay CHECK thanh toán thành công để không bắt tạo mã/giờ ngân hàng giả.
Không có DML/backfill. Nếu cài mới bằng schema chính đã cập nhật, không chạy migration này.
Chi tiết lưu ảnh riêng, cấu hình PHP/Apache và kiểm thử: [báo cáo minh chứng](../../docs/receipt-confirmation-review.md).
Migration này chưa được agent chạy lên database ứng dụng.

## Booking và khóa chống request lặp

Database đã có: chọn đúng database trong phpMyAdmin, sao lưu bằng Export,
rồi Import **20261031_booking_request_key.sql** đúng một lần trước khi dùng luồng booking.
Không import lại schema chính và không chạy lại các migration địa chỉ/logo đã áp dụng.
Migration này chỉ thêm hai cột nullable `khoa_yeu_cau`, `dau_van_tay_yeu_cau`
và UNIQUE cho khóa yêu cầu; không sửa hoặc xóa bản ghi cũ.
Người cài mới dùng schema chính đã cập nhật thì không chạy migration này.

Tồn dịch vụ được giữ bằng chi tiết dịch vụ của booking `CHO_THANH_TOAN` còn hạn;
không thêm cột tồn giữ và không trừ tồn chính thức trước thanh toán.
Hết hạn thì lượng giữ tự hết hiệu lực khi tính khả dụng, kể cả chưa chạy tác vụ dọn trạng thái.
Có thể cấu hình lịch chạy `php bin/expire-bookings.php --run` mỗi phút để chuyển trạng thái hết hạn.
Không chạy lệnh này nếu chưa muốn ghi trạng thái vào database đang cấu hình.

Giao diện tích hợp thanh toán: `docs/booking-payment-contract.md`.
Kiểm thử riêng: `php tests/booking-integration.php --run` tạo và xóa database test ngẫu nhiên,
không áp dụng migration lên database ứng dụng; cần MySQL local và cổng 18989 trống.

## Logo CLB

Nếu đã chạy migration địa chỉ/ảnh, chỉ chạy **20261023_co_so_logo.sql** một lần
trong database hiện tại. File này chỉ thêm `logo_clb VARCHAR(255) NULL DEFAULT NULL`.
Không chạy lại migration địa chỉ/ảnh. Người cài mới dùng schema chính không chạy hai migration này.

## Địa chỉ và ảnh đại diện (database chưa nâng cấp)

1. Sao lưu database hiện tại bằng Export trong phpMyAdmin.
2. Chọn đúng database của project ở thanh bên trái.
3. Import `20261023_co_so_address_image.sql` (hoặc dán nội dung vào tab SQL).
4. Chạy đúng một lần, sau đó dùng code mới. Không import lại schema chính.

Migration chỉ thêm 5 cột nullable và index tỉnh, không sửa/xóa bản ghi.
Không chứa CREATE DATABASE/USE nên phải chọn đúng database trước khi chạy.
Nếu cột đã tồn tại, dừng và kiểm tra cấu trúc, không chạy lại mù quáng.
Người cài mới import schema chính thì không chạy migration này.

Dataset ở `resources/address/` được sử dụng offline; nguồn và commit ở SOURCE.txt.
Ảnh ở `public/uploads/co-so/` cần quyền ghi cho PHP. Không commit ảnh upload;
khi chuyển máy hoặc sao lưu, sao chép cả thư mục ảnh cùng database.
PHP cần fileinfo, upload_max_filesize >= 3M và post_max_size lớn hơn 3M
(khuyến nghị 8M). Giữ file .htaccess trong thư mục ảnh trên Apache/XAMPP.

Kiểm thử: `php tests/facility-address.php`, `php tests/facility-unit.php`.
MySQL local đang chạy: `php tests/facility-migration-integration.php --run`.
Test tích hợp tạo database ngẫu nhiên riêng, áp dụng migration lên schema cũ,
kiểm tra dữ liệu cũ và HTTP CRUD/upload, rồi xóa database test trong finally.
Không chạy migration trên database ứng dụng. Cổng 18987 phải đang trống.
