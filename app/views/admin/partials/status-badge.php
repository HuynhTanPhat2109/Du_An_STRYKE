<?php
// Hiển thị badge theo trạng thái nghiệp vụ của từng module.
(static function (string $status, array $labels): void {
    $variant = match ($status) {
        'HOAT_DONG',
        'DANG_AP_DUNG',
        'DANG_CUNG_CAP',
        'DA_XAC_NHAN',
        'THANH_CONG' => 'success',

        'CHO_XAC_NHAN',
        'BAO_TRI',
        'CHO_THANH_TOAN' => 'warning',

        'NGUNG',
        'TAM_NGUNG',
        'HET_HAN',
        'DA_HUY' => 'danger',

        'CAN_DOI_SOAT' => 'purple',

        default => null,
    };

    $class = 'ui-badge' . ($variant ? ' ui-badge--' . $variant : '');
    $label = $labels[$status] ?? $status;
    ?>
    <span class="<?= e($class) ?>" data-status="<?= e($status) ?>">
        <?= e($label) ?>
    </span>
    <?php
})((string) $badgeStatus, $statusLabels ?? []);
?>
