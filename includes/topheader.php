<?php
/** En-tête partagé : identité de l’utilisateur, titre de l’espace et déconnexion. */
/** Variable attendue : $headerTitle */
$headerTitle = $headerTitle ?? (isset($_GET['session']) ? 'DÉTAILS DE LA SESSION' : 'GESTION DES AGENTS');
$user = currentUser();
?>
<header class="top-header">
    <div class="header-left">
        <button class="btn-toggle-menu" id="btnToggleMenu" type="button" aria-label="Afficher ou masquer le menu" aria-controls="sidebar">
            <i class="bi bi-list"></i>
        </button>
        <div class="topheader-brand">
            <span>ANPN - SYSTÈME DE GESTION DES AGENTS</span>
        </div>
    </div>
    <div class="header-title"><?= htmlspecialchars($headerTitle) ?></div>
    <div class="user-profile">
        <i class="bi bi-person-circle"></i>
        <div style="display:flex; flex-direction:column; align-items:flex-end; gap:2px;">
            <span><?= htmlspecialchars(trim(($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? '')) ?: ($user['email'] ?? 'Utilisateur')) ?></span>
                            <a href="logout" id="logoutLink" style="font-size:11px; color:#000; text-decoration:none;">Déconnexion</a>
        </div>
    </div>
</header>

<div class="app-modal-backdrop" id="confirmModal">
    <div class="app-modal app-modal-confirm">
        <div class="app-modal-header">
            <h3 id="confirmModalTitle">Confirmation</h3>
            <button type="button" class="app-modal-close" data-close-confirm-modal="true" aria-label="Fermer">×</button>
        </div>
        <div class="app-modal-body">
            <p id="confirmModalMessage" class="mb-0"></p>
            <div id="confirmModalInputContainer" class="form-field" style="display:none;">
                <label id="confirmModalInputLabel" for="confirmModalInput">Valeur</label>
                <input type="text" id="confirmModalInput" class="form-control">
            </div>
        </div>
        <div class="app-modal-footer">
            <button type="button" class="btn-secondary-app" data-close-confirm-modal="true" id="confirmModalCancel">Annuler</button>
            <button type="button" class="btn-primary-app" id="confirmModalConfirm">Confirmer</button>
        </div>
    </div>
</div>
