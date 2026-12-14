<?php $workspaceTitle = $detailTitle; ?>
<?php if (($detailUi ?? '') === 'modern'): ?>
<header class="ui-page-header ui-page-header--detail">
    <div><a class="ui-back" href="<?= e(admin_context_url($detailPath)) ?>">← Danh sách <?= e(mb_strtolower($detailLabel, 'UTF-8')) ?></a><div class="ui-title-row"><span class="ui-badge" data-status="<?= e($item['trang_thai']) ?>"><?= e($detailStatusLabel) ?></span></div></div>
    <div class="ui-header-actions"><a class="ui-button ui-button--outline" href="<?= e(admin_context_url($detailPath)) ?>">Quay lại</a><?php if ($detailCanEdit): ?><a class="ui-button ui-button--primary" href="<?= e(admin_context_url($detailPath . '/edit') . '&id=' . $detailId) ?>">Chỉnh sửa</a><?php endif; ?></div>
</header>
<?php else: ?>
<header class="detail-heading">
    <a class="btn btn--outline detail-back admin-back-link" href="<?= e(admin_context_url($detailPath)) ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m12 5-7 7 7 7M5 12h14"/></svg>Quay lại danh sách</a>
    <div class="detail-title"><span class="catalog-status" data-status="<?= e($item['trang_thai']) ?>"><?= e($detailStatusLabel) ?></span></div>
    <?php if ($detailCanEdit): ?>
        <a class="btn btn--primary detail-edit" href="<?= e(admin_context_url($detailPath . '/edit') . '&id=' . $detailId) ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m16 3 5 5M3 21l5-1L21 7a2.1 2.1 0 0 0-5-3L3 17v4Z"/></svg>Chỉnh sửa</a>
    <?php endif; ?>
</header>
<?php endif; ?>
