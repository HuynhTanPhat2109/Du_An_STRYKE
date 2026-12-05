# STRYKE — PR 1A · Phân trang hóa đơn (INV-01)

## Nguyên nhân và phạm vi

Nhánh `fix/invoice-pagination` bắt đầu từ `d99806b`, trùng với `main` và `origin/main` cục bộ, đã tích hợp PR 0. Working tree ban đầu sạch. Kết nối GitHub bị chặn trong môi trường kiểm thử, nên mốc `origin/main` được xác minh theo bản tham chiếu cục bộ.

Route `/invoices` chuyển query qua `InvoiceController::index()` đến `InvoiceService::listCustomerInvoices()`. Khi thiếu `per_page`, phép kiểm tra trong service dùng giá trị mặc định `10`, nhưng nhánh được chọn sau đó đọc lại trực tiếp `$query['per_page']`. Log trước sửa ghi `Undefined array key "per_page"` tại dòng 294. Giá trị thiếu bị ép thành `0`, làm `HoaDon::customerInvoices()` chia cho `0` khi tính tổng trang. Trên HTTP với phiên khách hàng thật của fixture, URL thiếu `per_page` trả 500, còn URL có `per_page=10` trả 200.

## Hành vi sau sửa

| Đầu vào | Kết quả |
|---|---|
| Thiếu `page` hoặc `page` sai định dạng, nhỏ hơn 1, dạng mảng hay vượt miền số nguyên PHP | Dùng trang 1. |
| `page` hợp lệ nhưng vượt số trang | Model trả trang cuối trong phạm vi đã lọc. |
| Thiếu `per_page` hoặc giá trị ngoài danh sách cho phép | Dùng 10 bản ghi mỗi trang. |
| `per_page` hợp lệ | Khách hàng dùng 10 hoặc 20. Admin dùng 10, 20 hoặc 50. |
| Kết quả rỗng | Tổng bản ghi bằng 0, model trả trang 1/1, view hiển thị thông báo rỗng. |
| Chuyển trang hoặc gửi bộ lọc | Liên kết dùng số bản ghi đã chuẩn hóa và giữ tìm kiếm, khoảng ngày cùng bộ lọc trạng thái/cơ sở hiện có của admin. Form tìm kiếm khách giữ kích thước trang đã chọn. |

Hai danh sách dùng chung cách chuẩn hóa đầu vào trong `InvoiceService`. `HoaDon` tiếp tục dùng cùng điều kiện cho COUNT và SELECT, giới hạn trang theo tổng đã lọc và sắp xếp theo mã hóa đơn giảm dần. Điều kiện khách sở hữu hóa đơn và phạm vi cơ sở/công ty của admin nằm nguyên trong truy vấn. PR chỉ thay đổi đầu vào phân trang và cách ghép query của hai view danh sách.

## File thay đổi

| File | Thay đổi |
|---|---|
| `app/services/InvoiceService.php` | Chuẩn hóa `page` và `per_page` cho hai danh sách, giữ danh sách kích thước hiện tại. |
| `app/views/invoices/index.php` | Giữ kích thước trang khi gửi bộ lọc và xây liên kết từ tham số phân trang hợp lệ. |
| `app/views/admin/invoices/index.php` | Giữ bộ lọc đã xác định ở backend và kích thước trang khi chuyển trang. |
| `tests/invoice-pagination.php` | Suite HTTP và MariaDB kiểm tra hai danh sách, phân trang, bộ lọc và phân quyền. |
| `tests/support/suites.php` | Đăng ký suite với runner PR 0. |
| `reports/STRYKE_PR1A_INVOICE_PAGINATION_FIX_REPORT.md` | Báo cáo triển khai và kiểm thử. |

## Kết quả kiểm thử

Runner PR 0 khởi tạo MariaDB 10.4.32 dùng một lần, xác minh cổng và thư mục dữ liệu, rồi chạy local HTTP server với tài khoản tổng hợp. Suite mới tạo 23 hóa đơn bổ sung trong database cô lập để quan sát trang đầu, giữa và cuối. Database ứng dụng và schema sản phẩm được giữ nguyên.

| Bằng chứng | Kết quả |
|---|---|
| `system-baseline` trước sửa | Ca INV-01 trả HTTP 500 khi thiếu `per_page`, và HTTP 200 với `per_page=10`. |
| `system-baseline` sau sửa | Ca INV-01 trả HTTP 200 ở cả hai URL. Suite vẫn FAIL vì OPS-EXPIRY có sẵn từ PR 0. |
| `invoice-pagination` | 80 assertion đạt, bao gồm mặc định, đầu vào lỗi, các giới hạn, thứ tự bản ghi, COUNT, tổng trang, kết quả rỗng, theo liên kết phân trang có bộ lọc và phân quyền. |
| Phân quyền qua HTTP | Khách A/B chỉ thấy hóa đơn của mình. Tập đoàn, quản lý công ty A/B, quản lý cơ sở và nhân viên hai cơ sở thấy đúng phạm vi. Khách chưa đăng nhập được chuyển sang xác thực. Vai trò không hợp lệ bị từ chối. |
| PHP lint và `git diff --check` | Đạt. |

Lượt hồi quy cuối chạy **11 suite, 10 PASS, 1 FAIL, 0 SKIP, 0 BLOCKED**. Các suite đạt gồm `invoice-pagination`, `invoice-unit`, `authorization-unit`, `auth-integration`, `admin-management-unit`, `employee-account-integration`, `booking-integration`, `booking-expiry-integration`, `receipt-integration` và `transaction-baseline`. Ca rollback khi lập hóa đơn lỗi vẫn đạt. Log trước sửa nằm tại `storage/temp/pr0-bceaa3d73fe0bfe47123/logs/`. Log và kết quả chạy cuối nằm tại `storage/temp/pr0-4bcd616ddd726300c5ca/`.

Lệnh chạy lại trên PowerShell/XAMPP

```powershell
& C:\xampp\php\php.exe tests/baseline.php invoice-pagination
& C:\xampp\php\php.exe tests/baseline.php invoice-pagination system-baseline invoice-unit authorization admin-management-unit booking-integration booking-expiry-integration receipt-integration transaction-baseline
git diff --check
```

Kiểm thử chạy qua HTTP và đọc HTML render. Thao tác trực quan trên trình duyệt chưa được chạy. PR không thay đổi schema, nghiệp vụ thanh toán, tính tiền, lập hóa đơn hoặc tồn kho. Không có commit, push, merge hoặc Pull Request trong lượt này.

**Kết luận** · PR 1A đủ điều kiện review và merge theo phạm vi INV-01. Ca INV-01 của PR 0 đã đạt và các suite liên quan chưa ghi nhận hồi quy mới. OPS-EXPIRY vẫn thuộc phạm vi xử lý riêng nếu yêu cầu toàn bộ baseline xanh trước khi phát hành.
