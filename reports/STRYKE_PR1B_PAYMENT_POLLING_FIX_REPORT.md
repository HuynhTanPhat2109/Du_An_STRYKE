# STRYKE — PR 1B · Polling trạng thái thanh toán (BK-02, UX-02)

## Nguyên nhân và bằng chứng

Thực hiện trên nhánh `fix-bug-2`, mốc `ab59835` đã tích hợp PR 1A. Working tree ban đầu sạch.

`booking.js` trên trang chờ thanh toán và trang kết quả đọc `GET /booking/wait?id=…&status=1`. `BookingController::waiting()` trả trạng thái hiệu lực của booking/payment, cờ minh chứng, giờ server và hạn giữ sân. `GET /payment/status` là endpoint riêng, không phải URL mà hai view truyền vào polling này.

- **BK-02.** Trước sửa, `refresh()` gom `checking` và booking kết thúc vào một nhánh gọi `stopPolling()`. Khi lần gọi kế tiếp đến trong lúc fetch đang chờ, nhánh đó xóa interval. `payment-state` tái hiện đúng assertion này trên JS thật, trong VM.
- **UX-02.** Fetch thiếu giới hạn thời gian. Lỗi cập nhật được ghi vào nhãn đếm ngược, nơi tick tiếp theo có thể ghi đè và nơi một số trạng thái đã ẩn banner. Khi về 0, callback POST hết hạn còn có thể gán riêng `state` từ phản hồi chỉ chứa booking, song song với GET trả trạng thái đầy đủ.

## Luồng sau sửa

| Tình huống | Xử lý |
|---|---|
| Đến chu kỳ 5 giây, tab hiện lại hoặc mạng online | Kiểm tra nếu trang còn hoạt động và không có request đang chạy. Lượt đến trong khi bận được bỏ qua. Mỗi trang chỉ khởi tạo một interval polling. |
| Network, timeout, HTTP lỗi hoặc payload sai | Giữ snapshot gần nhất, hiện thông báo tự thử lại và đợi ít nhất 5 giây trước lần thử kế tiếp. Abort sau 12 giây, bao gồm thời gian đọc JSON. Giải phóng request và timeout khi kết thúc. Ẩn thông báo sau khi nhận trạng thái hợp lệ. |
| Đồng hồ về 0 | Giữ cơ chế POST `/booking/expire` có CSRF cho booking đủ điều kiện như một yêu cầu backend. POST và GET chạy tuần tự. Chỉ GET đầy đủ quyết định kết quả hiển thị. Nếu POST lỗi, lượt sau tiếp tục dùng GET. |
| `CHO_THANH_TOAN`, `CHO_XAC_NHAN` hoặc còn đối soát | Tiếp tục kiểm tra khi booking chưa kết thúc. Tiền đã ghi nhận và booking chưa xác nhận không hiển thị thành công. |
| Booking `HET_HAN` hoặc `DA_HUY` | Dừng theo trạng thái booking do server trả hoặc render ban đầu. Hiển thị theo logic hiện tại, gồm ưu tiên thẻ đối soát nếu payment là `CAN_DOI_SOAT`. |
| Booking `DA_XAC_NHAN` hoặc `HOAN_THANH` | Hiển thị thanh toán thành công và dừng khi payment đồng thời là `THANH_CONG`. |
| Rời trang, quay lại từ cache, điều hướng kết quả | Dọn interval, hủy request khi `pagehide`, bỏ phản hồi đã bị hủy và kiểm tra lại nếu trang được khôi phục. Giữ nguyên điều hướng giữa trang chờ và trang kết quả. |
| Refresh và nhiều tab | Mỗi document có vòng polling riêng. Đồng hồ dùng deadline backend, và phản hồi chậm không làm đồng hồ lùi. Request đọc trạng thái không tạo booking, payment hoặc hóa đơn. |

## File thay đổi

| File | Phạm vi |
|---|---|
| `public/assets/js/booking.js` | Vòng đời polling, timeout, phục hồi, đồng hồ và kiểm tra snapshot server. |
| `app/views/courts/booking-wait.php` | Thêm thông báo trạng thái kết nối, mặc định ẩn. |
| `app/views/courts/payment-result.php` | Thông báo tương ứng khi đang xem kết quả và chờ xác minh. |
| `tests/payment-state.cjs` | Giữ assertion BK-02 của PR 0, thêm ca timer, lỗi và vòng đời trang. |
| `tests/receipt-hold-http.php` | Kiểm tra HTTP lặp, refresh, deadline và số bản ghi trước/sau duyệt thực tế trên database test. |
| `reports/STRYKE_PR1B_PAYMENT_POLLING_FIX_REPORT.md` | Báo cáo và hướng dẫn chạy lại. |

## Kết quả kiểm thử thực tế

| Ca yêu cầu | Kết quả và bằng chứng |
|---|---|
| 1–4, 9, 17, 19 | PASS trong `payment-state`. Polling thường, phản hồi chậm, request đang chạy, tiếp tục sau khi hoàn thành, trạng thái pending, tải script lặp và assertion BK-02 gốc. |
| 5–8 | PASS trong `payment-state`. Lỗi mạng, phục hồi, timeout đọc body, HTTP 500, JSON lỗi và payload thiếu hoặc sai trạng thái. |
| 10–12 | PASS trong `payment-state`. Thành công có xác minh, hết hạn, hủy, GET xác minh ở deadline và request đang xử lý lúc đồng hồ về 0. `booking-expiry-integration` kiểm tra writer hiện có. |
| 13–14 | PASS qua HTTP và VM. `receipt-hold-http` đối chiếu deadline, kết quả SSR, trạng thái trước/sau duyệt và số lượng bản ghi. |
| 15–16 | PASS ở VM với hai document độc lập cùng booking, và ở HTTP với các lần đọc lặp. `transaction-baseline` kiểm tra đồng thời việc xác nhận và lập hóa đơn. Hai tab trình duyệt thật chưa chạy được. |
| 18 | PASS trong VM. Phản hồi đã hủy sau `pagehide` không áp dụng; phản hồi POST hết hạn không thể ghi đè trạng thái đầy đủ; trạng thái cuối dừng vòng lặp. |

Lượt kiểm thử theo PR 0 có **9 suite PASS, 2 FAIL, 0 SKIP và 4 BLOCKED**. Tổng 15 suite được phân loại, trong đó 11 suite thực thi và có kết quả PASS/FAIL.

- **PASS** · `payment-state`, `booking-integration` (123 kiểm tra), `booking-expiry-integration` (33), `receipt-integration`, `receipt-hold-http` (107 kiểm tra HTTP), `transaction-baseline`, `invoice-unit` (43), `invoice-pagination` và `payment-verification-unit` (84).
- **FAIL có từ baseline** · `booking-management-unit` và `system-baseline` tiếp tục tái hiện OPS-EXPIRY. Ca INV-01 trong `system-baseline` vẫn đạt. PR này giữ nguyên nghiệp vụ hết hạn/hủy liên quan đến hai FAIL đó.
- **BLOCKED** · `booking-browser-suite`, `receipt-hold-browser-suite` và `payment-result-browser` vì Chrome headless không render được `about:blank`. `booking-pr6-browser` vì thiếu module Playwright. Responsive, nhiều tab và Back/Forward trên trình duyệt thật chưa được nghiệm thu.
- Node syntax check cho hai file JS, PHP lint cho ba file PHP và `git diff --check` đạt.

Log trước sửa nằm trong `storage/temp/pr0-d5496c6b5ecc79cca62e/`, lượt hồi quy nằm trong `storage/temp/pr0-65da82fcbce674a95bfd/`, và lượt riêng chạy lại `payment-state` nằm trong `storage/temp/pr0-5a3c9bb3e0a8148eb79d/`. Runner xác minh cổng và thư mục dữ liệu MariaDB dùng một lần trước khi chạy test ghi. Không kết nối database ứng dụng, cổng thanh toán thật hoặc ngân hàng thật.

## Chạy lại và nghiệm thu

```powershell
& C:\xampp\php\php.exe tests/baseline.php payment-state booking-integration booking-expiry-integration receipt-integration receipt-hold-http transaction-baseline invoice-unit invoice-pagination system-baseline booking-management-unit payment-verification-unit
& C:\xampp\php\php.exe tests/baseline.php booking-browser-suite receipt-hold-browser-suite payment-result-browser booking-pr6-browser
```

Khi máy kiểm thử hỗ trợ browser, mở cùng booking test ở hai tab, làm chậm request trạng thái hơn 5 giây, ngắt mạng và bật lại. Xác nhận từ phiên admin test và đối chiếu cả hai tab, sau đó kiểm tra refresh, Back/Forward và giao diện mobile. Giữ đúng mã booking và deadline trong khi kiểm tra.

**Kết luận** · BK-02 và UX-02 đạt kiểm thử hồi quy tự động trong VM và HTTP/database cô lập. Các ca trình duyệt ở trạng thái BLOCKED nên chưa đủ bằng chứng nghiệm thu trình duyệt đầy đủ. Schema, backend, database ứng dụng, nghiệp vụ xác minh, giữ sân, lập hóa đơn và bản sửa INV-01 được giữ nguyên. Không có commit, push, merge hoặc Pull Request.
