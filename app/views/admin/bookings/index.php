<?php
$bodyClass = 'page-catalog';
$bookingStatusLabels = [
    'CHO_THANH_TOAN' => 'Chờ thanh toán',
    'CHO_XAC_NHAN' => 'Chờ xác nhận',
    'DA_XAC_NHAN' => 'Đã xác nhận',
    'HOAN_THANH' => 'Hoàn thành',
    'HET_HAN' => 'Hết hạn',
    'DA_HUY' => 'Đã hủy',
];

$paymentStatusLabels = [
    'CHO_THANH_TOAN' => 'Chờ thanh toán',
    'CHO_XAC_NHAN' => 'Chờ xác nhận',
    'THANH_CONG' => 'Thành công',
    'CAN_DOI_SOAT' => 'Cần đối soát',
    'HET_HAN' => 'Hết hạn',
    'HUY' => 'Đã hủy',
];
$roleRoot = match ($scope['role'] ?? '') {
    'QUAN_LY_CONG_TY' => ['/company', 'Công ty'],
    'QUAN_LY_CO_SO' => ['/facility', 'Cơ sở'],
    'NHAN_VIEN' => ['/staff', 'Cơ sở'],
    default => ['/admin', 'Quản trị'],
};
?>
<section class="container catalog-page catalog-workspace admin-list booking-admin-list">
    <nav class="catalog-nav" aria-label="Điều hướng quản lý booking">
        <a href="<?= e(url($roleRoot[0])) ?>"><?= e($roleRoot[1]) ?></a>
        <span aria-hidden="true">/</span>
        <a href="<?= e(url('/admin/bookings')) ?>" aria-current="page">Quản lý booking</a>
    </nav>

    <header class="catalog-heading">
        <div>
            <p class="eyebrow">STRYKE / VẬN HÀNH</p>
        </div>
        <div>
            <span class="catalog-status" data-status="HOAT_DONG" style="font-size: 0.95rem; padding: 8px 14px;">
                Tổng cộng: <strong><?= number_format($total) ?></strong> đơn
            </span>
        </div>
    </header>

    <?php if (!empty($notice)): ?>
        <p class="alert alert--success" role="status" style="margin-bottom: 20px;"><?= e($notice) ?></p>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <p class="alert alert--danger" role="alert" style="margin-bottom: 20px;"><?= e($error) ?></p>
    <?php endif; ?>

    <?php
    $toolbarUi = 'modern';
    $listPath = '/admin/bookings';
    $listLabel = 'đơn đặt sân';
    $toolbarOptions = ['showTotal' => false, 'pageSize' => [10, 20, 50], 'searchMaxLength' => 100];
    $filterFields = [
        'q' => ['label' => 'Tìm theo mã, tên hoặc số điện thoại'],
        'date_type' => ['label' => 'Loại ngày', 'default' => 'ngay_choi', 'allowAll' => false, 'options' => ['ngay_choi' => 'Ngày chơi', 'ngay_tao' => 'Ngày đặt đơn']],
        'dates' => ['type' => 'date_range', 'label' => 'Khoảng ngày', 'names' => ['date_from', 'date_to']],
        'amount' => ['type' => 'range', 'label' => 'Tổng tiền', 'names' => ['amount_min', 'amount_max'],
            'min' => $amountBounds['min'] ?? null, 'max' => $amountBounds['max'] ?? null,
            'step' => '0.01', 'inputMin' => 0, 'inputStep' => '0.01', 'unit' => 'đ'],
    ];
    if ($scope['facility'] === null) {
        $filterFields['facility_id'] = ['label' => 'Cơ sở thể thao', 'options' => array_column($facilities, 'ten_co_so', 'ma_co_so')];
    }
    if (!empty($courts)) {
        $filterFields['court_id'] = ['label' => 'Sân', 'options' => array_column($courts, 'ten_san', 'ma_san')];
    }
    $filterFields['booking_status'] = ['label' => 'Trạng thái booking', 'options' => $bookingStatusLabels];
    $filterFields['payment_status'] = ['label' => 'Trạng thái thanh toán', 'options' => $paymentStatusLabels];
    $listDetailQuery = '&' . http_build_query(['list' => array_replace($filters, ['page' => $page])]);
    require __DIR__ . '/../partials/list-toolbar.php';
    ?>

    <!-- BẢNG DANH SÁCH BOOKING -->
    <div class="catalog-table-wrap" tabindex="0" role="region" aria-label="Danh sách đơn đặt sân" style="background: var(--surface, #fff); border: 1px solid var(--border, #e0e0e0); border-radius: 8px; overflow-x: auto;">
        <table class="catalog-table" style="width: 100%; border-collapse: collapse; text-align: left;">
            <thead>
                <tr style="border-bottom: 2px solid var(--border, #e0e0e0); background: #f8faf9;">
                    <th class="list-stt" scope="col" style="padding: 12px 14px;">STT</th>
                    <th scope="col" style="padding: 12px 14px;">Mã đơn / Mã CK</th>
                    <th scope="col" style="padding: 12px 14px;">Khách hàng</th>
                    <th scope="col" style="padding: 12px 14px;">Cơ sở & Sân</th>
                    <th scope="col" style="padding: 12px 14px;">Lịch chơi</th>
                    <th scope="col" style="padding: 12px 14px;">Tổng tiền</th>
                    <th scope="col" style="padding: 12px 14px;">Trạng thái Booking</th>
                    <th scope="col" style="padding: 12px 14px;">Thanh toán</th>
                    <th class="booking-row-actions" scope="col">Thao tác</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $index => $row): ?>
                <?php
                $bookingSt = $row['trang_thai_dat_san'];
                $paymentSt = $row['trang_thai_thanh_toan'] ?? 'CHO_THANH_TOAN';
                $stt = ($page - 1) * $per_page + $index + 1;

                // Logic hiển thị thực tế: Nếu khách đã gửi ảnh biên lai và đơn chuyển sang CHO_XAC_NHAN,
                // thì trạng thái thanh toán hiển thị là CHO_XAC_NHAN (Chờ xác nhận), không để "Chờ thanh toán"
                $effectivePaymentSt = ($bookingSt === 'CHO_XAC_NHAN' && $paymentSt === 'CHO_THANH_TOAN')
                    ? 'CHO_XAC_NHAN'
                    : $paymentSt;

                // Màu trạng thái booking
                $bookingColor = match ($bookingSt) {
                    'DA_XAC_NHAN', 'HOAN_THANH' => 'background: #e6f4ea; color: #137333;',
                    'CHO_THANH_TOAN' => 'background: #f1f3f4; color: #5f6368;',
                    'CHO_XAC_NHAN' => 'background: #fef7e0; color: #b06000; border: 1px solid #f9ab00; font-weight: 600;',
                    'HET_HAN' => 'background: #f1f3f4; color: #5f6368;',
                    'DA_HUY' => 'background: #fce8e6; color: #c5221f;',
                    default => 'background: #edf0ee; color: #52635a;',
                };

                // Màu trạng thái thanh toán
                $paymentColor = match ($effectivePaymentSt) {
                    'THANH_CONG' => 'background: #e6f4ea; color: #137333;',
                    'CAN_DOI_SOAT' => 'background: #fce8e6; color: #c5221f; font-weight: bold; border: 1px solid #ea4335;',
                    'CHO_XAC_NHAN' => 'background: #fef7e0; color: #b06000; border: 1px solid #f9ab00; font-weight: 600;',
                    'CHO_THANH_TOAN' => 'background: #f1f3f4; color: #5f6368;',
                    default => 'background: #f1f3f4; color: #5f6368;',
                };
                ?>
                <tr style="border-bottom: 1px solid var(--border, #eee);">
                    <td class="list-stt" style="padding: 12px 14px;"><?= $stt ?></td>
                    <td style="padding: 12px 14px;">
                        <a href="<?= e(url('/admin/bookings/show') . '&id=' . $row['ma_dat_san'] . $listDetailQuery) ?>" style="font-weight: 700; color: #1a73e8; text-decoration: none;">
                            #<?= e($row['ma_dat_san']) ?>
                        </a>
                        <?php if (!empty($row['ma_tham_chieu'])): ?>
                            <div style="font-size: 0.8rem; color: #555; font-family: monospace; margin-top: 2px;">
                                <?= e($row['ma_tham_chieu']) ?>
                            </div>
                        <?php endif; ?>
                        <div style="font-size: 0.75rem; color: #888; margin-top: 2px;">
                            <?= e(date('d/m/Y H:i', strtotime($row['ngay_tao']))) ?>
                        </div>
                    </td>
                    <td style="padding: 12px 14px;">
                        <strong style="display: block; font-size: 0.95rem;"><?= e($row['ten_khach_hang']) ?></strong>
                        <span style="font-size: 0.85rem; color: #666;"><?= e($row['sdt_khach_hang']) ?></span>
                    </td>
                    <td style="padding: 12px 14px;">
                        <span style="display: block; font-weight: 600; color: #222;"><?= e($row['ten_co_so']) ?></span>
                        <small style="color: #666;"><?= e($row['cac_san'] ?: 'Chưa chọn sân') ?></small>
                    </td>
                    <td style="padding: 12px 14px;">
                        <?php if ($row['ngay_choi_dau']): ?>
                            <div style="font-weight: 600; color: #2d3748;">
                                <?= e(date('d/m/Y', strtotime($row['ngay_choi_dau']))) ?>
                            </div>
                            <small style="color: #555;">
                                <?= e(substr($row['gio_bat_dau_som'], 0, 5)) ?> – <?= e(substr($row['gio_ket_thuc_muon'], 0, 5)) ?>
                            </small>
                        <?php else: ?>
                            <span style="color: #999;">—</span>
                        <?php endif; ?>
                    </td>
                    <td style="padding: 12px 14px; font-weight: 700; color: #0f5132;">
                        <?= number_format((float) $row['tong_tien_tam_tinh'], 0, ',', '.') ?> đ
                    </td>
                    <td style="padding: 12px 14px;">
                        <span style="display: inline-block; padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; font-weight: 600; <?= $bookingColor ?>">
                            <?= e($bookingStatusLabels[$bookingSt] ?? $bookingSt) ?>
                        </span>
                        <?php if ($bookingSt === 'CHO_THANH_TOAN' && !empty($row['het_han_giu_san_luc'])): ?>
                        <?php endif; ?>
                    </td>
                    <td style="padding: 12px 14px;">
                        <span style="display: inline-block; padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; font-weight: 600; <?= $paymentColor ?>">
                            <?= e($paymentStatusLabels[$effectivePaymentSt] ?? $effectivePaymentSt) ?>
                        </span>
                    </td>
                    <td class="booking-row-actions">
                        <?php
                        $actions = App\Services\BookingManagementService::actions($row);
                        $bookingIcons = [
                            'view' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
                            'confirm' => '<circle cx="12" cy="12" r="9"/><path d="m7 12 3 3 7-7"/>',
                            'cancel' => '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6m0-6-6 6"/>',
                            'reconcile' => '<path d="M14 3H5v18h14V8l-5-5Zm0 0v5h5M8 12h8m-8 4h4"/>',
                        ];
                        ob_start(); ?>
                        <a class="list-action list-action--view" role="menuitem" href="<?= e(url('/admin/bookings/show?id=' . $row['ma_dat_san']) . $listDetailQuery) ?>"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><?= $bookingIcons['view'] ?></svg><span>Xem chi tiết</span></a>
                        <?php if ($actions['view_reconciliation']): ?><a class="list-action list-action--reconcile" role="menuitem" href="<?= e(url('/admin/bookings/show?id=' . $row['ma_dat_san']) . $listDetailQuery . '#booking-operations') ?>"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><?= $bookingIcons['reconcile'] ?></svg><span>Xem đối soát</span></a><?php endif; ?>
                        <?php foreach (['confirm' => 'Xác nhận thanh toán', 'cancel' => 'Từ chối / Hủy', 'reconcile' => $actions['late'] ? 'Ghi nhận tiền chuyển muộn' : 'Đối soát giao dịch'] as $action => $label): if (!$scope['can_confirm'] || !$actions[$action]) continue; ?>
                        <button class="list-action list-action--<?= e($action) ?>" role="menuitem" type="button" data-booking-action="<?= e($action) ?>" data-booking-target="booking-dialog-<?= (int) $row['ma_dat_san'] ?>"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><?= $bookingIcons[$action] ?></svg><span><?= e($label) ?></span></button>
                        <?php endforeach; ?>
                        <?php $rowMenuContent = ob_get_clean(); $rowMenuId = 'booking-menu-' . $row['ma_dat_san']; $rowMenuLabel = 'booking #' . $row['ma_dat_san']; $rowMenuHasForms = false; $rowMenuUsePopover = true; require dirname(__DIR__) . '/partials/row-menu.php'; ?>
                    </td>
                </tr>
            <?php endforeach; ?>

            <?php if (!$items): ?>
                <tr>
                    <td colspan="9" style="padding: 30px; text-align: center; color: #666;">
                        Không tìm thấy đơn đặt sân nào phù hợp với bộ lọc hiện tại.
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php require __DIR__ . '/receipt-viewer.php'; ?>
    <?php foreach ($items as $row):
        $actions = App\Services\BookingManagementService::actions($row);
        $paymentSt = $row['trang_thai_thanh_toan'] ?? '';
        if ($scope['can_confirm'] && ($actions['confirm'] || $actions['cancel'] || $actions['reconcile'])) require __DIR__ . '/action-dialog.php';
    endforeach; ?>
    <?php if (!empty($validationErrors)): ?><div class="alert alert--danger" role="alert"><ul><?php foreach ($validationErrors as $message): ?><li><?= e($message) ?></li><?php endforeach; ?></ul><button type="button" class="btn btn--outline" data-booking-action="<?= e($oldInput['booking_action'] ?? '') ?>" data-booking-target="booking-dialog-<?= (int) ($oldInput['id'] ?? 0) ?>">Mở lại thông tin vừa nhập</button></div><?php endif; ?>
    <script src="<?= e(base_path() . '/assets/js/booking-actions.js?v=' . filemtime(dirname(__DIR__, 4) . '/public/assets/js/booking-actions.js')) ?>" defer></script>
    <!-- PHÂN TRANG -->
    <?php if ($pages > 1): ?>
        <nav class="catalog-pagination" aria-label="Phân trang đơn đặt sân" style="margin-top: 24px; display: flex; justify-content: center; gap: 8px;">
            <?php for ($p = 1; $p <= $pages; $p++): ?>
                <?php
                $pageParams = array_replace($filters, ['page' => $p, 'route' => '/admin/bookings']);
                $pageUrl = base_path() . '/index.php?' . http_build_query($pageParams);
                ?>
                <a class="btn <?= $p === $page ? 'btn--primary' : 'btn--outline' ?>" href="<?= e($pageUrl) ?>" style="padding: 6px 12px;">
                    <?= $p ?>
                </a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</section>
