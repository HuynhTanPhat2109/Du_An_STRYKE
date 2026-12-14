<?php
$listUi = 'modern';
$formModalId = 'sport-form-modal';
$deleteModalId = 'sport-delete-modal';
$listPath = '/admin/bo-mon';
$listLabel = 'bộ môn';
$statusLabels = ['HOAT_DONG' => 'Hoạt động', 'NGUNG' => 'Ngừng'];
$filterFields = ['q' => ['label' => 'Tên bộ môn'], 'trang_thai' => ['label' => 'Trạng thái', 'options' => ['' => 'Tất cả'] + $statusLabels, 'type' => 'radio']];
$toolbarOptions = [
    'liveSearch' => true,
    'searchPlaceholder' => 'Tìm kiếm…',
    'sorts' => App\Models\BoMon::SORTS,
    'create' => ['url' => admin_context_url('/admin/bo-mon/create', $filters), 'label' => 'Thêm bộ môn', 'modal' => $formModalId],
];
?>
<section class="admin-ui" aria-labelledby="admin-page-title" data-list-search data-list-search-url="<?= e(admin_context_url($listPath, $filters)) ?>">
    <?php if (!empty($notice)): ?><p class="ui-alert ui-alert--success" role="status"><?= e($notice) ?></p><?php endif; ?>
    <?php require __DIR__ . '/../partials/list-toolbar.php'; ?>
    <section class="ui-list" aria-label="Danh sách bộ môn">
        <p class="ui-list-search-status" data-list-search-status role="status" hidden></p>
        <div class="ui-table-scroll" tabindex="0" role="region" aria-label="Bảng bộ môn">
            <table class="ui-table">
                <thead>
                    <tr>
                        <th scope="col" class="ui-col-index">STT</th>
                        <th scope="col">Tên bộ môn</th>
                        <th scope="col">Mô tả</th>
                        <th scope="col" class="ui-cell-number">Số loại sân</th>
                        <th scope="col" class="ui-cell-status">Trạng thái</th>
                        <th scope="col" class="ui-cell-actions">
                            <span class="ui-sr-only">Thao tác</span>
                        </th>
                    </tr>
                </thead>
                <tbody data-list-search-region="rows">
                <?php foreach ($items as $index => $row): ?>
                    <tr>
                        <td class="ui-col-index"><?= ($page - 1) * $filters['per_page'] + $index + 1 ?></td>
                        <th scope="row" class="ui-cell-name"><?= e($row['ten_bo_mon']) ?></th>
                        <td class="ui-cell-description"><?= e($row['mo_ta'] ?: '—') ?></td>
                        <td class="ui-cell-number"><?= (int) $row['so_loai_san'] ?></td>
                        <td class="ui-cell-status">
                            <?php
                            $badgeStatus = $row['trang_thai'];
                            require __DIR__ . '/../partials/status-badge.php';
                            ?>
                        </td>
                        <td class="ui-cell-actions"><?php $recordId = $row['ma_bo_mon']; require __DIR__ . '/../partials/list-actions.php'; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$items): ?><tr><td colspan="6"><div class="ui-empty"><strong><?= $filters['q'] !== '' || $filters['trang_thai'] !== '' ? 'Không tìm thấy bộ môn phù hợp' : 'Chưa có bộ môn' ?></strong><p>Thay đổi bộ lọc hoặc thêm bộ môn để bắt đầu quản lý.</p></div></td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php require __DIR__ . '/../partials/pagination.php'; ?>
    </section>
</section>
<?php if (empty($listFragment)): ?>
<?php $formModalSize = "medium"; require __DIR__ . "/../partials/form-modal.php"; ?>
<?php require __DIR__ . '/../partials/delete-modal.php'; ?>
<?php endif; ?>
