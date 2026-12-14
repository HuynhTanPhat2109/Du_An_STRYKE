<?php
$bodyClass = 'page-catalog page-services';
$listLabel = 'dịch vụ';
$formatMoney = require dirname(__DIR__) . '/partials/format-money.php';
$statusLabels = App\Services\DichVuService::STATES;
$filterFields = [
    'q' => ['label' => 'Tên dịch vụ'],
    'ma_co_so' => ['label' => 'Cơ sở', 'options' => array_column(array_map(static fn($f) => $f + ['label' => $f['ten_co_so'] . ' — ' . $f['ten_cong_ty']], $facilities), 'label', 'ma_co_so')],
    'loai_dich_vu' => ['label' => 'Loại dịch vụ', 'options' => App\Services\DichVuService::TYPES],
    'trang_thai' => ['label' => 'Trạng thái', 'type' => 'radio', 'options' => ['' => 'Tất cả'] + $statusLabels],
    'don_vi_tinh' => ['label' => 'Đơn vị tính', 'options' => array_combine($units, $units)],
];
$listUi = 'modern';
$formModalId = 'admin-service-form';
$toolbarOptions = [
    'liveSearch' => true,
    'sorts' => App\Services\AdminListService::PRICE_SORTS,
    'searchPlaceholder' => 'Tìm dịch vụ…',
    'create' => ($canWrite) ? [
        'url' => admin_context_url($listPath . '/create', $filters),
        'label' => 'Thêm dịch vụ',
        'modal' => $formModalId,
    ] : null,
];
?>
<section class="admin-ui" aria-labelledby="admin-page-title" data-list-search data-list-search-url="<?= e(admin_context_url($listPath, $filters)) ?>">
    <?php if (!empty($notice) && empty($listFragment)): ?><p class="ui-alert ui-alert--success" role="status"><?= e($notice) ?></p><?php endif; ?>
    <?php if (!empty($statistics)): ?>
        <p class="ui-description">Thống kê theo phạm vi quản lý</p>
        <?php $statCards = [
            ['label' => 'Tổng dịch vụ', 'value' => $statistics['total'], 'tone' => 'info'],
            ['label' => 'Đang cung cấp', 'value' => $statistics['active'], 'tone' => 'success'],
            ['label' => 'Ngừng cung cấp', 'value' => $statistics['inactive'], 'tone' => 'warning'],
        ]; require __DIR__ . '/../partials/stat-cards.php'; ?>
    <?php endif; ?>
    <?php require __DIR__ . '/../partials/list-toolbar.php'; ?>
    <section class="ui-list" aria-label="Danh sách dịch vụ">
        <p class="ui-list-search-status" data-list-search-status role="status" hidden></p>
        <div class="ui-table-scroll" tabindex="0" role="region" aria-label="Danh sách dịch vụ">
            <table class="ui-table">
                <thead><tr><th class="ui-col-index" scope="col">STT</th><th class="cell-text" scope="col">Dịch vụ / Loại dịch vụ</th><th class="cell-text" scope="col">Cơ sở</th><th scope="col">Đơn vị tính</th><th class="service-money" scope="col">Đơn giá</th><th class="service-stock-cell" scope="col">Tồn kho</th><th scope="col">Trạng thái</th><th scope="col" class="ui-cell-actions"><span class="ui-sr-only">Thao tác</span></th></tr></thead>
                <tbody data-list-search-region="rows">
                <?php foreach ($items as $index => $row): ?>
                    <tr>
                        <td class="ui-col-index" data-label="STT"><?= e(($page - 1) * $filters['per_page'] + $index + 1) ?></td>
                        <th scope="row" class="ui-cell-name"><?= e($row['ten_dich_vu']) ?><small class="workspace-secondary"><span class="service-type" data-type="<?= e($row['loai_dich_vu']) ?>"><?= e(App\Services\DichVuService::TYPES[$row['loai_dich_vu']] ?? 'Không xác định') ?></span></small></th>
                        <td class="data-list-facility cell-text" data-label="Cơ sở"><?= e($row['ten_co_so']) ?><small class="workspace-secondary service-secondary"><?= e($row['ten_cong_ty']) ?></small></td>
                        <td data-label="Đơn vị tính"><?= e($row['don_vi_tinh']) ?></td>
                        <td class="service-money" data-label="Đơn giá"><data value="<?= e($row['don_gia']) ?>"><?= e($formatMoney($row['don_gia']) . '/' . $row['don_vi_tinh']) ?></data></td>
                        <td class="service-stock-cell" data-label="Tồn kho">
                            <?= $row['so_luong_ton'] === null ? '<span class="service-stock" title="Dịch vụ không theo dõi số lượng tồn kho">Không theo dõi</span>' : e((int) $row['so_luong_ton']) ?>
                        </td>
                        <td data-label="Trạng thái"><?php $badgeStatus = $row['trang_thai']; require __DIR__ . '/../partials/status-badge.php'; ?>
                            <?php if ($row['trang_thai_co_so'] !== 'HOAT_DONG' || $row['trang_thai_cong_ty'] !== 'HOAT_DONG'): ?><small class="workspace-secondary service-secondary">Cơ sở/công ty đã ngừng</small><?php endif; ?></td>
                        <td class="ui-cell-actions" data-label="Thao tác"><?php $recordId = $row['ma_dich_vu']; require dirname(__DIR__) . '/partials/list-actions.php'; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$items): ?><tr><td colspan="8"><div class="ui-empty">Không tìm thấy dịch vụ phù hợp trong phạm vi được phép.</div></td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php require dirname(__DIR__) . '/partials/pagination.php'; ?>
    </section>
    <p class="form-hint service-note">Dịch vụ cho thuê: số lượng quản lý chưa phản ánh dụng cụ đang thuê/đã trả hoặc số sẵn sàng cho thuê. Trang này không bán hàng, trừ tồn hoặc hoàn tồn.</p>
</section>
<?php if (empty($listFragment)): ?>
    <?php if ($canWrite): $formModalSize = 'large'; require __DIR__ . '/../partials/form-modal.php'; endif; ?>
<?php endif; ?>
