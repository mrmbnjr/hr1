<?php

$escapeAlert = isset($escape) && is_callable($escape)
    ? $escape
    : static fn($value): string => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
$alertType = ($flash['type'] ?? '') === 'error' || ($flash['type'] ?? '') === 'danger'
    ? 'danger'
    : 'success';
$alertClass = trim((string) ($alertClass ?? ''));
?>

<?php if (!empty($flash)): ?>
    <div class="<?= $escapeAlert(trim('alert ' . $alertClass . ($alertClass === '' ? ' alert-' . $alertType : ' ' . ($alertType === 'danger' ? 'error' : 'success')))) ?>"
        role="<?= $alertType === 'danger' ? 'alert' : 'status' ?>"
        aria-live="<?= $alertType === 'danger' ? 'assertive' : 'polite' ?>">
        <i class="fa-solid <?= $alertType === 'danger' ? 'fa-circle-exclamation' : 'fa-circle-check' ?>" aria-hidden="true"></i>
        <span><?= $escapeAlert($flash['message'] ?? '') ?></span>
        <?php if (!empty($dismissible)): ?>
            <button type="button" class="<?= $escapeAlert($dismissButtonClass ?? 'flash-close') ?>" aria-label="Dismiss message">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        <?php endif; ?>
    </div>
<?php endif; ?>
