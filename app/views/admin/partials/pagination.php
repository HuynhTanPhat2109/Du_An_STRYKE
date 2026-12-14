<?php
$page = (int) $page;
$pages = max(1, (int) $pages);
$perPage = (int) $filters['per_page'];

$pageUrl = static fn(int $number): string =>
    url($listPath) . '&' . http_build_query(
        array_replace($filters, [
            'page' => $number,
            'per_page' => $perPage,
        ])
    );
    if ($pages <= 7) {
        $visiblePages = range(1, $pages);
    } elseif ($page <= 4) {
        $visiblePages = [1, 2, 3, 4, 5, $pages];
    } elseif ($page >= $pages - 3) {
        $visiblePages = array_merge(
            [1],
            range($pages - 4, $pages)
        );
    } else {
        $visiblePages = [
            1,
            $page - 1,
            $page,
            $page + 1,
            $pages,
        ];
    }

    $previousIcon = '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>';
    $nextIcon = '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>';
    ?>

    <footer class="ui-pagination"<?= !empty($liveSearch) ? ' data-list-search-region="pagination"' : '' ?>>

        <!-- Số dòng trên mỗi trang -->
        <form class="ui-page-size"
              method="get"
              action="<?= e(base_path() . '/index.php') ?>">

            <input type="hidden" name="route" value="<?= e($listPath) ?>">
            <input type="hidden" name="page" value="1">

            <?= admin_filter_hidden_inputs(array_diff_key($filters, ['route' => true, 'page' => true, 'per_page' => true])) ?>

            <label>
                <span>Hiển thị</span>

                <span class="ui-page-size-select">
                    <select name="per_page"
                            data-page-size
                            aria-label="Số dòng mỗi trang">

                        <?php foreach ([10, 20, 50] as $size): ?>
                            <option value="<?= $size ?>"
                                <?= $perPage === $size ? ' selected' : '' ?>>
                                <?= $size ?>
                            </option>
                        <?php endforeach; ?>

                    </select>

                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="m6 9 6 6 6-6"/>
                    </svg>
                </span>

                <span>dòng mỗi trang</span>
            </label>
            <noscript><button class="btn btn--outline" type="submit">Áp dụng</button></noscript>
        </form>

        <!-- Điều hướng phân trang -->
        <nav class="ui-page-links"
             aria-label="Phân trang <?= e($listLabel) ?>">

            <?php if ($page > 1): ?>
                <a class="ui-page-arrow"
                   href="<?= e($pageUrl($page - 1)) ?>"
                   rel="prev"
                   aria-label="Trang trước">
                    <?= $previousIcon ?>
                </a>
            <?php else: ?>
                <span class="ui-page-arrow"
                      aria-disabled="true"
                      aria-label="Trang trước">
                    <?= $previousIcon ?>
                </span>
            <?php endif; ?>

            <?php $previousNumber = 0; ?>

            <?php foreach ($visiblePages as $number): ?>

                <?php if ($previousNumber && $number > $previousNumber + 1): ?>
                    <span class="ui-page-ellipsis">…</span>
                <?php endif; ?>

                <a class="ui-page-number"
                   href="<?= e($pageUrl($number)) ?>"
                   aria-label="Trang <?= $number ?>"
                   <?= $number === $page ? 'aria-current="page"' : '' ?>>
                    <?= $number ?>
                </a>

                <?php $previousNumber = $number; ?>

            <?php endforeach; ?>

            <?php if ($page < $pages): ?>
                <a class="ui-page-arrow"
                   href="<?= e($pageUrl($page + 1)) ?>"
                   rel="next"
                   aria-label="Trang sau">
                    <?= $nextIcon ?>
                </a>
            <?php else: ?>
                <span class="ui-page-arrow"
                      aria-disabled="true"
                      aria-label="Trang sau">
                    <?= $nextIcon ?>
                </span>
            <?php endif; ?>

        </nav>
    </footer>
