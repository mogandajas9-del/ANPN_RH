<?php $firstAlert = $alerts[0]; ?>
<div class="alert-item <?= $firstAlert['ok'] ? 'ok' : '' ?>">
    <i class="bi <?= $firstAlert['ok'] ? 'bi-check-circle' : 'bi-exclamation-triangle-fill' ?>"></i>
    <?= htmlspecialchars($firstAlert['text']) ?>
</div>
<?php if (count($alerts) > 1): ?>
    <button type="button" class="alert-more-toggle">+ <?= count($alerts) - 1 ?> autre(s) alerte(s) gérée(s)</button>
    <div class="alert-more-list">
        <?php for ($index = 1; $index < count($alerts); $index++): ?>
            <?php $alert = $alerts[$index]; ?>
            <div class="alert-item <?= $alert['ok'] ? 'ok' : '' ?>">
                <i class="bi <?= $alert['ok'] ? 'bi-check-circle' : 'bi-exclamation-triangle-fill' ?>"></i>
                <?= htmlspecialchars($alert['text']) ?>
            </div>
        <?php endfor; ?>
    </div>
<?php endif; ?>
