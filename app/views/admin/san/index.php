<?php
$bodyClass = 'page-catalog';
$listPath = ($managementRoot ?? '/admin') . '/san';
$listLabel = 'sân';
$statusLabels = ['HOAT_DONG' => 'Hoạt động', 'BAO_TRI' => 'Bảo trì', 'TAM_NGUNG' => 'Tạm ngừng'];
$filterFields = [
    'q' => ['label' => 'Tên sân'],
    'ma_co_so' => ['label' => 'Cơ sở', 'options' => array_column(array_map(static fn($f) => $f + ['label' => $f['ten_co_so'] . ' — ' . $f['ten_cong_ty']], $facilities), 'label', 'ma_co_so')],
    'ma_loai_san' => ['label' => 'Loại sân', 'options' => array_column(array_map(static fn($t) => $t + ['label' => $t['ten_bo_mon'] . ' — ' . $t['ten_loai_san']], $types), 'label', 'ma_loai_san')],
    'trang_thai' => ['label' => 'Trạng thái', 'type' => 'radio', 'options' => ['' => 'Tất cả'] + $statusLabels],
];
$listUi = 'modern';
$formModalId = 'admin-court-form';
$deleteModalId = ($canDelete ?? true) ? 'admin-court-delete' : null;
$toolbarOptions = [
    'liveSearch' => true,
    'sorts' => App\Services\AdminListService::CATALOG_SORTS,
    'searchPlaceholder' => 'Tìm sân…',
    'create' => ($canCreate ?? true) ? [
        'url' => admin_context_url($listPath . '/create', $filters),
        'label' => 'Thêm sân',
        'modal' => $formModalId,
    ] : null,
];
?>
<section class="admin-ui" aria-labelledby="admin-page-title" data-list-search data-list-search-url="<?= e(admin_context_url($listPath, $filters)) ?>">
    <?php if (!empty($notice) && empty($listFragment)): ?><p class="ui-alert ui-alert--success" role="status"><?= e($notice) ?></p><?php endif; ?>
    <?php require __DIR__ . '/../partials/list-toolbar.php'; ?>
    <section class="ui-list" aria-label="Danh sách sân">
        <p class="ui-list-search-status" data-list-search-status role="status" hidden></p>
        <div class="ui-table-scroll" tabindex="0" role="region" aria-label="Danh sách sân">
            <table class="ui-table">
                <thead><tr><th class="ui-col-index" scope="col">STT</th><th scope="col">Tên sân</th><th scope="col">Cơ sở</th><th scope="col">Bộ môn / Loại sân</th><th class="workspace-number" scope="col">Trạng thái</th><th scope="col" class="ui-cell-actions"><span class="ui-sr-only">Thao tác</span></th></tr></thead>
                <tbody data-list-search-region="rows">
                <?php foreach ($items as $index => $row): ?>
                    <tr>
                        <td class="ui-col-index" data-label="STT"><?= e(($page - 1) * $filters['per_page'] + $index + 1) ?></td>
                        <th scope="row" class="ui-cell-name"><?= e($row['ten_san']) ?></th>
                        <td data-label="Cơ sở"><a class="admin-table-link" href="<?= e(url(($managementRoot ?? '/admin') . '/co-so/show') . '&id=' . $row['ma_co_so']) ?>"><?= e($row['ten_co_so']) ?></a></td>
                        <td data-label="Bộ môn / Loại sân"><small class="workspace-secondary"><?= e($row['ten_bo_mon']) ?></small><?php if ($canDelete ?? true): ?><a class="admin-table-link" href="<?= e(url('/admin/loai-san/show') . '&id=' . $row['ma_loai_san']) ?>"><?= e($row['ten_loai_san']) ?></a><?php else: ?><?= e($row['ten_loai_san']) ?><?php endif; ?></td>
                        <td class="workspace-number" data-label="Trạng thái"><?php $badgeStatus = $row['trang_thai']; require __DIR__ . '/../partials/status-badge.php'; ?></td>
                        <td class="ui-cell-actions" data-label="Thao tác"><?php $recordId = $row['ma_san']; require __DIR__ . '/../partials/list-actions.php'; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$items): ?><tr><td colspan="6"><div class="ui-empty">Không tìm thấy sân phù hợp. Hãy thay đổi bộ lọc hoặc thêm sân.</div></td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php require __DIR__ . '/../partials/pagination.php'; ?>
    </section>
</section>
<?php if (empty($listFragment)): ?>
    <?php if ($canCreate ?? true): $formModalSize = 'medium'; require __DIR__ . '/../partials/form-modal.php'; endif; ?>
    <?php if ($deleteModalId): require __DIR__ . '/../partials/delete-modal.php'; endif; ?>
<?php endif; ?>
