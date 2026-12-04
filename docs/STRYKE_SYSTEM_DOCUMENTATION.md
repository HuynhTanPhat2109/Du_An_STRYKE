# STRYKE — System Documentation

Tài liệu tham chiếu nghiệp vụ và kỹ thuật của hệ thống quản lý chuỗi sân thể thao, nhượng quyền và đặt sân STRYKE.

| Thông tin phiên bản | Giá trị |
|---|---|
| Ngày khảo sát | 27/11/2026, múi giờ `Asia/Ho_Chi_Minh` |
| Nhánh | `demo-du-an` |
| Commit được phân tích | `0e1ceb263de3ff4115fa479349f082feab9cb1c6` |
| Thời điểm commit | 06/11/2026 21:41:24 +07:00; khác với ngày khảo sát |
| Working tree trước khảo sát | Sạch; không có thay đổi cần bảo toàn tại thời điểm bắt đầu |
| Phương pháp | Đọc source, schema, routes, frontend, scripts, test và báo cáo hiện có; lần theo các luồng xử lý |
| Giới hạn xác minh | Không khởi chạy ứng dụng/test/script nghiệp vụ; không truy vấn database đang vận hành; không kiểm tra scheduler trên máy; không gọi ngân hàng/VietQR |
| Thay đổi của nhiệm vụ này | Chỉ tài liệu này; không sửa source, cấu hình hay dữ liệu |
| Kiểm soát phạm vi | Đối chiếu SHA-256 của 392 file tracked trước/sau: không thay đổi; Git chỉ có file tài liệu mới |

Đây là mô tả triển khai tại phiên bản trên, không phải chứng nhận nghiệm thu hoặc cam kết rằng mọi đường thực thi đã chạy thành công. Tên bảng, trạng thái, quyền và giới hạn dưới đây căn cứ vào source hiện tại. Một hành vi có trong source nhưng chưa phù hợp nghiệp vụ được ghi ở [hạn chế](#limitations), không được mặc nhiên coi là quy tắc mong muốn.

## Mục lục

1. [Cách đọc và mức độ xác minh](#verification)
2. [Tổng quan và mô hình kinh doanh](#overview)
3. [Domain và quan hệ giữa các module](#domain)
4. [Vai trò, phạm vi và ma trận quyền](#permissions)
5. [Kiến trúc và luồng request](#architecture)
6. [Tài khoản, xác thực và hồ sơ](#identity)
7. [Nhượng quyền, công ty và tổ chức vận hành](#organization)
8. [Nhân viên và cấp tài khoản](#employees)
9. [Danh mục, cơ sở, sân và hình ảnh](#facilities)
10. [Bảng giá và công khai giá sân](#pricing)
11. [Dịch vụ và tồn kho](#inventory)
12. [Tìm cơ sở, drawer và lịch trống](#discovery)
13. [Booking: lựa chọn, báo giá, nháp và giữ sân](#booking)
14. [Thanh toán, VietQR, minh chứng và xác minh](#payment)
15. [Vòng đời trạng thái, hết hạn và tác vụ nền](#states)
16. [Lịch sử khách hàng và quản lý booking](#history)
17. [Quản lý khách hàng nội bộ](#customers)
18. [Hóa đơn](#invoices)
19. [Dashboard, doanh thu và thống kê](#reporting)
20. [Mô hình dữ liệu và migrations](#data)
21. [Bảo mật, tính toàn vẹn và xử lý đồng thời](#security)
22. [Frontend, layouts và tương tác](#frontend)
23. [Tra cứu routes và endpoint](#routes)
24. [Kiểm thử, hiện trạng và hạn chế](#limitations)
25. [Tham chiếu phát triển và vận hành](#developer)

<a id="verification"></a>
## 1. Cách đọc và mức độ xác minh

Trong tài liệu, “đã triển khai” nghĩa là có route/điểm gọi và logic thực thi tương ứng được lần theo trong source, không đồng nghĩa với PASS runtime.

| Nhãn | Ý nghĩa |
|---|---|
| **Triển khai / code review** | Có đường thực thi trong phiên bản khảo sát; chưa chạy lại ở lượt tài liệu này |
| **Một phần** | Một phần luồng tồn tại nhưng còn thiếu adapter, dữ liệu hoặc thao tác hoàn tất |
| **Placeholder / dự kiến** | Có nhãn, trạng thái rỗng hoặc giao diện giới thiệu; chưa có nghiệp vụ hoạt động tương ứng |
| **Lịch sử kiểm thử** | Kết quả được báo cáo ở lần kiểm thử trước, có phiên bản và ngày riêng |
| **Chưa xác minh môi trường** | Cần database, trình duyệt, scheduler hoặc cấu hình triển khai thực tế để kết luận |
| **Bất nhất source** | Có bằng chứng từ mã hiện tại; tác động runtime chưa được tái hiện nếu không ghi khác |

Các phần chức năng 6–19 có mức xác minh mặc định là **triển khai / code review**, trừ nội dung ghi khác. Không có test nghiệp vụ mới được chạy trong nhiệm vụ này vì chúng có thể tạo session, cache, ảnh hoặc dữ liệu; yêu cầu hiện tại chỉ cho phép viết tài liệu. Các số PASS trong báo cáo cũ không được chuyển thành kết quả của ngày khảo sát này.

Tên route dạng `/courts` trong tài liệu là **route logic** của router. Helper `url()` tạo URL theo dạng `.../index.php?route=%2Fcourts`, rồi thêm query parameters. Không mặc định server đã cấu hình pretty URL hoặc API REST theo path parameters.

<a id="overview"></a>
## 2. Tổng quan và mô hình kinh doanh

STRYKE kết hợp hai lớp vận hành:

- **Khách hàng:** tìm cơ sở đang hoạt động, xem thông tin và bảng giá, xem lịch trống, chọn nhiều sân/khung giờ, kiểm tra giá và dịch vụ, tạo booking, chuyển khoản, gửi minh chứng, xem kết quả, lịch sử và hóa đơn.
- **Nội bộ chuỗi nhượng quyền:** quản trị công ty và hợp đồng, tổ chức cơ sở/nhân sự, quản lý sân, bảng giá, dịch vụ, tài khoản nhận tiền, xử lý booking và minh chứng, tra cứu khách trong phạm vi, xem doanh thu.

Khác một website đặt sân đơn lẻ, đối tượng sân và dịch vụ nằm dưới cơ sở; cơ sở nằm dưới công ty nhận nhượng quyền. Quyền đọc/ghi, doanh thu và lịch sử khách phải giữ ranh giới công ty/cơ sở ngay trong SQL và service, không chỉ theo menu đang hiển thị.

Hệ thống ghi nhận hợp đồng, phí nhượng quyền và tỷ lệ chia sẻ trong dữ liệu. Chưa có luồng tự thu phí nhượng quyền, tự tính công nợ bản quyền, khấu trừ tỷ lệ hợp đồng vào mỗi booking hoặc quyết toán liên công ty. Không được suy ra những chức năng này từ tên bảng hợp đồng.

### 2.1 Hoạt động trong và ngoài hệ thống

| Hoạt động | Nơi thực hiện và giới hạn |
|---|---|
| Cấu hình sân, giá, dịch vụ, tài khoản nhận tiền | Trong STRYKE, theo phạm vi quản lý |
| Chọn lịch, tính tiền, giữ chỗ, lưu minh chứng | Trong STRYKE |
| Chuyển tiền thật | Khách thực hiện bằng ứng dụng/ngân hàng bên ngoài |
| Tạo hình VietQR | STRYKE tạo URL QuickLink; ảnh do dịch vụ VietQR cung cấp, tải qua endpoint cùng origin |
| Xác minh tiền nhận | Nhân viên/quản lý kiểm tra rồi xác nhận; có hợp đồng tích hợp nguồn giao dịch nhưng chưa có adapter ngân hàng tự động hoạt động mặc định |
| Hóa đơn trong dự án | Chứng từ nội bộ, có màn hình xem/in; không phải tích hợp hóa đơn điện tử có cơ quan thuế xác thực |
| Chạy cleanup hết hạn mỗi phút | Cần scheduler của môi trường; có CLI nhưng không tự đăng ký/chạy định kỳ chỉ nhờ source |
| Cập nhật dữ liệu địa giới | Snapshot offline; không phải API vị trí thời gian thực |

<a id="domain"></a>
## 3. Domain và quan hệ giữa các module

```mermaid
flowchart TD
    ROOT[Quản trị tập đoàn] --> COMPANY[Công ty nhận nhượng quyền]
    COMPANY --> CONTRACT[Hợp đồng nhượng quyền]
    COMPANY --> FACILITY[Cơ sở thể thao]
    COMPANY --> EMPLOYEE[Nhân viên]
    FACILITY --> COURT[Sân]
    SPORT[Bộ môn] --> TYPE[Loại sân]
    TYPE --> COURT
    FACILITY --> RATE[Bảng giá theo loại sân]
    TYPE --> RATE
    FACILITY --> SERVICE[Dịch vụ và tồn vật lý]
    FACILITY --> BANK[Tài khoản nhận chuyển khoản]
    CUSTOMER[Khách hàng] --> BOOKING[Booking tại một cơ sở]
    BOOKING --> SLOT[Chi tiết sân và giờ chơi]
    COURT --> SLOT
    BOOKING --> EXTRA[Chi tiết dịch vụ snapshot]
    SERVICE --> EXTRA
    BOOKING --> PAYMENT[Thanh toán và minh chứng]
    BOOKING --> INVOICE[Hóa đơn]
    PAYMENT --> INVOICE
```

### 3.1 Các khái niệm cần phân biệt

| Khái niệm | Nghĩa trong STRYKE |
|---|---|
| Công ty nhận nhượng quyền | Chủ thể tổ chức cơ sở/nhân sự, có thông tin doanh nghiệp và hợp đồng |
| Cơ sở | Địa điểm kinh doanh, có giờ mở/đóng, địa chỉ, hình ảnh, sân, dịch vụ và tài khoản nhận tiền riêng |
| Bộ môn | Danh mục thể thao dùng chung; không phải một sân cụ thể |
| Loại sân | Thuộc một bộ môn; là chiều áp dụng bảng giá, không tự giới hạn tên “thường”/“VIP” |
| Sân | Tài nguyên vật lý tại một cơ sở, thuộc một loại sân; ID sân quyết định kiểm tra trùng lịch |
| Slot | Đơn vị lựa chọn 30 phút; chưa phải một bản ghi booking |
| Quote | Kết quả backend kiểm tra lịch/giá/dịch vụ tại thời điểm đọc; không khóa sân |
| Draft | Lựa chọn trong session, có token và fingerprint; chưa tạo `dat_san` |
| Hold | Booking `CHO_THANH_TOAN` đã ghi thành công, có deadline 6 phút |
| Minh chứng | Ảnh khách gửi, gắn với payment và booking; không phải bằng chứng hệ thống đã xác minh tiền |
| Snapshot | Tên, đơn vị, giá, số lượng, thành tiền được chốt khi tạo chi tiết booking; không được tính lại bằng giá catalog hiện tại |
| Tồn giữ | Lượng dịch vụ được suy ra từ chi tiết các booking đang giữ; không có bảng reservation riêng |
| Trạng thái hiệu lực | Giá trị đọc suy ra từ raw status, deadline và điều kiện bảo vệ; không tự ghi database từ GET |

Một booking hiện chứa nhiều sân/khung giờ nhưng chỉ **một cơ sở và một ngày chơi**. Một khách có thể có booking ở nhiều công ty, nhưng không trở thành “khách thuộc riêng công ty” qua bảng liên kết; quản lý khách nội bộ được suy ra từ lịch sử booking trong scope.

<a id="permissions"></a>
## 4. Vai trò, phạm vi và ma trận quyền

Nguồn: [routes](../routes/web.php), [RoleMiddleware](../app/middleware/RoleMiddleware.php), [AuthService](../app/services/AuthService.php), [FacilityScope](../app/services/FacilityScope.php), [BookingManagementService](../app/services/BookingManagementService.php), [EmployeeService](../app/services/EmployeeService.php).

### 4.1 Identity và phạm vi

| Vai trò thực tế | Trách nhiệm và phạm vi |
|---|---|
| `KHACH_HANG` | Hồ sơ của chính mình, draft session của mình, booking/payment/ảnh/hóa đơn của mình |
| `QUAN_TRI_TAP_DOAN` | Công ty/hợp đồng/danh mục toàn hệ thống; quản lý vận hành theo các route được cấp; không có “bypass mọi route” tự động |
| `QUAN_LY_CONG_TY` | Các cơ sở và dữ liệu liên quan của công ty trong hồ sơ nhân viên đang hoạt động |
| `QUAN_LY_CO_SO` | Cơ sở được gán trong hồ sơ nhân viên, đồng thời phải đúng công ty |
| `NHAN_VIEN` | Một cơ sở được phân công; đọc catalog vận hành, được xử lý booking/thanh toán theo route nội bộ hiện tại |
| Khách chưa đăng nhập | Xem công khai, chọn lịch và tạo/review draft session; không được tạo hold dưới danh tính giả |

Schema hiện chỉ có `nhan_vien.ma_co_so` nullable, **không có bảng phân công nhiều cơ sở**. Không mô tả nhân viên đa cơ sở như chức năng hiện có.

### 4.2 Ma trận thao tác

Ký hiệu: X = xem; QL = thêm/sửa/trạng thái trong scope; XL = xử lý nghiệp vụ; — = không có quyền theo routes hiện tại. Xóa chỉ có nơi ghi rõ.

| Chức năng | Khách công khai | KH | Tập đoàn | Công ty | Cơ sở | Nhân viên |
|---|---|---|---|---|---|---|
| Tìm cơ sở, chi tiết, lịch, giá | X | X | X | X | X | X |
| Draft xem trước | Có | Có | Không dùng luồng KH để xác nhận | Tương tự | Tương tự | Tương tự |
| Tạo hold, gửi minh chứng | — | Của mình | — | — | — | — |
| Lịch sử đặt sân khách | — | Của mình | — | — | — | — |
| Công ty/hợp đồng | — | — | QL, không xóa | X thông tin công ty/hợp đồng mình | — | — |
| Bộ môn/loại sân | — | — | QL và xóa có kiểm tra tham chiếu | — | — | — |
| Cơ sở | — | — | QL và xóa có kiểm tra | Thêm/sửa của mình | X/sửa cơ sở mình, không tạo | X |
| Đổi trạng thái cơ sở | — | — | Có | — | — | — |
| Sân | — | — | QL và xóa có kiểm tra | QL | QL | X |
| Bảng giá/dịch vụ | — | — | QL | QL | QL | X |
| Nhân viên | — | — | X/QL theo policy nhân sự | X/QL cấp dưới | X/QL nhân viên cơ sở | — |
| Cấp tài khoản nhân viên | — | — | Vai trò quản lý công ty | Quản lý cơ sở/nhân viên | Nhân viên | — |
| Quản lý khách hàng chỉ xem | — | — | **Không có route cho vai trò này** | X theo công ty | X theo cơ sở | X theo cơ sở |
| Quản lý booking và minh chứng | — | — | X/XL toàn hệ thống | X/XL công ty | X/XL cơ sở | X/XL cơ sở |
| Tài khoản ngân hàng cơ sở | — | — | X giám sát | QL | QL | X |
| Hóa đơn nội bộ | — | — | X/in | X/in | X/in | X/in |
| Hóa đơn khách | — | Của mình | — | — | — | — |
| Dashboard/doanh thu | — | — | Toàn hệ thống | Công ty | Cơ sở | Cơ sở |

Hai ngoại lệ đáng chú ý: quản trị tập đoàn không được mặc định thêm vào route quản lý khách hàng; nhân viên không chỉ “read-only toàn hệ thống” vì vẫn có quyền xác nhận/từ chối/đối soát booking theo `BookingManagementService`. Đây là policy source hiện tại, cần phê duyệt nghiệp vụ riêng nếu muốn thay đổi.

### 4.3 Quyền thao tác khác quyền nhìn thấy

Middleware kiểm tra vai trò, service/model kiểm tra scope từ identity; ID do client gửi chỉ là đối tượng cần tìm, không phải nguồn quyền. Các model thêm điều kiện công ty/cơ sở trong SQL; detail ngoài scope bị 403/404 tùy module. Ẩn nút trong view không thay thế kiểm tra backend.

Trong nhân sự, quản lý công ty có thể thấy người cấp cao trong cùng công ty nhưng không được sửa/cấp lại tài khoản cho cấp ngang hoặc cao hơn. Quản lý cơ sở chỉ được quản lý tài khoản vai trò nhân viên. Chức danh `chuc_vu` là văn bản, không phải mã phân quyền; quyền đến từ `tai_khoan` → `vai_tro`.

<a id="architecture"></a>
## 5. Kiến trúc và luồng request

### 5.1 Stack và cấu trúc

PHP MVC tự xây dựng, MySQL/MariaDB với InnoDB, Composer PSR-4; không có framework MVC hoặc ORM bên ngoài. Dependency trực tiếp trong [composer.json](../composer.json) là `vlucas/phpdotenv`. HTML render phía server, JavaScript thuần tăng cường tương tác và AJAX, CSS theo module.

| Thư mục/thành phần | Trách nhiệm |
|---|---|
| `public/index.php` | Front controller, nạp môi trường, session, security headers và router |
| `core/` | Application, PDO, Router, Controller, View, Session, CSRF, HTTP exception |
| `routes/` | Danh sách route GET/POST và middleware vai trò |
| `app/controllers/` | HTTP input/output, điều hướng, chọn view, ánh xạ lỗi |
| `app/services/` | Validation, scope, transaction, chính sách nghiệp vụ và tích hợp |
| `app/models/` | Prepared SQL, truy vấn danh sách/chi tiết, writer có khóa và projection |
| `app/views/` | Layouts, trang công khai, khách và nội bộ, partials |
| `app/helpers/functions.php` | Escape, URL, hỗ trợ dữ liệu/form/ngữ cảnh điều hướng |
| `public/assets/` | CSS, JS, SVG và hình ảnh giao diện |
| `database/` | Schema cài mới và migration SQL nâng cấp |
| `resources/address/` | Dữ liệu địa giới offline và thông tin nguồn/license |
| `bin/` | CLI xử lý hết hạn booking |
| `scripts/` | Công cụ local như tạo tài khoản quản trị có điều kiện |
| `storage/` | Ảnh biên lai private, cache/log/session/profile test tùy công cụ |
| `tests/`, `reports/`, `docs/` | Test, bằng chứng lịch sử và tài liệu chuyên đề |

```mermaid
sequenceDiagram
    participant B as Trình duyệt
    participant F as public/index.php
    participant R as Router
    participant A as Middleware / Auth
    participant C as Controller
    participant S as Service
    participant M as Model / PDO
    participant V as View / Layout
    B->>F: GET hoặc POST route logic
    F->>R: dispatch(method, route)
    opt POST
        R->>R: Kiểm tra CSRF
    end
    R->>A: Xác thực và vai trò nếu route yêu cầu
    A-->>R: Identity hợp lệ hoặc 303 / 403
    R->>C: Gọi action
    C->>S: Input đã chuẩn hóa + identity server
    S->>M: Query / transaction / khóa theo nghiệp vụ
    M-->>S: Dữ liệu hoặc lỗi
    S-->>C: Kết quả hoặc ValidationException / HttpException
    C->>V: Render template hoặc trả JSON/ảnh/redirect
    V-->>B: HTML đã escape, assets ngoài
```

### 5.2 Những ranh giới triển khai

- Router là bảng đường dẫn cố định, không tự động suy tên controller từ URL; không có dynamic path parameter framework. Sai route trả 404; sai method trả 405 với `Allow`.
- Tất cả POST qua router đều kiểm tra CSRF **trước middleware**. Route không có middleware không có nghĩa bỏ CSRF hoặc bỏ kiểm tra quyền bên trong controller.
- `Application` giữ PDO/AuthService dùng chung trong request. PDO dùng `utf8mb4`, exceptions, fetch associative và native prepares. PHP dùng HCM, SQL session đặt `+07:00`.
- PDO khởi tạo theo nhu cầu trong Application, nhưng một số controller được dựng ngay khi nạp routes và lấy PDO trong constructor. Vì vậy không bảo đảm trang công khai chạy độc lập khi database không kết nối được.
- View nhận tên template từ controller, `extract(..., EXTR_SKIP)` rồi render layout. Không lấy đường dẫn template tùy ý từ request.
- `HttpException` được render theo mã HTTP; lỗi không dự kiến trả 500 chung, log giới hạn thông tin. Không hiển thị stack trace hoặc câu SQL chứa dữ liệu cho người dùng.
- Service là chủ thể transaction, nhưng một số model writer (đặc biệt expire) có hỗ trợ transaction riêng khi chưa có caller transaction. Không tự lồng transaction MySQL khi mở rộng luồng.

### 5.3 Layout thực tế

[View.php](../core/View.php) chọn admin cho template nội bộ theo vai trò, `courts.php` cho `courts/*`, auth cho login/register, main cho các trang còn lại theo điều kiện trong source.

| Trang | Template chính | Layout |
|---|---|---|
| Trang chủ | `home` | `main` |
| Tìm cơ sở, drawer | `courts/index` | `courts` |
| Lịch sử đặt sân | `courts/history` | `courts` |
| Lịch trống/bảng giá | `courts/schedule`, `courts/prices` | `courts` |
| Chi tiết/chờ/kết quả booking | `courts/booking-details`, `courts/booking-wait`, `courts/payment-result` | `courts`, có nhánh cấu hình header riêng |
| Đăng nhập/đăng ký | `auth/login`, `auth/register` | `auth` |
| Nội bộ | Các template admin/company/facility/staff tương ứng | `admin` khi phù hợp điều kiện role/template |

Không được áp dụng header hay animation của main cho mọi trang chỉ vì chúng đều công khai. Chi tiết về transition ở [frontend](#frontend).

<a id="identity"></a>
## 6. Tài khoản, xác thực và hồ sơ

Nguồn: [AuthController](../app/controllers/AuthController.php), [AuthService](../app/services/AuthService.php), [RegistrationService](../app/services/RegistrationService.php), [AccountService](../app/services/AccountService.php), [Session](../core/Session.php), [AccountController](../app/controllers/AccountController.php).

### 6.1 Đăng ký khách hàng

1. Khách mở GET `/register`; POST gửi tên, điện thoại, email tùy chọn, username, mật khẩu và xác nhận, CSRF.
2. RegistrationService chỉ cho tạo vai trò `KHACH_HANG`; không nhận vai trò admin từ form.
3. Validate họ tên UTF-8 không ký tự điều khiển, bắt buộc, tối đa 150 ký tự; điện thoại đúng 10 số bắt đầu 0; email tùy chọn hợp lệ, tối đa 150 byte.
4. Username 6–15 ký tự ASCII chữ/số/`._-`; mật khẩu mới 8–16 ký tự, có hoa, thường, số, dấu/ký hiệu; không chứa ký tự điều khiển và phải khớp xác nhận.
5. Transaction tạo `tai_khoan` và `khach_hang`. AccountService kiểm tra username, hash bằng `password_hash(PASSWORD_DEFAULT)` và xử lý xung đột unique khi ghi.
6. Thành công quay về đăng nhập, không tự nhận quyền cao hơn. Validation lỗi giữ các trường an toàn, không đưa mật khẩu vào HTML.

Phone/email khách không có UNIQUE trong schema; không khẳng định hệ thống chống mọi hồ sơ trùng số điện thoại/email. Username mới là ràng buộc đăng nhập duy nhất.

### 6.2 Đăng nhập, session và tài khoản không còn hiệu lực

AuthService tìm identity và `password_verify()`. Có dummy hash khi tài khoản không tìm thấy; input đăng nhập giới hạn byte và loại NUL. LoginThrottle đếm theo IP, tối đa 20 lần trong 600 giây, có file lock; không mặc định tin `X-Forwarded-For`. Giới hạn này gồm các lần đăng nhập thành công, không phải chỉ sai mật khẩu.

Identity được đọc lại từ database trong request sau, thay vì tin hoàn toàn role/scope cũ trong session:

- Tài khoản phải `HOAT_DONG`.
- Khách phải có hồ sơ khách `HOAT_DONG`.
- Vai trò nội bộ không phải ROOT phải có nhân viên `DANG_LAM`, công ty hoạt động; quản lý cơ sở/nhân viên cần cơ sở hoạt động đúng công ty.
- ROOT không bắt buộc hồ sơ nhân viên.
- Khi identity mất hiệu lực, session đăng nhập bị xóa.

Session dùng cookie `sports_session`, strict mode, cookie-only, HttpOnly, SameSite=Lax và Secure khi HTTPS. Regenerate ID khi xác thực/thay đổi mật khẩu; idle timeout 1.800 giây, thời hạn tuyệt đối 28.800 giây. POST `/logout` kết thúc session. Không có reset mật khẩu qua email, MFA hoặc remember-me hoàn chỉnh trong routes hiện tại.

### 6.3 Điều hướng sau xác thực

Luồng lịch sử dùng intended path nội bộ theo allowlist **chỉ `/booking/history`**; không phải return URL tự do. GET lịch sử chưa đăng nhập ghi đích rồi chuyển login. Chuyển sang register, validation thất bại, đăng ký thành công và thử login lại không tiêu thụ đích. Chỉ sau login thành công mới dùng và xóa đích một lần.

Checkout dùng `booking_return` và draft riêng; ưu tiên quay lại booking phù hợp owner/session, còn hạn draft. Không thay toàn bộ redirect sau login thành lịch sử. Khi không có đích đặc biệt, role home vẫn là ROOT `/admin`, CT `/company`, CS `/facility`, NV `/staff`, KH `/`.

### 6.4 Hồ sơ và đổi mật khẩu

- GET `/account` và `/account/settings` cần đăng nhập. Chỉ KH được POST cập nhật hồ sơ: tên, điện thoại, email, ngày sinh không tương lai, giới tính `NAM/NU/KHAC` hoặc rỗng. Account ID lấy từ session.
- POST `/account/password` cho người đang đăng nhập: xác minh mật khẩu hiện tại, policy mật khẩu mới, không trùng mật khẩu cũ. Conditional update theo hash cũ tránh ghi đè thay đổi đồng thời; rotate session sau thành công.
- Nhân viên không được dùng form hồ sơ KH để đổi công ty/cơ sở/vai trò. Tài khoản đang khóa không được tự kích hoạt qua profile.

<a id="organization"></a>
## 7. Nhượng quyền, công ty và tổ chức vận hành

Nguồn: [CompanyController](../app/controllers/CompanyController.php), [CompanyService](../app/services/CompanyService.php), [CongTyNhuongQuyen](../app/models/CongTyNhuongQuyen.php), [ContractService](../app/services/ContractService.php), [HopDongNhuongQuyen](../app/models/HopDongNhuongQuyen.php).

### 7.1 Công ty

ROOT có danh sách/tìm kiếm/lọc/phân trang, form thêm, form sửa và đổi `HOAT_DONG/NGUNG_HOAT_DONG`. Không có route xóa vật lý hoặc trang show công ty riêng; thông tin xem nằm ở danh sách/form và trang công ty của quản lý.

Tên và địa chỉ bắt buộc; các giới hạn chính: tên 200, địa chỉ 255, mã số thuế 30, đại diện 150, phone 20, email 150. Email kiểm tra định dạng; ngày kiểm tra định dạng. Không tự áp quy tắc số điện thoại khách 10 chữ số sang công ty.

Mã số thuế nullable có UNIQUE. Service chuyển lỗi SQL 1062 phù hợp sang validation tạo/sửa, không để lỗi trùng MST thành 500. Tên công ty không UNIQUE; nhiều bản ghi trùng tên với MST khác/rỗng không bị schema cấm.

Form tạo có token ngẫu nhiên trong session; controller giữ tối đa 20 yêu cầu/kết quả gần đây. Gửi lại cùng form đã thành công trả redirect tới kết quả thay vì INSERT thêm. Token không hợp lệ trả lỗi 422. Cơ chế này chống replay cùng session/form, **không phải idempotency database bền vững như booking**, không bảo đảm chống tạo trùng giữa hai session hoặc sự cố sau commit trước khi lưu kết quả session.

Ngừng công ty làm identity nhân viên phụ thuộc công ty không hợp lệ và cơ sở không còn công khai/được booking mới. Không mô tả thao tác này như tự hủy mọi booking cũ, tự hoàn tiền hoặc tự kết thúc hợp đồng.

### 7.2 Hợp đồng

ROOT thêm/sửa/đổi trạng thái hợp đồng có số hợp đồng duy nhất, công ty tồn tại, ngày ký, thời gian hiệu lực, phí không âm, tỷ lệ 0–100. Kết thúc không trước bắt đầu. Danh sách có tìm kiếm/lọc/phân trang. Quản lý công ty xem thông tin và hợp đồng công ty mình qua `/company/profile`.

Không có yêu cầu code rằng công ty phải đang hoạt động mới được gắn hợp đồng; không có ràng buộc “mỗi công ty chỉ một hợp đồng”, không có kiểm tra mọi khoảng hợp đồng chồng nhau. Không có scheduler tự đổi `HIEU_LUC` sang `HET_HAN` theo ngày hoặc chặn booking dựa trên ngày hợp đồng. Ba trạng thái hợp đồng là `HIEU_LUC`, `HET_HAN`, `CHAM_DUT`, do thao tác quản lý hiện có; không đồng nghĩa trạng thái công ty.

### 7.3 Workflow đưa một đơn vị vào vận hành

1. ROOT tạo công ty; lưu thông tin và hợp đồng nếu có. Hợp đồng không tự sinh cơ sở, nhân viên hay tài khoản.
2. ROOT tạo nhân viên quản lý công ty và tài khoản bằng luồng nhân sự; không cấp quyền bằng cách nhập chức danh tùy ý.
3. ROOT/CT tạo cơ sở đúng công ty, nhập địa chỉ/giờ hoạt động và ảnh.
4. ROOT cấu hình bộ môn/loại sân dùng chung; ROOT/CT/CS tạo sân theo quyền, kiểm tra parent đang hoạt động.
5. ROOT/CT/CS khai báo các bảng giá hợp lệ và dịch vụ của cơ sở; CT/CS chọn tài khoản nhận tiền hoạt động.
6. Phân công quản lý cơ sở/nhân viên, cấp tài khoản khi cần. Scope gắn với dữ liệu hồ sơ, không phải query string.
7. Cơ sở/công ty hoạt động mới hiện công khai. Muốn nhận booking phải có sân khả dụng và giá bao phủ slot. Thiếu tài khoản nhận tiền có thể làm bước hiển thị thanh toán chưa sẵn sàng dù hold đã tạo.

Kết quả là cấu hình vận hành, không phải giao dịch tài chính. Việc ký kết pháp lý, thu phí nhượng quyền và xác nhận tài khoản ngân hàng thực tế nằm ngoài tự động hóa đã triển khai.

<a id="employees"></a>
## 8. Nhân viên và cấp tài khoản

Nguồn: [EmployeeController](../app/controllers/EmployeeController.php), [EmployeeService](../app/services/EmployeeService.php), [NhanVien](../app/models/NhanVien.php), [AccountService](../app/services/AccountService.php), [views nhân viên](../app/views/admin/employees/index.php).

### 8.1 Danh sách và chi tiết

Danh sách có tìm kiếm/lọc/phân trang trong scope. Chi tiết chỉ đọc mã nhân viên, tên, liên hệ, công ty, cơ sở, chức danh, ngày vào làm/trạng thái, username và trạng thái đã/chưa cấp. Không truyền hash/token để hiển thị. Thao tác cho nghỉ/kích hoạt lại nằm ở form sửa/chi tiết theo điều kiện quyền; không cần API dữ liệu nhạy cảm riêng.

ROOT quản lý toàn bộ theo policy service; CT thấy nhân viên công ty nhưng chỉ quản lý người chưa có tài khoản hoặc vai trò CS/NV; CS chỉ quản lý người chưa có tài khoản hoặc NV trong cơ sở mình. Không được sửa peer CT/ROOT bằng thay ID.

### 8.2 Thêm/sửa/phân công

Thêm nhân viên tạo một hồ sơ, có thể cấp account cùng transaction; ROOT tạo quản lý công ty thì yêu cầu account. Cơ sở phải thuộc công ty và hoạt động khi phân công; ROOT tạo quản lý công ty không cần cơ sở. Tên, email, các độ dài và ngày được validate. Ngày vào làm/ngày sinh nhân viên không được diễn giải là có toàn bộ policy ngày của hồ sơ KH.

Sửa khóa bản ghi nhân viên và các parent cần thiết; kiểm tra quyền, quan hệ công ty–cơ sở, role được cấp và tình trạng active khi chuyển/khôi phục. Không tự đổi username/password của account đã tồn tại. Job title và role đăng nhập được lưu/kiểm tra riêng.

### 8.3 Cấp tài khoản bổ sung

1. Mở sửa người chưa có `ma_tai_khoan`; chọn Cấp tài khoản, nhập username/password/xác nhận và role theo quyền.
2. POST `.../employees/account` có CSRF; backend đọc nhân viên trong scope, không tin company/facility client.
3. Transaction khóa nhân viên; phải `DANG_LAM`, parent hoạt động và `ma_tai_khoan IS NULL`. Một account đang khóa vẫn là **đã có account**, không được cấp mới.
4. Gọi AccountService dùng policy/hash/unique username hiện có; gắn account bằng conditional update chỉ khi FK còn NULL.
5. Commit một account gắn đúng hồ sơ cũ; không INSERT nhân viên lần hai. Hai request cùng người được serialize qua row lock; request sau thấy đã cấp.

Validation hoặc unique failure rollback cả tạo account và liên kết; form hiển thị lỗi. Account mới đăng nhập còn phụ thuộc toàn bộ kiểm tra identity tại [mục 6](#identity).

### 8.4 Cho nghỉ và kích hoạt lại

Thao tác đổi `nhan_vien.trang_thai` giữa `DANG_LAM/DA_NGHI` trong scope. AuthService loại identity `DA_NGHI` ở request tiếp theo. **Không tự đổi `tai_khoan.trang_thai`**; kích hoạt lại nhân viên không mở khóa account `KHOA`. Không phải reset mật khẩu hay cấp account lần hai. Quyền và CSRF vẫn kiểm tra phía server, kể cả POST trực tiếp.

<a id="facilities"></a>
## 9. Danh mục, cơ sở, sân và hình ảnh

Nguồn: [BoMonService](../app/services/BoMonService.php), [LoaiSanService](../app/services/LoaiSanService.php), [CoSoService](../app/services/CoSoService.php), [SanService](../app/services/SanService.php), [FacilityScope](../app/services/FacilityScope.php).

### 9.1 Bộ môn và loại sân dùng chung

ROOT có danh sách/tìm kiếm/lọc, show, thêm/sửa, đổi trạng thái và xác nhận xóa. Tên bộ môn UNIQUE; tên loại sân UNIQUE trong một bộ môn.

- Tạo/kích hoạt loại sân yêu cầu bộ môn hoạt động.
- Ngừng bộ môn bị chặn nếu còn loại sân/sân/bảng giá hoạt động liên quan; ngừng loại sân bị chặn nếu còn sân/bảng giá hoạt động.
- Đổi bộ môn của loại sân đã được tham chiếu sân/bảng giá bị chặn để không đổi ý nghĩa dữ liệu đang dùng.
- Xóa vật lý bị chặn bởi tham chiếu; không cascade xóa booking/catalog.
- Validation xung đột và FK được phản hồi bằng lỗi nghiệp vụ; không được coi nút xóa có nghĩa luôn xóa được.

### 9.2 Cơ sở

ROOT tạo/sửa/trạng thái/xóa có điều kiện; CT tạo/sửa trong công ty; CS sửa cơ sở mình; NV xem. Chỉ ROOT đổi trạng thái cơ sở `HOAT_DONG/TAM_NGUNG`.

Các trường chính: tên, công ty, địa chỉ, giờ mở/đóng, phone/email, mô tả, tỉnh/phường, ảnh đại diện/logo. Giờ cùng ngày, đóng sau mở; không hỗ trợ mở xuyên nửa đêm. Giờ cơ sở không nhất thiết chia hết 30 phút, trong khi slot booking và khung giá có yêu cầu riêng.

`AdministrativeAddress` đọc snapshot [vietnam.json](../resources/address/vietnam.json), mã tỉnh/phường phải khớp quan hệ; tên địa giới lấy từ dataset. Thông tin legacy chưa có mã có nhánh bảo toàn khi không đổi. Nguồn/license ở [SOURCE.txt](../resources/address/SOURCE.txt), snapshot lấy ngày 23/10/2026 từ commit nguồn được ghi trong file. Không có API geolocation hoặc tọa độ bản đồ được suy ra.

**Guard trước thay đổi:**

- Không chuyển công ty cơ sở đã có sân, nhân viên, bảng giá, booking hoặc dịch vụ liên quan.
- Ngừng cơ sở phải vượt qua các kiểm tra tài nguyên đang hoạt động và booking tương lai còn hiệu lực; không tự đóng hết tài nguyên con.
- Thay giờ mở/đóng không được cắt bảng giá đang áp dụng hoặc booking tương lai chưa kết thúc còn hiệu lực.
- Booking `CHO_XAC_NHAN` tiếp tục được bảo vệ dù deadline cũ qua; `CHO_THANH_TOAN` chỉ được bảo vệ khi còn hạn; `DA_XAC_NHAN` giữ cách xử lý hiện tại. Không đổi trạng thái booking trong guard.
- Xóa chỉ ROOT và chỉ khi không còn tham chiếu; không dùng xóa cơ sở để giải phóng booking.

### 9.3 Sân

Sân có tên duy nhất trong cơ sở, loại sân, vị trí/mô tả và trạng thái `HOAT_DONG/BAO_TRI/TAM_NGUNG`. ROOT/CT/CS ghi theo scope, NV chỉ xem; chỉ ROOT xóa vật lý nếu chưa có chi tiết đặt sân.

Service khóa các parent và sân, kiểm tra type/sport/facility/company phù hợp. Không chuyển cơ sở/loại sân của sân đã có chi tiết booking. Tạm ngừng/bảo trì bị chặn khi ảnh hưởng booking tương lai chờ xác nhận, đã xác nhận hoặc pending còn hạn. Booking hủy/hết hạn không được chặn sai thao tác; `HOAN_THANH` không được tự thêm vào mọi guard quản lý chỉ vì lịch trống vẫn coi nó là booked trong thời gian liên quan.

### 9.4 Upload ảnh cơ sở

[FacilityImage](../app/services/FacilityImage.php) kiểm tra upload thật, MIME/nội dung JPG/PNG/WebP, tối đa 3 MB, mỗi chiều tối đa 6.000 px và tổng tối đa 20 triệu pixel. Lưu tên ngẫu nhiên trong `public/uploads/co-so/`; ảnh cơ sở là nội dung công khai, khác biên lai private.

Transaction thất bại dọn ảnh mới do request tạo; chỉ sau commit mới dọn ảnh cũ được thay. Logo và cover là hai trường riêng. Không có bảng gallery nhiều ảnh hoặc quản lý album đầy đủ chỉ từ việc view có tab Hình ảnh.

<a id="pricing"></a>
## 10. Bảng giá và công khai giá sân

Nguồn: [BangGiaService](../app/services/BangGiaService.php), [BangGia](../app/models/BangGia.php), [BookingPricingService](../app/services/BookingPricingService.php), [CourtPriceList](../app/services/CourtPriceList.php).

### 10.1 Phạm vi áp dụng và quản lý

Bảng giá áp dụng theo **cơ sở + loại sân + loại ngày + khung giờ + khoảng ngày hiệu lực**. Không có FK sân cụ thể trong `bang_gia`. Bộ môn suy từ loại sân; hai loại sân cùng bộ môn có thể khác giá.

ROOT/CT/CS có danh sách/tìm kiếm/lọc, show, thêm/sửa, đổi `DANG_AP_DUNG/NGUNG`; NV chỉ xem. Không có delete bảng giá trong route hiện tại.

Hai loại ngày được lưu là `NGAY_THUONG` (T2–T6) và `CUOI_TUAN` (T7–CN). Khung giờ cùng ngày, bắt đầu/kết thúc ở phút 00 hoặc 30, giây 00. Giá quản trị phải dương, tối đa theo DECIMAL(12,2), tối đa hai số lẻ; không nhận ký hiệu khoa học hoặc chuỗi phân cách hàng nghìn làm số nội bộ. Ngày kết thúc có thể NULL, nếu có phải từ ngày bắt đầu trở đi; hai đầu ngày hiệu lực đều được xét.

### 10.2 Chống chồng lấn

Khi tạo/sửa/kích hoạt, service kiểm tra parent hoạt động, type đúng scope, khung giá nằm trong giờ cơ sở. Nó khóa parent theo thứ tự nhất quán trước kiểm tra giao nhau, kể cả chưa có dòng giá nào để khóa.

Hai giá xung đột khi cùng cơ sở/type/day category, khoảng giờ giao nhau và ngày hiệu lực có ít nhất một ngày thực tế thuộc day category đó. Service không chỉ nhìn giao khoảng ngày trừu tượng: có bước xác định có ngày thường/cuối tuần trong phần giao. Giá tiếp giáp giờ không bị coi là giao nhau.

Không có quy tắc ưu tiên “bản mới nhất thắng” hoặc “VIP override” trong tính booking. Một slot phải có **đúng một** giá bao phủ; thiếu hoặc nhiều giá đều báo lỗi để quản trị sửa, không tự chọn tùy ý.

### 10.3 Tính tiền khi booking

BookingPricingService chuyển tiền DECIMAL sang số nguyên cents (1/100 đồng) để tránh dùng float cho phép cộng/nhân cốt lõi. Nó tìm giá cho từng slot 30 phút, gộp các slot liên tiếp cùng sân và cùng đơn giá thành dòng, tính thành tiền theo số phút và làm tròn half-up tới 0,01 đồng trên từng nhóm; tổng sân bằng tổng các dòng.

Ví dụ **minh họa quy tắc, không phải giá hệ thống**: đơn giá 50.000 đ/giờ, 30 phút thành 25.000 đ. Nếu chuyển sang khung giá khác, phải tách dòng tính tiền dù lịch chơi liên tục. Tổng thời gian cộng tất cả sân, không chỉ khoảng từ giờ sớm nhất tới muộn nhất.

Backend quote/fingerprint được tính lại khi xác nhận; frontend không quyết định giá cuối. Sau commit, thay bảng giá không sửa đơn giá/thành tiền snapshot booking cũ.

### 10.4 Bảng giá công khai và tab Dịch vụ

`/courts/prices?id=...` hiển thị các bộ môn có sân đang hoạt động ở cơ sở, nhóm loại sân trong cùng bộ môn. View có bốn cột Loại sân / Thứ / Khung giờ / Giá sân và `rowspan` cho nhóm loại sân/ngày liên tiếp. Không tạo một bảng riêng cho mọi sân cùng type.

`CourtPriceList` chỉ gộp T2–T6 và T7–CN thành nhãn T2–CN khi **cùng scope, giờ bắt đầu/kết thúc, đơn giá và hai mốc hiệu lực**. Khác giá hoặc khác hiệu lực giữ riêng; cùng giá nhưng khác giờ không gộp thành một dòng. T2–CN là nhóm hiển thị, không thêm enum hoặc đổi logic tính tiền.

Tab Dịch vụ cơ sở lấy cùng nguồn giá công khai theo ngày phù hợp, tổ chức bảng với cột giá theo phạm vi/type thực có. Loại không có giá có thể được loại khỏi bảng tab hoặc hiện trạng thái trống theo view trang; không bịa loại sân. Dữ liệu công khai lọc company/facility/court/type/sport đang hoạt động và giá đang áp dụng/đúng ngày. Không có dữ liệu hiển thị trạng thái trống, không hiểu là giá 0.

### 10.5 Workflow thay đổi biểu giá

Quản lý chọn cơ sở/type/ngày và hiệu lực → service validate/khóa/check overlap → lưu hoặc trả lỗi → trang công khai đọc giá theo thời điểm → draft mới được quote theo giá hiện tại → draft đang mở phải re-review nếu fingerprint thay đổi → booking đã tạo giữ snapshot. Không sửa tiền booking cũ để “đồng bộ giá mới”.

<a id="inventory"></a>
## 11. Dịch vụ và tồn kho

Nguồn: [DichVuService](../app/services/DichVuService.php), [DichVu](../app/models/DichVu.php), [BookingService](../app/services/BookingService.php), [BookingInventoryService](../app/services/BookingInventoryService.php).

### 11.1 Catalog dịch vụ

Dịch vụ thuộc một cơ sở; tên duy nhất trong cơ sở; có đơn vị, đơn giá, tồn vật lý tùy chọn, mô tả, trạng thái `DANG_CUNG_CAP/NGUNG`. Nhóm thực tế là enum `CHO_THUE`, `DO_UONG`, `HUAN_LUYEN`, `KHAC`, không có bảng danh mục dịch vụ riêng.

ROOT/CT/CS thêm/sửa/đổi trạng thái trong scope; NV xem. Danh sách có lọc/tìm kiếm/phân trang; không có route xóa vật lý. Giá không âm, tồn nếu theo dõi phải là số nguyên không âm; `NULL` nghĩa không theo dõi tồn, không phải hết hàng.

Sửa dùng version hash trên dữ liệu để phát hiện form cũ và trả 409 thay vì ghi đè. Không chuyển cơ sở khi đã có chi tiết đặt dịch vụ. Đổi đơn vị/loại có guard đối với booking chưa kết thúc; không được giảm tồn xuống thấp hơn lượng đang giữ hoặc đổi cơ chế theo dõi trong lúc còn giữ. Model `references()` phân biệt total và unfinished theo raw status; raw pending quá hạn chưa cleanup có thể còn bị guard bảo thủ xem là unfinished.

### 11.2 Tồn vật lý, đang giữ và khả dụng

Với dịch vụ có theo dõi tồn:

`khả dụng = tồn vật lý - tổng số lượng ở booking CHO_XAC_NHAN - tổng số lượng ở booking CHO_THANH_TOAN còn hạn`

Không có bảng giữ tồn hoặc trường trừ tồn tạm riêng. Hold booking cộng vào lượng giữ do truy vấn suy ra. Expire/hủy làm booking ra khỏi tập đang giữ, không cần tăng lại tồn vật lý vì trước đó chưa trừ chính thức.

| Sự kiện | Tồn vật lý | Lượng giữ |
|---|---|---|
| Mở modal, draft/review | Không đổi | Không đổi |
| Tạo booking pending | Không đổi | Tăng theo chi tiết booking |
| Gửi minh chứng hợp lệ | Không đổi | Tiếp tục giữ, không còn timeout 6 phút |
| Hết hạn/hủy trước xác nhận | Không đổi | Được giải phóng theo trạng thái |
| Xác nhận thanh toán | Trừ chính thức đúng một lần trong transaction | Booking rời tập giữ, tránh giữ và trừ hai lần |
| Reload/GET/đọc hóa đơn | Không đổi | Không có writer tồn |

### 11.3 Xác nhận và các giới hạn

`BookingInventoryService::deductForPayment()` chạy trong transaction caller đang giữ các khóa cần thiết. Nó đọc chi tiết snapshot, kiểm tra service/unit, tồn đủ, validate toàn bộ trước update và trừ có điều kiện. Idempotency nằm ở chuyển trạng thái booking/payment và transaction caller; không gọi hook này độc lập rồi giả định nó tự chống lặp.

Đơn giá, số lượng và thành tiền dịch vụ khi tạo booking được lưu snapshot. Dịch vụ của cơ sở khác, ngừng cung cấp, vượt tồn khả dụng hoặc số lượng không hợp lệ bị quote/confirm từ chối. Tại thời điểm xác nhận hold, service khóa các dịch vụ theo thứ tự ID để serialize tranh chấp.

Nhóm `CHO_THUE` vẫn đi qua cơ chế số lượng/deduct hiện tại, chưa có vòng đời trả đồ, cọc, nhập lại kho tự động. Không có hệ thống phiếu nhập/xuất, giá vốn hoặc sổ kho đầy đủ. Đơn chờ xác nhận có thể giữ tồn vô thời hạn theo policy hiện tại; xử lý tồn lâu do đơn treo là quyết định vận hành, không tự thêm timeout mới.

Tab Dịch vụ công khai chỉ hiển thị tên/nhóm/giá/đơn vị, không lộ tồn vật lý, đang giữ hay giá vốn.

<a id="discovery"></a>
## 12. Tìm cơ sở, drawer và lịch trống

Nguồn: [CourtBrowserController](../app/controllers/CourtBrowserController.php), [CourtBrowser](../app/models/CourtBrowser.php), [CourtScheduleService](../app/services/CourtScheduleService.php), [courts.js](../public/assets/js/courts.js), [courts-search.js](../public/assets/js/courts-search.js), [schedule.js](../public/assets/js/schedule.js).

### 12.1 Tìm kiếm và bộ lọc

GET `/courts` nhận từ khóa, tỉnh, phường/xã, bộ môn qua whitelist/validation. SQL tìm tên với LIKE đã escape wildcard và lọc cơ sở/công ty hoạt động. Bộ lọc nâng cao là dialog, phường/xã phụ thuộc tỉnh từ dataset offline.

Source hiện trả toàn bộ cơ sở khớp, **không có phân trang backend danh sách cơ sở**. JS tìm kiếm nhanh bỏ dấu chỉ lọc các card đã tải, không phải công cụ tìm toàn database hay thay thế bộ lọc server. Không suy cơ chế phân trang của các bảng admin sang trang này.

### 12.2 Chi tiết dạng drawer và các tab

Click liên kết chi tiết mở dialog drawer, fetch HTML cùng origin `/courts/panel?id=...`; có AbortController hủy request cũ khi đổi cơ sở. `history.replaceState()` giữ query tìm kiếm/lọc và thêm `facility`, không thêm một stack lịch sử mới cho từng mở/đóng. Đóng bỏ tham số facility, khôi phục focus không cuộn trang; danh sách phía sau không reload.

URL trực tiếp `/courts/show?id=...` được controller đưa về trải nghiệm danh sách với cơ sở mở sẵn; `/courts?facility=...` hỗ trợ refresh đúng drawer. Không có bảo đảm nút Back trình duyệt tự đóng từng drawer như một SPA dùng pushState/popstate.

| Tab | Nội dung đang triển khai |
|---|---|
| Thông tin | Tên, công ty nếu có, địa chỉ/giờ/liên hệ/mô tả từ dữ liệu |
| Dịch vụ | Bảng giá công khai và bảng dịch vụ nhóm theo enum thật |
| Hình ảnh | Dùng ảnh hiện có, chủ yếu cover; chưa có quản lý album nhiều ảnh |
| Điều khoản & quy định | Trạng thái thông báo khi chưa có dữ liệu; chưa có CMS chính sách riêng |
| Đánh giá | Trạng thái rỗng/giới thiệu; chưa có model/rating/gửi đánh giá hoạt động |

Tabs đổi panel tại chỗ, ARIA tab/tablist/tabpanel, roving tabindex, ArrowLeft/Right/Home/End và Space. Drawer/modal dựa trên native dialog, có đóng ngoài vùng và Escape mặc định. “Đặt lịch” đi tới lịch cơ sở qua lựa chọn đặt theo sân; đặt sự kiện là placeholder. Chú thích cũ “liên tiếp cùng sân” trong modal không giới hạn khả năng chọn nhiều sân ở lịch hiện tại.

### 12.3 Lịch và lựa chọn

Ngày được xử lý theo HCM, không cho quá khứ. Tạo slot 30 phút nằm trọn trong giờ hoạt động; slot bắt đầu bằng/nhỏ hơn thời điểm hiện tại không chọn được. Header có N+1 mốc biên cho N slot, kể cả giờ cuối; Fit/zoom/scroll/sticky cột sân là phần hiển thị, không thay đơn vị tính giá.

Trạng thái ô:

- `free`: tài nguyên hoạt động, chưa có booking chặn và chưa qua giờ.
- `held`: booking `CHO_XAC_NHAN` hoặc `CHO_THANH_TOAN` còn hạn giao slot.
- `booked`: booking `DA_XAC_NHAN` hoặc `HOAN_THANH` giao slot.
- `unavailable`: tài nguyên không hoạt động hoặc giờ đã qua; có thể ưu tiên trên trạng thái booking.

Giao khoảng dùng `start < other.end AND end > other.start`; hai khoảng tiếp giáp không trùng. `DA_HUY/HET_HAN` không giữ lịch. Không chỉ căn theo màu CSS hoặc chuỗi giờ HH:mm.

JS lưu Map theo sân/ngày/start/end; click toggle, nhiều sân, liên tiếp và rời nhau. Nhóm liên tiếp chỉ giúp đọc danh sách, không làm mất slot. Xóa lựa chọn bỏ tất cả; aria-pressed phản ánh trạng thái. Đổi ngày tải dữ liệu mới, không giữ nhầm key cũ.

### 12.4 Cập nhật lịch và tạm tính

GET `/courts/schedule?status=1&id=...&date=...` trả JSON cơ sở/ngày/now, các start/end và mảng trạng thái theo court, không trả danh tính khách hoặc chi tiết tài chính booking khác. Endpoint đặt no-store.

JS polling khoảng 5 giây sau mỗi vòng thành công, backoff lỗi tới 30 giây, timeout request 10 giây; dừng nền khi document hidden và kiểm tra lại khi online/pageshow. Độ tươi được giới hạn 15 giây; mất đồng bộ khóa Tiếp theo, không coi dữ liệu cũ là cam kết giữ sân. Đồng hồ dùng now server cộng performance elapsed, vẫn phải kiểm tra backend khi ghi.

POST `/booking/quote` có CSRF, debounce 250 ms và hủy/revision request; trả tạm tính backend. Chọn lịch mới không ghi booking. Người khác giữ slot trong lúc xem khiến các ô không còn hợp lệ bị bỏ chọn và quote lại, không tự thay sang sân khác.

<a id="booking"></a>
## 13. Booking: lựa chọn, báo giá, nháp và giữ sân

Nguồn chính: [BookingController](../app/controllers/BookingController.php), [BookingService](../app/services/BookingService.php), [Booking](../app/models/Booking.php), [BookingPricingService](../app/services/BookingPricingService.php), [booking-details.php](../app/views/courts/booking-details.php), [booking.js](../public/assets/js/booking.js).

### 13.1 Lựa chọn chuẩn hóa

`BookingService::selection()` nhận cơ sở/ngày và danh sách slot. Giới hạn 192 slot, cùng cơ sở/ngày; mỗi slot đúng 30 phút, end có thể là 24:00 khi hợp lệ. ID, ngày và giờ được validate; sắp xếp theo sân/giờ. Trùng key sân/start bị từ chối, không đếm thời gian hoặc tiền hai lần. Không nhận tên sân/bộ môn/giá client như nguồn thật.

`extras()` chuẩn hóa tối đa 50 service ID, số lượng nguyên trong giới hạn 0–999999; 0 được loại khỏi lựa chọn. Ghi chú trim UTF-8 tối đa 500 ký tự. Giới hạn số lượng này chưa chứng minh tồn đủ; quote/confirm còn phải kiểm tra tồn khả dụng.

### 13.2 Quote không phải hold

`quote()` thực hiện:

1. Đọc cơ sở/công ty hoạt động; validate ngày/giờ theo thời điểm server.
2. Kiểm tra các sân và từng slot khả dụng bằng lịch thực tế, không tin trạng thái từng ô gửi lên.
3. Xác định giá theo ngày, loại sân và khung giờ, tạo các dòng sân và tổng thời lượng.
4. Chỉ lấy dịch vụ hoạt động của đúng cơ sở, kiểm tra số lượng/tồn, tạo dòng giá dịch vụ.
5. Trả tổng tiền sân, dịch vụ, tổng tiền, offers và fingerprint SHA-256 của nội dung báo giá.

Quote không có transaction giữ chỗ kéo dài, không ghi `dat_san`, không giảm tồn. Người khác vẫn có thể đặt trong lúc khách xem. `POST /booking/quote` dùng ở lịch trả JSON tạm tính; `POST /booking/review` dùng ở chi tiết trả **HTML trang được render lại**, không phải JSON quote API. Không dùng chung parser sai định dạng giữa hai endpoint.

### 13.3 Draft session và đăng nhập giữa chừng

`POST /booking/start` nhận lựa chọn có CSRF, quote thành công rồi tạo token 64 ký tự hex trong session, tối đa 10 draft, thời hạn 2 giờ. Owner là KH hiện tại hoặc NULL khi khách chưa đăng nhập; người đăng nhập vai trò nội bộ không được giả làm KH. Redirect tới `/booking/details` mang token, không mang giá làm nguồn xác thực.

GET chi tiết kiểm tra token/session/owner/tuổi draft rồi quote lại và lưu fingerprint trong session. Đây có thể cập nhật **session**, không tạo booking/hold trong database. Draft đã gắn booking dẫn về luồng booking đó, không tự tạo đơn thứ hai.

Khách chưa đăng nhập vẫn xem chi tiết/chọn dịch vụ, nhưng cần login/register trước confirm. `booking_return` giữ bước quay lại draft; đăng nhập thành công phải kiểm tra owner và điều kiện còn hợp lệ. Draft còn trong session không bảo đảm slot vẫn trống khi quay lại; backend quote lại.

### 13.4 Dịch vụ tạm trong modal và dữ liệu đã áp dụng

JS tách `applied` (backend đã chấp nhận) với số lượng đang sửa trong modal:

- Mở modal nạp lại applied; tăng/giảm/nhập chỉ thay lựa chọn tạm và preview của modal, không thay tổng thanh toán bên ngoài.
- Nhấn Áp dụng mới POST review. Xóa một dịch vụ từ danh sách ngoài cũng POST review với candidate bỏ riêng dịch vụ đó.
- Response phải HTTP thành công và có các node/fingerprint cần thiết. Sau đó mới thay summary, dòng sân, offers, danh sách applied và giá backend.
- Đóng/Escape trước áp dụng hủy candidate; mở lại phản ánh applied.
- Request lỗi/timeout giữ giao diện đã chấp nhận trước đó, báo lỗi và khóa confirm khi chưa đồng bộ. Response có thể đã làm thay đổi draft server dù client không nhận được, nên không giả định “UI cũ = draft server cũ”. Phải review thành công lại.
- Busy flag và khóa control serialize cập nhật, không tạo request chồng nhau cho mỗi lần nhấn +/-.
- Ghi chú có debounce 300 ms để review; không được mất listener/node note khi thay `.booking-summary`.
- Quantity thay đổi có chủ đích không tạo cảnh báo đỏ thành công. JS so court quote và đơn giá service đang chọn để cảnh báo khi giá/thông tin nguồn thay đổi ngoài thao tác; lỗi tồn/khả dụng vẫn hiển thị.

Confirm chỉ gửi applied, note đã đồng bộ và fingerprint backend mới nhất. Tính preview trong modal không thay quyền quyết định tiền phía server.

### 13.5 Transaction tạo booking và idempotency

`POST /booking/confirm` chỉ KH; controller đối chiếu extras gửi lên với draft đã áp dụng và chuyển accepted fingerprint cho `BookingService::confirm()`.

```mermaid
sequenceDiagram
    participant K as Khách hàng
    participant D as Draft session
    participant B as BookingService
    participant DB as InnoDB
    participant P as PaymentService
    K->>D: Xác nhận applied + fingerprint + CSRF
    D->>B: Customer từ identity, request key, lựa chọn chuẩn hóa
    B->>DB: BEGIN READ COMMITTED, khóa customer/account
    B->>DB: Kiểm tra request key và owner/payload
    alt Đã xử lý cùng yêu cầu
        DB-->>B: Booking cũ, không tạo thêm
    else Yêu cầu mới
        B->>DB: Khóa parent/court/service theo thứ tự
        B->>DB: Kiểm tra lịch, giá, tồn và fingerprint lần cuối
        B->>DB: INSERT booking + chi tiết snapshot
        B->>DB: Ghi mốc server và deadline +6 phút
        B->>DB: COMMIT
    end
    B-->>D: Booking ID
    D->>P: Chuẩn bị payment trong transaction riêng
    P-->>K: Trang chờ, hoặc lỗi có thể retry payment
```

Các bước bảo vệ:

1. Khóa customer/account và xác minh hồ sơ active/số điện thoại từ dữ liệu server; không nhận `ma_khach_hang` của client làm authority.
2. `khoa_yeu_cau` 64 ký tự có UNIQUE ở database. Payload fingerprint gắn customer, lựa chọn chuẩn hóa và extras. Cùng key/cùng payload trả booking cũ; khác owner/payload trả 409.
3. Khóa company → facility → sport/type/courts → services, với ID được sắp xếp ở các tập nhiều đối tượng. Sau khóa, kiểm tra lại parent và quan hệ.
4. Re-quote trong transaction; chặn slot vừa bị người khác giữ, giá/stock vừa đổi. Accepted quote không khớp phải xem lại; không ghi tiền client.
5. INSERT parent và các chi tiết snapshot. Ghi thời điểm bắt đầu giữ từ database cùng deadline cộng 6 phút sau khi ghi chi tiết, trước commit; kiểm tra lần cuối giờ chơi còn tương lai.
6. Commit; không giữ transaction mở suốt thời hạn thanh toán.

Khóa hàng sân là điểm đồng bộ dù chưa có booking chi tiết trước đó; chỉ SELECT overlap rồi INSERT không đủ. Mọi writer mới vào cùng tài nguyên phải tuân thủ protocol khóa tương thích, nếu không tính an toàn của luồng hiện tại không tự mở rộng sang writer mới.

Idempotency trả đơn cũ ngay cả khi đơn đó đã hết hạn, không tự làm mới 6 phút. Muốn đặt lại phải có yêu cầu/draft hợp lệ mới; không tái dùng key như cơ chế khôi phục đơn.

### 13.6 Chuẩn bị payment, quay lại và hủy

Sau commit booking, controller gọi PaymentService tạo/reuse payment ở transaction riêng. Nếu bước này lỗi, hold vẫn tồn tại và có POST retry `/booking/payment`; không tạo booking lần hai, không reset deadline. Chọn tài khoản nhận tiền và tạo QR không giữ một transaction liên tục giữa hai trang.

GET wait/result dùng `BookingService::inspect()` đọc owned booking và trạng thái hiệu lực; không tự phục hồi hoặc expire database từ GET. `owned()/visit()` có logic lazy expiry ghi dữ liệu, chỉ dùng đúng đường ghi/POST hoặc job tương ứng; không thay inspect bằng visit để “sửa trạng thái lúc đọc”.

`POST /booking/cancel` chỉ hủy chủ động khi có action hủy phù hợp; rời trang/back không mặc nhiên `DA_HUY`. Pending quá deadline có thể được xử lý hết hạn qua writer. `CHO_XAC_NHAN` không được hủy như hold pending bằng cách chỉ nhấn Back; xử lý thuộc nghiệp vụ nội bộ.

<a id="payment"></a>
## 14. Thanh toán, VietQR, minh chứng và xác minh

Nguồn: [PaymentController](../app/controllers/PaymentController.php), [PaymentService](../app/services/PaymentService.php), [BookingReceiptService](../app/services/BookingReceiptService.php), [BookingManagementService](../app/services/BookingManagementService.php), [PaymentVerificationService](../app/services/PaymentVerificationService.php).

### 14.1 Tài khoản nhận tiền của cơ sở

[BankController](../app/controllers/BankController.php), [TaiKhoanNganHang](../app/models/TaiKhoanNganHang.php) và [VietQRService](../app/services/VietQRService.php) cung cấp danh sách, thêm/sửa, đặt mặc định, ngừng/kích hoạt. Chỉ CT/CS được ghi trong scope; ROOT giám sát, NV đọc.

Thông tin gồm ngân hàng/BIN, số tài khoản, chủ tài khoản, mặc định, trạng thái. Validate ngân hàng theo danh sách hỗ trợ, account chữ/số 6–30, chủ tài khoản giới hạn 150. Không có bước xác minh thật quyền sở hữu số tài khoản với ngân hàng.

Khóa cơ sở serialize thao tác đặt mặc định; clear cờ khác trước đặt cờ mới. Tài khoản ngừng không được đặt mặc định; tài khoản mặc định phải chọn tài khoản khác trước khi ngừng. Nếu không có cờ mặc định, truy vấn chọn tài khoản active theo thứ tự ưu tiên; schema không có unique có điều kiện bảo đảm “chỉ một default active”. Payment chưa lưu đầy đủ snapshot thông tin tài khoản nhận, nên đổi tài khoản lúc đơn đang xử lý là rủi ro vận hành cần xem xét.

### 14.2 Tạo payment và VietQR

PaymentService khóa booking rồi payment, chỉ tạo với booking đủ điều kiện pending/live. `thanh_toan.ma_dat_san` UNIQUE bảo đảm một payment/booking; mã tham chiếu UNIQUE. Pending cũ được reuse; các trạng thái terminal/review/đối soát không được tùy ý tạo lại payment.

Số tiền lấy từ tổng booking, phương thức hiện có chỉ `CHUYEN_KHOAN`. Mã tham chiếu do backend sinh; không dùng mã người dùng nhập để đổi owner/giá. Tạo payment không đồng nghĩa đã có tiền hoặc invoice.

VietQRService lấy danh mục ngân hàng từ nguồn VietQR, cache 24 giờ, dùng cache cũ/danh sách fallback khi lỗi. QuickLink dùng host `img.vietqr.io`, template compact2, đúng BIN/account/amount/reference. HTTP tạo ảnh có timeout/TLS verification; có cache ảnh theo URL. **Amount truyền cho QR được làm tròn đồng nguyên**, trong khi DECIMAL có hai chữ số lẻ; trường hợp giá tạo tổng lẻ cần được đánh giá trước khi coi QR bảo toàn mọi giá trị 0,01 đồng.

GET `/payment/qr` là proxy cùng origin có kiểm tra KH owner, booking/payment pending và còn hạn; tùy download trả attachment, MIME ảnh và nhị phân. Không làm mới booking/deadline. QR đang thấy trên trang không chứng minh endpoint download còn đủ quyền/hạn tại thời điểm bấm; lỗi session/deadline/nguồn ảnh có đường xử lý riêng. Tải ảnh không gọi xác nhận chuyển tiền.

### 14.3 Upload minh chứng và nguồn ảnh thực tế

Upload `bien_lai` tại POST `/booking/receipt` có CSRF và KH owner. [ReceiptImage](../app/services/ReceiptImage.php) kiểm tra upload thật, tối đa 5 MB, JPG/PNG/WebP bằng MIME/nội dung, mỗi chiều tối đa 12.000 px, tối đa 16 triệu pixel. Không cho SVG/HTML hoặc dùng đuôi file làm bằng chứng MIME.

Ảnh mới lưu private dưới `storage/receipts/`, tên ngẫu nhiên gắn booking ID; quyền thư mục/file được giới hạn khi môi trường hỗ trợ. Metadata chuẩn ở `thanh_toan.anh_minh_chung` và `minh_chung_gui_luc`, liên kết bằng `thanh_toan.ma_dat_san`. Có hỗ trợ dữ liệu legacy trong `thanh_toan.ghi_chu` bằng tag `[BIEN_LAI:...]` và `[BIEN_LAI_GUI_LUC:...]`; không phải `dat_san.anh_minh_chung`.

`info()` ưu tiên trường chuẩn, fallback tag, kiểm tra đường dẫn/file hợp lệ và booking ID; không quét thư mục để đoán ảnh mồ côi. Ảnh legacy dưới `uploads/receipts` chỉ đọc qua cơ chế được kiểm soát, có `.htaccess` deny truy cập trực tiếp. Ảnh mới không tạo public URL.

Transaction upload:

1. Khóa booking và payment; kiểm tra owner và trạng thái raw.
2. Booking phải pending/live, payment đủ điều kiện. Nếu review đã có minh chứng hợp lệ, request lặp là no-op; không thay ảnh âm thầm.
3. Lưu ảnh/metadata, kiểm tra deadline bằng thời gian DB một lần nữa trong conditional update booking.
4. Chuyển booking sang `CHO_XAC_NHAN`, **giữ payment raw `CHO_THANH_TOAN`**, commit.
5. Lỗi transaction dọn file mới do chính request tạo; không xóa biên lai thật của đơn khác.

Đây là điểm chốt chống race với expiry: cùng khóa booking/payment và trạng thái/deadline được kiểm tra lại sau I/O. Nếu expiry thắng hoặc đã đến deadline, không khôi phục booking; upload phải rollback. Nếu upload hợp lệ thắng, job sau thấy review và không hết hạn.

### 14.4 Kết quả sau gửi ảnh

Upload commit thành công redirect 303 tới `/booking/result`; cùng action `waiting()` chọn `courts/payment-result` khi review có minh chứng hoặc confirmed đã thanh toán. Refresh đọc lại server, không dựa vào cờ local “success”. Trang kết quả phân biệt “tiếp nhận minh chứng, chờ xác minh” với “đã xác nhận thanh toán”. Lỗi upload quay về wait với lỗi; không render thành công bằng JS giả.

Không giữ banner đếm ngược `00:00` như điều kiện nghiệp vụ cho review. Countdown chỉ hỗ trợ giai đoạn pending; upload thành công không ghi `THANH_CONG`, không trừ tồn, không tạo invoice.

### 14.5 Quyền xem ảnh và chống dùng phiên bản cũ

GET `/booking/receipt` cho owner KH hoặc nội bộ trong scope, cùng xác thực role backend. Lịch sử có endpoint riêng kiểm tra KH ownership. Response ảnh private/no-store, không trả đường dẫn file tùy ý từ query.

Thông tin ảnh có version hash từ path + thời điểm gửi; admin confirm phải gửi đúng version đã xem và xác nhận đã kiểm tra chuyển khoản. Đổi/khác phiên bản không được phê duyệt nhầm. UI là trợ giúp; quyền, scope và trạng thái vẫn kiểm tra lại trong transaction.

### 14.6 Nhân viên xác nhận và tác động nguyên tử

Các vai trò nội bộ được route cấp quyền xử lý; dữ liệu vẫn giới hạn scope. `confirmReceiptPayment()` là đường xác nhận thủ công minh chứng. Ngoài ra có `confirmReconciledPayment()` cho payment cần đối soát, và hợp đồng xác minh từ nguồn giao dịch cho tích hợp tương lai.

`finalizeBookingAndPayment()` thực hiện trong transaction READ COMMITTED:

1. Đọc/kiểm scope; khóa company/facility/sport/type/court/service và booking/payment theo protocol hiện tại.
2. `lockPayable(..., allowReceiptReview)` chỉ cho pending còn hạn hoặc review có minh chứng và mốc hold hợp lệ. Không tạm sửa trạng thái/đẩy deadline để đi qua guard.
3. Kiểm tra lại overlap sân với booking khác; review không mất chỗ chỉ vì deadline cũ qua.
4. Validate payment reference, tiền dự kiến/thực nhận đúng tổng, receipt version hoặc dữ liệu giao dịch ngân hàng theo mode, tính duy nhất mã giao dịch.
5. Trừ tồn dịch vụ qua hook trong cùng transaction.
6. Cập nhật payment `THANH_CONG`, ghi dữ liệu kiểm chứng phù hợp: thủ công là account xác nhận + thời gian + ảnh; mode giao dịch là mã giao dịch/thời gian/tiền thực nhận thật. Không sinh giao dịch ngân hàng giả.
7. Cập nhật booking `DA_XAC_NHAN`, nhân viên xử lý nếu có; gọi InvoiceService tạo/reuse hóa đơn đúng booking/payment.
8. Commit toàn bộ. Bất kỳ thất bại nào rollback trạng thái, tồn và invoice; không để “đã thanh toán nhưng thiếu hóa đơn vì commit từng phần”.

Lặp/duyệt đồng thời phải bị chặn hoặc trả kết quả đã xử lý theo kiểm tra trạng thái/unique; hook tồn không được chạy lại sau trạng thái đã chốt. Duyệt thủ công là lời xác nhận của người có quyền đã kiểm tra tiền bên ngoài; không có ngân hàng tự xác nhận chỉ vì ảnh trông hợp lệ.

### 14.7 Từ chối, hủy, đối soát và tiền đến muộn

`cancelBookingByAdmin()` yêu cầu scope/quyền/lý do; không được hủy tùy ý đơn completed/confirmed hoặc payment thành công. Hủy/từ chối theo đường hợp lệ dùng booking `DA_HUY`, payment `HUY`, không có enum `TU_CHOI`. Không tự xóa tiền thực nhận/ảnh; không tự chuyển khoản hoàn tiền. Service có trường hợp cho xử lý đơn expired rõ ràng; không diễn giải mọi expired là luôn cấm mọi thao tác nội bộ.

`markNeedsReconciliation()` ghi `CAN_DOI_SOAT`, số tiền thực nhận, giao dịch và lý do theo điều kiện; có thể tiếp nhận tiền tới khi booking đã hết hạn/hủy. Nó không tự khôi phục sân, xác nhận booking, trừ tồn hoặc lập invoice. Payment `HET_HAN` không làm mất khả năng ghi nhận tiền đến muộn vào đối soát.

Chỉ payment cần đối soát và booking vẫn đủ điều kiện mới đi qua `confirmReconciledPayment()`. Không tự hồi sinh `HET_HAN/DA_HUY` rồi đặt lại lịch cũ, vì sân có thể đã bán cho khách khác.

### 14.8 Tích hợp ngân hàng: hiện tại và điểm mở rộng

[BankTransactionSource](../app/services/BankTransactionSource.php) là interface; PaymentVerificationService kiểm tra dữ liệu credit, VND, reference, amount, thời điểm giao dịch, tài khoản nhận phù hợp. Không có adapter ngân hàng chạy mặc định, route webhook ngân hàng hoặc giao dịch thật được thực hiện trong khảo sát.

Tích hợp sau này phải cung cấp nguồn tin cậy, chống duplicate transaction và gọi cùng transaction finalize; không gọi update trạng thái/inventory/invoice rời rạc. Không dùng query parameter hoặc JS “đã chuyển khoản” làm bằng chứng thanh toán.

<a id="states"></a>
## 15. Vòng đời trạng thái, hết hạn và tác vụ nền

### 15.1 Raw state, nghiệp vụ và nhãn hiển thị

| Đối tượng | Giá trị lưu thực tế |
|---|---|
| Booking | `CHO_THANH_TOAN`, `CHO_XAC_NHAN`, `DA_XAC_NHAN`, `HOAN_THANH`, `HET_HAN`, `DA_HUY` |
| Payment | `CHO_THANH_TOAN`, `THANH_CONG`, `HET_HAN`, `HUY`, `CAN_DOI_SOAT` |
| Hóa đơn | `DA_LAP`, `HUY` |

Payment không có `CHO_XAC_NHAN`; “chờ xác nhận” của luồng minh chứng được biểu diễn bằng booking review và metadata ảnh, trong khi payment raw vẫn pending. Một số code tương thích có nhắc chuỗi payment review legacy, không phải bằng chứng enum mới được hỗ trợ.

```mermaid
stateDiagram-v2
    [*] --> CHO_THANH_TOAN: Confirm tạo booking + hold
    CHO_THANH_TOAN --> CHO_XAC_NHAN: Minh chứng hợp lệ lưu trước deadline
    CHO_THANH_TOAN --> HET_HAN: Quá hạn và không có protection
    CHO_THANH_TOAN --> DA_HUY: Hủy hợp lệ khi còn được hủy
    CHO_XAC_NHAN --> DA_XAC_NHAN: Nhân viên xác minh và transaction thành công
    CHO_THANH_TOAN --> DA_XAC_NHAN: Đường xác minh giao dịch hợp lệ nếu được tích hợp
    CHO_XAC_NHAN --> DA_HUY: Từ chối/hủy nội bộ hợp lệ
    note right of CHO_XAC_NHAN
        Không áp lại timeout 6 phút.
        Vẫn giữ lịch và tồn dịch vụ.
    end note
    note right of DA_XAC_NHAN
        HOAN_THANH có trong schema và read logic,
        chưa thấy route/job hoàn thành tự động.
    end note
```

Không vẽ mũi tên tự động `DA_XAC_NHAN → HOAN_THANH` như chức năng đã hoàn thành: khảo sát chưa tìm thấy writer/route hoàn tất tương ứng. Các dữ liệu HOAN_THANH sẵn có vẫn được đọc và xử lý theo quy tắc từng module.

### 15.2 Ma trận trạng thái kết hợp

| Sự kiện/điều kiện | Booking raw | Payment raw | Đọc hiệu lực và tác động |
|---|---|---|---|
| Mới tạo, trước deadline | Pending | Pending hoặc chưa tạo payment | Pending; giữ slot/tồn |
| Đúng/sau deadline, không protection | Pending trước job | Pending trước job | Cả hai hiển thị expired; không còn giữ theo pending deadline |
| Job chốt hết hạn thành công | `HET_HAN` | `HET_HAN` nếu payment vẫn pending | Ghi thật trong cùng transaction |
| Receipt hợp lệ trước hạn | `CHO_XAC_NHAN` | `CHO_THANH_TOAN` | Chờ xác minh; giữ lịch/tồn không theo deadline cũ |
| Review qua 1 ngày | `CHO_XAC_NHAN` | Pending | Không tự expired |
| Xác nhận hợp lệ | `DA_XAC_NHAN` | `THANH_CONG` | Trừ tồn một lần, invoice một lần, ghi nhận doanh thu nếu đủ điều kiện |
| Từ chối/hủy hợp lệ trước xác nhận | `DA_HUY` | `HUY` theo guard | Không giữ lịch/tồn; không tự hoàn tiền |
| Completed hiện có | `HOAN_THANH` | Theo dữ liệu đã chốt | Không áp timeout; không có tác vụ tự hoàn tất được chứng minh |
| Payment đã success bất thường với B pending | Giữ raw bởi protection | `THANH_CONG` | Không tự expiry/rollback tiền; cần kiểm tra thủ công |
| Payment CAN không receipt, B pending quá hạn | Có thể `HET_HAN` | Giữ `CAN_DOI_SOAT` | B không bị bảo vệ chỉ vì CAN; không xóa dấu tiền cần xử lý |
| Tiền tới sau khi B expired | `HET_HAN` | Có thể chuyển `CAN_DOI_SOAT` qua thao tác hợp lệ | Không chiếm lại sân hoặc tự lập invoice |
| Legacy B pending có liên kết ảnh | Không tự expired bởi guard bảo thủ | Giữ raw | Cần đối soát; không tự chuyển review/paid |
| Hủy/expired nhưng P terminal khác | Giữ B ended | `THANH_CONG/CAN_DOI_SOAT/HUY` giữ nguyên theo writer | Không đồng nhất mọi trạng thái bằng cách ghi đè tài chính |

### 15.3 Helper hiệu lực dùng chung

[Booking::effectiveStatusSql(), effectivePaymentStatusSql(), effectiveStates()](../app/models/Booking.php) dùng thời gian từ database. B raw pending và `het_han_giu_san_luc <= cutoff` được chiếu expired khi **không** có payment success hoặc metadata liên kết receipt legacy/chuẩn. Payment raw pending được chiếu expired theo cùng điều kiện B; các trạng thái tài chính khác không bị đổi.

Protection SQL kiểm tra sự tồn tại của metadata, không đòi file ảnh đọc được trước khi bảo vệ: đây là guard bảo thủ tránh xóa quyền lợi dữ liệu cũ. Không phải mọi bất thường tiền đều tự được bảo vệ. `CAN_DOI_SOAT` không receipt vẫn giữ trạng thái P nhưng không đủ để giữ B pending quá hạn.

Các điểm đọc chính dùng projection: lịch sử KH, AdminBooking page/find/count/filter, Dashboard bookingStates/recent, API wait/status và payment/status. COUNT, SELECT và bộ lọc dùng cùng cutoff/rule để không thẻ expired nhưng tab pending. DashboardService giữ một cutoff trong snapshot đọc. Effective status **không được đưa ngược vào điều kiện ghi** thay raw locked state.

### 15.4 Writer hết hạn

`Booking::expire()`/`expireOne()` và `syncEndedPayment()` là writer. Với từng booking, khóa B rồi P, kiểm tra lại raw pending/deadline/protection trong transaction, cập nhật B expired và P pending expired cùng commit. Review, success và receipt legacy không bị tự đẩy qua hết hạn. Không gọi invoice hoặc trừ/hoàn tồn vật lý khi expire; giải phóng tồn giữ là hệ quả của truy vấn trạng thái.

Không yêu cầu raw DB đổi đúng giây thứ 360. Projection cho thấy hết hạn đúng cutoff, writer cập nhật thật khi job/đường ghi chạy. GET không thay DB để “dọn hộ”. Nếu scheduler chưa cấu hình, raw pending quá hạn có thể tồn tại lâu dù giao diện hiệu lực đã expired.

### 15.5 Scheduler và backlog

[bin/expire-bookings.php](../bin/expire-bookings.php) cần cờ `--run` rõ ràng; không tự được kích hoạt bởi sự tồn tại của file. Job dùng advisory lock theo database để chống chạy chồng; batch 200, tối đa 10 batch/vòng, budget khoảng 45 giây, lock wait hữu hạn. Có thống kê expired/protected/more_pending và log dưới `storage/temp/booking-expiry/`. Mẫu protected được giới hạn để không log vô hạn.

Job lỗi trả mã khác 0; chạy lại xử lý backlog còn pending, không gia hạn các booking còn lại. Không có hàng đợi retry riêng cho từng booking; retry thực tế là lượt scheduler tiếp theo. Không mở transaction bao trùm toàn 6 phút hoặc toàn bộ backlog.

Windows Task Scheduler/cron cần chạy khoảng mỗi phút, đúng PHP CLI, đúng working directory, tài khoản có quyền file/DB và môi trường kết nối đúng. Chống chồng ở scheduler vẫn hữu ích bên cạnh advisory lock. **Chưa kiểm tra task đang được cài hay chạy tại máy này**; cấu hình/activation nằm ngoài nhiệm vụ tài liệu. Hướng dẫn tham khảo [booking-expiry-scheduler.md](../docs/booking-expiry-scheduler.md) nhưng lưu ý bất nhất tài liệu ở [mục 24](#limitations).

### 15.6 Các invariant phải giữ

1. Một sân không có hai booking còn hiệu lực giao nhau; cùng protocol khóa và overlap check phải được dùng ở mọi writer.
2. Deadline hold chỉ tạo một lần khi tạo booking; GET, refresh, QR, retry payment không reset.
3. Review hợp lệ không tự expired và vẫn giữ tài nguyên; ảnh không tự chứng minh tiền đã nhận.
4. Receipt tới muộn không phục hồi booking; tài chính muộn đi đối soát, không chiếm lại sân.
5. Một booking có tối đa một payment và invoice; invoice phải gắn payment của chính booking đó.
6. Tồn vật lý chỉ trừ trong transaction xác nhận thành công; release hold không cộng bù vào tồn chưa từng bị trừ.
7. Tiền/số lượng/name snapshot của booking cũ không tính lại bằng catalog hiện tại; hạn chế đọc mô tả hóa đơn hiện tại cần được phân biệt.
8. Không dùng nhãn hiển thị như raw state; không đồng nhất tùy tiện B/P có tập enum khác nhau.
9. Scope chỉ từ identity server; request/filter không mở rộng phạm vi.
10. Legacy receipt không tự repair, không tự paid; sửa dữ liệu cần đánh giá xung đột và phê duyệt riêng.

<a id="history"></a>
## 16. Lịch sử khách hàng và quản lý booking

### 16.1 Lịch sử đặt sân của khách

Nguồn: [BookingHistoryController](../app/controllers/BookingHistoryController.php), [Booking::history()](../app/models/Booking.php), [history.php](../app/views/courts/history.php), [booking-history.js](../public/assets/js/booking-history.js).

GET `/booking/history` chỉ KH, SQL luôn ràng `ma_khach_hang` từ identity. Lọc các trạng thái thực tế, khoảng **ngày tạo booking** đầy đủ từ 00:00:00 đến 23:59:59, newest/oldest; kiểm tra khoảng ngày; phân trang 6 card/trang, giữ điều kiện lọc. Ngày chơi là dữ liệu chi tiết riêng, không nhầm với ngày tạo.

Tab count chịu bộ lọc ngày đang chọn; ba thống kê tổng/confirmed/completed là lifetime của KH. Model dùng cùng cutoff effective status cho count/cards; các dòng sân/dịch vụ được batch theo tập booking của trang, không query N+1 mỗi dòng.

Card hiển thị thông tin cơ sở, sân/ngày/giờ, mã và thời gian tạo, status, tổng snapshot. Accordion native details độc lập từng card, mặc định đóng; chi phí gồm tổng sân lưu ở parent, các dòng service snapshot, tổng cuối khớp card. Không nhân tiền sân với số service do JOIN fan-out.

Note lấy `dat_san.ghi_chu`; receipt lấy payment metadata chuẩn/legacy rồi ánh xạ `receipt_url` qua endpoint có quyền, không tự đọc `$item['anh_minh_chung']` nếu model không trả key đó. Modal ảnh dùng native dialog, Escape/outside/close và ảnh giữ tỉ lệ. Dòng không có note/ảnh xử lý theo view hiện có, không tạo file minh chứng giả.

Không có trang chi tiết booking khách mới qua accordion, không có endpoint rebook chỉ từ việc thấy cụm “Đặt lại” ở nút reset lọc. Lịch sử là đọc; không xác nhận tiền hoặc cleanup DB từ GET.

### 16.2 Quản lý booking nội bộ

Nguồn: [AdminBookingController](../app/controllers/admin/AdminBookingController.php), [AdminBooking](../app/models/AdminBooking.php), [BookingManagementService](../app/services/BookingManagementService.php).

Danh sách/chi tiết/nhóm thao tác dùng `/admin/bookings` cho cả bốn vai trò nội bộ; prefix admin không có nghĩa ROOT-only. Scope hạn chế company/facility ngay trong truy vấn. Tìm kiếm, ngày, booking/payment status, cơ sở, pagination được validate/giữ khi quay lại; payment filter review là cách biểu diễn nghiệp vụ, không thêm raw enum.

Popup xác nhận và trang show lấy cùng thông tin snapshot/ảnh. “Hạn giữ sân” chỉ có ý nghĩa với B pending; review được trình bày đang giữ lịch chờ xác nhận, không xem là expired chỉ vì deadline cũ qua. Khả năng hiện nút từ `actions()` chỉ là hint; thao tác POST lại kiểm tra raw locked state, receipt version và scope.

Các thao tác thực tế là confirm, reconcile, cancel với lý do/attestation theo mode; tác động đã mô tả ở [thanh toán](#payment). Không có thao tác sửa tiền booking hoặc sửa invoice bằng bảng quản lý này.

<a id="customers"></a>
## 17. Quản lý khách hàng nội bộ

Nguồn: [CustomerController](../app/controllers/admin/CustomerController.php), [CustomerManagementService](../app/services/CustomerManagementService.php), [ManagedCustomer](../app/models/ManagedCustomer.php), [routes/customers.php](../routes/customers.php).

Chức năng **chỉ xem**, dành CT/CS/NV; ROOT không nằm trong allowlist route hiện tại. Khách được xác định bằng việc có ít nhất một booking thuộc scope, không có bảng `khach_hang_cong_ty/co_so`. Booking hủy/hết hạn vẫn là lịch sử đã đặt nếu không có filter khác; không tự giới hạn chỉ khách đã thanh toán.

Danh sách mỗi khách một dòng, tìm theo tên/phone/email, số lượt và lần đặt gần nhất tính **chỉ booking trong scope**, mặc định gần nhất trước, per-page 10/20/50. JOIN/aggregation không nhân số lượt do khách đặt nhiều sân.

Chi tiết contact, tổng lượt, confirmed/review count, gần nhất và lịch sử cơ sở/sân/ngày/giờ/tiền/status đều scoped. Một khách đặt ở hai công ty có thể xuất hiện ở cả hai nhưng mỗi bên không thấy booking công ty khác. Truy cập trực tiếp ID ngoài scope bị từ chối/không tìm thấy; không lấy hết lịch sử rồi lọc JS.

Không có create/update/delete/khóa tài khoản khách hoặc nút xử lý payment tại màn hình này. Không lộ hash, token hoặc thông tin tài khoản không cần thiết.

<a id="invoices"></a>
## 18. Hóa đơn

Nguồn: [InvoiceService](../app/services/InvoiceService.php), [HoaDon](../app/models/HoaDon.php), [AdminInvoiceController](../app/controllers/admin/AdminInvoiceController.php), [InvoiceController](../app/controllers/InvoiceController.php).

### 18.1 Lập hóa đơn và điều kiện

`createInvoice(bookingId, paymentId, staffId, note)` là điểm dùng từ transaction xác nhận thanh toán, không có route cho khách tự tạo invoice. Service yêu cầu B confirmed/completed, P success, payment `ma_dat_san` khớp booking; tổng tiền sân/dịch vụ và số tiền nhận khớp. Unique booking/payment/số hóa đơn chống tạo trùng; request lặp tìm chứng từ đã có theo điều kiện hiện tại.

Tổng invoice lấy từ snapshot booking, không quote bảng giá mới. Model tạo header `hoa_don`; chi tiết hiển thị đọc các bảng chi tiết booking. InvoiceService dựa vào transaction caller cho tính nguyên tử với payment/stock/B; không được gọi độc lập rồi giả định nó tự bao toàn bộ quy trình xác nhận.

Một số đoạn kiểm tra money ở InvoiceService/PaymentService dùng float rồi `number_format`, khác với integer cents ở BookingPricingService. Không tuyên bố mọi phép tiền trong toàn hệ thống đều dùng integer arithmetic.

### 18.2 Danh sách, chi tiết và in

- Nội bộ GET `/admin/invoices`, `/show`, `/print`: scope theo company/facility, lọc/tìm kiếm/phân trang, không xem hóa đơn công ty khác qua ID.
- KH GET `/invoices`, `/show`, `/print`: owner từ booking; có thể tra theo invoice ID hoặc booking ID trong action phù hợp.
- Màn hình in là HTML dùng browser print, không phải PDF/e-invoice API. Customer print hiện require template in dùng chung tại admin, nhưng quyền được kiểm tra trước render.
- `HUY` có trong schema; không có route quản lý hủy hóa đơn độc lập được triển khai trong tập routes này.

### 18.3 Hai giới hạn source cần biết

1. `listCustomerInvoices()` mặc định kiểm `($query['per_page'] ?? 10)` nhưng nhánh đúng lại đọc trực tiếp `$query['per_page']`. Khi query thiếu key, giá trị có thể thành 0 kèm warning; `HoaDon::customerInvoices()` dùng nó làm mẫu số tính số trang. Đây là đường lỗi tĩnh hiện có, **chưa tái hiện runtime trong lượt tài liệu**, không coi danh sách hóa đơn khách không query là đã xác minh hoạt động.
2. Các đơn giá/thành tiền đọc từ chi tiết snapshot, nhưng một số tên sân/dịch vụ/đơn vị trong truy vấn và view hóa đơn dùng JOIN catalog hiện tại. Vì vậy đổi tên/đơn vị có thể thay mô tả hiển thị chứng từ cũ dù tiền không đổi. Không đồng nhất “tiền snapshot đúng” với “mọi mô tả chứng từ bất biến”.

<a id="reporting"></a>
## 19. Dashboard, doanh thu và thống kê

Nguồn: [DashboardController](../app/controllers/admin/DashboardController.php), [DashboardService](../app/services/DashboardService.php), [Dashboard](../app/models/Dashboard.php), [dashboard.js](../public/assets/js/dashboard.js), [dashboard-reporting.md](../docs/dashboard-reporting.md).

### 19.1 Trang tổng quan theo scope

ROOT `/admin`, CT `/company`, CS `/facility`, NV `/staff`; mỗi prefix có `/revenue` dùng chung service báo cáo. Home dashboard dùng bộ kỳ mặc định, không coi mọi query filter trên home đều có tác dụng giống trang revenue.

Dữ liệu gồm số tài nguyên theo scope/trạng thái, nhóm trạng thái booking hiệu lực, booking gần đây, hoạt động doanh thu, tài nguyên/dịch vụ phổ biến và các giao dịch cần đối soát. Recent booking giới hạn 8; các bảng giao dịch có giới hạn danh sách, không phải export toàn bộ dữ liệu.

### 19.2 Kỳ báo cáo và consistency

Các kỳ today, tuần gần đây, month, last_month, custom được chuẩn hóa trong DashboardService; custom có kiểm ngày/range, không tùy ý nhận khoảng vô hạn. Group auto chọn ngày/tháng theo độ dài; có giới hạn khoảng và số nhóm. Filter công ty/cơ sở ngoài scope bị từ chối, không mở rộng qua query.

Service dùng transaction đọc REPEATABLE READ và một cutoff thời gian DB cho các query liên quan. `bookingStates()` và `recent()` dùng helper hiệu lực chung; raw pending đã expired không làm KPI pending lệch thẻ admin trong cùng cutoff. Không JOIN chi tiết làm nhân tổng tiền booking.

### 19.3 “Doanh thu đã thu” không phải tổng booking

Predicate nhận doanh thu kiểm tra đồng thời:

- Payment `THANH_CONG` và booking `DA_XAC_NHAN/HOAN_THANH`.
- Có dữ liệu xác minh ngân hàng (thời điểm + mã giao dịch không rỗng) **hoặc** xác nhận thủ công có receipt, account xác nhận và thời điểm xác nhận.
- Tiền thực nhận/tiền payment/tổng booking bằng nhau; tổng sân + service khớp tổng và không âm.

Ngày nhận tiền dùng thời điểm payment hoặc manual confirmation phù hợp, không mặc định ngày chơi hay ngày tạo booking. Báo cáo chia theo công ty/cơ sở/ngày/tháng, có lifetime và số liệu theo kỳ. Các dòng sân/dịch vụ được tổng hợp từ snapshot theo cách riêng, không dùng số lần JOIN để suy tiền nhận.

Tiền cần đối soát được theo dõi riêng cho các tình huống actual amount dương và trạng thái liên quan; không trộn mọi receipt, pending hoặc số tiền phải trả vào doanh thu. Trạng thái hủy/hết hạn có tiền không đồng nghĩa đã hoàn tiền. Chưa có sổ hoàn tiền, chi phí/lợi nhuận hoặc tự phân bổ royalty hợp đồng được chứng minh.

Thay effective status chỉ điều chỉnh phân loại booking pending/expired, không tự ghi lại công thức doanh thu hay tổng snapshot. Điều tra lệch KPI phải xác định khác nhau về phạm vi/kỳ/thời điểm trước khi kết luận sai tiền.

<a id="data"></a>
## 20. Mô hình dữ liệu và migrations

Nguồn cấu trúc là [quanly_chuoi_san_the_thao.sql](../database/quanly_chuoi_san_the_thao.sql), đối chiếu migrations và truy vấn source. **Không phải kết quả SHOW CREATE TABLE database đang vận hành ngày khảo sát.** Chưa xác nhận migration nào đã chạy ở môi trường cụ thể.

### 20.1 Danh mục 18 bảng

Tất cả bảng trong schema cài mới dùng InnoDB. ID chính là AUTO_INCREMENT; FK thông thường không tự cascade xóa nghiệp vụ. Dưới đây là trường/ràng buộc cần tra cứu nghiệp vụ, không thay thế toàn bộ DDL về độ dài/collation/default.

| Bảng / khóa chính | Trường và quan hệ chính | Ràng buộc, trạng thái và nơi sử dụng |
|---|---|---|
| `vai_tro` / `ma_vai_tro` | `ten_vai_tro`, mô tả | Tên UNIQUE; 5 mã vai trò ở mục quyền; Auth/AccountService |
| `tai_khoan` / `ma_tai_khoan` | FK `ma_vai_tro`, `ten_dang_nhap`, `mat_khau`, `trang_thai` | Username UNIQUE; `HOAT_DONG/KHOA`; hash không phải plaintext; không có email làm định danh login |
| `cong_ty_nhuong_quyen` / `ma_cong_ty` | `ten_cong_ty`, `dia_chi`, `ma_so_thue`, đại diện/liên hệ/ngày tham gia | MST nullable UNIQUE; `HOAT_DONG/NGUNG_HOAT_DONG` |
| `hop_dong_nhuong_quyen` / `ma_hop_dong` | FK company, `so_hop_dong`, ngày ký/bắt đầu/kết thúc, phí/tỷ lệ | Số UNIQUE; phí DECIMAL(15,2) không âm; tỷ lệ DECIMAL(5,2) 0–100; end >= start; `HIEU_LUC/HET_HAN/CHAM_DUT` |
| `co_so` / `ma_co_so` | FK company, tên/địa chỉ/giờ/liên hệ/mô tả, mã/tên tỉnh và phường, `anh_dai_dien`, `logo_clb` | Close > open; index tỉnh; `HOAT_DONG/TAM_NGUNG` |
| `nhan_vien` / `ma_nhan_vien` | FK company, facility nullable, account nullable; contact/chức vụ/ngày/trạng thái | Account UNIQUE khi có; `DANG_LAM/DA_NGHI`; một facility/nhân viên |
| `khach_hang` / `ma_khach_hang` | FK account, tên/phone/email/ngày sinh/giới tính | Account NOT NULL UNIQUE; email/phone không UNIQUE; `HOAT_DONG/KHOA` |
| `bo_mon` / `ma_bo_mon` | Tên, mô tả, trạng thái | Tên UNIQUE; `HOAT_DONG/NGUNG` |
| `loai_san` / `ma_loai_san` | FK sport, tên/mô tả/trạng thái | UNIQUE `(ma_bo_mon, ten_loai_san)`; `HOAT_DONG/NGUNG` |
| `san` / `ma_san` | FK facility/type, tên/vị trí/mô tả/trạng thái | UNIQUE `(ma_co_so, ten_san)`; `HOAT_DONG/BAO_TRI/TAM_NGUNG` |
| `bang_gia` / `ma_bang_gia` | FK facility/type, tên, `loai_ngay`, giờ, `don_gia`, ngày hiệu lực | `NGAY_THUONG/CUOI_TUAN`; `DANG_AP_DUNG/NGUNG`; rate >= 0 trong DB, service yêu cầu > 0; checks giờ/ngày; không FK sân riêng |
| `dat_san` / `ma_dat_san` | FK facility/customer/staff nullable, request key/fingerprint, `ngay_tao`, `bat_dau_giu_san_luc`, `het_han_giu_san_luc`, ba tổng, note | UNIQUE nullable `khoa_yeu_cau` CHAR(64) ascii_bin; index status/deadline; sáu trạng thái; tổng không âm và sân + service = tổng; checks mốc hold |
| `chi_tiet_dat_san` / `ma_chi_tiet` | FK booking/court; `ten_san_snapshot`, `ngay_choi`, start/end, `don_gia`, `thanh_tien` | Time end > start, rate/amount >= 0; index sân/ngày/start; không có UNIQUE ngăn giao khoảng tự động |
| `dich_vu` / `ma_dich_vu` | FK facility, tên, `loai_dich_vu`, unit/rate, `so_luong_ton`, mô tả/trạng thái | UNIQUE facility/name; tồn NULL hoặc >=0; bốn loại dịch vụ; `DANG_CUNG_CAP/NGUNG` |
| `chi_tiet_dich_vu_dat` / `ma_chi_tiet_dv` | FK booking/service, `ten_dich_vu_snapshot`, `don_vi_tinh_snapshot`, `so_luong`, `don_gia`, `thanh_tien` | UNIQUE booking/service; qty > 0; rate/amount >=0; amount = qty × rate |
| `hoa_don` / `ma_hoa_don` | FK booking, payment nullable, staff nullable; `so_hoa_don`, `ngay_lap`, `tien_san`, `tien_dich_vu`, `tong_tien`, note | UNIQUE booking/payment/number; sums/checks; `DA_LAP/HUY`; payment FK được thêm sau khi tạo bảng thanh_toan |
| `thanh_toan` / `ma_thanh_toan` | FK booking, reference/amount/method/status, created/paid/transaction/actual/note, receipt và người xác nhận | UNIQUE booking/reference/nullable transaction; FK confirmer account; method chỉ CHUYEN_KHOAN; năm trạng thái payment; success check theo chứng cứ ngân hàng hoặc xác nhận thủ công |
| `tai_khoan_ngan_hang_co_so` / `ma_tk_ngan_hang` | FK facility, ngân hàng/BIN/account/name/default/state/created | UNIQUE facility/BIN/account; index facility/default/state; FK RESTRICT; `HOAT_DONG/NGUNG` |

Các tổng/rate booking, dịch vụ, payment, invoice chủ yếu DECIMAL(12,2); kiểu tiền không phải số nguyên nghìn đồng. `dat_san.ghi_chu` và `thanh_toan.ghi_chu` là hai trường khác nhau, tối đa 500 theo schema; note thanh toán còn có dữ liệu legacy. Không đưa toàn bộ note payment chứa tag kỹ thuật lên UI như note khách.

### 20.2 Quan hệ cốt lõi

```mermaid
erDiagram
    VAI_TRO ||--o{ TAI_KHOAN : phan_quyen
    TAI_KHOAN ||--o| KHACH_HANG : ho_so_khach
    TAI_KHOAN o|--o| NHAN_VIEN : tai_khoan_nhan_su
    CONG_TY_NHUONG_QUYEN ||--o{ HOP_DONG_NHUONG_QUYEN : ky_ket
    CONG_TY_NHUONG_QUYEN ||--o{ CO_SO : quan_ly
    CONG_TY_NHUONG_QUYEN ||--o{ NHAN_VIEN : truc_thuoc
    CO_SO o|--o{ NHAN_VIEN : phan_cong
    CO_SO ||--o{ SAN : co_san
    BO_MON ||--o{ LOAI_SAN : phan_loai
    LOAI_SAN ||--o{ SAN : thuoc_loai
    CO_SO ||--o{ BANG_GIA : ap_dung
    LOAI_SAN ||--o{ BANG_GIA : tinh_gia
    CO_SO ||--o{ DICH_VU : cung_cap
    CO_SO ||--o{ TAI_KHOAN_NGAN_HANG_CO_SO : nhan_tien
    CO_SO ||--o{ DAT_SAN : dia_diem
    KHACH_HANG ||--o{ DAT_SAN : dat_lich
    NHAN_VIEN o|--o{ DAT_SAN : xu_ly
    DAT_SAN ||--o{ CHI_TIET_DAT_SAN : chi_tiet_san
    SAN ||--o{ CHI_TIET_DAT_SAN : su_dung
    DAT_SAN ||--o{ CHI_TIET_DICH_VU_DAT : chi_tiet_dich_vu
    DICH_VU ||--o{ CHI_TIET_DICH_VU_DAT : duoc_dat
    DAT_SAN ||--o| THANH_TOAN : yeu_cau_tien
    DAT_SAN ||--o| HOA_DON : chung_tu
    THANH_TOAN o|--o| HOA_DON : lien_ket_payment
```

Đây là sơ đồ quan hệ tham chiếu cốt lõi; các quy tắc không thể hiện hết bằng cardinality được giải thích dưới đây. Sơ đồ không cho phép một invoice liên kết payment của booking khác chỉ vì hai FK đều tồn tại.

### 20.3 Database bảo đảm gì, ứng dụng phải bảo đảm gì

| Quy tắc | DB | Ứng dụng |
|---|---|---|
| FK đối tượng tồn tại | Có ở các quan hệ nêu trên | Kiểm thêm scope/trạng thái để trả lỗi phù hợp |
| Employee.facility thuộc cùng company | Không có composite FK bảo đảm toàn bộ | EmployeeService + AuthService |
| Court detail thuộc đúng facility của booking | FK riêng lẻ chưa đủ | BookingService/management lock và validate |
| Một account đúng kiểu profile/role | Không tự suy role từ FK profile | Account/Employee/Registration/AuthService |
| Không có booking giao nhau | Không có exclusion constraint theo khoảng | Khóa sân, overlap check và transaction tất cả writer |
| Không chồng giá | Không có constraint loại trừ theo time/date | BangGiaService + khóa parent |
| Tổng parent bằng tổng chi tiết | DB check tổng ba field parent, không SUM bảng con | Quote/confirm/verification/invoice validate |
| Tiền dịch vụ dòng = qty × rate | Có CHECK | Service vẫn validate trước SQL |
| Invoice payment thuộc booking | Hai FK không đủ | InvoiceService đối chiếu `ma_dat_san` |
| Một default bank active | Không có unique có điều kiện | Model transaction khóa cơ sở |
| Request booking lặp | UNIQUE key | Bind key với owner/payload và trả kết quả cũ |
| Payment success có chứng cứ | CHECK theo tập field hợp lệ | Xác minh quyền, receipt/version/giao dịch/tiền thực tế |
| Không giữ review nhầm theo deadline | Không có event tự thực thi | Writer/read/helper/schedule/inventory phải nhất quán |

`CHO_XAC_NHAN` là default lịch sử của `dat_san` trong DDL; code confirm hiện tại **ghi explicit pending**, không dựa default để tạo hold. CHECK mốc hold cho phép một số trạng thái legacy không có đủ mốc; không diễn giải default/comment thành “mọi review chỉ là nháp không giữ sân”.

### 20.4 Dòng đời dữ liệu và snapshot

| Dữ liệu | Tạo/cập nhật ở đâu | Các consumer cần lưu ý |
|---|---|---|
| Catalog công ty/cơ sở/type/sân | Service quản trị và upload | Public browse, auth scope, guard management, quote |
| Giá hiệu lực | BangGiaService | Public bảng giá, BookingPricingService; không rewrite snapshot |
| Tồn vật lý | Quản trị dịch vụ; deduct khi xác nhận | Available quote, guard sửa dịch vụ, thống kê |
| Draft | Session BookingController | Chi tiết, login return, review; không là DB reservation |
| Booking + detail snapshots | BookingService confirm | Lịch trống, history, management, payment, invoice, revenue |
| Hold deadline | DB server tại confirm | Expiry writer/effective read; không update khi refresh |
| Receipt và metadata | BookingReceiptService | Result, admin review, private image endpoint, history |
| Xác nhận tài chính | BookingManagementService | Invoice, physical stock, revenue |
| Invoice header | InvoiceService trong transaction xác nhận | Admin/KH list/show/print |

### 20.5 Cài mới, seed và nâng cấp

Schema cài mới đã có cấu trúc ngân hàng cơ sở, invoice payment link/number và manual receipt fields. Seed trong file chỉ có vai trò và một số bộ môn; không có mặc định tài khoản/mật khẩu để đăng nhập. Không cung cấp credential thật trong tài liệu.

Các migration hiện có phục vụ các mốc phát triển:

| Migration | Mục đích |
|---|---|
| `20261023_co_so_address_image.sql` | Địa giới/ảnh cơ sở |
| `20261023_co_so_logo.sql` | Logo riêng |
| `20261031_booking_request_key.sql` | Key yêu cầu và fingerprint booking |
| `20261101_tai_khoan_ngan_hang_co_so.sql` | Bảng ngân hàng cơ sở |
| `20261102_hoa_don_fields.sql` | Số hóa đơn và payment link; có backfill UPDATE |
| `20261105_manual_receipt_confirmation.sql` | Metadata receipt, người/thời gian xác nhận và success check |

Tên file thực tế cần đối chiếu [thư mục migrations](../database/migrations) khi triển khai; không chạy danh sách trên như một migration runner. Các file SQL không phải đều idempotent; database cài mới đã chứa cấu trúc có thể xung đột nếu chạy lại ADD. Dự án chưa có migration history/runner tự xác định đã áp dụng. SQL nâng cấp có khác biệt cú pháp DROP CHECK/CONSTRAINT giữa MySQL và MariaDB.

File schema chính chứa thao tác tạo cấu trúc phục vụ cài đặt; không dùng import lại như cập nhật an toàn database đang sử dụng. Trước nâng cấp phải backup, so SHOW CREATE TABLE/constraints với code, lập kế hoạch dữ liệu và thử DB riêng. Không được tự backfill trạng thái legacy chỉ để vượt CHECK.

<a id="security"></a>
## 21. Bảo mật, tính toàn vẹn và xử lý đồng thời

### 21.1 Các cơ chế đang có

| Rủi ro | Cơ chế source | Giới hạn cần hiểu |
|---|---|---|
| SQL injection | PDO native prepared, bind input, whitelist trường sort/filters; LIKE escape | Các SQL identifier nội bộ chỉ an toàn khi caller không đưa request vào tên bảng/cột |
| XSS | Helper `e()` escape UTF-8/quotes, templates server, textContent cho nhiều message | Không suy rằng mọi `innerHTML` an toàn nếu thay fragment server bằng input bên ngoài |
| CSRF | Token random session, `hash_equals`, router kiểm toàn bộ POST | GET không dùng để mutation; code mới không được bypass router |
| IDOR/cross-company | Middleware role + service scope + SQL owner | Route prefix/menu không là quyền; endpoint ảnh/JSON cũng phải kiểm |
| Session fixation | Strict mode/cookie policy/rotate/session expiry | HTTPS và trusted deployment vẫn cần; không mô tả MFA chưa tồn tại |
| Brute-force login | IP throttle dùng file flock | Một máy; không phải rate limit phân tán hoặc hệ thống phát hiện gian lận |
| Upload nguy hiểm | MIME/content/size/pixel limit, random filename, private receipt, path validation | Cần webserver thực thi deny đúng; không có antivirus/OCR chứng minh giao dịch |
| Trùng booking/payment/invoice | Row locks, conditional writes, unique constraints, tx rollback | Writer ngoài protocol có thể phá bảo đảm; không mặc định mọi endpoint mới tự an toàn |
| Giá/stock client giả | Requote dưới khóa, accepted fingerprint, owner server | Quote trước đó không giữ tài nguyên |
| Giả thành công thanh toán | Receipt chỉ chuyển B review; finalize kiểm tiền/chứng cứ/quyền | Xác minh thủ công vẫn phụ thuộc thao tác đúng của người được cấp quyền |
| Open redirect | URL helper/allowlist intended history/checkout owner | Không biến redirect thành URL tự do hoặc dùng Referer làm authority |

Front controller gửi CSP `default-src 'self'`, script/style self, image self/data, form-action/base self, frame-ancestors none, object-src none; thêm nosniff, X-Frame-Options DENY, Referrer-Policy same-origin và no-store. QR được proxy để không yêu cầu mở CSP rộng cho ảnh external. Không thêm inline JS để xử lý modal.

Một số view có inline style; dưới CSP không có unsafe-inline các style đó có thể bị chặn. Đây là điểm cần kiểm trình duyệt thực tế, không khẳng định chỉ vì trang render HTML là mọi CSS đã được áp dụng.

### 21.2 Khóa và transaction không đồng nghĩa không có mọi deadlock

Tạo booking khóa parent/tài nguyên theo thứ tự, kể cả trường hợp bảng detail chưa có dòng. Upload/expiry khóa booking rồi payment; finalize quản lý khóa tập tài nguyên và B/P. Service có rollback khi exception. Các kiểm tra thời gian cuối và conditional status transition bảo vệ race receipt–expiry, không dùng đồng hồ JS để quyết định.

Thứ tự khóa phải được giữ khi bổ sung code; khác đường ghi có thể gặp lock wait/deadlock. Không có cơ chế retry toàn cục mọi transaction đã được chứng minh trong source. Job retry ở lượt chạy tiếp; HTTP phải trả lỗi phù hợp, không tự lặp thao tác tài chính không idempotent.

### 21.3 Log, bí mật và file

- `.env` chứa cấu hình môi trường; tài liệu chỉ ghi tên biến, không chép giá trị.
- Error response không đưa SQL/hash/stack trace ra khách. Log nội bộ cố tình không chứa toàn request/credentials.
- Receipt private có endpoint authorization; không gắn raw filesystem path thành URL công khai.
- Các test/browser fixtures có thể tạo session, log, ảnh/profile. Chỉ chạy với môi trường riêng đã xác minh, không xóa storage/uploads theo glob để “dọn test”.
- Không có bằng chứng code đã thực hiện quét secrets toàn bộ lịch sử Git, audit ngân hàng thật hoặc kiểm thử tải/sức bền trong lượt này.

<a id="frontend"></a>
## 22. Frontend, layouts và tương tác

### 22.1 Trách nhiệm theo asset

| File | Tương tác thực tế và ranh giới |
|---|---|
| [app.js](../public/assets/js/app.js) | Tương tác trang công khai/tài khoản theo DOM; không writer nghiệp vụ booking |
| [public-header.js](../public/assets/js/public-header.js) | Header/menu mobile, keyboard/focus; điều hướng link thật |
| [admin.js](../public/assets/js/admin.js) | Sidebar responsive/collapse, tương tác danh sách, dialog xác nhận `data-confirm`, quay focus |
| [facility-form.js](../public/assets/js/facility-form.js) | Tỉnh/phường, form/ảnh cơ sở; backend vẫn kiểm quan hệ/MIME |
| [courts.js](../public/assets/js/courts.js) | Drawer filter/detail, fetch fragment, tab keyboard, booking-choice modal |
| [courts-search.js](../public/assets/js/courts-search.js) | Lọc nhanh các card đang có; không tự query toàn DB |
| [schedule.js](../public/assets/js/schedule.js) | Multi-selection Map, grouped preview, debounce quote, polling, deadline hỗ trợ, zoom |
| [booking.js](../public/assets/js/booking.js) | Applied/candidate dịch vụ, note/review HTML, confirm state; polling và countdown trang wait |
| [vietqr.js](../public/assets/js/vietqr.js) | Sao chép thông tin, tải/phóng to ảnh QR, trạng thái thao tác ảnh/biên lai theo DOM |
| [booking-actions.js](../public/assets/js/booking-actions.js) | Dialog thao tác booking nội bộ, receipt version/attestation và UI gửi form |
| [booking-history.js](../public/assets/js/booking-history.js) | Modal ảnh history; accordion chủ yếu native details |
| [invoice.js](../public/assets/js/invoice.js) | Thao tác trình bày/in hóa đơn, không tạo chứng từ hay payment |
| [dashboard.js](../public/assets/js/dashboard.js) | Biểu đồ/hiển thị dữ liệu báo cáo server; không quyết định doanh thu |

CSS chia module: auth, admin, catalog, courts/court-flow, schedule, booking, vietqr, payment-result, booking-history, public-header/public-page-transition. Layout chọn assets phù hợp; không có bundler/framework client hoặc client-side store dùng chung làm nguồn trạng thái nghiệp vụ.

### 22.2 Page transitions

[public-page-transition.css](../public/assets/css/public-page-transition.css) dùng native cross-document `@view-transition { navigation: auto; }`. `#main-content` có tên snapshot riêng, root không animation; old fade 160 ms, new fade + translateY 6 px trong 300 ms, easing `cubic-bezier(.22,1,.36,1)`; reduced motion tắt transition.

Stylesheet được tải có điều kiện tại [main.php](../app/views/layouts/main.php) cho home và [courts.php](../app/views/layouts/courts.php) cho `courts/index`, `courts/history`. Cả nguồn/đích cần opt-in và browser hỗ trợ. Không áp cho checkout/payment/admin/auth chỉ vì chung origin. `/#about` vẫn là anchor; không chặn click bằng timer để giả chuyển trang. Chưa kiểm chứng cảm giác animation/Back-Forward trên trình duyệt trong lượt này.

### 22.3 Trạng thái frontend không thay backend

ARIA, focus, disabled/loading, dialog Escape và responsive được viết trong các view/assets tương ứng; chưa đánh giá accessibility toàn diện bằng công cụ/runtime tại đây. Request lỗi không được biến thành trạng thái thành công giả. JS countdown/polling chỉ cập nhật nhãn hoặc gọi POST expiry; không có thẩm quyền ghi raw status từ đồng hồ local.

Các nút giới thiệu yêu thích/bản đồ/đặt sự kiện không có backend tương ứng, giữ trạng thái chưa triển khai. Một số giao diện lưu lại tên gọi/description cũ; không suy nghiệp vụ từ copy UI nếu service đã hỗ trợ nhiều sân/giờ rời nhau.

<a id="routes"></a>
## 23. Tra cứu routes và endpoint

Các bảng dưới mô tả route logic hiện đăng ký. ID/token thường ở query hoặc form, không phải path `/{id}`. Mọi POST đều qua CSRF. “Public-session” vẫn có session, validation và owner checks theo action.

### 23.1 Công khai, tài khoản và khách

| Method / route | Action chính | Quyền / output |
|---|---|---|
| GET `/` | HomeController::index | Public, HTML home |
| GET/POST `/login` | AuthController::loginForm/login | Guest form/POST auth; người đã đăng nhập theo xử lý guestOnly |
| GET/POST `/register` | AuthController::registerForm/register | Guest; chỉ đăng ký KH |
| POST `/logout` | AuthController::logout | Session logout, CSRF |
| GET `/account`, `/account/settings` | AccountController::show/settings | Authenticated |
| POST `/account` | AccountController::updateProfile | KH |
| POST `/account/password` | AccountController::changePassword | Authenticated |
| GET `/customer` | Closure redirect | KH → home |
| GET `/courts` | CourtBrowserController::index | Public, danh sách/filter/drawer mở sẵn nếu query |
| GET `/courts/show`, `/courts/panel` | show/panel | Public, full trải nghiệm hoặc fragment HTML |
| GET `/courts/schedule` | schedule | Public HTML hoặc status JSON theo query |
| GET `/courts/prices` | prices | Public, bảng giá cơ sở |
| POST `/booking/quote` | BookingController::quote | Public-session, JSON `{total}` hoặc lỗi |
| POST `/booking/start` | start | Public/KH, tạo draft session, redirect |
| GET `/booking/details` | details | Draft session/owner, HTML |
| POST `/booking/review` | review | Draft session/owner, HTML quote cập nhật hoặc bước auth |
| POST `/booking/confirm` | confirm | Controller kiểm KH/owner/draft; tạo hold |
| POST `/booking/payment` | retryPayment | KH owner, chuẩn bị/retry payment |
| GET `/booking/wait`, `/booking/result` | waiting | KH owner, HTML hoặc wait status JSON |
| POST `/booking/receipt` | uploadReceipt | KH owner, upload/redirect kết quả |
| GET `/booking/receipt` | receipt | Auth KH owner hoặc nội bộ scoped; binary image |
| POST `/booking/expire`, `/booking/cancel` | expire/cancel | KH owner; mutation có điều kiện |
| GET `/booking/history`, `/booking/history/receipt` | BookingHistoryController::index/receipt | KH owner, HTML/private image |
| GET `/payment` | PaymentController::show | KH owner, giao diện thanh toán |
| GET `/payment/status`, `/payment/qr` | status/qrImage | Không middleware tại route, **controller kiểm auth KH owner**; JSON/ảnh |
| GET `/invoices`, `/invoices/show`, `/invoices/print` | InvoiceController::index/show/print | KH owner |

### 23.2 Quản trị công ty, nhân viên và dashboard

Nguồn [routes/web.php](../routes/web.php), [catalog.php](../routes/catalog.php).

| Family | GET | POST | Vai trò |
|---|---|---|---|
| `/admin/companies` | base, `/create`, `/edit` | base, `/update`, `/status` | ROOT |
| `/admin/contracts` | base, `/create`, `/edit` | base, `/update`, `/status` | ROOT |
| `{prefix}/employees` | base, `/show`, `/create`, `/edit` | base, `/update`, `/status`, `/account` | `/admin` ROOT; `/company` CT; `/facility` CS, policy service còn hạn chế target/role |
| `/admin/bo-mon`, `/admin/loai-san` | base, `/create`, `/show`, `/edit`, `/delete` | `/store`, `/update`, `/delete` | ROOT; GET delete chỉ xác nhận |
| `/admin`, `/company`, `/facility`, `/staff` | base dashboard, `/revenue` | — | Vai trò tương ứng, scope server |
| `/company/profile` | Thông tin công ty/hợp đồng | — | CT |

### 23.3 Vận hành nội bộ

`{prefix}` dưới đây lần lượt `/admin`, `/company`, `/facility`, `/staff` với đúng ROOT/CT/CS/NV; không dùng prefix công ty khác để đổi scope.

| Family | GET | POST | Ngoại lệ quyền |
|---|---|---|---|
| `{prefix}/co-so`, `{prefix}/san` | base, `/show`; `/edit`, `/create`, `/delete` khi được cấp | `/store`, `/update`, `/delete` khi được cấp | NV chỉ base/show; CS không tạo cơ sở; chỉ ROOT delete; state cơ sở ROOT-only trong service/form |
| `{prefix}/bang-gia` | base, `/show`, `/create`, `/edit` | `/store`, `/update`, `/status` | NV chỉ base/show |
| `{prefix}/dich-vu` | base, `/show`, `/create`, `/edit` | `/store`, `/update`, `/status` | NV chỉ base/show |
| `/facility/bank` | base giám sát/danh sách; `/create`, `/edit` | `/store`, `/update`, `/set-default`, `/toggle-status` | Base mọi nội bộ; ghi chỉ CT/CS |
| `/admin/bookings` | base, `/show` | `/confirm`, `/reconcile`, `/cancel` | Mọi nội bộ, scoped |
| `/admin/customers` | base, `/show` | — | CT/CS/NV; không ROOT |
| `/admin/invoices` | base, `/show`, `/print` | — | Mọi nội bộ, scoped |

Nguồn chi tiết: [facilities.php](../routes/facilities.php), [prices.php](../routes/prices.php), [services.php](../routes/services.php), [payment.php](../routes/payment.php), [bookings.php](../routes/bookings.php), [customers.php](../routes/customers.php), [invoices.php](../routes/invoices.php).

Không có REST API công khai cho thay tiền/status tùy ý; API chủ yếu same-origin AJAX/JSON hoặc HTML fragments. Không có route webhook ngân hàng, hoàn tiền tự động, completion job, đánh giá, favorite, bản đồ hoặc tạo booking sự kiện được tìm thấy trong tập routes hiện tại.

<a id="limitations"></a>
## 24. Kiểm thử, hiện trạng và hạn chế

### 24.1 Bộ test hiện có và trạng thái xác minh

| Nhóm | Nguồn tiêu biểu | Phạm vi đã viết test / giới hạn |
|---|---|---|
| Auth/account/session/layout | [run.php](../tests/run.php), [auth-integration.php](../tests/auth-integration.php), [account-layout.php](../tests/account-layout.php) | Validation/hash/login/session; một số integration dùng kết nối ứng dụng, không mặc định an toàn để chạy |
| Role/scope/navigation | [authorization-unit.php](../tests/authorization-unit.php), [authorization-browser.cjs](../tests/authorization-browser.cjs), [admin-navigation-unit.php](../tests/admin-navigation-unit.php) | Permission boundaries, menu/direct route; browser cần fixture/session |
| Company/contracts/list | [company-create-integration.php](../tests/company-create-integration.php), [admin-list-unit.php](../tests/admin-list-unit.php), [admin-management-unit.php](../tests/admin-management-unit.php) | Trùng MST, replay, list/context và quản trị |
| Catalog/facility/court | [catalog-integration.php](../tests/catalog-integration.php), [facility-integration.php](../tests/facility-integration.php), [facility-address.php](../tests/facility-address.php), [courts-integration.php](../tests/courts-integration.php) | Quan hệ, trạng thái, địa chỉ, ảnh, lịch |
| Giá/dịch vụ | [pricing-unit.php](../tests/pricing-unit.php), [service-unit.php](../tests/service-unit.php), [court-prices.php](../tests/court-prices.php), [facility-services.php](../tests/facility-services.php) | Overlap/hiệu lực/nhóm public/giá và dịch vụ đúng cơ sở |
| Booking/concurrency | [booking-integration.php](../tests/booking-integration.php), [high-bug-fixes-integration.php](../tests/high-bug-fixes-integration.php), [schedule-interaction.cjs](../tests/schedule-interaction.cjs) | Multi-slot, idempotency, tranh chấp, guard management |
| Receipt/payment/inventory | [receipt-integration.php](../tests/receipt-integration.php), [receipt-confirmation-unit.php](../tests/receipt-confirmation-unit.php), [payment-verification-unit.php](../tests/payment-verification-unit.php), [booking-inventory-unit.php](../tests/booking-inventory-unit.php) | Upload/review/xác minh/stock; cần DB/file test độc lập khi có ghi |
| Expiry/effective/dashboard | [booking-expiry-integration.php](../tests/booking-expiry-integration.php), [dashboard-unit.php](../tests/dashboard-unit.php) | Deadline/protection/job/concurrency và đọc trạng thái; không chứng minh scheduler máy đã chạy |
| Invoice | [invoice-unit.php](../tests/invoice-unit.php), [invoice.js](../public/assets/js/invoice.js) và test tích hợp HIGH | Payment relation, transaction/snapshot, hiển thị; có test không thay thế việc rà source regression |
| Employee/customer | [employee-account-integration.php](../tests/employee-account-integration.php), [employee-scope-integration.php](../tests/employee-scope-integration.php), [customer-management.php](../tests/customer-management.php) | Cấp account/scope và khách read-only |
| Browser/E2E | [booking-pr6-browser.cjs](../tests/booking-pr6-browser.cjs), [payment-result-browser.cjs](../tests/payment-result-browser.cjs), [booking-history-browser.cjs](../tests/booking-history-browser.cjs), [ui-smoke.cjs](../tests/ui-smoke.cjs) | DOM, modal, workflow và viewport ở lần chạy riêng; có artifact/session/profile |

**Kết quả của lượt tài liệu: NOT RUN cho toàn bộ test nghiệp vụ/runtime.** Không có số PASS/FAIL mới, không có kết luận READY release. Chỉ kiểm tra tài liệu/đường dẫn và tính nhất quán source, không thực thi test có thể ghi dữ liệu. Trước chạy test sau này phải đọc từng file về cách lấy PDO, tạo/xóa DB và artifact; không chạy toàn bộ chỉ vì tên có chữ unit/integration.

### 24.2 Báo cáo lịch sử và cách sử dụng

Các báo cáo sau chủ yếu ngày 06/11/2026, một số ở branch `kiem-thu-3` và HEAD khác. Chúng có bằng chứng runtime tại thời điểm đó, không thay thế xác minh phiên bản tài liệu:

- [Full system test report](../reports/STRYKE_FULL_SYSTEM_TEST_REPORT.md): inventory/audit ban đầu, đánh giá NOT READY và lỗi HIGH/LOW tại thời điểm kiểm tra.
- [High bug fix report](../reports/STRYKE_HIGH_BUG_FIX_REPORT.md): sửa guards review, fresh schema, invoice payment ownership; legacy dữ liệu cần phê duyệt.
- [Post-fix regression report](../reports/STRYKE_POST_FIX_FULL_REGRESSION_REPORT.md): báo cáo E2E/DB riêng và các lỗi invoice phát hiện sau sửa.
- [Invoice bug fix report](../reports/STRYKE_INVOICE_BUG_FIX_REPORT.md): các sửa hiển thị/in hóa đơn cụ thể; không suy tất cả đường list hiện tại đều an toàn.
- [Expiry audit](../reports/STRYKE_BOOKING_PAYMENT_EXPIRY_AUDIT.md), [impact assessment](../reports/STRYKE_EXPIRY_CHANGE_IMPACT_ASSESSMENT.md), [implementation result](../reports/STRYKE_EXPIRY_IMPLEMENTATION_RESULT.md): phân biệt raw/effective, scheduler và read-model.
- [Company create fix report](../reports/STRYKE_COMPANY_CREATE_500_FIX_REPORT.md): 1062 MST → validation và replay cùng form; source hiện đã có cơ chế này.

Những booking ID legacy trong báo cáo chỉ là đối tượng điều tra lịch sử. Tài liệu này không xác nhận trạng thái/ảnh/xung đột hiện tại của các bản ghi đó, không xuất thông tin cá nhân và không đề xuất UPDATE hàng loạt.

### 24.3 Bất nhất giữa tài liệu cũ và triển khai

| Nguồn cũ | Nội dung không nên dùng làm sự thật hiện tại | Đối chiếu source |
|---|---|---|
| [README](../README.md) | Một số mô tả nội bộ chỉ là landing page, layouts công khai giản lược | Hiện có catalog/management/dashboard/invoice/customer; `courts/*` có layout riêng |
| Comment schema | `CHO_XAC_NHAN` như draft không giữ sân | Booking review có receipt giữ lịch/tồn; draft mới nằm session |
| Comment invoice/schema cũ | Chưa lưu liên kết payment | Fresh schema có ma_thanh_toan/so_hoa_don và FK/unique |
| [booking-payment-contract.md](../docs/booking-payment-contract.md) | Nội dung PR cũ về inventory chưa gọi hook | Finalize hiện gọi BookingInventoryService cùng tx |
| [migrations README](../database/migrations/README.md) | Mô tả giữ tồn chỉ pending | `reserved()` tính cả review không timeout |
| [scheduler doc](../docs/booking-expiry-scheduler.md) | Có thể hiểu CAN luôn bảo vệ cả booking/payment; một số đoạn nói chưa có admin booking | CAN không receipt chỉ giữ trạng thái P, B pending quá hạn vẫn expire; admin booking đã có |
| Một số UI copy/test fixture “repeat booking” | Suy có chức năng rebook hoàn chỉnh | Chưa có route rebook; có reset lọc và fixture phục vụ test |

Không sửa các tài liệu cũ trong nhiệm vụ này; mục này giúp người bảo trì không lấy hợp đồng PR cũ thay cho đường thực thi hiện tại.

### 24.4 Hạn chế/rủi ro được ghi nhận

| Nội dung | Mức xác minh | Hệ quả / cách hiểu đúng |
|---|---|---|
| Default per_page hóa đơn KH đọc key thiếu rồi có thể chia 0 | Bất nhất source, chưa tái hiện runtime | Cần test GET list không query; không sửa trong nhiệm vụ tài liệu |
| Mô tả sân/service/unit invoice còn JOIN catalog hiện tại | Code review | Tiền snapshot không đổi nhưng description cũ có thể đổi |
| VietQR amount làm tròn đồng nguyên | Code review | Cần policy/test khi total có phần lẻ; không tự đổi giá cho khớp QR |
| Tiền float/number_format còn ở vài service | Code review | Không có thống nhất integer money toàn bộ hệ thống |
| Scheduler có file nhưng tình trạng cài/chạy chưa biết | Chưa xác minh môi trường | Raw pending có thể chờ cleanup; read effective không thay job |
| Legacy pending có receipt được bảo vệ khỏi expiry nhưng chưa chuyển review | Code review | Query lịch/tồn raw pending vẫn có điều kiện deadline; bảo vệ khỏi writer không tự phục hồi hold. Cần đối soát từng đơn, không tự repair |
| Review giữ chỗ/tồn không giới hạn thời gian | Policy hiện tại | Cần nhân sự xử lý backlog; không tự thêm deadline review |
| Chưa có adapter ngân hàng mặc định/webhook | Một phần | Xác minh thủ công là luồng hiện hoạt động, không phải payment gateway tự động |
| Không có bank destination snapshot đầy đủ trên payment | Code review | Thay tài khoản nhận trong lúc hold có thể ảnh hưởng thông tin thanh toán/xác minh; cần quy trình vận hành |
| Không có writer hoàn thành/hợp đồng hết hạn tự động được tìm thấy | Một phần | Enum/đọc thống kê không đồng nghĩa có workflow chuyển trạng thái |
| Root `.htaccess` có RewriteBase cố định khác thư mục workspace | Code review, chưa HTTP runtime | Cần cấu hình deployment đúng đường public; không tự sửa file ở nhiệm vụ này |
| Inline style trong một số view và CSP style self | Code review, chưa browser | Có thể thiếu style hoặc console CSP; không nới CSP bằng suy đoán |
| Ngừng công ty không tự điều phối mọi đơn mở | Code review | Có thể cần quy trình vận hành đối với khách đang giữ/chờ xác minh; không tự hủy/refund |
| Account/customer profile email/phone không unique | Schema | Không khẳng định chống trùng danh tính theo các field này |
| Tên/note hủy nối với note cũ bị giới hạn VARCHAR | Code review, cần case biên | Phải thử note dài ở thay đổi tương lai; không tự cắt dữ liệu tại đây |
| Public search không có pagination backend | Triển khai hiện tại | Tải nhiều card có thể ảnh hưởng hiệu năng khi quy mô lớn; chưa có benchmark/load test |
| Cấp lại account/phân công nhiều cơ sở, reset/MFA, reviews/favorites/map/events | Chưa triển khai như workflow đầy đủ | Không đưa vào tiêu chí nghiệm thu chức năng hiện có chỉ vì có nhãn UI |

Không phải mọi rủi ro trên là bug đã tái hiện. Muốn sửa cần nhiệm vụ/phạm vi riêng và test trước/sau; không dùng tài liệu để hợp thức hóa hành vi sai hoặc thay policy ngầm.

<a id="developer"></a>
## 25. Tham chiếu phát triển và vận hành

### 25.1 Điểm bắt đầu cho người mới

1. Đọc mục domain/quyền và [schema chính](../database/quanly_chuoi_san_the_thao.sql); phân biệt account, employee, customer, company, facility.
2. Đọc [front controller](../public/index.php), [Router](../core/Router.php), [View](../core/View.php), [AuthService](../app/services/AuthService.php), [FacilityScope](../app/services/FacilityScope.php).
3. Theo một route từ [routes/web.php](../routes/web.php) và các file require sang controller → service → SQL → view/JS; đừng suy chức năng từ file view chưa được route dùng.
4. Với booking, đọc theo thứ tự selection/quote/confirm trong BookingService, receipt upload, finalize, inventory, invoice, rồi expiry/read helpers. Không bắt đầu sửa từ countdown hoặc badge.
5. Đọc tests và báo cáo phù hợp, kiểm môi trường trước khi chạy. Lưu lại branch/HEAD/database test và artifact do mình tạo nếu sau này có nhiệm vụ kiểm thử.

### 25.2 Bản đồ truy vết theo yêu cầu thay đổi

| Câu hỏi/yêu cầu | Nơi đọc đầu tiên | Đối chiếu bắt buộc |
|---|---|---|
| Login sai đích/role không hợp lệ | AuthController/AuthService/Session/middleware | intended history vs booking_return, active parents |
| Đổi công ty/cơ sở hoặc cấp account | EmployeeService/AccountService/NhanVien | role cấp dưới, scope, active, unique/rowlock |
| Giờ cơ sở/sân ngừng ảnh hưởng booking | CoSoService/SanService và model guard | review không timeout, pending live, prices và references |
| Khung giá không áp/overlap | BangGiaService/BookingPricingService | Day category, hiệu lực inclusive, slot30, parent locks |
| Tạm tính/dịch vụ không đồng bộ | BookingController review/BookingService/booking.js | Response HTML, fingerprint, applied vs candidate, lỗi backend |
| Đặt trùng/giữ tồn sai | BookingService lockScope, CourtScheduleService, Booking::reserved | Tất cả writer/transaction cùng tài nguyên, multi-court |
| Gửi ảnh rồi vẫn pending/ảnh mất | BookingReceiptService/ReceiptImage/ThanhToan | explicit field vs legacy tag, file tồn tại, owner, deadline tx |
| Duyệt/thanh toán/hóa đơn không nguyên tử | BookingManagementService finalize, InventoryService, InvoiceService | raw state locks, receipt version/actual money, rollback |
| Pending quá hạn hiển thị lệch | Booking effective helper, AdminBooking, DashboardService/Model | Một cutoff, COUNT/filter/SELECT, protection, job raw writer |
| Raw expired chưa được ghi | bin/expire-bookings.php, Booking::expire | Scheduler thực tế, log/exit/more_pending, không chạy GET mutation |
| Lệch doanh thu | Dashboard paid predicate và receivedAt | Amount/actual, manual vs bank evidence, scope/kỳ, reconcile riêng |
| Khách thấy dữ liệu công ty khác | ManagedCustomer/CustomerManagementService + route | Scoped B aggregation, detail ownership, không lọc client |
| Hóa đơn cũ đổi tên hoặc list lỗi | HoaDon/InvoiceService và invoice view | Monetary snapshots vs catalog description, per_page default |

### 25.3 Cấu hình và triển khai cần kiểm tra

Tên biến môi trường dùng trong source: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_BASE_PATH`. Không copy `.env` thật vào tài liệu/issue/PR. Cấu hình PDO từ [config/database.php](../config/database.php); URL/base từ helper/config ứng dụng.

Code dùng tính năng PHP 8.x như match, constructor promotion, union types và str_* helpers. Composer.json chưa khai báo đầy đủ platform requirements, vì vậy không coi `composer install` đơn thuần là xác minh môi trường. Cần kiểm phiên bản PHP thực dùng, PDO MySQL, mbstring, fileinfo, cURL và các extension phục vụ code/CLI/test tương ứng; một số test dùng SQLite khác database production.

Document root nên trỏ `public/`, hoặc phải kiểm rewrite khi đặt dưới htdocs. Root `.htaccess` hiện có `RewriteBase /QuanLyDatSan/` trong khi đường workspace là `BaiTapNhomPHP`; đây là cấu hình cần đối chiếu deployment, không phải bảo đảm URL gốc đúng. Không expose `.env`, database dumps, vendor, storage hoặc source. Cần kiểm webserver thực thi `.htaccess`; private receipt endpoint không thay thế cấu hình document root an toàn.

Storage dùng cho receipt/cache/throttle/log phải có quyền ghi cần thiết, không cấp quyền rộng tùy tiện. HTTPS cần để Secure cookie thực sự được bật. SQL session/PHP cùng HCM nhưng hệ điều hành/CLI/DB privileges và scheduler working directory vẫn phải kiểm ở môi trường triển khai.

[create-local-admin.php](../scripts/create-local-admin.php) là CLI local có cờ explicit và kiểm host/quyền; thông tin tài khoản từ môi trường gọi script, không có credential mặc định trong seed. Không chạy script chỉ để đọc tài liệu; không dùng tài khoản local làm tài khoản production.

### 25.4 Quy trình bảo trì có kiểm soát

- Trước thay đổi: ghi Git status/branch/HEAD, xác định file đã sửa của người khác; đọc route/controller/service/schema và invariant liên quan.
- Không đổi raw state hay cấu trúc API để sửa một nhãn UI; sửa read-model hoặc writer đúng ranh giới theo yêu cầu đã duyệt.
- Thay schema cần kế hoạch cài mới **và** nâng cấp, FK/index/check/unique, dữ liệu legacy và rollback; không import lại schema thật.
- Với thay đổi concurrency: test cùng sân, khác sân, multi-court, dịch vụ cuối kho, retry same key, upload sát deadline, approve vs expire, rollback invoice/stock.
- Với thay đổi tài chính: giữ snapshot, điều kiện paid/review/reconcile, một invoice/một deduct; test late money không tự restore sân.
- Với thay đổi scope: kiểm direct URL/POST/JSON/ảnh/invoice, KH khác, CT khác, CS/NV khác; không chỉ kiểm menu.
- Với frontend: giữ hook `data-*`, CSRF, applied fingerprint, response contract; test lỗi/timeout không giả success.
- Mọi test có ghi phải dùng DB test độc lập đã xác minh từ chính connection được test dùng; không lấy tên file hoặc biến shell làm bảo đảm duy nhất.

### 25.5 Các phần cần giữ ổn định khi mở rộng

Ưu tiên bảo toàn protocol khóa và owner, semantics pending/review, deadline bất biến, money snapshot, request idempotency, inventory hook trong transaction, invoice payment ownership và paid revenue predicate. Không thêm trạng thái payment review/TU_CHOI chỉ để nhãn dễ đọc; không khôi phục expired bằng GET; không sửa old booking hàng loạt khi chưa kiểm slot/receipt/tiền.

Những hướng mở rộng có căn cứ từ placeholder/hợp đồng hiện có là adapter giao dịch ngân hàng đáng tin cậy, review/rules/gallery đầy đủ, bản đồ/favorite/đặt sự kiện, vòng đời thuê trả dụng cụ và quy trình hoàn tất booking. Chúng là **định hướng hoặc khoảng trống**, không phải chức năng đang chạy. Thiết kế mới phải có yêu cầu nghiệp vụ riêng, không tự triển khai theo danh sách này.

### 25.6 Duy trì tài liệu

Khi sửa một workflow, cập nhật cùng lúc mô tả chức năng, state matrix, quyền, routes, dữ liệu và test reference liên quan trong tài liệu này. Ghi branch/HEAD/ngày mới; chỉ đánh dấu runtime đã xác minh khi có bằng chứng phiên bản tương ứng. Các tài liệu PR và báo cáo vẫn giữ giá trị lịch sử, không được thay chứng cứ hiện tại bằng kết luận cũ.

Vòng rà soát tài liệu phải kiểm lại liên kết nguồn, tên field/state/role, route có tồn tại, quyền đặc thù, diagram với transaction thực tế và việc không chứa secrets/PII. Không sửa source để ép khớp tài liệu. Nếu source và nghiệp vụ mong muốn khác nhau, ghi rõ bất nhất, mức xác minh và câu hỏi cần chủ dự án quyết định.
