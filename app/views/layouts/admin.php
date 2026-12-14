<?php
$workspaceRole = $currentUser['ten_vai_tro'] ?? $data['user']['ten_vai_tro'] ?? $data['role'] ?? null;
$currentUser ??= ['ten_vai_tro' => $workspaceRole];
$workspaceRoleLabel = ['QUAN_TRI_TAP_DOAN' => 'Quản trị tập đoàn', 'QUAN_LY_CONG_TY' => 'Quản lý công ty', 'QUAN_LY_CO_SO' => 'Quản lý cơ sở', 'NHAN_VIEN' => 'Nhân viên'][$workspaceRole] ?? 'Tài khoản';
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#13251B">
    <title><?= e($title ?? 'Quản trị') ?> — STRYKE</title>
    <link rel="stylesheet" href="<?= e(base_path() . '/assets/css/app.css?v=' . filemtime(dirname(__DIR__, 3) . '/public/assets/css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(base_path() . '/assets/css/catalog.css?v=' . filemtime(dirname(__DIR__, 3) . '/public/assets/css/catalog.css')) ?>">
    <link rel="stylesheet" href="<?= e(base_path() . '/assets/css/admin.css?v=' . filemtime(dirname(__DIR__, 3) . '/public/assets/css/admin.css')) ?>">
    <link rel="stylesheet" href="<?= e(base_path() . '/assets/css/admin-catalog.css?v=' . filemtime(dirname(__DIR__, 3) . '/public/assets/css/admin-catalog.css')) ?>">
    <script src="<?= e(base_path() . '/assets/js/app.js?v=' . filemtime(dirname(__DIR__, 3) . '/public/assets/js/app.js')) ?>" defer></script>
    <script src="<?= e(base_path() . '/assets/js/admin.js?v=' . filemtime(dirname(__DIR__, 3) . '/public/assets/js/admin.js')) ?>" defer></script>
    <?php if (!empty($dashboardPage)): ?>
    <link rel="stylesheet" href="<?= e(base_path() . '/assets/css/dashboard.css?v=' . filemtime(dirname(__DIR__, 3) . '/public/assets/css/dashboard.css')) ?>">
    <script src="<?= e(base_path() . '/assets/js/dashboard.js?v=' . filemtime(dirname(__DIR__, 3) . '/public/assets/js/dashboard.js')) ?>" defer></script>
    <?php endif; ?>
</head>
<body class="page-admin page-catalog <?= e($bodyClass ?? '') ?>">
<a class="skip-link" href="#main-content">Bỏ qua điều hướng</a>
<div class="admin-shell">
    <?php require dirname(__DIR__) . '/admin/partials/sidebar.php'; ?>
    <button class="admin-backdrop" id="admin-backdrop" type="button" aria-label="Đóng menu quản trị" tabindex="-1" hidden></button>
    <div class="admin-main" id="admin-main">
        <main id="main-content" tabindex="-1">
            <?php require dirname(__DIR__) . '/admin/partials/header.php'; ?>
            <div class="admin-workspace catalog-workspace admin-catalog"><?= $content /* Trusted templates escape dynamic values. */ ?></div>
        </main>
        <footer class="admin-footer">STRYKE<span class="brand-dot">.</span> <span><?= e($workspaceRoleLabel) ?></span></footer>
    </div>
</div>
<dialog class="workspace-confirm" id="workspace-confirm" aria-labelledby="workspace-confirm-title" aria-describedby="workspace-confirm-description">
    <span class="workspace-confirm__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="m12 3 10 18H2L12 3Z"/><path d="M12 9v5m0 3h.01"/></svg></span>
    <h2 id="workspace-confirm-title">Xác nhận thao tác</h2>
    <p id="workspace-confirm-description"></p>
    <div class="catalog-actions"><button class="btn btn--outline" type="button" data-confirm-cancel autofocus>Hủy</button><button class="btn btn--primary" type="button" data-confirm-accept>Xác nhận</button></div>
</dialog>
</body>
</html>
