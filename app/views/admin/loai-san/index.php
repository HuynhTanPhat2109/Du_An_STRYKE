<?php
$bodyClass = 'page-catalog';
$listPath = '/admin/loai-san';
$listLabel = 'loại sân';
$statusLabels = ['HOAT_DONG' => 'Hoạt động', 'NGUNG' => 'Ngừng'];
$filterFields = [
    'q' => ['label' => 'Tên loại sân'],
    'ma_bo_mon' => ['label' => 'Bộ môn', 'type' => 'chips', 'options' => array_column($sports, 'ten_bo_mon', 'ma_bo_mon')],
    'trang_thai' => ['label' => 'Trạng thái', 'type' => 'radio', 'options' => ['' => 'Tất cả'] + $statusLabels],
];
$listUi = 'modern';
$formModalId = 'admin-type-form';
$deleteModalId = 'admin-type-delete';
$toolbarOptions = [
    'liveSearch' => true,
    'sorts' => App\Services\AdminListService::CATALOG_SORTS,
    'searchPlaceholder' => 'Tìm loại sân…',
    'create' => [
        'url' => admin_context_url($listPath . '/create', $filters),
        'label' => 'Thêm loại sân',
        'modal' => $formModalId,
    ],
];
?>
<section class="admin-ui" aria-labelledby="admin-page-title" data-list-search data-list-search-url="<?= e(admin_context_url($listPath, $filters)) ?>">
    <?php if (!empty($notice) && empty($listFragment)): ?><p class="ui-alert ui-alert--success" role="status"><?= e($notice) ?></p><?php endif; ?>
    <?php require __DIR__ . '/../partials/list-toolbar.php'; ?>
    <section class="ui-list" aria-label="Danh sách loại sân">
        <p class="ui-list-search-status" data-list-search-status role="status" hidden></p>
        <div class="ui-table-scroll" tabindex="0" role="region" aria-label="Danh sách loại sân">
            <table class="ui-table">
                <thead><tr><th class="ui-col-index" scope="col">STT</th><th scope="col">Tên loại sân</th><th scope="col">Bộ môn</th><th class="workspace-number" scope="col">Trạng thái</th><th scope="col" class="ui-cell-actions"><span class="ui-sr-only">Thao tác</span></th></tr></thead>
                <tbody data-list-search-region="rows">
                <?php foreach ($items as $index => $row): ?>
                    <tr>
                        <td class="ui-col-index" data-label="STT"><?= e(($page - 1) * $filters['per_page'] + $index + 1) ?></td>
                        <th scope="row" class="ui-cell-name"><?= e($row['ten_loai_san']) ?></th>
                        <td data-label="Bộ môn"><a class="admin-table-link" href="<?= e(admin_context_url('/admin/bo-mon', ['q' => $row['ten_bo_mon']])) ?>"><?= e($row['ten_bo_mon']) ?></a></td>
                        <td class="workspace-number" data-label="Trạng thái"><?php $badgeStatus = $row['trang_thai']; require __DIR__ . '/../partials/status-badge.php'; ?></td>
                        <td class="ui-cell-actions" data-label="Thao tác"><?php $recordId = $row['ma_loai_san']; require __DIR__ . '/../partials/list-actions.php'; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$items): ?><tr><td colspan="5"><div class="ui-empty">Không tìm thấy loại sân phù hợp. Hãy thay đổi bộ lọc hoặc thêm loại sân.</div></td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php require __DIR__ . '/../partials/pagination.php'; ?>
    </section>
</section>
<?php if (empty($listFragment)): ?>
    <?php $formModalSize = 'small'; require __DIR__ . '/../partials/form-modal.php'; ?>
    <?php require __DIR__ . '/../partials/delete-modal.php'; ?>
<?php endif; ?>
