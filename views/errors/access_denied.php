<?php
if (!isset($pageTitle) || !is_string($pageTitle)) {
    throw new LogicException('Le titre de la page est requis pour afficher le refus d’accès.');
}
?>
<div class="main-content">
    <div class="page-toolbar">
        <div class="page-title"><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <div class="content-container">
        <div class="section-card">
            <div class="section-body">
                <div class="alert-item danger">
                    <i class="bi bi-slash-circle me-2"></i>
                    Accès refusé à cet espace.
                </div>
            </div>
        </div>
    </div>
</div>
