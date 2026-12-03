<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des agents - ANPN</title>
</head>
<body data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

    <div class="main-content">

        <!-- Toolbar -->
        <div class="toolbar">
            <div class="toolbar-title agents-toolbar-title">LISTE COMPLÈTE DES AGENTS - ANPN</div>
            <div class="toolbar-actions">
                <?php if ($canWriteAgents): ?>
                    <div class="action-item disabled" id="btnDeleteSelected" title="Sélectionnez un ou plusieurs agents"><i class="bi bi-trash3" style="color: #b42318;"></i> Supprimer</div>
                <?php endif; ?>
                <div class="action-item" id="btnExport"><i class="bi bi-file-earmark-spreadsheet" style="color: #1d6f42;"></i> Exporter (CSV)</div>
                <div class="action-item" id="btnFilter"><i class="bi bi-funnel"></i> Filtre</div>
                <div class="action-item" id="btnPrint"><i class="bi bi-printer"></i> Imprimer</div>
                <?php if ($canWriteAgents): ?>
                    <div class="action-item" id="btnAddAgent"><i class="bi bi-plus" style="color: #28a745;"></i> Ajouter un Agent</div>
                <?php endif; ?>
                <div class="search-container">
                    <i class="bi bi-search"></i>
                    <label class="visually-hidden" for="searchInput">Rechercher un agent</label>
                    <input type="text" id="searchInput" placeholder="Rechercher un agent...">
                </div>
            </div>
        </div>

        <!-- Filter panel (rétractable, affiché via JS) -->
        <div class="filter-panel" id="filterPanel">
            <div class="filter-field">
                <label for="filterPoste">Poste</label>
                <select id="filterPoste"><option value="">Tous</option></select>
            </div>
            <div class="filter-field">
                <label for="filterAffectation">Affectation</label>
                <select id="filterAffectation"><option value="">Toutes</option></select>
            </div>
            <div class="filter-field">
                <label for="filterContrat">Type de contrat</label>
                <select id="filterContrat"><option value="">Tous</option></select>
            </div>
            <div class="filter-field">
                <label for="filterStatut">Statut</label>
                <select id="filterStatut">
                    <option value="">Tous</option>
                    <option value="Actif">Actif</option>
                    <option value="Congé">Congé</option>
                    <option value="Formation">Formation</option>
                    <option value="Suspendu">Suspendu</option>
                    <option value="Retraité">Retraité</option>
                </select>
            </div>
            <div class="filter-field">
                <button type="button" class="btn-secondary-app" id="btnResetFilters">Réinitialiser</button>
            </div>
        </div>

        <!-- Table Content -->
        <div class="table-wrapper">
            <table class="excel-table">
                <thead>
                    <tr>
                        <th class="row-checkbox"><input type="checkbox" id="selectAllAgentsCheckbox" aria-label="Sélectionner tous les agents"></th>
                        <th class="col-header">A</th>
                        <th class="col-header">B</th>
                        <th class="col-header">C</th>
                        <th class="col-header">D</th>
                        <th class="col-header">E</th>
                        <th class="col-header">D</th>
                        <th class="col-header">E</th>
                        <th class="col-header">F</th>
                    </tr>
                    <tr class="content-header">
                        <td class="row-checkbox"></td>
                        <td class="col-id">ID</td>
                        <td class="col-name">Nom &amp; Prénoms</td>
                        <td class="col-grade">Poste</td>
                        <td class="col-post">Affectation</td>
                        <td class="col-dob">Date de Naissance</td>
                        <td class="col-sex">Sexe</td>
                        <td class="col-contact">Contact</td>
                        <td class="col-status">Statut</td>
                    </tr>
                </thead>
                <tbody id="agentsTableBody">
                    <tr><td colspan="9" class="table-loading"><i class="bi bi-arrow-repeat bi-spin"></i> Chargement des agents...</td></tr>
                </tbody>
            </table>
        </div>

        <!-- Le tableau défile à l’intérieur de sa zone; seul le compteur reste affiché. -->
        <div class="page-footer" style="padding:12px 20px; display:flex; align-items:center; justify-content:flex-end; gap:12px;">
            <div id="footerStatus" class="page-info">0 Agent(s) Affiché(s) / 0 Total</div>
        </div>

    </div>

    <!-- Modal : Ajouter un Agent -->
    <div class="app-modal-backdrop" id="addAgentModal">
        <div class="app-modal">
            <div class="app-modal-header">
                <h3><i class="bi bi-person-plus"></i> Ajouter un Agent</h3>
                <button class="app-modal-close" data-close-modal="addAgentModal">&times;</button>
            </div>
            <form id="addAgentForm" enctype="multipart/form-data">
                <div class="app-modal-body">
                    <div id="addAgentError"></div>

                    <div class="photo-upload-row">
                        <div class="photo-preview" id="addAgentPhotoPreview">
                            <i class="bi bi-person"></i>
                        </div>
                        <div class="photo-upload-field">
                            <label for="addAgentPhotoInput">Photo de l'agent</label>
                            <input type="file" name="photo" id="addAgentPhotoInput" accept="image/png,image/jpeg,image/webp">
                            <span class="photo-upload-hint">JPG, PNG ou WEBP — 3 Mo max.</span>
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="form-field"><label for="addAgentNom">Nom *</label><input type="text" id="addAgentNom" name="nom" required></div>
                        <div class="form-field"><label for="addAgentPrenom">Prénom *</label><input type="text" id="addAgentPrenom" name="prenom" required></div>
                        <div class="form-field"><label for="addAgentDateNaiss">Date de naissance</label><input type="date" id="addAgentDateNaiss" name="date_naiss"></div>
                        <div class="form-field"><label for="addAgentLieuNaiss">Lieu de naissance</label><input type="text" id="addAgentLieuNaiss" name="lieu_naiss"></div>
                        <div class="form-field">
                            <label for="addAgentSexe">Sexe</label>
                            <select name="sexe" id="addAgentSexe"><option value="">-</option><option value="M">M</option><option value="F">F</option></select>
                        </div>
                        <div class="form-field"><label for="addAgentNationalite">Nationalité</label><input type="text" id="addAgentNationalite" name="nationalite"></div>
                        <div class="form-field"><label for="addAgentNumeroCarteProfessionnelle">N° de la carte professionnelle</label><input type="text" id="addAgentNumeroCarteProfessionnelle" name="numero_carte_professionnelle"></div>
                        <div class="form-field"><label for="selectSituationFamiliale">Situation familiale</label><select name="id_situation_familiale" id="selectSituationFamiliale"><option value="">-</option></select></div>
                        <div class="form-field"><label for="addAgentStructureType">Type de structure</label><select name="type_structure" id="addAgentStructureType"><option value="direction">Direction</option><option value="cellule">Cellule</option><option value="parc">Parc</option><option value="agence">Secrétariat Exécutif</option></select></div>
                        <div class="form-field"><label for="addAgentDirection">Structure de rattachement</label><select name="id_direction" id="addAgentDirection"><option value="">-</option></select></div>
                        <div class="form-field" id="addAgentServiceField"><label for="addAgentService">Service</label><select name="id_service" id="addAgentService" disabled><option value="">Sélectionnez d’abord une direction</option></select></div>
                        <div class="form-field"><label for="addAgentTelephone">Téléphone</label><input type="text" id="addAgentTelephone" name="telephone"></div>
                        <div class="form-field"><label for="addAgentAdresse">Adresse</label><input type="text" id="addAgentAdresse" name="adresse"></div>
                        <div class="form-field"><label for="addAgentEmail">Email</label><input type="email" id="addAgentEmail" name="email"></div>
                        <div class="form-field"><label for="addAgentDateEntree">Date d'entrée</label><input type="date" name="date_entree" id="addAgentDateEntree"></div>
                    </div>

                    <div id="spouseFields" class="form-section" hidden>
                        <div class="form-section-title">Informations du conjoint</div>
                        <div class="form-grid">
                            <div class="form-field"><label for="addConjointNom">Nom du conjoint</label><input type="text" id="addConjointNom" name="conjoint_nom" disabled></div>
                            <div class="form-field"><label for="addConjointPrenom">Prénom du conjoint</label><input type="text" id="addConjointPrenom" name="conjoint_prenom" disabled></div>
                            <div class="form-field"><label for="addConjointTelephone">Téléphone du conjoint</label><input type="tel" id="addConjointTelephone" name="conjoint_telephone" disabled></div>
                            <div class="form-field"><label for="addConjointProfession">Profession du conjoint</label><input type="text" id="addConjointProfession" name="conjoint_profession" disabled></div>
                        </div>
                    </div>

                </div>
                <div class="app-modal-footer">
                    <button type="button" class="btn-secondary-app" data-close-modal="addAgentModal">Annuler</button>
                    <button type="submit" class="btn-primary-app"><i class="bi bi-check"></i> Enregistrer</button>
                </div>
            </form>
        </div>
    </div>

    <div class="app-modal-backdrop" id="createContractModal">
        <div class="app-modal">
            <div class="app-modal-header">
                <h3><i class="bi bi-file-plus"></i> Nouveau type de contrat</h3>
                <button class="app-modal-close" data-close-modal="createContractModal">&times;</button>
            </div>
            <form id="createContractForm">
                <div class="app-modal-body">
                    <div id="createContractError"></div>
                    <div class="form-grid">
                        <div class="form-field full">
                            <label for="createContractLabel">Libellé du contrat</label>
                            <input type="text" id="createContractLabel" name="libelle_type_contrat" required autocomplete="off">
                        </div>
                        <div class="form-field full">
                            <label for="createContractPoste">Poste</label>
                            <select name="id_poste" id="createContractPoste"><option value="">-</option></select>
                        </div>
                        <div class="form-field full">
                            <label for="createContractService">Service</label>
                            <select name="id_service" id="createContractService"><option value="">-</option></select>
                        </div>
                    </div>
                </div>
                <div class="app-modal-footer">
                    <button type="button" class="btn-secondary-app" data-close-modal="createContractModal">Annuler</button>
                    <button type="submit" class="btn-primary-app"><i class="bi bi-check"></i> Enregistrer</button>
                </div>
            </form>
        </div>
    </div>

    <div class="app-modal-backdrop" id="importAgentsModal">
        <div class="app-modal">
            <div class="app-modal-header">
                <h3><i class="bi bi-file-earmark-arrow-down"></i> Importer les agents</h3>
                <button class="app-modal-close" data-close-modal="importAgentsModal">&times;</button>
            </div>
            <form id="importAgentsForm" enctype="multipart/form-data">
                <div class="app-modal-body">
                    <div id="importAgentsError"></div>
                    <p>Chargez un fichier CSV avec les colonnes : nom, prenom, email, telephone, date_naiss, sexe, date_entree, date_debut_contrat, date_fin_contrat, poste, service, contrat, affectation, statut.</p>
                    <div class="form-field">
                        <label for="importAgentsFile">Fichier CSV</label>
                        <input type="file" id="importAgentsFile" name="file" accept=".csv" required>
                    </div>
                </div>
                <div class="app-modal-footer">
                    <button type="button" class="btn-secondary-app" data-close-modal="importAgentsModal">Annuler</button>
                    <button type="submit" class="btn-primary-app"><i class="bi bi-file-earmark-arrow-up"></i> Importer</button>
                </div>
            </form>
        </div>
    </div>
