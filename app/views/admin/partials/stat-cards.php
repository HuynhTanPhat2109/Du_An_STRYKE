<?php // Presentation only. Callers supply counts already scoped by the backend. ?>
<div class="ui-stat-grid" aria-label="Thống kê">
    <?php foreach ($statCards as $card): ?>
    <section class="ui-stat-card ui-stat-card--<?= e($card['tone']) ?>">
        <h2><?= e($card['label']) ?></h2>
        <p><?= number_format((int) $card['value'], 0, ',', '.') ?></p>
    </section>
    <?php endforeach; ?>
</div>
