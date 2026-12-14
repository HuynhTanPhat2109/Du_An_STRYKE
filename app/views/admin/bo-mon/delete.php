<?php
$references = (int) $related['loai_san'];
$blocked = $references > 0 || !empty($formError);

if (!empty($formFragment)) {
    $deleteConfirmation = [
        'title' => $blocked ? 'Không thể xóa bộ môn' : 'Xóa bộ môn?',
        'recordName' => $item['ten_bo_mon'],
        'message' => $references > 0
            ? "Bộ môn {name} đang được $references loại sân tham chiếu."
            : ($blocked ? 'Không thể xóa bộ môn {name}.' : 'Bạn có chắc chắn muốn xóa bộ môn {name}?'),
        'detail' => $references > 0 ? 'Không thể xóa khi vẫn còn dữ liệu liên quan.'
            : ($formError ?: 'Thao tác này không thể hoàn tác.'),
        'allowed' => !$blocked,
        'action' => admin_context_url('/admin/bo-mon/delete'),
        'fields' => ['id' => $item['ma_bo_mon']],
        'backUrl' => admin_context_url('/admin/bo-mon'),
    ];
    require __DIR__ . '/../partials/delete-modal.php';
    return;
}
?>
<section class="admin-ui admin-ui--form">
    <header class="ui-page-header"><div><a class="ui-back" href="<?= e(admin_context_url('/admin/bo-mon')) ?>">← Danh sách bộ môn</a><p>Kiểm tra dữ liệu liên quan trước khi tiếp tục.</p></div></header>
    <?php if (!empty($formError)): ?><p class="ui-alert ui-alert--danger" role="alert"><?= e($formError) ?></p><?php endif; ?>
    <div class="ui-card ui-delete-card">
        <p>Bạn muốn xóa <strong><?= e($item['ten_bo_mon']) ?></strong> (mã <?= e($item['ma_bo_mon']) ?>)?</p>
        <p>Loại sân đang tham chiếu: <strong><?= e($related['loai_san']) ?></strong>.</p>
        <?php if ($blocked): ?>
            <?php if ($references > 0): ?><p class="ui-alert ui-alert--danger" role="alert">Không thể xóa dữ liệu đang được tham chiếu, kể cả khi bản ghi liên quan đã ngừng.</p><?php endif; ?>
            <div class="ui-form-actions"><a class="ui-button ui-button--outline" href="<?= e(admin_context_url('/admin/bo-mon')) ?>">Đóng</a></div>
        <?php else: ?>
            <p>Thao tác này không thể hoàn tác.</p>
            <form method="post" action="<?= e(admin_context_url('/admin/bo-mon/delete')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= e($item['ma_bo_mon']) ?>">
                <div class="ui-form-actions">
                    <button class="ui-button ui-button--danger" type="submit">Xóa</button>
                    <a class="ui-button ui-button--outline" href="<?= e(admin_context_url('/admin/bo-mon')) ?>">Hủy</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</section>

