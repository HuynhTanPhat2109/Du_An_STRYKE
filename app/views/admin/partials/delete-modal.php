<?php if (isset($deleteConfirmation)): ?>
    <?php
    $allowed = $deleteConfirmation['allowed'];
    $closeLabel = $allowed ? 'Hủy' : 'Đóng';
    [$beforeName, $afterName] = array_pad(explode('{name}', $deleteConfirmation['message'], 2), 2, null);
    ?>
    <div data-form-fragment data-form-title="<?= e($deleteConfirmation['title']) ?>"<?= $allowed ? '' : ' data-delete-blocked' ?>>
        <p class="ui-delete-modal__message"><?= e($beforeName) ?><?php if ($afterName !== null): ?><strong><?= e($deleteConfirmation['recordName']) ?></strong><?= e($afterName) ?><?php endif; ?></p>
        <?php if (!empty($deleteConfirmation['detail'])): ?><p class="ui-delete-modal__message"><?= e($deleteConfirmation['detail']) ?></p><?php endif; ?>
        <?php if ($allowed): ?>
            <form class="ui-delete-modal__actions" method="post" action="<?= e($deleteConfirmation['action']) ?>">
                <?= csrf_field() ?>
                <?php foreach ($deleteConfirmation['fields'] as $name => $value): ?>
                    <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
                <?php endforeach; ?>
                <a class="ui-delete-modal__button" data-panel-close href="<?= e($deleteConfirmation['backUrl']) ?>"><?= e($closeLabel) ?></a>
                <button class="ui-delete-modal__button ui-delete-modal__button--danger" type="submit"><?= e($deleteConfirmation['confirmLabel'] ?? 'Xóa') ?></button>
            </form>
        <?php else: ?>
            <div class="ui-delete-modal__actions">
                <a class="ui-delete-modal__button" data-panel-close href="<?= e($deleteConfirmation['backUrl']) ?>"><?= e($closeLabel) ?></a>
            </div>
        <?php endif; ?>
    </div>
<?php else: ?>
    <dialog class="admin-ui ui-delete-modal" id="<?= e($deleteModalId) ?>" data-form-modal data-delete-modal aria-labelledby="<?= e($deleteModalId . '-title') ?>">
        <span class="ui-delete-modal__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5m0 3.5h.01"/></svg>
        </span>
        <h2 id="<?= e($deleteModalId . '-title') ?>" class="ui-delete-modal__title" data-form-modal-title>Xác nhận xóa</h2>
        <p class="ui-delete-modal__message" data-form-modal-status role="status" hidden></p>
        <p class="ui-delete-modal__message" data-form-modal-error role="alert" hidden></p>
        <div data-form-modal-content></div>
    </dialog>
<?php endif; ?>
