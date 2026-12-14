<?php if (empty($formFragment)): ?>
<section class="admin-ui admin-ui--form">
    <header class="ui-page-header">
        <div>
            <a class="ui-back" href="<?= e(admin_context_url('/admin/bo-mon')) ?>">
                ← Danh sách bộ môn
            </a>
            <p>Thông tin bộ môn và trạng thái hoạt động trong hệ thống.</p>
        </div>
    </header>
<?php endif; ?>

<div data-form-fragment data-form-title="<?= e($title) ?>">

    <?php if ($errors): ?>
        <div class="ui-alert ui-alert--danger" role="alert">
            <strong>Vui lòng kiểm tra thông tin đã nhập.</strong>
            <ul>
                <?php foreach ($errors as $message): ?>
                    <li><?= e($message) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form class="ui-form"
          method="post"
          action="<?= e(admin_context_url('/admin/bo-mon/' . ($item ? 'update' : 'store'))) ?>"
          novalidate>

        <?= csrf_field() ?>

        <?php if ($item): ?>
            <input type="hidden" name="id" value="<?= e($item['ma_bo_mon']) ?>">
        <?php endif; ?>

        <section class="ui-card ui-form-body">
            <h2 class="ui-section-title">Thông tin bộ môn</h2>

            <div class="ui-fields ui-fields--single">

                <div class="ui-field">
                    <label for="ten_bo_mon">
                        Tên bộ môn
                        <span class="ui-required" aria-hidden="true">*</span>
                    </label>

                    <input class="ui-input"
                           id="ten_bo_mon"
                           name="ten_bo_mon"
                           maxlength="100"
                           placeholder="Nhập tên bộ môn"
                           required<?= field_error_attributes('ten_bo_mon', $errors) ?>
                           value="<?= e($old['ten_bo_mon'] ?? $item['ten_bo_mon'] ?? '') ?>">

                    <?= field_error('ten_bo_mon', $errors) ?>
                </div>

                <div class="ui-field">
                    <label for="trang_thai">
                        Trạng thái
                        <span class="ui-required" aria-hidden="true">*</span>
                    </label>

                    <select class="ui-input"
                            id="trang_thai"
                            name="trang_thai"
                            required<?= field_error_attributes('trang_thai', $errors) ?>>

                        <option value="HOAT_DONG"
                            <?= ($old['trang_thai'] ?? $item['trang_thai'] ?? 'HOAT_DONG') === 'HOAT_DONG' ? 'selected' : '' ?>>
                            Hoạt động
                        </option>

                        <option value="NGUNG"
                            <?= ($old['trang_thai'] ?? $item['trang_thai'] ?? 'HOAT_DONG') === 'NGUNG' ? 'selected' : '' ?>>
                            Ngừng
                        </option>

                    </select>

                    <?= field_error('trang_thai', $errors) ?>
                </div>

                <div class="ui-field">
                    <label for="mo_ta">
                        Mô tả <span class="optional">(tùy chọn)</span>
                    </label>

                    <textarea class="ui-input"
                              id="mo_ta"
                              name="mo_ta"
                              rows="3"
                              maxlength="255"
                              placeholder="Nhập mô tả bộ môn..."<?= field_error_attributes('mo_ta', $errors) ?>><?= e($old['mo_ta'] ?? $item['mo_ta'] ?? '') ?></textarea>

                    <?= field_error('mo_ta', $errors) ?>
                </div>

            </div>
        </section>

        <div class="ui-form-actions">
            <a class="ui-button ui-button--outline"
               data-panel-close
               href="<?= e(admin_context_url('/admin/bo-mon')) ?>">
                Hủy
            </a>

            <button class="ui-button ui-button--primary" type="submit">
                <?= $item ? 'Lưu thay đổi' : 'Thêm bộ môn' ?>
            </button>
        </div>

    </form>
</div>

<?php if (empty($formFragment)): ?>
</section>
<?php endif; ?>