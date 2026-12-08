# STRYKE — PR 2 · FIN-06, SEC-01 và SEC-02

## Phạm vi và kết luận

Thực hiện trên `fix-bug-2`, từ `ab59835` đã có PR 1A. Working tree đã chứa bản sửa PR 1B chưa commit. PR 2 giữ nguyên bản sửa polling và phần giao diện của PR 1B. `tests/receipt-hold-http.php` giữ các ca polling có sẵn và bổ sung ca upload.

| Mã | Bằng chứng từ source và kiểm thử | Khắc phục | Mức độ |
|---|---|---|---|
| FIN-06 | Preview QR từng phân loại dữ liệu bất ngờ thành SVG, cache private 24 giờ và có nhánh redirect browser ra QuickLink. Nhánh tải xuống đã kiểm tra riêng nhưng chấp nhận SVG dựa vào root XML. Một số ảnh legacy nằm dưới `public/uploads/receipts/`, nơi quyền truy cập trực tiếp phụ thuộc cấu hình webserver. | Cùng kiểm tra nội dung cho preview/download, SVG tĩnh và CSP sandbox, `private, no-store`, lỗi 503 cùng origin. Từ chối ID không hợp lệ. Thêm lớp deny riêng cho `storage/`, kiểm tra đường dẫn thực và giữ tương thích file legacy. | HIGH đối với ranh giới dữ liệu thanh toán. Không ghi nhận truy cập chéo qua route hiện tại. |
| SEC-01 | `finfo` và `getimagesize` kiểm tra được metadata, nhưng ảnh PNG fixture có header hợp lệ và dữ liệu không giải mã được vẫn từng được nhận trong bộ test cũ. Cleanup rollback trước đây gọi lại logic đọc ảnh, có thể bỏ qua file cần dọn nếu ảnh không đọc được. | Kiểm tra byte, kích thước, MIME và giải mã GD cho upload biên lai, ảnh cơ sở, logo. Ghi file mới bằng chế độ độc quyền, dọn file ghi dở, dọn đúng file mới nếu transaction biên lai rollback. | MEDIUM. Thử nghiệm ảnh hỏng có bằng chứng, không có bằng chứng thực thi mã. |
| SEC-02 | Login hiện có giới hạn theo `REMOTE_ADDR` và khóa file. Phiên đọc lại quyền từ DB ở mỗi request nên có thể tiếp nhận role/scope mới trên cookie cũ nếu identity vẫn hợp lệ. Thiếu tùy chọn ép Secure khi TLS kết thúc ở proxy. Lỗi storage throttle rơi vào lỗi 500 chung. | Gắn role/scope với phiên sau đăng nhập hoặc đổi mật khẩu. Khi quyền đã ghi nhận thay đổi, thu hồi phiên và yêu cầu đăng nhập lại. Hỗ trợ `SESSION_COOKIE_SECURE=1`, giữ cơ chế giới hạn hiện có và trả 503 an toàn nếu không dùng được storage throttle. | HIGH cho thay đổi quyền trên phiên đang tồn tại, MEDIUM cho cấu hình cookie và lỗi vận hành. |

## Kiểm soát quyền và nghiệp vụ được giữ nguyên

- QR kiểm tra khách hàng sở hữu booking, trạng thái có thể thanh toán và thời hạn. Nhân viên, quản lý và tập đoàn dùng route biên lai theo phạm vi hiện tại, không có quyền xem QR theo vai trò nội bộ.
- Biên lai mới nằm trong `storage/receipts/`. Biên lai cũ có thể được liên kết từ cột `thanh_toan.anh_minh_chung` hoặc tag trong `thanh_toan.ghi_chu`. Đường dẫn legacy `uploads/receipts/...` được đọc qua route sau xác thực, ưu tiên bản private cùng tên nếu triển khai di chuyển về sau. Phần định danh booking trong tên file phải khớp với booking yêu cầu. Không đọc file theo đường dẫn client cung cấp.
- `Router` tiếp tục kiểm tra CSRF tập trung trên POST, với token kiểu chuỗi so sánh bằng `hash_equals`. GET dành cho tài nguyên và trạng thái đọc. Upload giữ kiểm tra sở hữu, trạng thái và deadline trong `BookingReceiptService`, giao dịch vẫn khóa booking/payment theo trình tự hiện có.
- `Session` tiếp tục xoay ID khi xác thực, hủy phiên khi logout, hạn chế cookie-only và dùng HttpOnly/SameSite=Lax. Phiên đã tồn tại trước khi triển khai sẽ ghi nhận quyền ở lần đọc hợp lệ đầu tiên. `LoginThrottle` tiếp tục cho tối đa 20 lượt trong 600 giây trên mỗi địa chỉ server nhận diện, với khóa file dùng chung giữa các process. Đây là giới hạn theo từng node và IP, các máy sau NAT có thể dùng chung hạn mức.

## Cấu hình triển khai và dữ liệu legacy

- **XAMPP.** `httpd -t` trả `Syntax OK`. Apache 2.4.58 đang dùng `AllowOverride All`. HEAD đến hai URL kiểm thử dành cho ảnh biên lai trong `public/uploads/receipts/` và `storage/receipts/` trả 403. HEAD đến asset CSS công khai trả 200. Kiểm tra dùng tên file giả, không đọc ảnh thật.
- **GD.** XAMPP có DLL GD, PHP CLI mặc định chưa bật. Bật `extension=gd` trong `php.ini` của Apache và CLI, khởi động lại Apache, rồi xác nhận thử upload. Trong lượt này, dùng `PHP_INI_SCAN_DIR` trỏ tới INI tạm trong `storage/temp/` cho runner, không sửa PHP/Apache đang chạy. Upload từ chối an toàn nếu GD không khả dụng.
- **Production.** Trỏ DocumentRoot vào `public/`, chặn `/uploads/receipts/` và cấp quyền phù hợp cho web worker ở `storage/`. Với HTTPS qua reverse proxy, đặt `SESSION_COOKIE_SECURE=1`. Localhost HTTP giữ `0`. Ứng dụng nhận diện HTTPS trực tiếp qua `HTTPS` của server. Chỉ cấu hình proxy đáng tin ở webserver khi cần địa chỉ khách gốc cho throttle.
- **Git và legacy.** Có file ảnh legacy đang được Git theo dõi. HTTP deny chỉ bảo vệ khi triển khai qua máy chủ đã cấu hình, nên quyền truy cập repository và bản sao Git vẫn là vấn đề riêng. Lượt này không mở nội dung, di chuyển hoặc xóa file thật. Nếu di chuyển sau, sao lưu có kiểm soát, sao chép từng file hợp lệ vào `storage/receipts/`, kiểm tra byte và quyền qua endpoint rồi mới đề xuất dọn bản cũ theo phê duyệt riêng.

## Kiểm thử thực tế

Runner PR 0 dùng dữ liệu tổng hợp, MariaDB dùng một lần và local HTTP server. PHP syntax, Node syntax cho các file PR 1B trong working tree và `git diff --check` đạt.

| Nhóm | Bằng chứng |
|---|---|
| A · Tài nguyên | `security-boundaries` kiểm tra guest, khách A/B, nhân viên hai cơ sở, quản lý cơ sở, quản lý hai công ty và tập đoàn. Kiểm tra scope, cache, ID khác/mảng, legacy, đường dẫn sai, booking ID lệch và quyền lịch sử. `booking-integration` kiểm tra preview/download với PNG/SVG giả, HTML sai, SVG phi tĩnh, booking hết hạn và khách khác. Apache trực tiếp trả 403 cho hai vùng biên lai. |
| B · Upload | `receipt-hold-http` kiểm tra ảnh hợp lệ, thiếu ảnh, dữ liệu giả/ảnh hỏng, quá dung lượng, tên client bị bỏ qua, upload quá hạn và lỗi ghi. Trigger MariaDB ép lỗi sau ghi file để xác minh rollback booking/payment và dọn file. `security-boundaries` kiểm tra upload chéo quyền. |
| C · Auth/session/CSRF | `auth-integration` kiểm tra phiên, ID thay đổi khi login và CSRF. `security-boundaries` kiểm tra replay cookie cũ sau logout, đổi role khi đang có phiên, thông báo login chung và thay đổi forwarded header vẫn gặp 429. `login-throttle-concurrency` dùng hai process đồng thời, kiểm tra hết cửa sổ giới hạn và cấu hình cookie HTTP/HTTPS/proxy bằng worker. |

Không gọi VietQR thật hoặc tạo giao dịch thật. HTTPS production và trình duyệt thật nằm ngoài bằng chứng của lượt này. Thiết lập cookie TLS được kiểm tra qua worker PHP và cookie localhost qua HTTP. Thông tin tài khoản, biên lai và QR dùng fixture giả.

**Tổng theo suite duy nhất, lấy kết quả lần chạy cuối của mỗi suite** · 22 PASS, 2 FAIL, 0 SKIP, 2 BLOCKED.

- Lượt chính `storage/temp/pr0-bffcdabe1b2e6ea19534/` có 18 PASS và 3 FAIL. `authorization-unit` dùng một identity giả và đổi role trong cùng phiên. Lượt chạy lại `storage/temp/pr0-5df6539b1e9e0a87f77b/` đạt 262 assertion sau khi fixture khởi tạo phiên tương ứng với từng role. Assertion từ chối khi sai quyền hoặc sai CSRF vẫn được giữ. Lượt này cũng đạt `account-layout`, `admin-list-unit`, `service-unit` và chạy lại `login-throttle-concurrency`.
- Hai FAIL còn lại là `booking-management-unit` và `system-baseline`, cùng lỗi OPS-EXPIRY có từ PR 0. Ca INV-01 trong `system-baseline`, `invoice-pagination` và `payment-state` đều đạt. `booking-integration` đạt 126 kiểm tra. `receipt-hold-http` đạt 113 kiểm tra ở lượt cuối `storage/temp/pr0-1c7627af490af9986025/`. Các suite xác minh tiền, quản lý công ty/nhân viên, hóa đơn và rollback liên quan đều đạt.
- `booking-browser-suite` và `receipt-hold-browser-suite` bị BLOCKED vì Chrome headless không render được `about:blank`. Log ở `storage/temp/pr0-b1e0a773a91610af1714/`.

## File thay đổi của PR 2

- QR và biên lai · `app/controllers/PaymentController.php`, `app/services/VietQRService.php`, `app/services/ReceiptImage.php`, `app/services/BookingReceiptService.php`, `storage/.htaccess`.
- Upload · `app/services/UploadedImage.php`, `app/services/FacilityImage.php`.
- Phiên và login · `core/Session.php`, `app/controllers/AuthController.php`, `app/controllers/AccountController.php`, `app/services/AuthService.php`, `app/services/LoginThrottle.php`, `.env.example`.
- Kiểm thử · `tests/security-boundaries.php`, `tests/login-throttle-concurrency.php`, `tests/support/suites.php`, `tests/receipt-hold-http.php`, `tests/booking-integration.php`, `tests/catalog-integration.php`, `tests/authorization-unit.php`. Hai fixture PNG được đổi sang ảnh giải mã được. Fixture catalog và authorization dùng phiên tương ứng với role đang được kiểm tra.
- Hướng dẫn và báo cáo · `README.md`, `reports/STRYKE_PR2_SECURITY_BOUNDARIES_REPORT.md`.

## Chạy lại và nghiệm thu

Sau khi bật GD cho PHP CLI, chạy trên PowerShell:

```powershell
& C:\xampp\php\php.exe tests/baseline.php security-boundaries login-throttle-concurrency auth-integration authorization-unit booking-integration receipt-hold-http receipt-integration transaction-baseline invoice-pagination payment-state
& C:\xampp\php\php.exe tests/baseline.php booking-browser-suite receipt-hold-browser-suite
git diff --check
```

**Đủ điều kiện review. Merge và triển khai có điều kiện** · Bật GD trong môi trường mục tiêu, xác minh cấu hình HTTPS/private files trên môi trường phát hành và xử lý phạm vi lưu trữ ảnh legacy trong repository với chủ dự án. Chưa có kiểm thử trình duyệt thành công trong lượt này. Không đổi schema, migration hoặc database ứng dụng. Không chỉnh sửa hoặc di chuyển ảnh thật. Không commit, push, merge hay tạo Pull Request.
