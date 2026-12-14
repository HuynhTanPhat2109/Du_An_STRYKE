<?php $bodyClass = 'page-catalog'; ?>
<?php if (empty($formFragment)): ?>
<section class="admin-ui admin-ui--form">
    <header class="ui-page-header"><a class="ui-back" href="<?= e(admin_context_url('/admin/loai-san')) ?>">← Quay lại danh sách</a></header>
<?php endif; ?>
<div data-form-fragment data-form-title="<?= e($title ?? ($item ? 'Chỉnh sửa' : 'Thêm') . ' loại sân') ?>">
    <?php if (!$sports): ?><p class="ui-alert ui-alert--danger" role="alert">Chưa có bộ môn đang hoạt động. Hãy thêm hoặc kích hoạt bộ môn trước.</p><?php endif; ?>
    <?php if (($item['trang_thai_bo_mon'] ?? '') === 'NGUNG'): ?><p class="alert" role="status">Bộ môn hiện tại đã ngừng. Loại sân chỉ được lưu ở trạng thái Ngừng hoặc chuyển sang bộ môn đang hoạt động nếu chưa được sử dụng.</p><?php endif; ?>
    <form class="ui-form" method="post" action="<?= e(admin_context_url('/admin/loai-san/' . ($item ? 'update' : 'store'))) ?>" novalidate>
        <?= csrf_field() ?>
        <?php if ($item): ?><input type="hidden" name="id" value="<?= e($item['ma_loai_san']) ?>"><?php endif; ?>
        <section class="ui-card ui-form-body">
        <h2 class="ui-section-title">Thông tin loại sân</h2>
        <div class="ui-fields">
        <div class="ui-field ui-field--wide">
            <label for="ma_bo_mon">Bộ môn</label>
            <select class="ui-input" id="ma_bo_mon" name="ma_bo_mon" required<?= field_error_attributes('ma_bo_mon', $errors) ?>>
                <option value="">Chọn bộ môn</option>
                <?php foreach ($sports as $sport): ?>
                    <option value="<?= e($sport['ma_bo_mon']) ?>" <?= (string) ($old['ma_bo_mon'] ?? '') === (string) $sport['ma_bo_mon'] ? 'selected' : '' ?>><?= e($sport['ten_bo_mon']) ?><?= $sport['trang_thai'] === 'NGUNG' ? ' (Đã ngừng)' : '' ?></option>
                <?php endforeach; ?>
            </select>
            <?= field_error('ma_bo_mon', $errors) ?>
        </div>
        <div class="ui-field">
            <label for="ten_loai_san">Tên loại sân</label>
            <input class="ui-input" id="ten_loai_san" name="ten_loai_san" maxlength="150" required<?= field_error_attributes('ten_loai_san', $errors) ?> value="<?= e($old['ten_loai_san'] ?? '') ?>">
            <?= field_error('ten_loai_san', $errors) ?>
        </div>
        <div class="ui-field">
            <label for="trang_thai">Trạng thái</label>
            <select class="ui-input" id="trang_thai" name="trang_thai" required<?= field_error_attributes('trang_thai', $errors) ?>>
                <option value="HOAT_DONG" <?= ($old['trang_thai'] ?? 'HOAT_DONG') === 'HOAT_DONG' ? 'selected' : '' ?>>Hoạt động</option>
                <option value="NGUNG" <?= ($old['trang_thai'] ?? '') === 'NGUNG' ? 'selected' : '' ?>>Ngừng</option>
            </select>
            <?= field_error('trang_thai', $errors) ?>
        </div>
        <div class="ui-field ui-field--wide">
            <label for="mo_ta">Mô tả <span class="optional">(tùy chọn)</span></label>
            <textarea class="ui-input" id="mo_ta" name="mo_ta" rows="4" maxlength="255"<?= field_error_attributes('mo_ta', $errors) ?>><?= e($old['mo_ta'] ?? '') ?></textarea>
            <?= field_error('mo_ta', $errors) ?>
        </div>
        </div>
        <div class="ui-form-actions">
            <button class="ui-button ui-button--primary" type="submit" <?= !$sports ? 'disabled' : '' ?>><?= $item ? 'Lưu thay đổi' : 'Thêm loại sân' ?></button>
            <a class="ui-button ui-button--outline" data-panel-close href="<?= e(admin_context_url('/admin/loai-san')) ?>">Hủy</a>
        </div>
        </section>
    </form>
</div>
<?php if (empty($formFragment)): ?></section><?php endif; ?>
