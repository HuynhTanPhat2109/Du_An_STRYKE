<?php
$bodyClass = 'page-catalog';
$listPath = ($managementRoot ?? '/admin') . '/bang-gia';
$listLabel = 'bảng giá';
$formatPrice = require __DIR__ . '/format-price.php';
$dayLabels = ['NGAY_THUONG' => 'Ngày thường (T2–T6)', 'CUOI_TUAN' => 'Cuối tuần (T7–CN)'];
$statusLabels = ['DANG_AP_DUNG' => 'Đang áp dụng', 'NGUNG' => 'Ngừng áp dụng'];
$filterFields = [
    'q' => ['label' => 'Tên bảng giá'],
    'ma_co_so' => ['label' => 'Cơ sở', 'options' => array_column(array_map(static fn($f) => $f + ['label' => $f['ten_co_so'] . ' — ' . $f['ten_cong_ty']], $facilities), 'label', 'ma_co_so')],
    'ma_loai_san' => ['label' => 'Loại sân', 'options' => array_column(array_map(static fn($t) => $t + ['label' => $t['ten_bo_mon'] . ' — ' . $t['ten_loai_san']], $types), 'label', 'ma_loai_san')],
    'loai_ngay' => ['label' => 'Loại ngày', 'options' => $dayLabels],
    'trang_thai' => ['label' => 'Trạng thái', 'type' => 'radio', 'options' => ['' => 'Tất cả'] + $statusLabels],
];
$listUi = 'modern';
$formModalId = 'admin-price-form';
$toolbarOptions = [
    'liveSearch' => true,
    'sorts' => App\Services\AdminListService::PRICE_SORTS,
    'searchPlaceholder' => 'Tìm bảng giá…',
    'create' => ($canCreate ?? true) ? [
        'url' => admin_context_url($listPath . '/create', $filters),
        'label' => 'Thêm bảng giá',
        'modal' => $formModalId,
    ] : null,
];
?>
<section class="admin-ui" aria-labelledby="admin-page-title" data-list-search data-list-search-url="<?= e(admin_context_url($listPath, $filters)) ?>">
    <?php if (!empty($notice) && empty($listFragment)): ?><p class="ui-alert ui-alert--success" role="status"><?= e($notice) ?></p><?php endif; ?>
    <?php require __DIR__ . '/../partials/list-toolbar.php'; ?>
    <p class="form-hint">Đơn giá tính theo VNĐ/giờ. Thời hạn áp dụng tính cả ngày bắt đầu và ngày kết thúc.</p>
    <section class="ui-list" aria-label="Danh sách bảng giá">
        <p class="ui-list-search-status" data-list-search-status role="status" hidden></p>
        <div class="ui-table-scroll" tabindex="0" role="region" aria-label="Danh sách bảng giá">
            <table class="ui-table">
                <thead><tr><th class="ui-col-index" scope="col">STT</th><th class="cell-text" scope="col">Tên bảng giá</th><th class="cell-text" scope="col">Cơ sở</th><th class="cell-text" scope="col">Bộ môn / Loại sân</th><th scope="col">Loại ngày</th><th scope="col">Khung giờ</th><th scope="col">Đơn giá</th><th scope="col">Trạng thái</th><th scope="col" class="ui-cell-actions"><span class="ui-sr-only">Thao tác</span></th></tr></thead>
                <tbody data-list-search-region="rows">
                <?php foreach ($items as $index => $row): ?>
                    <tr>
                        <td class="ui-col-index" data-label="STT"><?= e(($page - 1) * $filters['per_page'] + $index + 1) ?></td>
                        <th scope="row" class="ui-cell-name"><span class="pricing-copy" title="<?= e($row['ten_bang_gia']) ?>"><?= e($row['ten_bang_gia']) ?></span></th>
                        <td class="data-list-facility cell-text" data-label="Cơ sở"><a class="admin-table-link pricing-copy pricing-facility" title="<?= e($row['ten_co_so']) ?>" href="<?= e(url(($managementRoot ?? '/admin') . '/co-so/show') . '&id=' . $row['ma_co_so']) ?>"><?= e($row['ten_co_so']) ?></a></td>
                        <td class="data-list-name cell-text" data-label="Bộ môn / Loại sân"><?php if ($canDelete ?? true): ?><a class="admin-table-link pricing-type" title="<?= e($row['ten_bo_mon'] . ' / ' . $row['ten_loai_san']) ?>" href="<?= e(url('/admin/loai-san/show') . '&id=' . $row['ma_loai_san']) ?>"><?php endif; ?><small class="workspace-secondary"><?= e($row['ten_bo_mon']) ?></small><span class="pricing-copy"><?= e($row['ten_loai_san']) ?></span><?php if ($canDelete ?? true): ?></a><?php endif; ?></td>
                        <td data-label="Loại ngày"><span><?= $row['loai_ngay'] === 'CUOI_TUAN' ? 'Cuối tuần' : 'Ngày thường' ?></span><small class="workspace-secondary pricing-secondary"><?= $row['loai_ngay'] === 'CUOI_TUAN' ? '(T7–CN)' : '(T2–T6)' ?></small></td>
                        <td class="pricing-hours" data-label="Khung giờ"><time><?= e(substr($row['gio_bat_dau'], 0, 5)) ?></time> – <time><?= e(substr($row['gio_ket_thuc'], 0, 5)) ?></time></td>
                        <td data-label="Đơn giá"><data class="pricing-money" title="<?= e($formatPrice($row['don_gia'])) ?>" value="<?= e($row['don_gia']) ?>"><?= e($formatPrice($row['don_gia'])) ?></data></td>
                        <td data-label="Trạng thái"><?php $badgeStatus = $row['trang_thai']; require __DIR__ . '/../partials/status-badge.php'; ?></td>
                        <td class="ui-cell-actions" data-label="Thao tác"><?php $recordId = $row['ma_bang_gia']; require __DIR__ . '/../partials/list-actions.php'; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$items): ?><tr><td colspan="9"><div class="ui-empty">Không có bảng giá phù hợp. Hãy thay đổi bộ lọc hoặc thêm bảng giá.</div></td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php require __DIR__ . '/../partials/pagination.php'; ?>
    </section>
</section>
<?php if (empty($listFragment)): ?>
    <?php if ($canCreate ?? true): $formModalSize = 'large'; require __DIR__ . '/../partials/form-modal.php'; endif; ?>
<?php endif; ?>
