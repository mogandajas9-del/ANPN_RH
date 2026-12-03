<?php
/**
 * Vue détaillée d’un agent.
 * Les sections secondaires sont initialisées côté JavaScript et certaines sont chargées en AJAX.
 */
$agent = $agent ?? [];
$matricule = $matricule ?? '';
$nomComplet = $nomComplet ?? '';
$canWriteDossier = $canWriteDossier ?? false;
$formations = $formations ?? [];
$services = $services ?? [];
$situations = $situations ?? [];
$documents = $documents ?? [];
$conges = $conges ?? [];
$alertes = $alertes ?? [['ok' => true, 'text' => 'Aucune alerte pour cet agent']];
$prochaine = $prochaine ?? null;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dossier de l'Agent - <?= htmlspecialchars($agent['prenom'] . ' ' . $agent['nom']) ?></title>
</head>
<body data-can-write="<?= $canWriteDossier ? '1' : '0' ?>">

    <div class="main-content scrollable dossier-page-shell">

        <!-- Page Toolbar -->
        <div class="page-toolbar">
            <div class="page-title dossier-agent-page-title">DOSSIER DE L'AGENT: <?= htmlspecialchars($agent['prenom'] . ' ' . strtoupper($agent['nom'])) ?></div>
            <div class="toolbar-actions">
                <?php if (canWriteData()): ?>
                    <button type="button" class="action-btn" id="btnAddDocument" onclick="if (window.openAgentDocumentModal) { window.openAgentDocumentModal(); }"><i class="bi bi-file-plus"></i> Ajouter un document</button>
                    <button type="button" class="action-btn" id="btnEditAgent"><i class="bi bi-pencil-square"></i> Modifier le Dossier</button>
                <?php endif; ?>
                <button type="button" class="action-btn" id="btnPrintDossier"><i class="bi bi-file-earmark-pdf"></i> Générer le PDF</button>
                <form class="search-agent" id="searchAgentForm">
                    <i class="bi bi-search"></i>
                    <label class="visually-hidden" for="searchAgentInput">Rechercher un autre agent</label>
                    <input type="text" id="searchAgentInput" placeholder="Rechercher un autre agent...">
                </form>
            </div>
        </div>

        <!-- Content Grid -->
        <div class="content-container">
            <!-- Left Column: Details -->
            <div class="details-column">

                <!-- Informations Générales -->
                <div class="section-card general-info-card">
                    <div class="section-header">INFORMATIONS GÉNÉRALES</div>
                    <div class="section-body d-flex">
                        <div class="profile-photo-container">
                            <?php if (!empty($agent['photo']) && file_exists(__DIR__ . '/' . $agent['photo'])): ?>
                                <img class="profile-photo" src="<?= htmlspecialchars($agent['photo']) ?>" alt="<?= htmlspecialchars($nomComplet) ?>">
                            <?php else: ?>
                                <div class="profile-photo d-flex align-items-center justify-content-center" style="background-color: #e9ecef;">
                                    <i class="bi bi-person" style="font-size: 80px; color: #adb5bd;"></i>
                                </div>
                            <?php endif; ?>
                        </div>
                        <table class="info-table">
                            <tbody>
                            <tr>
                                <th scope="row" class="info-label">N° carte professionnelle</th>
                                <td class="info-value"><?= htmlspecialchars((string)($agent['numero_carte_professionnelle'] ?? '')) ?></td>
                                <th scope="row" class="info-label">Statut</th>
                                <td class="info-value"><span class="badge-statut badge-<?= htmlspecialchars((string)preg_replace('/[^a-zA-ZÀ-ÿ]/', '', (string)($agent['statut'] ?? ''))) ?>"><?= htmlspecialchars((string)($agent['statut'] ?? '')) ?></span></td>
                            </tr>
                            <tr>
                                <th scope="row" class="info-label">Nom(s) &amp; Prénom(s)</th>
                                <td class="info-value"><?= htmlspecialchars($nomComplet) ?></td>
                                <th scope="row" class="info-label">Poste Actuel</th>
                                <td class="info-value"><?= htmlspecialchars($agent['poste_actuel'] ?: '—') ?></td>
                            </tr>
                            <tr>
                                <th scope="row" class="info-label">Date de Naissance</th>
                                <td class="info-value"><?= $agent['date_naiss'] ? htmlspecialchars(date(DISPLAY_DATE_FORMAT, strtotime($agent['date_naiss']))) : '—' ?></td>
                                <th scope="row" class="info-label">Affectation Actuelle</th>
                                <td class="info-value"><?= htmlspecialchars($agent['affectation_actuelle'] ?: '—') ?></td>
                            </tr>
                            <tr>
                                <th scope="row" class="info-label">Sexe</th>
                                <td class="info-value"><?= htmlspecialchars($agent['sexe'] ?: '—') ?></td>
                                <th scope="row" class="info-label">Date d'Entrée</th>
                                <td class="info-value"><?= $agent['date_entree'] ? htmlspecialchars(date(DISPLAY_DATE_FORMAT, strtotime($agent['date_entree']))) : '—' ?></td>
                            </tr>
                            <tr>
                                <th scope="row" class="info-label">Nationalité</th>
                                <td class="info-value"><?= htmlspecialchars($agent['nationalite'] ?: '—') ?></td>
                                <th scope="row" class="info-label">Service Actuel</th>
                                <td class="info-value"><?= htmlspecialchars($agent['service_actuel'] ?: '—') ?></td>
                            </tr>
                            <tr>
                                <th scope="row" class="info-label">Situation familiale</th>
                                <td class="info-value"><?= htmlspecialchars($agent['situation_familiale'] ?: '—') ?></td>
                                <th scope="row" class="info-label">Nombre d'enfant</th>
                                <td class="info-value"><?= (int)($agent['nombre_enfant'] ?? 0) ?></td>
                            </tr>
                            <tr>
                                <th scope="row" class="info-label">Contrat Actuel</th>
                                <td class="info-value"><?= htmlspecialchars($agent['contrat_actuel'] ?: '—') ?></td>
                                <th scope="row" class="info-label">Période du contrat</th>
                                <td class="info-value"><?= $agent['date_debut_contrat'] ? htmlspecialchars(date(DISPLAY_DATE_FORMAT, strtotime($agent['date_debut_contrat']))) : '—' ?> à <?= $agent['date_fin_contrat'] ? htmlspecialchars(date(DISPLAY_DATE_FORMAT, strtotime($agent['date_fin_contrat']))) : 'En cours' ?></td>
                            </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="section-card" id="familyInfoSection">
                    <div class="section-header family-section-header">
                        <span>ENFANTS ET PARENTS</span>
                        <?php if ($canWriteDossier): ?><button type="button" class="family-form-trigger" id="openFamilyForm"><i class="bi bi-pencil"></i> Renseigner / modifier</button><?php endif; ?>
                    </div>
                    <div class="tab-row">
                        <div class="tab-item active" data-family-tab="children">Enfants</div>
                        <div class="tab-item" data-family-tab="parents">Parents</div>
                    </div>
                    <div class="section-body family-info-content" id="familyInfoContent">
                        <div class="text-muted"><i class="bi bi-arrow-repeat bi-spin"></i> Chargement...</div>
                    </div>
                </div>

                <!-- Données Administratives -->
                <div class="section-card" data-group="admin">
                    <div class="section-header">DONNÉES ADMINISTRATIVES</div>
                    <div class="tab-row">
                        <div class="tab-item active" data-tab="contrats">contrats</div>
                        <div class="tab-item" data-tab="historique">Historique de carrière</div>
                        <div class="tab-item" data-tab="evaluations">Évaluations</div>
                        <div class="tab-item" data-tab="diplomes">Diplômes</div>
                    </div>
                    <div class="section-body tab-content">Chargement...</div>
                </div>

                <!-- Coordonnées -->
                <div class="section-card" data-group="coord">
                    <div class="section-header">COORDONNÉES</div>
                    <div class="tab-row">
                        <div class="tab-item active" data-tab="adresse">Adresse</div>
                        <div class="tab-item" data-tab="telephone">Téléphone</div>
                        <div class="tab-item" data-tab="email">Email</div>
                    </div>
                    <div class="section-body tab-content">Chargement...</div>
                </div>

                <!-- postes & affectations -->
                <div class="section-card" data-group="structure">
                    <div class="section-header">POSTES &amp; AFFECTATIONS</div>
                    <div class="tab-row">
                        <div class="tab-item active" data-tab="postes">postes</div>
                        <div class="tab-item" data-tab="affectations">affectations</div>
                    </div>
                    <div class="section-body tab-content">Chargement...</div>
                </div>

                <!-- Équipement & Dotation -->
                <div class="section-card" data-group="equip">
                    <div class="section-header">ÉQUIPEMENT &amp; DOTATION</div>
                    <div class="tab-row">
                        <div class="tab-item active" data-tab="vehicule">Véhicule</div>
                        <div class="tab-item" data-tab="armement">Armement</div>
                        <div class="tab-item" data-tab="uniforme">Uniforme</div>
                        <div class="tab-item" data-tab="outils">Outils de travail</div>
                    </div>
                    <div class="section-body tab-content">Chargement...</div>
                </div>

                <!-- formations Suivies -->
                <div class="section-card">
                    <div class="section-header">FORMATIONS SUIVIES <?php if ($canWriteDossier): ?><button type="button" class="btn-record-add section-add" data-kind="formation"><i class="bi bi-plus"></i> Ajouter</button><?php endif; ?></div>
                    <div class="section-body">
                        <?php if ($formations): ?>
                            <ul class="history-list">
                                <?php foreach ($formations as $f): ?>
                                    <li><i class="bi bi-mortarboard me-2"></i>
                                        <strong><?= htmlspecialchars($f['intitule']) ?></strong>
                                        <?= $f['organisme'] ? '— ' . htmlspecialchars($f['organisme']) : '' ?>
                                        <br><small>du <?= htmlspecialchars(date(DISPLAY_DATE_FORMAT, strtotime($f['date_debut']))) ?><?= $f['date_fin'] ? ' au ' . htmlspecialchars(date(DISPLAY_DATE_FORMAT, strtotime($f['date_fin']))) : '' ?></small>
                                        <?php if ($canWriteDossier): ?>
                                            <span class="record-actions"><button type="button" class="record-edit" data-kind="formation" data-id="<?= (int)$f['id_formation'] ?>" data-intitule="<?= htmlspecialchars($f['intitule'], ENT_QUOTES) ?>" data-organisme="<?= htmlspecialchars($f['organisme'] ?? '', ENT_QUOTES) ?>" data-debut="<?= htmlspecialchars($f['date_debut']) ?>" data-fin="<?= htmlspecialchars($f['date_fin'] ?? '') ?>"><i class="bi bi-pencil"></i></button><button type="button" class="record-delete" data-kind="formation" data-id="<?= (int)$f['id_formation'] ?>"><i class="bi bi-trash"></i></button></span>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <div class="text-muted">Aucune formation enregistrée pour cet agent.</div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Congés et permissions -->
                <div class="section-card">
                    <div class="section-header">CONGÉS &amp; PERMISSION <?php if ($canWriteDossier): ?><button type="button" class="btn-record-add section-add" data-kind="conge"><i class="bi bi-plus"></i> Ajouter</button><?php endif; ?></div>
                    <div class="section-body">
                        <?php if ($conges): ?>
                            <div class="leaves-list-scroll">
                                <ul class="history-list">
                                    <?php foreach ($conges as $c): ?>
                                        <li><i class="bi bi-airplane me-2"></i>
                                            <strong><?= htmlspecialchars($c['type_conge']) ?></strong>
                                            <br><small>du <?= htmlspecialchars(date(DISPLAY_DATE_FORMAT, strtotime($c['date_debut']))) ?><?= $c['date_fin'] ? ' au ' . htmlspecialchars(date(DISPLAY_DATE_FORMAT, strtotime($c['date_fin']))) : '' ?></small>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php else: ?>
                            <div class="text-muted">Aucun congé ou permission enregistré pour cet agent.</div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

            <!-- Right Column: Widgets -->
            <div class="widgets-column">

                <!-- Alertes -->
                <div class="widget" id="documentsWidget">
                    <div class="widget-header">ALERTES</div>
                    <div class="widget-content" id="agentAlertWidget">
                        <?php $firstAlert = $alertes[0]; ?>
                        <div class="alert-item <?= $firstAlert['ok'] ? 'ok' : '' ?>">
                            <i class="bi <?= $firstAlert['ok'] ? 'bi-check-circle' : 'bi-exclamation-triangle-fill' ?>"></i>
                            <?= htmlspecialchars($firstAlert['text']) ?>
                        </div>
                        <?php if (count($alertes) > 1): ?>
                            <button type="button" class="alert-more-toggle">+ <?= count($alertes) - 1 ?> autre(s) alerte(s) gérée(s)</button>
                            <div class="alert-more-list">
                                <?php for ($i = 1; $i < count($alertes); $i++): ?>
                                    <div class="alert-item <?= $alertes[$i]['ok'] ? 'ok' : '' ?>">
                                        <i class="bi <?= $alertes[$i]['ok'] ? 'bi-check-circle' : 'bi-exclamation-triangle-fill' ?>"></i>
                                        <?= htmlspecialchars($alertes[$i]['text']) ?>
                                    </div>
                                <?php endfor; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Rappels Récents -->
                <div class="widget">
                    <div class="widget-header">RAPPELS RÉCENTS</div>
                    <div class="widget-content">
                        <?php if ($prochaine): ?>
                            <div class="alert-item"><i class="bi bi-calendar-check"></i>
                                Prochaine formation : <?= htmlspecialchars($prochaine['intitule']) ?> le <?= htmlspecialchars(date(DISPLAY_DATE_FORMAT, strtotime($prochaine['date_debut']))) ?>
                            </div>
                        <?php else: ?>
                            <div class="text-muted">Aucun rappel à venir.</div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Documents -->
                <div class="widget">
                    <?php if ($canWriteDossier): ?>
                        <div class="widget-header">DOCUMENTS <button type="button" class="btn-record-add section-add" data-kind="document"><i class="bi bi-plus"></i><span>Ajouter</span></button></div>
                    <?php else: ?>
                        <div class="widget-header">DOCUMENTS</div>
                    <?php endif; ?>
                    <div class="widget-content">
                        <?php if ($documents): ?>
                            <table class="document-list" aria-label="Documents de l'agent">
                                <thead class="document-list-header">
                                    <tr><th>Type</th><th>Nom</th><th>Date</th><th>Actions</th></tr>
                                </thead>
                                <tbody class="document-list-body">
                                    <?php foreach ($documents as $doc): ?>
                                        <tr class="document-list-row">
                                            <td><span class="document-type-label" title="<?= htmlspecialchars($doc['libelle'] ?: $doc['type_doc'] ?: '—', ENT_QUOTES) ?>"><?= htmlspecialchars($doc['libelle'] ?: $doc['type_doc'] ?: '—') ?></span></td>
                                            <td class="document-name" title="<?= htmlspecialchars($doc['nom_doc'], ENT_QUOTES) ?>"><?= htmlspecialchars($doc['nom_doc']) ?></td>
                                            <td class="document-date"><?= $doc['date_ajout'] ? htmlspecialchars(date(DISPLAY_DATE_FORMAT, strtotime($doc['date_ajout']))) : '—' ?></td>
                                            <td class="document-actions">
                                                <?php if (!empty($doc['url'])): ?>
                                                    <a href="<?= htmlspecialchars($doc['url'], ENT_QUOTES) ?>" class="record-action-button document-view-link" data-document-name="<?= htmlspecialchars($doc['nom_doc'], ENT_QUOTES) ?>" title="Visualiser le document" aria-label="Visualiser le document"><i class="bi bi-eye" aria-hidden="true"></i></a>
                                                    <a href="<?= htmlspecialchars($doc['url'], ENT_QUOTES) ?>" class="record-action-button" title="Télécharger le document" download="<?= htmlspecialchars(basename($doc['url']), ENT_QUOTES) ?>" aria-label="Télécharger le document"><i class="bi bi-download" aria-hidden="true"></i></a>
                                                <?php endif; ?>
                                                <?php if ($canWriteDossier): ?>
                                                    <button type="button" class="record-action-button record-delete" data-kind="document" data-id="<?= (int)$doc['id_doc'] ?>" title="Supprimer le document" aria-label="Supprimer le document"><i class="bi bi-trash"></i></button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="text-muted"><i class="bi bi-file-text me-2"></i>Aucun document enregistré pour cet agent.</div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <div class="app-modal-backdrop" id="familyModal">
        <div class="app-modal">
            <div class="app-modal-header">
                <h3><i class="bi bi-people"></i> Informations familiales</h3>
                <button type="button" class="app-modal-close" data-close-modal="familyModal">&times;</button>
            </div>
            <form id="familyForm">
                <div class="app-modal-body"><div id="familyFormFields"></div><div id="familyFormError"></div></div>
                <div class="app-modal-footer">
                    <button type="button" class="btn-secondary-app" data-close-modal="familyModal">Annuler</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal : Modifier le Dossier -->
    <div class="app-modal-backdrop" id="editAgentModal">
        <div class="app-modal">
            <div class="app-modal-header">
                <h3><i class="bi bi-pencil-square"></i> Modifier le Dossier</h3>
                <button class="app-modal-close" data-close-modal="editAgentModal">&times;</button>
            </div>
            <form id="editAgentForm" enctype="multipart/form-data">
                <input type="hidden" name="id_agent" value="<?= (int)$agent['id_agent'] ?>">
                <div class="app-modal-body">
                    <div id="editAgentError"></div>
                    <div class="photo-upload-row"><div class="photo-preview" id="editAgentPhotoPreview"><?php if (!empty($agent['photo'])): ?><img src="<?= htmlspecialchars($agent['photo']) ?>" alt="Aperçu"><?php else: ?><i class="bi bi-person"></i><?php endif; ?></div><div class="photo-upload-field"><label for="editAgentPhotoInput">Photo de l'agent</label><input type="file" name="photo" id="editAgentPhotoInput" accept="image/png,image/jpeg,image/webp"><span class="photo-upload-hint">JPG, PNG ou WEBP — 3 Mo max.</span></div></div>
                    <div class="form-grid">
                        <div class="form-field"><label for="editAgentNom">Nom *</label><input type="text" id="editAgentNom" name="nom" value="<?= htmlspecialchars($agent['nom']) ?>" required></div>
                        <div class="form-field"><label for="editAgentPrenom">Prénom *</label><input type="text" id="editAgentPrenom" name="prenom" value="<?= htmlspecialchars($agent['prenom']) ?>" required></div>
                        <div class="form-field"><label for="editAgentDateNaiss">Date de naissance</label><input type="date" id="editAgentDateNaiss" name="date_naiss" value="<?= htmlspecialchars($agent['date_naiss'] ?? '') ?>"></div>
                        <div class="form-field"><label for="editAgentLieuNaiss">Lieu de naissance</label><input type="text" id="editAgentLieuNaiss" name="lieu_naiss" value="<?= htmlspecialchars($agent['lieu_naiss'] ?? '') ?>"></div>
                        <div class="form-field">
                            <label for="editAgentSexe">Sexe</label>
                            <select name="sexe" id="editAgentSexe">
                                <option value="" <?= empty($agent['sexe']) ? 'selected' : '' ?>>-</option>
                                <option value="M" <?= $agent['sexe'] === 'M' ? 'selected' : '' ?>>M</option>
                                <option value="F" <?= $agent['sexe'] === 'F' ? 'selected' : '' ?>>F</option>
                            </select>
                        </div>
                        <div class="form-field"><label for="editAgentNationalite">Nationalité</label><input type="text" id="editAgentNationalite" name="nationalite" value="<?= htmlspecialchars($agent['nationalite'] ?? '') ?>"></div>
                        <div class="form-field"><label for="editAgentNumeroCarteProfessionnelle">N° de la carte professionnelle</label><input type="text" id="editAgentNumeroCarteProfessionnelle" name="numero_carte_professionnelle" value="<?= htmlspecialchars($agent['numero_carte_professionnelle'] ?? '') ?>"></div>
                        <div class="form-field">
                            <label for="editSituationFamiliale">Situation familiale</label>
                            <select name="id_situation_familiale" id="editSituationFamiliale">
                                <option value="">-</option>
                                <?php foreach ($situations as $situ): ?>
                                    <option value="<?= $situ['id_situation'] ?>" <?= (int)($agent['id_situation_familiale'] ?? 0) === (int)$situ['id_situation'] ? 'selected' : '' ?>><?= htmlspecialchars($situ['libelle_situation'] ?? $situ['libelle']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-field">
                            <label for="editAgentService">Service</label>
                            <select name="id_service" id="editAgentService">
                                <option value="">-</option>
                                <?php foreach ($services as $s): ?>
                                    <option value="<?= (int)$s['id_service'] ?>" <?= (int)($agent['id_service_actuel'] ?? 0) === (int)$s['id_service'] ? 'selected' : '' ?>><?= htmlspecialchars($s['nom_service']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-field"><label for="editAgentTelephone">Téléphone</label><input type="text" id="editAgentTelephone" name="telephone" value="<?= htmlspecialchars($agent['telephone'] ?? '') ?>"></div>
                        <div class="form-field"><label for="editAgentEmail">Email</label><input type="email" id="editAgentEmail" name="email" value="<?= htmlspecialchars($agent['email'] ?? '') ?>"></div>
                        <div class="form-field"><label for="editAgentDateEntree">Date d'entrée</label><input type="date" id="editAgentDateEntree" name="date_entree" value="<?= htmlspecialchars($agent['date_entree'] ?? '') ?>"></div>
                    </div>
                </div>
                <div class="app-modal-footer">
                    <button type="button" class="btn-secondary-app" data-close-modal="editAgentModal">Annuler</button>
                    <button type="submit" class="btn-primary-app"><i class="bi bi-check"></i> Enregistrer</button>
                </div>
            </form>
        </div>
    </div>

    <div class="app-modal-backdrop" id="recordModal"><div class="app-modal"><div class="app-modal-header"><h3 id="recordModalTitle">Ajouter</h3><button class="app-modal-close" data-close-modal="recordModal">×</button></div><form id="recordForm" enctype="multipart/form-data"><div class="app-modal-body"><div id="recordError"></div><div class="form-grid" id="recordFields"></div></div><div class="app-modal-footer"><button type="button" class="btn-secondary-app" data-close-modal="recordModal">Annuler</button><button type="button" class="btn-secondary-app" id="recordSaveAndClose" hidden>Quitter et enregistrer</button><button type="submit" class="btn-primary-app">Enregistrer</button></div></form></div></div>
    <div class="app-modal-backdrop" id="documentViewerModal">
        <div class="app-modal document-viewer-modal">
            <div class="app-modal-header"><h3 id="documentViewerTitle">Visualiser le document</h3><button type="button" class="app-modal-close" data-close-modal="documentViewerModal">&times;</button></div>
            <div class="app-modal-body document-viewer-body" id="documentViewerContent"></div>
        </div>
    </div>
    <div data-agent-id="<?= (int)$agent['id_agent'] ?>" hidden></div>
