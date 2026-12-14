<?php
// Tên trường và lựa chọn do module cung cấp, backend vẫn xác thực giá trị GET.
$drawerKeys = admin_filter_keys($drawerFields);
$drawerClear = array_replace(array_diff_key($filters, $drawerKeys), ['page' => 1]);
?>
<dialog class="admin-ui ui-filter-drawer" id="<?= e($drawerId) ?>" data-filter-drawer aria-labelledby="<?= e($drawerId . '-title') ?>" open>
    <form method="get" action="<?= e(base_path() . '/index.php') ?>" class="ui-drawer-form"<?= !empty($liveSearch) ? ' data-list-search-context' : '' ?>>
        <input type="hidden" name="route" value="<?= e($listPath) ?>">
        <input type="hidden" name="page" value="1">
        <?= admin_filter_hidden_inputs(array_diff_key($filters, $drawerKeys, ['page' => true, 'route' => true])) ?>
        <header class="ui-panel-header">
            <h2 id="<?= e($drawerId . '-title') ?>">Bộ lọc</h2>
            <button class="ui-panel-close" type="button" data-panel-close aria-label="Đóng bộ lọc"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><!--!Font Awesome Free v7.3.1 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2026 Fonticons, Inc.--><path d="M183.1 137.4C170.6 124.9 150.3 124.9 137.8 137.4C125.3 149.9 125.3 170.2 137.8 182.7L275.2 320L137.9 457.4C125.4 469.9 125.4 490.2 137.9 502.7C150.4 515.2 170.7 515.2 183.2 502.7L320.5 365.3L457.9 502.6C470.4 515.1 490.7 515.1 503.2 502.6C515.7 490.1 515.7 469.8 503.2 457.3L365.8 320L503.1 182.6C515.6 170.1 515.6 149.8 503.1 137.3C490.6 124.8 470.3 124.8 457.8 137.3L320.5 274.7L183.1 137.4z"/></svg></button>
        </header>
        <div class="ui-drawer-body">
            <?php foreach ($drawerFields as $name => $field):
                $type = $field['type'] ?? 'select';
                $selected = array_map('strval', (array) ($filters[$name] ?? ''));
                $multiple = $type === 'chips' || ($type === 'checkbox' && ($field['multiple'] ?? true));
            ?>
                <?php if (in_array($type, ['range', 'date_range'], true)):
                    require __DIR__ . '/filter-range.php';
                elseif (in_array($type, ['radio', 'checkbox', 'chips'], true)): ?>
                    <fieldset class="ui-filter-group<?= $type === 'chips' ? ' ui-filter-group--chips' : '' ?>"><legend><?= e($field['label']) ?></legend>
                        <?php foreach ($field['options'] as $value => $label): ?>
                            <label class="<?= $type === 'chips' ? 'ui-filter-chip-option' : 'ui-filter-option' ?>">
                                <input type="<?= $type === 'radio' ? 'radio' : 'checkbox' ?>" name="<?= e($name . ($multiple ? '[]' : '')) ?>" value="<?= e($value) ?>"<?= in_array((string) $value, $selected, true) ? ' checked' : '' ?>>
                                <span><?= e($label) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php else: ?>
                    <fieldset class="ui-filter-group">
                        <legend><?= e($field['label']) ?></legend>

                        <?php if (in_array($type, ['date', 'number', 'text'], true)): ?>
                            <input
                                class="ui-input"
                                type="<?= e($type) ?>"
                                name="<?= e($name) ?>"
                                value="<?= e($selected[0] ?? '') ?>"
                                aria-label="<?= e($field['label']) ?>"
                            >
                        <?php else: ?>
                            <select
                                class="ui-input"
                                name="<?= e($name) ?>"
                                aria-label="<?= e($field['label']) ?>"
                            >
                                <?php if (($field['allowAll'] ?? true) && !array_key_exists('', $field['options'])): ?>
                                    <option value="">Tất cả</option>
                                <?php endif; ?>

                                <?php foreach ($field['options'] as $value => $label): ?>
                                    <option value="<?= e($value) ?>"<?= in_array((string) $value, $selected, true) ? ' selected' : '' ?>>
                                        <?= e($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </fieldset>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <footer class="ui-panel-footer">
            <a class="ui-button ui-button--outline" href="<?= e(url($listPath) . '&' . http_build_query($drawerClear)) ?>"<?= !empty($liveSearch) ? ' data-list-search-link="clear-drawer"' : '' ?>>Xóa bộ lọc</a>
            <button class="ui-button ui-button--primary" type="submit">Áp dụng bộ lọc</button>
        </footer>
    </form>
</dialog>
