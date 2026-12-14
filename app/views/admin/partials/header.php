<?php
// Ưu tiên tên hồ sơ, sau đó dùng tên đăng nhập để tạo chữ viết tắt.
$accountName = '';
foreach ([$currentUser['ten_nhan_vien'] ?? null, $currentUser['ten_khach_hang'] ?? null, $currentUser['ho_ten'] ?? null,
    $currentUser['ten_dang_nhap'] ?? null, $_SESSION['username'] ?? null] as $name) {
    if (is_string($name) && trim($name) !== '') {
        $accountName = trim($name);
        break;
    }
}
$nameParts = preg_split('/[^\p{L}\p{M}\p{N}]+/u', $accountName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
$initialParts = count($nameParts) > 1 ? [$nameParts[0], $nameParts[array_key_last($nameParts)]] : $nameParts;
$initials = '';
foreach ($initialParts as $part) {
    if (preg_match('/\X/u', $part, $letter)) {
        $initials .= mb_strtoupper($letter[0], 'UTF-8');
    }
}
$accountName = $accountName ?: 'Tài khoản';
?>
<header class="admin-header">
    <div class="admin-header__heading">
        <button class="admin-menu-toggle" id="admin-menu-toggle" type="button" aria-controls="admin-sidebar" aria-expanded="false" aria-label="Mở menu quản trị" hidden>
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <h1 class="admin-header__title" id="admin-page-title"><?= e($workspaceTitle ?? $title ?? 'Quản trị') ?></h1>
    </div>
    <div class="admin-header__actions">

        <!-- Chuyển đổi giao diện sáng/tối -->
        <button class="admin-header__icon"
                type="button"
                aria-label="Chuyển đổi giao diện"
                title="Chuyển đổi giao diện (chưa khả dụng)"
                disabled>
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M20.9 13.35A9 9 0 0 1 10.65 3.1
                        9 9 0 1 0 20.9 13.35Z"/>
            </svg>
        </button>

        <!-- Thông báo -->
        <button class="admin-header__icon"
                type="button"
                aria-label="Thông báo"
                title="Thông báo (chưa khả dụng)"
                disabled>
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18
                        c0-2-3-2-3-9m-8 12a2.3 2.3 0 0 0 4 0"/>
            </svg>
        </button>

        <!-- Menu tài khoản -->
        <details class="admin-account" data-account-menu>

            <summary class="admin-account-trigger"
                    aria-label="<?= e('Menu tài khoản — ' . $accountName) ?>">

                <span class="admin-header__avatar" aria-hidden="true">
                    <span><?= e($initials ?: 'A') ?></span>
                </span>

                <span class="admin-account-name">
                    <?= e($accountName) ?>
                </span>

                <svg class="admin-account-chevron"
                    viewBox="0 0 24 24"
                    fill="none"
                    aria-hidden="true">
                    <path d="m6 9 6 6 6-6"/>
                </svg>

            </summary>

            <div class="admin-account-dropdown">

                <a class="admin-account-item"
                href="<?= e(url('/account')) ?>">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="8" r="4"/>
                        <path d="M4 21v-2a8 8 0 0 1 16 0v2"/>
                    </svg>
                    <span>Thông tin cá nhân</span>
                </a>

                <a class="admin-account-item"
                href="<?= e(url('/account/settings')) ?>">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="m10 3-.6 2.4L7.2 6.7l-2.4-.6-2 3.5
                                1.8 1.8v2.5l-1.8 1.8 2 3.5 2.4-.6
                                2.2 1.3.6 2.1h4l.6-2.1 2.2-1.3
                                2.4.6 2-3.5-1.8-1.8v-2.5l1.8-1.8
                                -2-3.5-2.4.6-2.2-1.3L14 3z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                    <span>Cài đặt tài khoản</span>
                </a>

                <div class="admin-account-divider"></div>

                <!-- Đăng xuất -->
                <form method="post" action="<?= e(url('/logout')) ?>">
                    <?= csrf_field() ?>

                    <button class="admin-account-item admin-account-logout"
                            type="submit">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M10 17l5-5-5-5M15 12H3"/>
                            <path d="M15 3h4a2 2 0 0 1 2 2v14
                                    a2 2 0 0 1-2 2h-4"/>
                        </svg>
                        <span>Đăng xuất</span>
                    </button>
                </form>

            </div>
        </details>
    </div>
</header>
