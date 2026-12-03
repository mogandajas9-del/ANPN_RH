<?php
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GED - ANPN</title>
</head>
<body data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <div class="main-content">
        <div class="toolbar">
            <div class="toolbar-title ged-toolbar-title">GESTION ÉLECTRONIQUE DES DOCUMENTS (GED)</div>
            <div class="toolbar-actions">
                <div class="action-item" id="btnRefreshDocs"><i class="bi bi-arrow-clockwise"></i> Rafraîchir</div>
            </div>
        </div>
        <div class="filter-panel" style="display:flex; flex-wrap:wrap; gap:12px; padding:16px;">
            <div class="form-field" style="flex:1; min-width:220px;"><label for="filterAgent">Agent</label><input type="text" id="filterAgent" class="form-control" placeholder="Nom ou email"></div>
            <div class="form-field" style="flex:1; min-width:220px;"><label for="filterType">Type de document</label><select id="filterType" class="form-control"><option value="">Tous</option></select></div>
        </div>
        <div class="table-wrapper">
            <table class="excel-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Agent</th>
                        <th>Type</th>
                        <th>Nom doc</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="documentsTableBody"><tr><td colspan="5" class="table-loading"><i class="bi bi-arrow-repeat bi-spin"></i> Chargement...</td></tr></tbody>
            </table>
        </div>
        <div class="page-footer" style="padding:12px 20px; display:flex; align-items:center; justify-content:space-between; gap:12px;">
            <div class="pagination-controls" style="display:flex; align-items:center; gap:8px;">
                <i id="gedPagePrev" class="bi bi-chevron-left page-arrow disabled" style="cursor:pointer"></i>
                <label class="visually-hidden" for="gedPageInput">Page</label>
                <input id="gedPageInput" class="page-input" value="1" style="width:56px; text-align:center;" />
                <span id="gedPageTotal">1</span>
                <i id="gedPageNext" class="bi bi-chevron-right page-arrow" style="cursor:pointer"></i>
            </div>
        </div>
    </div>
    <div class="app-modal-backdrop" id="gedDocumentViewerModal">
        <div class="app-modal document-viewer-modal">
            <div class="app-modal-header"><h3 id="gedDocumentViewerTitle">Visualiser le document</h3><button type="button" class="app-modal-close" data-close-modal="gedDocumentViewerModal">&times;</button></div>
            <div class="app-modal-body document-viewer-body" id="gedDocumentViewerContent"></div>
        </div>
    </div>
