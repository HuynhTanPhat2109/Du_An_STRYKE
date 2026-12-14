<?php
[$fromName, $toName] = $field['names'];
$fromValue = $filters[$fromName] ?? '';
$toValue = $filters[$toName] ?? '';
$numeric = $type === 'range';
$unit = $field['unit'] ?? '';
$min = $field['min'] ?? null;
$max = $field['max'] ?? null;
$hasBounds = $numeric && is_numeric($min) && is_numeric($max) && $min <= $max;
$fromLabel = $field['fromLabel'] ?? ($numeric ? 'Tối thiểu' : 'Từ ngày');
$toLabel = $field['toLabel'] ?? ($numeric ? 'Tối đa' : 'Đến ngày');
?>
<fieldset class="ui-filter-group" data-filter-range="<?= $numeric ? 'number' : 'date' ?>" data-range-unit="<?= e($unit) ?>">
    <legend><?= e($field['label']) ?><?= $unit !== '' ? ' (' . e($unit) . ')' : '' ?></legend>
    <?php if ($hasBounds && $min < $max): ?>
        <!-- Hai input range chỉ hỗ trợ thao tác. Tên GET thuộc hai ô nhập chính xác. -->
        <div class="ui-range-control" data-range-control hidden>
            <div class="ui-range-track">
                <svg viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true">
                    <rect width="100" height="4" fill="currentColor"/>
                    <line x1="0%" x2="100%" y1="2" y2="2" data-range-fill/>
                </svg>
                <?php foreach ([[$fromLabel, $fromValue !== '' ? $fromValue : $min], [$toLabel, $toValue !== '' ? $toValue : $max]] as [$label, $value]): ?>
                    <input class="ui-range-slider" type="range" min="<?= e($min) ?>" max="<?= e($max) ?>" step="<?= e($field['step'] ?? 'any') ?>" value="<?= e($value) ?>" aria-label="<?= e($field['label'] . ' – ' . $label) ?>">
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($hasBounds): ?>
        <div class="ui-range-limits">
            <span><?= e(admin_filter_number($min, $unit)) ?></span>
            <?php if ($min < $max): ?><span><?= e(admin_filter_number($max, $unit)) ?></span><?php endif; ?>
        </div>
    <?php elseif ($numeric): ?>
        <p class="ui-range-hint">Chưa có mức giá trị trong phạm vi dữ liệu.</p>
    <?php endif; ?>
    <div class="ui-range-inputs">
        <?php foreach ([[$fromName, $fromLabel, $fromValue], [$toName, $toLabel, $toValue]] as [$key, $label, $value]): ?>
            <label class="ui-field">
                <span><?= e($label) ?></span>
                <input class="ui-input" type="<?= $numeric ? 'number' : 'date' ?>" name="<?= e($key) ?>" value="<?= e($value) ?>" data-range-value
                    <?php if ($numeric): ?>step="<?= e($field['inputStep'] ?? 'any') ?>"<?= isset($field['inputMin']) ? ' min="' . e($field['inputMin']) . '"' : '' ?><?= isset($field['inputMax']) ? ' max="' . e($field['inputMax']) . '"' : '' ?><?php endif; ?>>
            </label>
        <?php endforeach; ?>
    </div>
    <?php if ($numeric): ?><output class="ui-range-hint" data-range-summary>
        <?php if ($fromValue === '' && $toValue === ''): ?>Không giới hạn
        <?php else: ?>
            <?= $fromValue === '' ? 'Đến ' : 'Từ ' . e(admin_filter_number($fromValue, $unit)) ?>
            <?= $toValue === '' ? '' : ($fromValue === '' ? '' : 'đến ') . e(admin_filter_number($toValue, $unit)) ?>
        <?php endif; ?>
    </output><?php endif; ?>
</fieldset>
