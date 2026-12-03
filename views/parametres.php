<?php
/**
 * Vue de configuration des référentiels et des utilisateurs.
 * La gestion des structures est disponible dans son espace dédié.
 */
$canManageUsers = $canManageUsers ?? false;
$canWriteData = $canWriteData ?? false;
$isReader = $isReader ?? false;
$isAdmin = $isAdmin ?? false;
$contrats = $contrats ?? [];
$postes = $postes ?? [];
$posteStructures = $posteStructures ?? [];
$directions = $directions ?? [];
$documentTypes = $documentTypes ?? [];
$roles = $roles ?? [];
$utilisateurs = $utilisateurs ?? [];
$missingRoleCount = $missingRoleCount ?? 0;
$roleUserCounts = $roleUserCounts ?? [];

function renderParameterReferenceSection(array $list, bool $canWriteData, array $structureTypeLabels): string
{
    ob_start();
    ?>
    <div class="section-card">
        <div class="section-header"><?= htmlspecialchars($list['title']) ?><?php if ($canWriteData): ?><button type="button" class="btn-record-add" data-kind="<?= $list['kind'] ?>-add"><i class="bi bi-plus"></i> Ajouter</button><?php endif; ?></div>
        <div class="section-body"><div id="<?= $list['container'] ?>">
            <?php if ($list['items']): ?>
                <ul class="history-list">
                    <?php foreach ($list['items'] as $item): ?>
                        <li>
                            <i class="bi <?= $list['icon'] ?> me-2"></i>
                            <span class="libelle-text">
                                <?= htmlspecialchars($item[$list['label']]) ?>
                                <?php if ($list['kind'] === 'poste'): ?>
                                    <small class="text-muted">
                                        (<?= !empty($item['nom_structure'])
                                            ? htmlspecialchars(($structureTypeLabels[$item['type_structure']] ?? 'Structure') . ' : ' . $item['nom_structure'])
                                            : 'Non rattaché' ?>)
                                    </small>
                                <?php endif; ?>
                            </span>
                            <?php if ($canWriteData): ?>
                                <span class="record-actions">
                                    <button type="button" class="record-edit" data-kind="<?= $list['kind'] ?>-edit" data-id="<?= (int)$item[$list['id']] ?>" data-libelle="<?= htmlspecialchars($item[$list['label']], ENT_QUOTES) ?>"
                                        <?php if ($list['kind'] === 'service'): ?>
                                            data-direction="<?= (int)($item['id_direction'] ?? 0) ?>"
                                        <?php elseif ($list['kind'] === 'poste'): ?>
                                            data-structure="<?= (int)($item['id_structure'] ?? 0) ?>"
                                        <?php endif; ?>
                                        title="Modifier"><i class="bi bi-pencil"></i></button>
                                    <button type="button" class="record-delete" data-kind="<?= $list['kind'] ?>-delete" data-id="<?= (int)$item[$list['id']] ?>" data-libelle="<?= htmlspecialchars($item[$list['label']], ENT_QUOTES) ?>" title="Supprimer"><i class="bi bi-trash"></i></button>
                                </span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <div class="text-muted">Aucune donnée définie.</div>
            <?php endif; ?>
        </div></div>
    </div>
    <?php
    return (string)ob_get_clean();
}
$roleNames = [];
$structureTypeLabels = [
    'direction' => 'Direction',
    'cellule' => 'Cellule',
    'service' => 'Service',
    'parc' => 'Parc',
    'agence' => 'Secrétariat exécutif',
];
foreach ($roles as $role) {
    $roleNames[(int)$role['id']] = (string)$role['nom_role'];
}
if ($isReader) {
    http_response_code(403);
    echo '<div class="main-content"><div class="page-toolbar"><div class="page-title parametres-page-title">PARAMÈTRES</div></div><div class="content-container"><div class="section-card"><div class="section-body"><div class="alert-item danger"><i class="bi bi-slash-circle me-2"></i> Accès refusé : le profil lecteur ne peut pas consulter cet espace.</div></div></div></div></div>';
    return;
}
?>
<div class="main-content scrollable parametres-page-shell">
    <div class="page-toolbar">
        <div class="page-title parametres-page-title">PARAMÈTRES</div>
        <div class="toolbar-actions">
            <?php if ($canManageUsers): ?>
                <button type="button" class="action-btn" id="btnAddUser"><i class="bi bi-person-plus"></i> Ajouter un utilisateur</button>
                <button type="button" class="action-btn" id="btnEditUser"><i class="bi bi-person-gear"></i> Modifier un utilisateur</button>
            <?php endif; ?>
            <?php if ($canWriteData && !$canManageUsers): ?><span class="text-muted small me-2">Écriture autorisée</span><?php elseif ($isReader): ?><span class="text-muted small me-2">Lecture seule</span><?php endif; ?>
            <button type="button" class="action-btn" id="btnRefresh"><i class="bi bi-arrow-clockwise"></i> Rafraîchir</button>
        </div>
    </div>
    <div class="content-container">
        <div class="settings-main">
            <?php
            $referenceLists = [
                ['title' => 'TYPES DE CONTRATS', 'container' => 'contratsContainer', 'items' => $contrats, 'id' => 'id_contrat', 'label' => 'libelle_type_contrat', 'icon' => 'bi-file-earmark-text', 'kind' => 'contrat'],
                ['title' => 'POSTES', 'container' => 'postesContainer', 'items' => $postes, 'id' => 'id_poste', 'label' => 'libelle_poste', 'icon' => 'bi-briefcase', 'kind' => 'poste'],
                ['title' => 'TYPES DE DOCUMENTS', 'container' => 'documentTypesContainer', 'items' => $documentTypes, 'id' => 'id', 'label' => 'libelle', 'icon' => 'bi-file-text', 'kind' => 'document'],
            ];
            ?>
            <?php foreach ($referenceLists as $list) { echo renderParameterReferenceSection($list, $canWriteData, $structureTypeLabels); } ?>
            <?php if ($canManageUsers): ?>
                <div class="section-card"><div class="section-header">UTILISATEURS</div><div class="section-body"><div id="usersContainer">
                    <?php if ($utilisateurs): ?><div class="table-responsive"><table class="table user-table mb-0"><thead><tr><th>Utilisateur</th><th>Email</th><th>Rôle</th><th class="text-end">Actions</th></tr></thead><tbody><?php foreach ($utilisateurs as $user): ?><tr><td><strong><?= htmlspecialchars($user['prenom'] . ' ' . $user['nom']) ?></strong><div class="text-muted">#<?= (int)$user['id'] ?></div></td><td><?= htmlspecialchars($user['email']) ?></td><td><?= htmlspecialchars($roleNames[(int)($user['role_id'] ?? 0)] ?? 'Non défini') ?></td><td class="text-end"><button type="button" class="btn btn-sm btn-outline-secondary utilisateur-edit" data-id="<?= (int)$user['id'] ?>" data-prenom="<?= htmlspecialchars($user['prenom'], ENT_QUOTES) ?>" data-nom="<?= htmlspecialchars($user['nom'], ENT_QUOTES) ?>" data-email="<?= htmlspecialchars($user['email'], ENT_QUOTES) ?>" data-role="<?= htmlspecialchars($user['role_id'] ?? '') ?>" title="Modifier"><i class="bi bi-pencil"></i></button><button type="button" class="btn btn-sm btn-outline-danger record-delete" data-kind="utilisateur-delete" data-id="<?= (int)$user['id'] ?>" data-libelle="<?= htmlspecialchars($user['prenom'] . ' ' . $user['nom'], ENT_QUOTES) ?>" title="Supprimer"><i class="bi bi-trash"></i></button></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="text-muted">Aucun utilisateur défini.</div><?php endif; ?>
                </div></div></div>
            <?php endif; ?>
            <?php if ($isAdmin): ?>
                <div class="section-card">
                    <div class="section-header">RÔLES ET ACCÈS <button type="button" id="btnAddRole" class="btn-record-add"><i class="bi bi-plus"></i> Ajouter un rôle</button></div>
                    <div class="section-body">
                        <p class="text-muted mb-3">Sélectionnez un rôle pour consulter ou modifier ses accès.</p>
                        <div class="table-responsive">
                            <table class="table user-table mb-0">
                                <thead><tr><th>Rôle</th><th>Description</th><th>Accès attribués</th><th class="text-end">Actions</th></tr></thead>
                                <tbody id="rolesList"><tr><td colspan="4" class="table-loading">Chargement des rôles...</td></tr></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <aside class="settings-sidebar"><div class="section-card summary-card"><div class="section-header">Répartition des utilisateurs</div><div class="section-body summary-body"><?php foreach ($roles as $role): ?><div class="summary-item"><span><?= htmlspecialchars($role['nom_role']) ?></span><strong><?= (int)($roleUserCounts[(int)$role['id']] ?? 0) ?></strong></div><?php endforeach; ?><div class="summary-item"><span>Sans rôle</span><strong><?= $missingRoleCount ?></strong></div></div></div></aside>
    </div>
</div>
<div class="app-modal-backdrop" id="paramModal">
    <div class="app-modal">
        <div class="app-modal-header"><h3 id="paramModalTitle">Ajouter</h3><button type="button" data-close-modal="paramModal" class="app-modal-close"><i class="bi bi-x"></i></button></div>
        <form id="paramForm">
            <div class="app-modal-body">
                <div id="paramError"></div>
                <input type="hidden" name="action" id="paramAction">
                <input type="hidden" name="id" id="paramId">
                <div class="form-field"><label id="paramLabel" for="paramLibelle">Libellé</label><input type="text" name="libelle" id="paramLibelle" required></div>
                <div class="form-field" id="paramPosteStructureField" hidden>
                    <label for="paramPosteStructure">Structure de rattachement</label>
                    <select name="id_structure" id="paramPosteStructure">
                        <option value="">Aucune structure</option>
                        <?php foreach ($posteStructures as $structure): ?>
                            <?php
                            $structureTypeLabel = $structureTypeLabels[$structure['type']] ?? ucfirst(str_replace('_', ' ', (string)$structure['type']));
                            $structureOptionLabel = $structureTypeLabel . ' : ' . $structure['nom'];
                            if ($structure['nom_parent']) $structureOptionLabel .= ' (' . $structure['nom_parent'] . ')';
                            ?>
                            <option value="<?= (int)$structure['id_structure'] ?>"><?= htmlspecialchars($structureOptionLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-field" id="paramDirectionField" hidden><label for="paramDirection">Direction</label><select name="id_direction" id="paramDirection"><option value="">Sélectionnez une direction</option><?php foreach ($directions as $direction): ?><?php if (strtolower(trim((string)($direction['type_structure'] ?? 'direction'))) === 'direction'): ?><option value="<?= (int)$direction['id_direction'] ?>"><?= htmlspecialchars($direction['nom_direction']) ?></option><?php endif; ?><?php endforeach; ?></select></div>
            </div>
            <div class="app-modal-footer"><button type="button" data-close-modal="paramModal" class="btn-secondary-app">Annuler</button><button type="submit" class="btn-primary-app">Enregistrer</button></div>
        </form>
    </div>
</div>
<div class="app-modal-backdrop" id="userModal">
    <div class="app-modal">
        <div class="app-modal-header">
            <h3 id="userModalTitle">Ajouter un utilisateur</h3>
            <button type="button" data-close-modal="userModal" class="app-modal-close"><i class="bi bi-x"></i></button>
        </div>
        <form id="userForm">
            <div class="app-modal-body">
                <div id="userError"></div>
                <input type="hidden" name="id" id="userId">
                <input type="hidden" name="action" id="userAction" value="add">
                <div class="form-field" id="userSelectField" style="display:none">
                    <label for="userSelect">Choisir un utilisateur</label>
                    <select name="user_id" id="userSelect">
                        <option value="">Sélectionnez un utilisateur</option>
                        <?php foreach ($utilisateurs as $user): ?>
                            <option value="<?= (int)$user['id'] ?>" data-prenom="<?= htmlspecialchars($user['prenom'], ENT_QUOTES) ?>" data-nom="<?= htmlspecialchars($user['nom'], ENT_QUOTES) ?>" data-email="<?= htmlspecialchars($user['email'], ENT_QUOTES) ?>" data-role="<?= htmlspecialchars($user['role_id'] ?? '') ?>"><?= htmlspecialchars($user['prenom'] . ' ' . $user['nom']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-field">
                    <label for="userPrenom">Prénom</label>
                    <input type="text" name="prenom" id="userPrenom" required>
                </div>
                <div class="form-field">
                    <label for="userNom">Nom</label>
                    <input type="text" name="nom" id="userNom" required>
                </div>
                <div class="form-field">
                    <label for="userEmail">Adresse e-mail</label>
                    <input type="email" name="email" id="userEmail" required>
                </div>
                <div class="form-field">
                    <label for="userRole">Rôle</label>
                    <select name="role_id" id="userRole" required>
                        <option value="">Sélectionnez un rôle</option>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= (int)$role['id'] ?>"><?= htmlspecialchars($role['nom_role']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-field">
                    <label for="userPassword">Mot de passe</label>
                    <input type="password" name="mot_de_passe" id="userPassword" autocomplete="new-password">
                </div>
                <div class="form-field">
                    <label for="userPasswordConfirmation">Confirmer le mot de passe</label>
                    <input type="password" name="confirmation_mot_de_passe" id="userPasswordConfirmation" autocomplete="new-password">
                </div>
            </div>
            <div class="app-modal-footer">
                <button type="button" class="btn-secondary-app" data-close-modal="userModal">Annuler</button>
                <button type="submit" class="btn-primary-app">Enregistrer</button>
            </div>
        </form>
    </div>
</div>
<div class="app-modal-backdrop role-form-backdrop" id="roleModal">
    <div class="app-modal role-form-modal" role="dialog" aria-modal="true" aria-labelledby="roleModalTitle">
        <div class="app-modal-header role-form-header">
            <div class="role-form-heading">
                <span class="role-form-icon"><i class="bi bi-shield-lock" aria-hidden="true"></i></span>
                <div>
                    <h3 id="roleModalTitle">Ajouter un rôle</h3>
                    <p>Définissez son nom et les accès autorisés.</p>
                </div>
            </div>
            <button type="button" data-close-modal="roleModal" class="app-modal-close" aria-label="Fermer"><i class="bi bi-x"></i></button>
        </div>
        <form id="roleForm">
            <div class="app-modal-body role-form-body">
                <div id="roleError" role="alert" aria-live="polite"></div>
                <div class="form-field role-form-field">
                    <label for="roleName">Nom du rôle <span aria-hidden="true">*</span></label>
                    <input type="text" name="nom" id="roleName" placeholder="Ex. Gestionnaire RH" autocomplete="off" required>
                </div>
                <div class="form-field role-form-field">
                    <label for="roleDescription">Description <span class="text-muted">(facultative)</span></label>
                    <textarea name="description" id="roleDescription" rows="3" placeholder="Décrivez brièvement les responsabilités de ce rôle"></textarea>
                </div>
                <fieldset class="role-permission-section role-space-scope-section">
                    <legend>Espaces consultables</legend>
                    <p class="role-permission-help">Ces espaces seront accessibles en lecture seule. Le rôle ne pourra pas modifier leurs données.</p>
                    <div id="roleSpacePermissionList" class="role-permission-grid"></div>
                </fieldset>
                <fieldset id="roleActionPermissionSection" class="role-permission-section">
                    <legend>Actions autorisées</legend>
                    <p class="role-permission-help">Les droits d’action sont réservés aux rôles qui ne disposent pas d’espaces en lecture seule.</p>
                    <div id="rolePermissionList" class="role-permission-grid"></div>
                </fieldset>
            </div>
            <div class="app-modal-footer role-form-footer">
                <button type="button" data-close-modal="roleModal" class="btn-secondary-app">Annuler</button>
                <button type="submit" class="btn-primary-app"><i class="bi bi-check2"></i> Enregistrer</button>
            </div>
        </form>
    </div>
</div>
<div class="app-modal-backdrop" id="roleAccessModal" role="dialog" aria-modal="true" aria-labelledby="roleAccessTitle"><div class="app-modal"><div class="app-modal-header"><h3 id="roleAccessTitle">Accès du rôle</h3><button type="button" data-close-modal="roleAccessModal" class="app-modal-close" aria-label="Fermer"><i class="bi bi-x"></i></button></div><div class="app-modal-body" id="rolePermsArea"></div><div class="app-modal-footer"><button type="button" id="deleteRoleBtn" class="btn btn-sm btn-outline-danger">Supprimer le rôle</button><button type="button" data-close-modal="roleAccessModal" class="btn-secondary-app">Fermer</button><button type="button" id="saveRolePermsBtn" class="btn-primary-app">Enregistrer les accès</button></div></div></div>
