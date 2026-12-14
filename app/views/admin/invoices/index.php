<?php
$bodyClass = 'page-catalog';
$statusLabels = [
    'DA_LAP' => 'Đã lập',
    'HUY' => 'Đã hủy',
];
$roleRoot = match ($scope['role'] ?? '') {
    'QUAN_LY_CONG_TY' => ['/company', 'Công ty'],
    'QUAN_LY_CO_SO' => ['/facility', 'Cơ sở'],
    'NHAN_VIEN' => ['/staff', 'Cơ sở'],
    default => ['/admin', 'Quản trị'],
};
?>
<section class="container catalog-page catalog-workspace admin-list invoice-list">
    <nav class="catalog-nav" aria-label="Điều hướng quản lý hóa đơn">
        <a href="<?= e(url($roleRoot[0])) ?>"><?= e($roleRoot[1]) ?></a>
        <span aria-hidden="true">/</span>
        <a href="<?= e(url('/admin/invoices')) ?>" aria-current="page">Quản lý hóa đơn</a>
    </nav>

    <header class="catalog-heading">
        <div>
            <p class="eyebrow">STRYKE / KẾ TOÁN &amp; VẬN HÀNH</p>
        </div>
        <div>
            <span class="catalog-status" data-status="HOAT_DONG" style="font-size: 0.95rem; padding: 8px 14px;">
                Tổng cộng: <strong><?= number_format($total) ?></strong> hóa đơn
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
    $listPath = '/admin/invoices';
    $listLabel = 'hóa đơn';
    $toolbarOptions = ['showTotal' => false, 'pageSize' => [10, 20, 50], 'searchMaxLength' => 100];
    $filterFields = [
        'q' => ['label' => 'Tìm theo mã, tên hoặc số điện thoại'],
        'dates' => ['type' => 'date_range', 'label' => 'Khoảng ngày', 'names' => ['date_from', 'date_to']],
        'amount' => ['type' => 'range', 'label' => 'Tổng tiền', 'names' => ['amount_min', 'amount_max'],
            'min' => $amountBounds['min'] ?? null, 'max' => $amountBounds['max'] ?? null,
            'step' => '0.01', 'inputMin' => 0, 'inputStep' => '0.01', 'unit' => 'đ'],
    ];
    if ($scope['facility'] === null) {
        $filterFields['facility_id'] = ['label' => 'Cơ sở thể thao', 'options' => array_column($facilities, 'ten_co_so', 'ma_co_so')];
    }
    $filterFields['status'] = ['label' => 'Trạng thái', 'options' => $statusLabels];
    $listDetailQuery = '&' . http_build_query(['list' => array_replace($filters, ['page' => $page])]);
    require __DIR__ . '/../partials/list-toolbar.php';
    ?>

    <!-- BẢNG DANH SÁCH HÓA ĐƠN -->
    <div class="catalog-table-wrap" tabindex="0" role="region" aria-label="Danh sách hóa đơn">
        <table class="catalog-table">
            <colgroup><col class="invoice-col-stt"><col class="invoice-col-code"><col class="invoice-col-booking"><col><col><col><col><col class="invoice-col-date"><col class="invoice-col-status"><col class="invoice-col-actions"></colgroup>
            <thead>
                <tr>
                    <th class="list-stt" scope="col">STT</th>
                    <th scope="col">Số HĐ / Mã HĐ</th>
                    <th scope="col">Mã Booking</th>
                    <th scope="col">Khách hàng</th>
                    <th scope="col">Cơ sở thể thao</th>
                    <th scope="col">Tiền sân / Dịch vụ</th>
                    <th scope="col">Tổng tiền</th>
                    <th scope="col">Ngày lập</th>
                    <th scope="col">Trạng thái</th>
                    <th scope="col">Thao tác</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $index => $row): ?>
                <?php
                $stt = ($page - 1) * $per_page + $index + 1;
                ?>
                <tr>
                    <td class="list-stt" data-label="STT"><?= $stt ?></td>
                    <th scope="row" class="invoice-code">
                        <strong class="invoice-number">
                            <?= e($row['so_hoa_don'] ?: ('HD' . str_pad($row['ma_hoa_don'], 6, '0', STR_PAD_LEFT))) ?>
                        </strong>
                        <small class="workspace-secondary">ID: #<?= (int) $row['ma_hoa_don'] ?></small>
                    </th>
                    <td data-label="Mã Booking">
                        <a href="<?= e(url('/admin/bookings/show') . '&id=' . $row['ma_dat_san']) ?>" title="Xem chi tiết đơn booking">
                            #<?= (int) $row['ma_dat_san'] ?> ↗
                        </a>
                    </td>
                    <td data-label="Khách hàng">
                        <div><?= e($row['ten_khach_hang']) ?></div>
                        <small class="workspace-secondary"><?= e($row['sdt_khach_hang']) ?></small>
                    </td>
                    <td data-label="Cơ sở thể thao">
                        <span><?= e($row['ten_co_so']) ?></span>
                    </td>
                    <td class="invoice-amounts" data-label="Tiền sân / Dịch vụ">
                        <div>Sân: <?= number_format((float) $row['tien_san'], 0, ',', '.') ?> đ</div>
                        <div>DV: <?= number_format((float) $row['tien_dich_vu'], 0, ',', '.') ?> đ</div>
                    </td>
                    <td class="invoice-total" data-label="Tổng tiền">
                        <?= number_format((float) $row['tong_tien'], 0, ',', '.') ?> đ
                    </td>
                    <td data-label="Ngày lập">
                        <div class="invoice-date"><?= e(date('d/m/Y', strtotime($row['ngay_lap']))) ?></div>
                        <small class="workspace-secondary"><?= e(date('H:i:s', strtotime($row['ngay_lap']))) ?></small>
                    </td>
                    <td data-label="Trạng thái">
                        <span class="catalog-status<?= $row['trang_thai'] === 'HUY' ? ' invoice-status--cancelled' : '' ?>">
                            <?= e($statusLabels[$row['trang_thai']] ?? $row['trang_thai']) ?>
                        </span>
                    </td>
                    <td data-label="Thao tác">
                        <div class="invoice-actions" role="group" aria-label="Thao tác hóa đơn #<?= (int) $row['ma_hoa_don'] ?>">
                            <a class="btn btn--outline" href="<?= e(url('/admin/invoices/show') . '&id=' . $row['ma_hoa_don'] . $listDetailQuery) ?>" title="Xem chi tiết hóa đơn">
                                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 3h9l4 4v14H6zM14 3v5h5M9 12h7M9 16h5"/></svg>Chi tiết
                            </a>
                            <a class="btn btn--primary" href="<?= e(url('/admin/invoices/print') . '&id=' . $row['ma_hoa_don']) ?>" target="_blank" rel="noopener" title="Mở trang in hóa đơn trong tab mới">
                                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M7 8V3h10v5M7 17H4V9h16v8h-3M7 14h10v7H7zM16 11h1"/></svg>In
                            </a>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>

            <?php if (!$items): ?>
                <tr>
                    <td colspan="10">
                        Không tìm thấy hóa đơn nào phù hợp với bộ lọc hiện tại.
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- PHÂN TRANG -->
    <?php if ($pages > 1): ?>
        <nav class="catalog-pagination" aria-label="Phân trang hóa đơn" style="margin-top: 24px; display: flex; justify-content: center; gap: 8px;">
            <?php for ($p = 1; $p <= $pages; $p++): ?>
                <?php
                $pageParams = ['route' => '/admin/invoices', 'page' => $p, 'per_page' => $per_page] + $filters;
                $pageUrl = base_path() . '/index.php?' . http_build_query($pageParams);
                ?>
                <a class="btn <?= $p === $page ? 'btn--primary' : 'btn--outline' ?>" href="<?= e($pageUrl) ?>" style="padding: 6px 12px;">
                    <?= $p ?>
                </a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</section>
