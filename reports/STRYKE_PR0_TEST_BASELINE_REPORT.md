# STRYKE — PR 0 · Baseline kiểm thử hồi quy

Nhánh **test/stryke-baseline** · Mốc mã sản phẩm **6b990a7** · **04/12/2026**, Asia/Saigon.

## 1. Phạm vi và vấn đề ban đầu

PR 0 xử lý QA-01. Phạm vi chỉnh sửa gồm runner, fixture, test và tài liệu. Mã ứng dụng, giao diện, middleware, route, schema và migration nghiệp vụ giữ nguyên.

| Nhóm test cũ | Vấn đề quan sát được |
|---|---|
| Auth/catalog/HTTP | Một số script có thể dùng .env và HTTP ứng dụng. Một số ca tạo schema tên ngẫu nhiên trên server lấy từ .env. |
| Fixture SQLite và fake PDO | Fixture PR6 và Dashboard áp lại cấu trúc đã được gộp vào schema chính. Một số fake PDO không phản ánh transaction hoặc điều kiện giữ tồn hiện hành. SQLite và fake PDO không xác minh khóa MySQL. |
| Migration và integration | Cài trắng, nâng cấp và test nghiệp vụ bị trộn. Một số ca áp migration lần thứ hai, thiếu snapshot bắt buộc hoặc giữ kỳ vọng route cũ. |
| Concurrency | Các script cũ có worker thật, nhưng một số dùng thời gian ngủ làm tín hiệu bắt đầu. Baseline mới kiểm tra hai connection ID cùng chạy câu lệnh khóa qua MariaDB PROCESSLIST khi giao dịch chặn chưa nhả khóa. |
| Browser | Có test Chrome CDP, Playwright và VM Node. Một số test browser cần HTTP/HTML do test cha tạo. |

## 2. Cấu trúc và file

| File / nhóm | Vai trò |
|---|---|
| tests/baseline.php, tests/baseline.config.example.php | Chọn suite, liệt kê test, cấu hình mẫu và server fixture thủ công. |
| tests/support/runner.php, tests/support/suites.php | Registry, preflight, sandbox, thời gian chờ, phân loại kết quả và cleanup. |
| tests/support/baseline.php, tests/support/http.php | Xác minh DB theo datadir và cổng, HTTP nhận diện từng lượt, thao tác fixture. |
| tests/fixtures/baseline.php | Hai công ty, ba cơ sở, hai khách, tập đoàn, quản lý công ty/cơ sở, nhân viên theo phạm vi, sân/giá/tồn, booking/payment/hóa đơn. Khách vãng lai là phiên chưa đăng nhập. |
| tests/schema-baseline.php, tests/legacy-baseline.php | Import trắng, kiểm thử FK/index/UNIQUE, thử ghi fixture và áp migration lên dữ liệu cũ. |
| tests/system-baseline.php, tests/transaction-baseline.php | Kiểm tra backend theo vai trò, đặt sân/tính giá, Dashboard, lỗi hóa đơn, race và rollback. |
| tests/auth-integration.php, catalog-integration.php, company-create-integration.php, courts-integration.php, facility-integration.php, facility-migration-integration.php, high-bug-fixes-integration.php | Cô lập HTTP/DDL, đồng bộ kỳ vọng đã lỗi thời với route và phân quyền hiện tại khi đối chiếu được. |
| tests/booking-integration.php, booking-expiry-integration.php, receipt-integration.php, receipt-hold-http.php, employee-account-integration.php, employee-scope-integration.php, repeat-booking-integration.php | Bảo vệ entry point và worker, sửa fixture trùng migration hoặc thiếu snapshot. |
| tests/booking-inventory-unit.php, booking-management-unit.php, booking-pr6-contract.php, manual-payment-sql-unit.php, payment-verification-unit.php, receipt-confirmation-unit.php, tests/fixtures/{booking-pr6,dashboard,employee-scope,repeat-booking}.php | Sửa fixture/fake PDO, tách booking của test ghi khỏi fixture phân quyền đọc và xác minh kết nối của HTTP fixture. |
| tests/payment-state.cjs, booking-browser.cjs, booking-history-browser.cjs, facility-services-browser.cjs, ui-smoke.cjs, http-smoke.ps1 | Hồi quy BK-02 và kiểm tra browser/HTTP trong sandbox. |
| .gitignore và báo cáo này | Bỏ qua cấu hình local và hướng dẫn tái lập baseline. |

## 3. Chạy lại trên XAMPP/PowerShell

Cần PHP CLI 8.x có pdo_mysql/curl cho SQL, pdo_sqlite cho fixture RAM, Node cho JS và Chrome cho browser. Launcher database đã chạy với MariaDB 10.4.32 của XAMPP/Windows. Các máy dùng MySQL desktop hoặc Linux chưa có launcher đã xác minh. Nếu cần cấu hình công cụ hoặc module Playwright có sẵn, sao chép tests/baseline.config.example.php thành tests/baseline.local.php. Không cần thông tin đăng nhập của database ứng dụng.

~~~powershell
Set-Location C:\xampp\htdocs\BaiTapNhomPHP
& C:\xampp\php\php.exe tests/baseline.php --list
& C:\xampp\php\php.exe tests/baseline.php --all
& C:\xampp\php\php.exe tests/baseline.php unit
& C:\xampp\php\php.exe tests/baseline.php database legacy
& C:\xampp\php\php.exe tests/baseline.php authorization
& C:\xampp\php\php.exe tests/baseline.php concurrency
& C:\xampp\php\php.exe tests/baseline.php browser
& C:\xampp\php\php.exe tests/baseline.php system-baseline payment-state
& C:\xampp\php\php.exe tests/baseline.php --serve
~~~

Mỗi lượt chạy có sandbox riêng dưới storage/temp/pr0-*, không sao chép .env, upload, session hoặc database đang sử dụng. Khi có test DB, runner khởi tạo MariaDB mới trên loopback với data directory mới và mật khẩu ngẫu nhiên. Runner kiểm tra @@port, @@datadir và danh sách schema trước khi tạo schema ứng dụng. HTTP test xác minh nonce của server. Đã thử gọi auth-integration trực tiếp và thấy guard dừng trước khi mở kết nối. Cuối lượt, runner dừng tiến trình test và dọn dữ liệu tạm của lượt đó, giữ log và results.json.

Exit code 0 khi các suite bắt buộc đã chọn đều đạt, 1 nếu có FAIL và 2 nếu có BLOCKED mà không có FAIL. SKIP dành cho bước thủ công hoặc ngoài phạm vi. Kết quả đếm theo suite, không cộng số assertion của các suite lồng nhau. Một số HTTP test cũ cần cổng 18987, 18989 hoặc 18993. Chạy các lượt đầy đủ tuần tự và để các cổng này trống. Runner dùng proxy loopback cho cURL đến host ngoài. QR dùng cache và ảnh fixture giả. Không chuyển khoản và không gọi cổng thanh toán thật.

## 4. Ma trận baseline

| Phạm vi | Ca đưa vào baseline | Điểm kiểm tra chính |
|---|---|---|
| Guest, khách A/B | Browse; bắt login khi vào lịch sử; đăng ký, login sai/đúng, đổi mật khẩu, logout, session ID, CSRF; đọc đúng chủ booking/payment/invoice. | run, auth-integration, authorization-unit, system-baseline, booking-integration. |
| Tập đoàn | Công ty, hợp đồng, trùng MST, validation, thao tác đúng quyền. | company-create-integration, catalog-integration, system-baseline. |
| Quản lý công ty A/B | Nhiều cơ sở cùng công ty; từ chối booking công ty khác; phạm vi nhân viên. | system-baseline, authorization-unit, employee-account-integration. |
| Quản lý cơ sở, nhân viên | Chi tiết admin booking trong cơ sở; từ chối cơ sở khác cùng công ty và khác công ty. | system-baseline, employee-account-integration, employee-scope-integration. |
| Cơ sở, sân, giá, dịch vụ | Migration địa chỉ/logo, CRUD và phạm vi, kiểm tra giá qua ranh giới, thiếu giá, dịch vụ hết tồn, booking cản trở ngừng sân. | facility-migration-integration, courts-integration (test con), pricing-unit, high-bug-fixes-integration, system-baseline. |
| Booking, thanh toán | Nhiều slot/sân, yêu cầu lặp, 360 giây, truy cập lại giữ deadline, cleanup, upload, QR giả, chống đọc chéo và trạng thái kết quả. | booking-integration, booking-expiry-integration, receipt-integration, receipt-hold-http. |
| Tiền, tồn và hóa đơn | Không trừ tồn khi giữ, tránh chốt hai lần, sai số tiền/đến muộn, upload tranh hết hạn, rollback khi lỗi ghi hóa đơn. | transaction-baseline, receipt-integration, high-bug-fixes-integration. |
| Dashboard | Tập đoàn/công ty/cơ sở, rỗng, snapshot tiền, dòng chi tiết không nhân doanh thu. | dashboard-unit, system-baseline. |
| Legacy | Dựng lại các phần tiền nhiệm có căn cứ từ sáu migration; kiểm tra ID, số tiền, trạng thái, backfill hóa đơn và receipt legacy riêng. | legacy-baseline, high-bug-fixes-integration. |

Fixture legacy dựng lại từ dump hiện tại và các migration đã có. Nó không đại diện cho toàn bộ lịch sử sản xuất. Không sử dụng hồ sơ booking thật. Baseline ghi nhận nghiệp vụ hiện tại, gồm việc khách vãng lai chưa tự checkout.

## 5. Checklist kiểm thử thủ công

Khởi động bằng --serve. Dùng URL, tài khoản fixture và mật khẩu thử in ra. Mở cửa sổ ẩn danh cho ca guest. Nhấn Enter trong runner để tắt và dọn instance.

| Ca | Thao tác với fixture | Kết quả |
|---|---|---|
| Grid và checkout | Fixture site a, ngày từ ngày DB +2, sân second, chọn 11:30–12:30, thêm một Fixture water. | Hai slot, tiền sân 90.000 ₫, tiền dịch vụ 10.000 ₫. Ghi riêng hành vi hiện tại ở sân unpriced và kỳ vọng BK-03 của PR 4A. |
| Reload/nhiều tab/polling | Tạo booking khách A, mở hai tab cùng URL, bật giả lập mạng chậm. | Cùng booking và deadline, không tạo thêm payment. Ghi BK-02 nếu polling dừng khi vẫn còn request đang xử lý. |
| Biên lai/QR | Ảnh PNG tự tạo, thử ảnh lỗi rồi ảnh hợp lệ. QR dùng fixture offline của booking-integration. | Ảnh lỗi không đổi trạng thái. Ảnh hợp lệ trước hạn dẫn đến chờ xác nhận. Khách khác không đọc được ảnh. |
| Admin và hóa đơn | Root/company A/B/facility A/staff A xem booking thuộc và ngoài phạm vi. Khách A vào invoices có và thiếu per_page. | Phạm vi đúng theo server. Ghi INV-01 nếu URL thiếu per_page trả 500. |
| Responsive và bàn phím | 360, 768, 1024 và desktop. Thử dropdown, bảng, modal, focus, loading và lỗi. | Ghi theo thiết bị thực tế, kiểm tra tràn trang và thứ tự focus. |
| Apache | Virtual host local riêng dành cho test. Kiểm tra rewrite và quyền truy cập tệp. | Chỉ public/ được phục vụ. Ghi kết quả riêng khỏi PHP CLI server. |

## 6. Kết quả baseline ban đầu ngày 04/12/2026

**69 suite đã được phân loại, gồm 33 PASS, 14 FAIL, 3 SKIP và 19 BLOCKED.** Có 47 suite cho kết quả PASS/FAIL. Đây là tổng hợp lần chạy toàn bộ và các lần chạy lại riêng những suite bị ảnh hưởng bởi các sửa đổi fixture, cấu hình và phân loại môi trường.

Lần chạy toàn bộ trước các sửa cuối trả **29 PASS, 19 FAIL, 3 SKIP, 18 BLOCKED**. Các lượt chạy sau xác nhận bốn suite cũ chuyển sang PASS (booking-inventory-unit, booking-pr6-unit, authorization-unit và facility-migration-integration). HTTP smoke được xác nhận là BLOCKED do PowerShell thay vì lỗi sản phẩm. JSON và log giữ nguyên theo từng lượt.

- Lượt đầy đủ: storage/temp/pr0-a61850b88aad833d7789/results.json.
- Chạy lại auth, inventory, PR6 và HTTP PowerShell: storage/temp/pr0-55aca37a083e3a2dc3df/results.json.
- Chạy lại ma trận quyền, migration cơ sở và transaction: storage/temp/pr0-fb8535788594e3c93d67/results.json.
- Chạy thử --serve và đóng bằng Enter: storage/temp/pr0-518af00190fe53ebf4cc/results.json.
- PHP lint và Node syntax check cho các file thay đổi đạt. Composer autoload phân giải được Application và BookingService. Git diff --check đạt và diff không có source sản phẩm, SQL, dependency hoặc artifact test.

| Kết quả | Suite |
|---|---|
| PASS (33) | run, account-layout, admin-management-unit, admin-navigation-unit, bank-admin-unit, booking-inventory-unit, booking-pr6-unit, courts-unit, employee-details-unit, facility-address, facility-unit, pricing-unit, vietqr-bank-unit, booking-history, court-prices, customer-management, dashboard-unit, authorization-unit, booking-modal, schedule-interaction, schema-baseline, legacy-baseline, auth-integration, catalog-integration, company-create-integration, high-bug-fixes-integration, facility-migration-integration, booking-integration, booking-expiry-integration, receipt-integration, receipt-hold-http, employee-account-integration, transaction-baseline. |
| FAIL (14) | admin-list-unit, booking-management-unit, catalog-unit, court-flow-layout, invoice-unit, service-unit, booking-actions-unit, booking-pr6-contract, facility-services, manual-payment-sql-unit, payment-verification-unit, receipt-confirmation-unit, payment-state, system-baseline. |
| SKIP (3) | apache-access, mobile-real-device, external-qr. |
| BLOCKED (19) | booking-review, customer-management-browser, facility-services-browser, payment-result-browser, booking-history-browser, admin-navigation, authorization-browser, bank-admin-browser, booking-polish-browser, booking-pr6-browser, dashboard-browser, operations-polish-browser, ui-smoke, employee-scope-integration, repeat-booking-integration, employee-account-browser-suite, booking-browser-suite, receipt-hold-browser-suite, http-smoke. |

| Kiểm tra tiêu biểu | Kết quả quan sát |
|---|---|
| Cài mới và nâng cấp | Import đủ 18 bảng InnoDB. Sáu migration áp được trên fixture tiền nhiệm, hóa đơn backfill giữ số tiền đã lưu. |
| Auth và catalog | 47 kiểm tra HTTP/auth, 163 kiểm tra catalog. |
| Cơ sở và migration | 313 kiểm tra trên DB tạm, có upload ảnh fixture, truy vấn lịch sân và thao tác có scope. |
| Booking và thanh toán | 123 kiểm tra booking; 33 kiểm tra hết hạn; 24 kiểm tra transaction biên lai; 101 kiểm tra HTTP upload, trạng thái, quyền ảnh và xác nhận. Các ca QR dùng ảnh fixture. |
| Nhân viên | 47 kiểm tra MySQL/HTTP/concurrency cho cấp tài khoản và quyền. |
| Đồng thời và rollback | 11 kiểm tra riêng. Hai tiến trình chờ câu lệnh khóa, tranh sân/tranh tồn, hai lần xác nhận/ghi hóa đơn và lỗi trigger rollback. |
| System baseline | 54 assertion đạt trước ca hồi quy INV-01 thất bại, gồm ma trận phạm vi, kiểm tra giá/dịch vụ và số liệu Dashboard. |

## 7. Các lỗi và giới hạn cần giữ trong baseline

| Kết quả | Bằng chứng và hướng xử lý |
|---|---|
| **INV-01 tái hiện** | HTTP /invoices có per_page=10 trả 200, thiếu per_page trả 500 trong system-baseline. Sửa ở PR 1A. |
| **BK-02 tái hiện** | payment-state chạy booking.js thật trong VM. Tick đến khi request đang chờ làm mất interval. VM không chứng minh ảnh hưởng theo từng trình duyệt. Sửa ở PR 1B. |
| **BUG-007 lịch sử** | facility-services vẫn FAIL ở assertion nhãn đơn vị giờ. Đây là khác biệt đã được chủ động chấp nhận ở giao diện. Giữ assertion và ghi nhận, không khôi phục nhãn. |
| **Fixture/kỳ vọng unit còn lệch** | booking-management-unit và invoice-unit dùng chung fake PDO nên dừng ở kiểm tra booking payable. booking-actions-unit và receipt-confirmation-unit còn kỳ vọng CHO_XAC_NHAN hết hạn theo mốc giữ chỗ. Các ca MariaDB riêng hiện kiểm tra rằng review quá hạn cũ vẫn giữ tài nguyên. |
| **Fixture/kỳ vọng khác cần phân tích** | admin-list-unit, catalog-unit, court-flow-layout và service-unit dừng ở kỳ vọng đường dẫn/markup hoặc thiếu app fixture. booking-pr6-contract, manual-payment-sql-unit và payment-verification-unit dừng ở dữ liệu hoặc giả lập quyền/trạng thái. Những FAIL này chưa được dùng để quy kết thêm lỗi sản phẩm. |
| **Browser** | Playwright chưa cài trong môi trường. Với một số Chrome CDP, lỗi khởi tạo, timeout hoặc thiếu dấu hoàn thành UI. Runner giữ các suite này là BLOCKED. Nhóm Node VM và HTTP thật có giá trị kiểm thử riêng. |
| **HTTP PowerShell/Apache** | Máy chặn chạy script PowerShell theo Execution Policy. PHP/HTTP đã được chạy bằng các suite độc lập. Không dùng CLI server để kết luận Apache rewrite hoặc private directory production. |
| **FIN/OPS/SEC/UX còn lại** | Phân quyền, CSRF, scope, biên lai, case hết hạn và một số lỗi HIGH cũ đã có baseline. Tất cả vấn đề audit còn lại vẫn theo PR đã thống nhất. Chưa thực hiện giao dịch ngân hàng thật, kiểm toán toàn bộ cấu hình production, hay xác nhận provider chưa tích hợp. |
| **Dữ liệu ứng dụng** | Kết nối đọc đối chứng vào DB ứng dụng trả PDO 2002 trong phiên này. Vì vậy không có checksum dữ liệu ứng dụng trước/sau. Test chỉ ghi trong instance mới, xác minh theo datadir/cổng, và lần thử chạy test ghi trực tiếp ngoài sandbox bị chặn trước khi kết nối. |

## 8. Nghiệm thu baseline ban đầu

- Đã kiểm tra fixture nạp lại ở schema mới và từ chối seed lần thứ hai. Các lượt test độc lập giữ cùng kết quả nghiệp vụ chính.
- Cài mới có kiểm tra 18 bảng InnoDB, các FK/index chính và ghi sai FK/trùng payment hoặc invoice. Legacy áp được sáu migration và giữ snapshot tiền, ID và trạng thái cũ.
- Kiểm thử concurrency có hai tiến trình PHP và ít nhất hai kết nối SQL độc lập, quan sát câu lệnh khóa qua PROCESSLIST. Có ca khóa tương tranh upload/expiry trong suite minh chứng và ca dùng trigger test buộc rollback khi lập hóa đơn.
- Review được PR 0. Việc merge riêng hạ tầng kiểm thử nên giữ các FAIL có chủ đích và danh sách BLOCKED làm baseline. Chưa đủ bằng chứng để nghiệm thu toàn bộ UI/browser hoặc kết luận toàn hệ thống sẵn sàng phát hành. PR 1A và 1B đã có ca tái hiện để bắt đầu.
## 9. Review trước merge ngày 05/12/2026

### Đối chiếu 14 FAIL của baseline ban đầu

| Suite cũ | Phân loại | Kết quả review |
|---|---|---|
| admin-list-unit | Assertion UI cũ | PASS 866. Bỏ kỳ vọng có link xem bộ môn khi bảng chỉ có sửa/xóa. Vẫn buộc từng nút đúng loại, ID và trang trả về. Với bảng giá kiểm tra riêng nút đổi trạng thái và confirm flag. |
| booking-management-unit | Mock và kỳ vọng HTTP cũ, sau đó lộ lỗi sản phẩm | Sửa mock và kiểm tra chính xác HTTP 409 cho booking đã kết thúc hoặc duyệt lặp. Giữ ca hủy booking hết hạn báo FAIL. Các ca phía sau vẫn chạy, gồm kiểm tra scope. |
| catalog-unit | Assertion HTML cũ | PASS 288. Kiểm tra link Trang chủ qua DOM và đúng URL dù nút có SVG/span. |
| court-flow-layout | Thiếu fixture AuthService | PASS. View dùng danh tính giả hợp lệ cho khách đăng nhập và kiểm tra header qua DOM. |
| invoice-unit | Phụ thuộc test khác và kỳ vọng HTTP cũ | PASS 43. Dùng chung class fake PDO trực tiếp, mỗi suite chạy độc lập. Giữ các checks không tạo hóa đơn trùng, sai tiền và rollback. |
| service-unit | Danh sách route chia sẻ cũ | PASS 1103. Thêm route khách hàng vào allowlist theo đúng các vai trò khai báo trong middleware, vẫn kiểm tra scope và các quyền ghi. |
| booking-actions-unit | Test quy tắc hết hạn cũ | PASS 154. Review đã chấp nhận vẫn giữ chỗ sau deadline. Booking hết hạn hoặc review thiếu minh chứng phải trả 409, không đổi tiền/tồn/trạng thái. |
| booking-pr6-contract | Kỳ vọng exception cũ và fixture review thiếu biên lai | PASS. Hai lần duyệt lặp trả 409. Giữ trạng thái review của ca trigger và gắn PNG tổng hợp để đi tới bước ghi hóa đơn. Giữ kiểm tra rollback, trạng thái terminal và snapshot. |
| facility-services | Kỳ vọng copywriting cũ liên quan BUG-007 | PASS 30. Quyết định bỏ nhãn theo giờ ở tab công khai tiếp tục giữ. Kiểm tra tiền VNĐ trong ô giá, đơn vị dịch vụ lấy từ dữ liệu và các assertion về nhóm giá, trạng thái rỗng, quyền/scope. |
| manual-payment-sql-unit | Kỳ vọng exception và fixture biên lai | PASS 73. Gắn PNG tổng hợp, phê duyệt review hợp lệ sau mốc cũ và so sánh deadline, kiểm tra trả 409, rollback và hai snap tồn. |
| payment-verification-unit | Kỳ vọng exception cũ | PASS 84. Callback test tới trễ do interleaving vẫn phải bị HTTP 409 và không đổi snapshot hoặc mở transaction sót. Đây là test với source giả. |
| receipt-confirmation-unit | Assertion giữ tồn cũ | PASS 84. Review quá hạn cũ giữ tồn ảo. Trạng thái terminal giải phóng tồn ảo và giữ nguyên tồn vật lý. |
| payment-state | Lỗi sản phẩm BK-02 | Tiếp tục FAIL. Một tick tới lúc request đang chạy làm mất timer tiếp theo. Bàn giao PR 1B. |
| system-baseline | Lỗi sản phẩm INV-01 và OPS-EXPIRY | Tiếp tục FAIL cả hai ca độc lập. /invoices có per_page=10 trả 200, thiếu tham số trả 500. Trên MariaDB tạm, thao tác admin nhận hủy booking đã HET_HAN và sửa cả booking/payment. Bàn giao PR 1A và chốt trạng thái terminal ở PR 5/D8, phối hợp PR 7 nếu có liên quan đối soát. |

Nguồn của OPS-EXPIRY là BookingManagementService::cancelBookingByAdmin(), được gọi trực tiếp từ AdminBookingController::cancel(). Điều kiện từ chối hiện có bỏ qua HET_HAN. Trên MariaDB test, cặp trạng thái đã đổi từ HET_HAN/HET_HAN sang DA_HUY/HUY. Nhãn lịch sử và nút bị ẩn chỉ phản ánh điều kiện từ giao diện.

### 3 SKIP có chủ đích

| Suite | Lý do và nơi thực hiện |
|---|---|
| apache-access | Cần virtual host test Apache riêng để kiểm tra rewrite và private paths. Checklist mục 5. |
| mobile-real-device | Cần thiết bị và kiểm tra accessibility thủ công. Checklist mục 5. |
| external-qr | Kiểm tra dịch vụ thanh toán thật nằm ngoài PR 0. QR offline đi qua booking-integration. |

### 19 BLOCKED do môi trường

| Nhóm nguyên nhân | Từng suite |
|---|---|
| Thiếu module Playwright đã cài | admin-navigation, authorization-browser, bank-admin-browser, booking-polish-browser, booking-pr6-browser, dashboard-browser, operations-polish-browser, ui-smoke, employee-scope-integration, repeat-booking-integration. Hai suite cuối yêu cầu cả MariaDB/HTTP và browser. Các ca SQL tương ứng có độ bao phủ riêng, không coi hai suite đó đạt. |
| Chrome headless không render được about:blank | booking-review, customer-management-browser, facility-services-browser, payment-result-browser, booking-history-browser, employee-account-browser-suite, booking-browser-suite, receipt-hold-browser-suite. Chạy Chrome độc lập trước khi tải STRYKE vẫn thoát 2147483651, kèm lỗi GPU/encryption. Runner kiểm tra preflight và giữ log ở chrome-preflight.log. |
| PowerShell Execution Policy | http-smoke. Máy từ chối chạy script .ps1. Không đổi policy. Các suite PHP HTTP kiểm thử độc lập. |

### Kiểm tra an toàn và độ mạnh assertion

- Chỉ có diff ở tests/, báo cáo và .gitignore. Không có thay đổi ở source, schema, migration, dependency hoặc giao diện. Config local và logs không vào Git.
- Các HTTP test PHP chính dùng nonce để tránh gửi thao tác nhầm server loopback nếu cổng đã bị chiếm. Router test giới hạn ở PHP CLI server, xác minh DB test trước khi chuyển vào ứng dụng. Các case đọc/ghi trên MariaDB xác minh port và datadir độc lập. Ca nonce sai bị từ chối.
- Hoàn thành cleanup được ghi riêng trong results.json. Kết quả cleanup lỗi không làm tăng số suite nhưng vẫn làm runner trả mã lỗi. Đã kiểm tra lại sandbox và datadir tạm.
- Các ca tiền/ngày/rollback giữ nguyên kết quả kỳ vọng. Cạnh tranh duyệt giờ buộc đúng một request thành công và đúng một HTTP 409, đồng thời booking và payment khớp nhau. Có ca tạo hóa đơn đồng thời và lỗi trigger bắt buộc không để sót ghi tồn/tiền/hóa đơn. Ca legacy giờ lưu đúng tag từ trước migration và đọc được PNG tổng hợp qua resolver hiện tại.

### Kết quả cuối cùng và quyết định merge

| Lần chạy | PASS | FAIL | SKIP | BLOCKED |
|---|---:|---:|---:|---:|
| Review toàn bộ, 69 suite | 44 | 3 | 3 | 19 |
| Chạy lại company/high-bug/transaction sau thay đổi HTTP guard | 3 | 0 | 0 | 0 |
| Chạy lại PR6/manual-payment/transaction sau hoàn thiện fixture review | 3 | 0 | 0 | 0 |
| Chạy lại system-baseline để ghi rõ trạng thái OPS-EXPIRY | 0 | 1 | 0 | 0 |

**Ba suite FAIL** là booking-management-unit, payment-state và system-baseline. OPS-EXPIRY xuất hiện ở hai suite, INV-01 và BK-02 mỗi lỗi có một ca riêng. Số 44/3/3/19 là số suite, không cộng các lần chạy lại. Booking-management-unit có 108 assertion đạt trước khi trả FAIL. System-baseline có 55 assertion đạt cùng ba dòng FAIL mô tả hai lỗi. Transaction-baseline có 11 assertion. Các test lồng nhau giữ số assertion riêng.

- Lượt đầy đủ và preflight Chrome: storage/temp/pr0-0c30812ae40f06199134/results.json và logs/chrome-preflight.log của lượt đó.
- Chạy lại HTTP guard và transaction: storage/temp/pr0-a407c34727efe10c14c2/results.json.
- Chạy lại fixture và transaction: storage/temp/pr0-9f8749905a22fc73ccd5/results.json.
- Chi tiết trạng thái OPS-EXPIRY: storage/temp/pr0-42f6286b7456914d0119/logs/system-baseline.log.
- PHP lint, Node syntax và git diff --check đạt. Gọi auth integration trực tiếp bị guard chặn trước khi mở kết nối. Các lượt đã hoàn tất không còn thư mục sandbox hoặc datadir MariaDB tạm.
- File mới ở review gồm tests/fixtures/booking-admin-memory.php tách fake PDO khỏi suite quản lý booking, và tests/support/browser.cjs xác minh danh tính server browser. Các thay đổi còn lại thuộc test, fixture, runner và báo cáo.

**PR 0 đủ điều kiện merge trong phạm vi hạ tầng QA.** Không còn FAIL được xác định do fixture hoặc runner trong lượt review. Giữ các assertion đỏ có bằng chứng cho PR 1A, 1B và PR 5/D8. Chạy lại browser và PowerShell trên máy kiểm thử phù hợp trước khi dùng kết quả để nghiệm thu các luồng giao diện hoặc Apache. Các ca thủ công giữ SKIP cho đến khi có bằng chứng mới.
