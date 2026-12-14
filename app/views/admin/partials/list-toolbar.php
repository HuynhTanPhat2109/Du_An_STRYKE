<?php if (($toolbarUi ?? $listUi ?? '') === 'modern'):
    $toolbarOptions ??= [];
    $liveSearch = !empty($toolbarOptions['liveSearch']);
    $drawerId = $toolbarOptions['drawerId'] ?? 'admin-list-filters';
    $drawerFields = array_diff_key($filterFields, ['q' => true, 'sort' => true]);
    $drawerKeys = admin_filter_keys($drawerFields);
    $clearFilters = array_replace(array_diff_key($filters, $drawerKeys), ['page' => 1]);
?>
<div class="ui-list-tools<?= ($listUi ?? '') === 'modern' ? '' : ' admin-ui' ?>">
    <form class="ui-toolbar-main" method="get" action="<?= e(base_path() . '/index.php') ?>" aria-label="Tìm kiếm và sắp xếp <?= e($listLabel) ?>"<?= $liveSearch ? ' data-list-search-form' : '' ?>>
        <input type="hidden" name="route" value="<?= e($listPath) ?>">
        <?= admin_filter_hidden_inputs(array_diff_key($filters, [
            'route' => true, 'page' => true, 'q' => true, 'sort' => true,
        ] + (!empty($toolbarOptions['pageSize']) ? ['per_page' => true] : []))) ?>
        <?php if ($toolbarOptions['showSearch'] ?? true): ?>
            <label class="ui-search">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><!--!Font Awesome Free v7.3.1 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2026 Fonticons, Inc.--><path d="M480 272C480 317.9 465.1 360.3 440 394.7L566.6 521.4C579.1 533.9 579.1 554.2 566.6 566.7C554.1 579.2 533.8 579.2 521.3 566.7L394.7 440C360.3 465.1 317.9 480 272 480C157.1 480 64 386.9 64 272C64 157.1 157.1 64 272 64C386.9 64 480 157.1 480 272zM272 416C351.5 416 416 351.5 416 272C416 192.5 351.5 128 272 128C192.5 128 128 192.5 128 272C128 351.5 192.5 416 272 416z"/></svg>
                <span class="ui-sr-only"><?= e($filterFields['q']['label'] ?? 'Tìm kiếm') ?></span>
                <input
                    type="search"
                    name="q"
                    <?= $liveSearch ? 'data-list-search-input' : 'data-auto-search' ?>
                    maxlength="<?= (int) ($toolbarOptions['searchMaxLength'] ?? 150) ?>"
                    placeholder="<?= e($toolbarOptions['searchPlaceholder'] ?? 'Tìm kiếm…') ?>"
                    value="<?= e($filters['q'] ?? '') ?>"
                >
            </label>
        <?php elseif (isset($filters['q'])): ?>
            <input type="hidden" name="q" value="<?= e($filters['q']) ?>">
        <?php endif; ?>
        <?php if ($toolbarOptions['showTotal'] ?? true): ?>
            <span class="ui-result-count"><strong<?= $liveSearch ? ' data-list-search-region="total"' : '' ?>><?= (int) $total ?></strong> kết quả</span>
        <?php endif; ?>
        <div class="ui-toolbar-actions">
            <?php if (!empty($toolbarOptions['pageSize'])): ?>
                <label class="ui-sort">
                    <span>Hiển thị</span>
                    <select name="per_page" aria-label="Số dòng mỗi trang">
                        <?php foreach ($toolbarOptions['pageSize'] as $size): ?>
                            <option value="<?= (int) $size ?>"<?= (int) $filters['per_page'] === $size ? ' selected' : '' ?>><?= (int) $size ?> / trang</option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
            <?php if (!empty($toolbarOptions['sorts'])): ?>
                <div class="ui-sort-dropdown" data-ui-sort>

                    <!-- Select gốc dùng để gửi dữ liệu về server -->
                    <label class="ui-sort" data-sort-native>
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M4 6h16M7 12h10M10 18h4"/>
                        </svg>

                        <span class="ui-sort-label">Sort:</span>

                        <select name="sort" data-sort-select>
                            <?php foreach ($toolbarOptions['sorts'] as $value => $label): ?>
                                <option value="<?= e($value) ?>"<?= ($filters['sort'] ?? '') === $value ? ' selected' : '' ?>>
                                    <?= e($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <!-- Nút mở dropdown custom -->
                    <button
                        class="ui-sort ui-sort-trigger"
                        type="button"
                        data-sort-trigger
                        aria-expanded="false"
                        hidden
                    >
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M4 6h16M7 12h10M10 18h4"/>
                        </svg>

                        <span class="ui-sort-label">Sort:</span>
                        <span class="ui-sort-value" data-sort-value></span>

                        <svg class="ui-sort-chevron" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="m6 9 6 6 6-6"/>
                        </svg>
                    </button>

                    <!-- Danh sách tiêu chí sắp xếp -->
                    <div class="ui-sort-menu" data-sort-menu hidden>
                        <div class="ui-sort-menu__heading">
                            Sắp xếp theo
                        </div>

                        <?php foreach ($toolbarOptions['sorts'] as $value => $label): ?>
                            <button
                                type="button"
                                class="ui-sort-option"
                                data-sort-option="<?= e($value) ?>"
                                aria-pressed="false"
                            >
                                <span><?= e($label) ?></span>

                                <svg class="ui-sort-check" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="m5 12 4 4L19 6"/>
                                </svg>
                            </button>
                        <?php endforeach; ?>
                    </div>

                </div>

            <?php elseif (isset($filters['sort'])): ?>
                <input type="hidden" name="sort" value="<?= e($filters['sort']) ?>">
            <?php endif; ?>

            <?php foreach ($toolbarOptions['actions'] ?? [] as $action): ?>
                <a class="ui-button ui-button--outline" href="<?= e($action['url']) ?>">
                    <?= e($action['label']) ?>
                </a>
            <?php endforeach; ?>

            <?php if (!empty($toolbarOptions['create'])): ?>

                <?php if (!empty($toolbarOptions['sorts']) || !empty($toolbarOptions['actions'])): ?>
                    <span class="ui-toolbar-divider" aria-hidden="true"></span>
                <?php endif; ?>

                <a
                    class="ui-button ui-button--primary"
                    href="<?= e($toolbarOptions['create']['url']) ?>"
                    <?= $liveSearch ? 'data-list-search-link="create"' : '' ?>
                    <?= !empty($toolbarOptions['create']['modal']) ? ' data-form-modal-open="' . e($toolbarOptions['create']['modal']) . '"' : '' ?>
                >
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12 5v14M5 12h14"/>
                    </svg>

                    <?= e($toolbarOptions['create']['label']) ?>
                </a>
            <?php endif; ?>
        </div>
        <?php if ($liveSearch): ?>
            <noscript><button class="ui-button ui-button--outline" type="submit">Tìm kiếm</button></noscript>
        <?php endif; ?>
    </form>
    <div class="ui-filter-strip">
        <?php if ($drawerFields && ($toolbarOptions['showFilters'] ?? true)): ?>
            <button class="ui-button ui-button--outline" type="button" data-filter-drawer-open="<?= e($drawerId) ?>" aria-controls="<?= e($drawerId) ?>" aria-haspopup="dialog" aria-label="Bộ lọc" title="Bộ lọc" hidden>
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 5h18l-7 8v6l-4 2v-8Z"/></svg>
            </button>
        <?php endif; ?>
        <?php if ($toolbarOptions['showChips'] ?? true): ?>
            <?php if ($liveSearch): ?><div class="ui-list-search-chips" data-list-search-region="chips"><?php endif; ?>
            <?php $hasChips = false; foreach ($drawerFields as $field => $definition):
                $keys = admin_filter_keys([$field => $definition]);
                if (isset($definition['names'])) {
                    [$from, $to] = $definition['names'];
                    $fromValue = $filters[$from] ?? '';
                    $toValue = $filters[$to] ?? '';
                    if ($fromValue === '' && $toValue === '') continue;
                    $format = ($definition['type'] ?? '') === 'range'
                        ? static fn ($value) => admin_filter_number($value, $definition['unit'] ?? '')
                        : static fn ($value) => $value;
                    $chipLabel = match (true) {
                        $fromValue === '' => 'Đến ' . $format($toValue),
                        $toValue === '' => 'Từ ' . $format($fromValue),
                        default => $format($fromValue) . ' – ' . $format($toValue),
                    };
                } else {
                    $values = array_filter((array) ($filters[$field] ?? ''), static fn ($value) =>
                        $value !== '' && $value !== ($definition['default'] ?? null));
                    if (!$values) continue;
                    $chipLabel = implode(', ', array_map(static fn ($value) => $definition['options'][$value] ?? $value, $values));
                }
                $hasChips = true;
                $withoutFilter = array_replace(array_diff_key($filters, $keys), ['page' => 1]);
            ?>
                <a class="ui-chip" href="<?= e(url($listPath) . '&' . http_build_query($withoutFilter)) ?>" aria-label="Xóa bộ lọc <?= e($definition['label'] . ': ' . $chipLabel) ?>">
                    <span class="ui-chip-label"><?= e($chipLabel) ?></span>
                    <span class="ui-chip-remove" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><!--!Font Awesome Free v7.3.1 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2026 Fonticons, Inc.--><path d="M183.1 137.4C170.6 124.9 150.3 124.9 137.8 137.4C125.3 149.9 125.3 170.2 137.8 182.7L275.2 320L137.9 457.4C125.4 469.9 125.4 490.2 137.9 502.7C150.4 515.2 170.7 515.2 183.2 502.7L320.5 365.3L457.9 502.6C470.4 515.1 490.7 515.1 503.2 502.6C515.7 490.1 515.7 469.8 503.2 457.3L365.8 320L503.1 182.6C515.6 170.1 515.6 149.8 503.1 137.3C490.6 124.8 470.3 124.8 457.8 137.3L320.5 274.7L183.1 137.4z"/></svg></span>
                </a>
            <?php endforeach; ?>
            <?php if ($hasChips): ?><a class="ui-clear-filters" href="<?= e(url($listPath) . '&' . http_build_query($clearFilters)) ?>">Xóa tất cả</a><?php endif; ?>
            <?php if ($liveSearch): ?></div><?php endif; ?>
        <?php endif; ?>
    </div>
    <?php if ($drawerFields && ($toolbarOptions['showFilters'] ?? true)): ?>
        <?php require __DIR__ . '/filter-drawer.php'; ?>
    <?php endif; ?>
    <?php if (empty($listFragment) && ($liveSearch || ($drawerFields && ($toolbarOptions['showFilters'] ?? true)))): ?>
        <script defer src="<?= e(base_path() . '/assets/js/admin-panels.js?v=' . filemtime(dirname(__DIR__, 4) . '/public/assets/js/admin-panels.js')) ?>"></script>
    <?php endif; ?>
</div>
<?php else: ?>
<form class="list-toolbar" method="get" action="<?= e(base_path() . '/index.php') ?>" aria-label="Tìm kiếm và lọc <?= e($listLabel) ?>">
    <input type="hidden" name="route" value="<?= e($listPath) ?>">
    <?php foreach ($filterFields as $field => $definition): ?>
        <div class="form-group list-toolbar__<?= e(match ($field) { 'q' => 'search', 'loai_ngay' => 'day', 'trang_thai' => 'status', default => 'field' }) ?>"<?php if (!empty($managementLayout)): ?> data-filter="<?= e($field) ?>"<?php endif; ?>>
            <label for="filter-<?= e($field) ?>"><?= e($definition['label']) ?></label>
            <?php if ($field === 'q'): ?>
                <input class="form-control" id="filter-q" type="search" name="q" maxlength="150" placeholder="<?= e($definition['label']) ?>…" value="<?= e($filters['q']) ?>">
            <?php elseif (($definition['type'] ?? '') === 'date'): ?>
                <input class="form-control" id="filter-<?= e($field) ?>" type="date" name="<?= e($field) ?>" value="<?= e($filters[$field]) ?>">
            <?php else: ?>
                <select class="form-control" id="filter-<?= e($field) ?>" name="<?= e($field) ?>">
                    <?php if ($field !== 'sort'): ?><option value="">Tất cả</option><?php endif; ?>
                    <?php foreach ($definition['options'] as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $filters[$field] === (string) $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <div class="form-group list-toolbar__size">
        <label for="per-page">Hiển thị</label>
        <select class="form-control" id="per-page" name="per_page">
            <?php foreach ([10, 20, 50] as $size): ?><option value="<?= e($size) ?>" <?= $filters['per_page'] === $size ? 'selected' : '' ?>><?= e($size) ?> / trang</option><?php endforeach; ?>
        </select>
    </div>
    <div class="list-toolbar__actions">
        <button class="btn btn--primary" type="submit"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><span>Tìm kiếm</span></button>
        <a class="btn btn--outline" href="<?= e(url($listPath)) ?>"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 4v6h6M4.5 10a8 8 0 1 1-.2 4"/></svg><span>Đặt lại</span></a>
    </div>
</form>
<?php endif; ?>
