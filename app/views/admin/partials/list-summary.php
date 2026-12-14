<?php if (($listUi ?? '') === 'modern'): ?>
<div class="ui-table-summary"><h2><?= e($tableLabel) ?></h2><span><?= (int) $tableTotal ?> kết quả</span></div>
<?php else: ?>
<div class="module-table-heading">
    <h2><?= e($tableLabel) ?> <span><?= e($tableTotal) ?></span></h2>
    <p><?= isset($filters) ? 'Kết quả theo bộ lọc hiện tại' : 'Dữ liệu trong phạm vi được phép' ?></p>
</div>
<?php endif; ?>
