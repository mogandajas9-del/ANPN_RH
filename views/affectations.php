<?php
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>affectations - ANPN</title>
</head>
<body data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

    <div class="main-content scrollable">

        <!-- Toolbar -->
        <div class="page-toolbar">
            <div class="page-title affectations-page-title">Carte des Sites &amp; Répartition des agents</div>
            <div class="toolbar-actions">
                <?php if ($canWriteData): ?>
                    <div class="action-btn" id="btnAddSite"><i class="bi bi-geo-alt" style="color:#28a745;"></i> Ajouter un Site</div>
                <?php endif; ?>
                <div class="action-btn" id="btnRefreshAffectations"><i class="bi bi-arrow-clockwise"></i> Actualiser</div>
                <div class="action-btn" id="btnPrintAffectations"><i class="bi bi-printer"></i> Imprimer</div>
            </div>
        </div>

        <!-- Cartouches de synthèse -->
        <div class="affect-stats" id="affectStats">
            <div class="affect-stat-card">
                <div class="affect-stat-value" id="statTotalAgents">—</div>
                <div class="affect-stat-label"><i class="bi bi-people-fill"></i> agents au total</div>
            </div>
            <div class="affect-stat-card">
                <div class="affect-stat-value" id="statTotalSites">—</div>
                <div class="affect-stat-label"><i class="bi bi-geo-alt"></i> Sites ANPN</div>
            </div>
            <div class="affect-stat-card">
                <div class="affect-stat-value" id="statTopSite">—</div>
                <div class="affect-stat-label"><i class="bi bi-graph-up-arrow"></i> Site le plus pourvu</div>
            </div>
            <div class="affect-stat-card">
                <div class="affect-stat-value" id="statSansAffectation">—</div>
                <div class="affect-stat-label"><i class="bi bi-exclamation-triangle-fill"></i> Sans affectation</div>
            </div>
        </div>

        <!-- Contenu : carte à gauche / récapitulatif à droite -->
        <div class="affect-container">

            <div class="section-card affect-map-card">
                <div class="section-header"><i class="bi bi-map"></i> Carte des Sites de l'ANPN</div>
                <div class="section-body affect-map-body">
                    <div id="affectMap" class="affect-map"></div>
                    <div id="affectMapLoading" class="table-loading"><i class="bi bi-arrow-repeat bi-spin"></i> Chargement de la carte...</div>
                </div>
            </div>

            <div class="section-card affect-recap-card">
                <div class="section-header"><i class="bi bi-list-ol"></i> agents Affectés par Zone</div>
                <div class="section-body">
                    <ul class="affect-recap-list" id="affectRecapList">
                        <li class="table-loading"><i class="bi bi-arrow-repeat bi-spin"></i> Chargement...</li>
                    </ul>
                </div>
            </div>

        </div>
    </div>

    <!-- Modal : Ajouter un Site -->
    <div class="app-modal-backdrop" id="addSiteModal">
        <div class="app-modal">
            <div class="app-modal-header">
                <h3><i class="bi bi-geo-alt"></i> Ajouter un Site ANPN</h3>
                <button class="app-modal-close" data-close-modal="addSiteModal">&times;</button>
            </div>
            <form id="addSiteForm">
                <div class="app-modal-body">
                    <div id="addSiteError"></div>
                    <div class="form-field full">
                            <label for="siteNomInput">Nom du site *</label>
                        <input type="text" name="nom" id="siteNomInput" list="siteSuggestions" placeholder="Ex. : Parc National de la Lopé, Franceville, Ivindo..." required autocomplete="off">
                        <datalist id="siteSuggestions"></datalist>
                    </div>
                    <div class="site-coords-hint" id="siteCoordsHint">
                        <i class="bi bi-info-circle"></i>
                        Tapez un nom de parc national ou de ville du Gabon pour détecter automatiquement ses coordonnées, ou cliquez directement sur la carte ci-dessous pour positionner le site.
                    </div>
                    <div class="form-grid" style="margin-top:12px;">
                        <div class="form-field">
                            <label for="siteLatInput">Latitude *</label>
                            <input type="number" step="0.000001" name="latitude" id="siteLatInput" placeholder="Ex : -0.166700" required>
                        </div>
                        <div class="form-field">
                            <label for="siteLngInput">Longitude *</label>
                            <input type="number" step="0.000001" name="longitude" id="siteLngInput" placeholder="Ex : 11.600000" required>
                        </div>
                    </div>
                    <div class="site-pick-map" id="siteMapPreview"></div>
                </div>
                <div class="app-modal-footer">
                    <button type="button" class="btn-secondary-app" data-close-modal="addSiteModal">Annuler</button>
                    <button type="submit" class="btn-primary-app"><i class="bi bi-check"></i> Enregistrer le Site</button>
                </div>
            </form>
        </div>
    </div>
