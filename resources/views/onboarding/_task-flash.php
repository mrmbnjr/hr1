<?php if (!empty($flash)): ?>
    <div class="task-flash task-flash--<?= $escape($flash['type'] ?? 'success') ?>"
        role="<?= ($flash['type'] ?? 'success') === 'error' ? 'alert' : 'status' ?>"
        aria-live="<?= ($flash['type'] ?? 'success') === 'error' ? 'assertive' : 'polite' ?>">
        <?= $escape($flash['message'] ?? '') ?>
    </div>
<?php endif; ?>
