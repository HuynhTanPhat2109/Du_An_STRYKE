<?php $bodyClass = 'page-catalog'; ?>
<?php if (empty($formFragment)): ?>
<section class="admin-ui admin-ui--form">
    <header class="ui-page-header"><a class="ui-back" href="<?= e(admin_context_url(($managementRoot ?? '/admin') . '/san')) ?>">← Quay lại danh sách</a></header>
<?php endif; ?>
<div data-form-fragment data-form-title="<?= e($title ?? ($item ? 'Chỉnh sửa' : 'Thêm') . ' sân') ?>">
    <?php if (!$facilities): ?><p class="ui-alert ui-alert--danger" role="alert">Chưa có cơ sở và công ty đang hoạt động. Kiểm tra <a href="<?= e(admin_context_url(($managementRoot ?? '/admin') . '/co-so')) ?>">Quản lý Cơ sở</a> trước khi thêm sân.</p><?php endif; ?>
    <?php if (!$types): ?><p class="ui-alert ui-alert--danger" role="alert">Chưa có loại sân và bộ môn đang hoạt động. <?php if ($canDelete ?? true): ?>Kiểm tra <a href="<?= e(admin_context_url('/admin/loai-san')) ?>">Quản lý Loại sân</a>.<?php else: ?>Vui lòng liên hệ Quản trị tập đoàn.<?php endif; ?></p><?php endif; ?>
    <?php if ($item && (($item['trang_thai_co_so'] ?? '') !== 'HOAT_DONG' || ($item['trang_thai_cong_ty'] ?? '') !== 'HOAT_DONG'
        || ($item['trang_thai_loai_san'] ?? '') !== 'HOAT_DONG' || ($item['trang_thai_bo_mon'] ?? '') !== 'HOAT_DONG')): ?>
        <p class="alert" role="status">Dữ liệu cha hiện có trạng thái ngừng. Chỉ có thể giữ sân ở trạng thái Tạm ngừng hoặc chuyển sang liên kết hoạt động khi chưa có lịch sử tham chiếu.</p>
    <?php endif; ?>
    <form class="ui-form" method="post" action="<?= e(admin_context_url(($managementRoot ?? '/admin') . '/san/' . ($item ? 'update' : 'store'))) ?>" novalidate>
        <?= csrf_field() ?>
        <?php if ($item): ?><input type="hidden" name="id" value="<?= e($item['ma_san']) ?>"><?php endif; ?>
                <section class="ui-card ui-form-body">
        <h2 class="ui-section-title">Thông tin sân</h2>
        <div class="ui-fields">
        <div class="ui-field">
            <label for="ma_co_so">Cơ sở thể thao</label>
            <select class="ui-input" id="ma_co_so" name="ma_co_so" required<?= field_error_attributes('ma_co_so', $errors) ?>>
                <option value="">Chọn cơ sở</option>
                <?php foreach ($facilities as $facility): ?>
                    <option value="<?= e($facility['ma_co_so']) ?>" <?= (string) ($old['ma_co_so'] ?? '') === (string) $facility['ma_co_so'] ? 'selected' : '' ?>><?= e($facility['ten_co_so'] . ' — ' . $facility['ten_cong_ty']) ?><?= $facility['trang_thai'] !== 'HOAT_DONG' || $facility['trang_thai_cong_ty'] !== 'HOAT_DONG' ? ' (Đã ngừng)' : '' ?></option>
                <?php endforeach; ?>
            </select>
            <?= field_error('ma_co_so', $errors) ?>
        </div>
        <div class="ui-field">
            <label for="ma_loai_san">Bộ môn — Loại sân</label>
            <select class="ui-input" id="ma_loai_san" name="ma_loai_san" required<?= field_error_attributes('ma_loai_san', $errors) ?>>
                <option value="">Chọn loại sân</option>
                <?php foreach ($types as $type): ?>
                    <option value="<?= e($type['ma_loai_san']) ?>" <?= (string) ($old['ma_loai_san'] ?? '') === (string) $type['ma_loai_san'] ? 'selected' : '' ?>><?= e($type['ten_bo_mon'] . ' — ' . $type['ten_loai_san']) ?><?= $type['trang_thai'] !== 'HOAT_DONG' || $type['trang_thai_bo_mon'] !== 'HOAT_DONG' ? ' (Đã ngừng)' : '' ?></option>
                <?php endforeach; ?>
            </select>
            <?= field_error('ma_loai_san', $errors) ?>
        </div>
        <?php foreach (['ten_san' => ['Tên sân', true], 'vi_tri' => ['Vị trí (tùy chọn)', false]] as $field => [$label, $required]): ?>
            <div class="ui-field">
                <label for="<?= e($field) ?>"><?= e($label) ?></label>
                <input class="ui-input" id="<?= e($field) ?>" name="<?= e($field) ?>" maxlength="150" <?= $required ? 'required' : '' ?><?= field_error_attributes($field, $errors) ?> value="<?= e($old[$field] ?? '') ?>">
                <?= field_error($field, $errors) ?>
            </div>
        <?php endforeach; ?>
        <div class="ui-field">
            <label for="mo_ta">Mô tả (tùy chọn)</label>
            <textarea class="ui-input" id="mo_ta" name="mo_ta" rows="4"<?= field_error_attributes('mo_ta', $errors) ?>><?= e($old['mo_ta'] ?? '') ?></textarea>
            <?= field_error('mo_ta', $errors) ?>
        </div>
        <div class="ui-field">
            <label for="trang_thai">Trạng thái</label>
            <select class="ui-input" id="trang_thai" name="trang_thai" required<?= field_error_attributes('trang_thai', $errors) ?>>
                <?php foreach (['HOAT_DONG' => 'Hoạt động', 'BAO_TRI' => 'Bảo trì', 'TAM_NGUNG' => 'Tạm ngừng'] as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= ($old['trang_thai'] ?? 'HOAT_DONG') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <?= field_error('trang_thai', $errors) ?>
        </div>
        </div></section>
        <div class="ui-form-actions"><button class="ui-button ui-button--primary" type="submit" <?= !$facilities || !$types ? 'disabled' : '' ?>>Lưu sân</button><a class="ui-button ui-button--outline" data-panel-close href="<?= e(admin_context_url(($managementRoot ?? '/admin') . '/san')) ?>">Hủy</a></div>
    </form>
</div>
<?php if (empty($formFragment)): ?></section><?php endif; ?>
