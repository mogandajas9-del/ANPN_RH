<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Journal d'audit - ANPN</title>
</head>
<body data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <div class="main-content audit-page-shell">
        <div class="toolbar">
            <div class="toolbar-title audit-toolbar-title">SESSIONS UTILISATEURS</div>
            <div class="toolbar-actions">
                <button type="button" class="action-item" id="btnRefreshAudit"><i class="bi bi-arrow-clockwise"></i> Actualiser</button>
                <button type="button" class="action-item disabled" id="btnDeleteEndedSessions" disabled><i class="bi bi-trash3"></i> Supprimer</button>
            </div>
        </div>
        <div class="audit-sessions-panel" id="auditSessionsPanel">
            <div class="section-header"><i class="bi bi-person-check"></i> Sessions utilisateurs</div>
            <div class="table-wrapper">
                <table class="excel-table audit-sessions-table">
                    <thead><tr><th class="row-checkbox"><input type="checkbox" id="selectEndedSessions" aria-label="Sélectionner toutes les sessions terminées" disabled></th><th>Nom de l'utilisateur</th><th>E-mail</th><th>Connexion</th><th>Dernière activité</th><th>Adresse IP</th><th>Statut</th></tr></thead>
                    <tbody id="activeSessionsBody"><tr><td colspan="7" class="table-loading">Chargement des sessions...</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>
