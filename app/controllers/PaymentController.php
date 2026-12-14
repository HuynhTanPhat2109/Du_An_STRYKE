<?php

namespace App\Controllers;

use App\Models\TaiKhoanNganHang;
use App\Models\ThanhToan;
use App\Services\PaymentService;
use App\Services\VietQRService;
use Core\Application;
use Core\Controller;
use Core\HttpException;
use DateTimeImmutable;
use DateTimeZone;

final class PaymentController extends Controller
{
    private PaymentService $paymentService;
    private ThanhToan $thanhToanModel;
    private TaiKhoanNganHang $bankModel;
    private VietQRService $vietQrService;

    public function __construct(private Application $app)
    {
        $pdo = $app->pdo();
        $this->thanhToanModel = new ThanhToan($pdo);
        $this->bankModel = new TaiKhoanNganHang($pdo);
        $this->vietQrService = new VietQRService();
        $this->paymentService = new PaymentService($pdo, $this->thanhToanModel, $this->bankModel, $this->vietQrService);
    }

    /**
     * Xác thực người dùng và kiểm tra quyền sở hữu booking (chống IDOR).
     *
     * @param bool $isJsonEndpoint Trả về JSON nếu là API
     * @return array [$user, $payment]
     * @throws HttpException
     */
    private function requireAuthorizedPayment(bool $isJsonEndpoint = false): array
    {
        $user = $this->app->auth()->user();
        if (!$user) {
            if ($isJsonEndpoint) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Vui lòng đăng nhập để thực hiện.']);
                exit;
            }
            header('Location: ' . url('/login'), true, 303);
            exit;
        }

        if (($user['ten_vai_tro'] ?? '') !== 'KHACH_HANG') {
            if ($isJsonEndpoint) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Chức năng chỉ dành cho tài khoản khách hàng.']);
                exit;
            }
            throw new HttpException(403, 'Chức năng chỉ dành cho tài khoản khách hàng.');
        }

        $id = $_GET['booking_id'] ?? null;
        $ref = $_GET['ref'] ?? null;
        $bookingId = is_string($id) ? filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        $reference = is_string($ref) && strlen($ref) <= 100 ? trim($ref) : '';

        $payment = null;
        if ($bookingId !== false) {
            $payment = $this->paymentService->getPaymentByBooking($bookingId);
        } elseif ($id === null && $reference !== '') {
            $payment = $this->paymentService->getPaymentByReference($reference);
        }

        $customerId = (int) ($user['ma_khach_hang'] ?? 0);
        if (!$payment || (int) ($payment['ma_khach_hang'] ?? 0) !== $customerId) {
            if ($isJsonEndpoint) {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Không tìm thấy thông tin thanh toán.']);
                exit;
            }
            throw new HttpException(404, 'Không tìm thấy thông tin thanh toán.');
        }

        return [$user, $payment];
    }

    /**
     * Hiển thị trang thanh toán VietQR cho khách hàng.
     */
    public function show(): void
    {
        [$user, $payment] = $this->requireAuthorizedPayment(false);

        header('Location: ' . url('/booking/wait') . '&id=' . (int)$payment['ma_dat_san'], true, 303);
    }

    /**
     * Endpoint API (AJAX Polling) để trình duyệt kiểm tra xem thanh toán đã hoàn thành hay chưa.
     */
    public function status(): void
    {
        [$user, $payment] = $this->requireAuthorizedPayment(true);

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        // Same read-only effective state as history/wait.
        $booking = (new \App\Services\BookingService($this->app->pdo()))->inspect(
            (int)$payment['ma_dat_san'], (int)$user['ma_khach_hang']
        );
        $states = (new \App\Models\Booking($this->app->pdo()))->effectiveStates((int) $payment['ma_dat_san']);
        if ($states) {
            $booking['trang_thai_dat_san'] = $states['booking_status'];
            $payment['trang_thai'] = $states['payment_status'];
        }
        $isExpired = $booking['trang_thai_dat_san'] === 'HET_HAN';
        $isSuccess = in_array($booking['trang_thai_dat_san'], ['DA_XAC_NHAN', 'HOAN_THANH'], true)
            && $payment['trang_thai'] === 'THANH_CONG';

        echo json_encode([
            'payment_id' => (int) $payment['ma_thanh_toan'],
            'booking_id' => (int) $payment['ma_dat_san'],
            'reference_code' => $payment['ma_tham_chieu'],
            'payment_status' => $payment['trang_thai'],
            'booking_status' => $booking['trang_thai_dat_san'],
            'is_confirmed' => $isSuccess,
            'is_expired' => $isExpired && !$isSuccess,
        ]);
    }

    /**
     * Endpoint proxy phục vụ ảnh VietQR trực tiếp từ domain nội bộ ('self').
     * Giải quyết triệt để rào cản Content-Security-Policy (img-src 'self').
     */
    public function qrImage(): void
    {
        header('Cache-Control: private, no-store');
        [$user, $payment] = $this->requireAuthorizedPayment(false);

        if ($payment['trang_thai_dat_san'] !== 'CHO_THANH_TOAN'
            || $payment['trang_thai'] !== 'CHO_THANH_TOAN'
            || empty($payment['het_han_giu_san_luc'])
            || new DateTimeImmutable($payment['het_han_giu_san_luc'], new DateTimeZone('Asia/Ho_Chi_Minh')) <= PaymentService::now()) {
            throw new HttpException(409, 'Yêu cầu thanh toán không còn hiệu lực.');
        }

        $facilityId = (int) $payment['ma_co_so'];
        $bankAccount = $this->bankModel->getDefaultByFacility($facilityId);

        if (!$bankAccount) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Cơ sở chưa cấu hình tài khoản ngân hàng.');
        }

        $imageData = $this->vietQrService->fetchQrImage(
            $bankAccount['ma_bin'],
            $bankAccount['so_tai_khoan'],
            $payment['so_tien'],
            '',
            $bankAccount['ten_chu_tai_khoan']
        );

        $mime = $imageData === null ? null : VietQRService::imageMime($imageData);
        if ($mime === null) {
            http_response_code(503);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Chưa tải được ảnh VietQR hợp lệ. Vui lòng thử lại.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        if ($mime === 'image/svg+xml') {
            header("Content-Security-Policy: sandbox; default-src 'none'; img-src data:; style-src 'unsafe-inline'");
        }
        if (($_GET['download'] ?? '') === '1') {
            $extensions = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/svg+xml' => 'svg'];
            header('Content-Disposition: attachment; filename="VietQR_DonHang_' . (int) $payment['ma_dat_san'] . '.' . $extensions[$mime] . '"');
        }
        header('Content-Length: ' . strlen($imageData));
        echo $imageData;
    }
}
