<?php
$groups = [
    'direction' => [],
    'service' => [],
    'cellule' => [],
    'parc' => [],
    'agence' => [],
];
foreach ($structures as $structure) {
    $type = (string)$structure['type'];
    if (array_key_exists($type, $groups)) {
        $groups[$type][] = $structure;
    }
}

$servicesByDirection = [];
$unassignedServices = [];
$directionIds = array_fill_keys(array_map(
    static fn (array $direction): int => (int)$direction['id_structure'],
    $groups['direction']
), true);
foreach ($groups['service'] as $service) {
    $parentId = (int)($service['parent_id'] ?? 0);
    if ($parentId > 0 && isset($directionIds[$parentId])) {
        $servicesByDirection[$parentId][] = $service;
    } else {
        $unassignedServices[] = $service;
    }
}

$escapeStructure = static fn (mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$totalStructures = count($structures);
$structureStats = [
    ['label' => 'Structures au total', 'value' => $totalStructures, 'icon' => 'bi-diagram-3', 'tone' => 'total'],
    ['label' => 'Directions', 'value' => count($groups['direction']), 'icon' => 'bi-building', 'tone' => 'directions'],
    ['label' => 'Services', 'value' => count($groups['service']), 'icon' => 'bi-arrow-return-right', 'tone' => 'services'],
    ['label' => 'Cellules', 'value' => count($groups['cellule']), 'icon' => 'bi-grid-3x3-gap', 'tone' => 'cellules'],
    ['label' => 'Parcs nationaux', 'value' => count($groups['parc']), 'icon' => 'bi-tree', 'tone' => 'parcs'],
    ['label' => 'Secrétariats', 'value' => count($groups['agence']), 'icon' => 'bi-buildings', 'tone' => 'secretariats'],
];
?>
<div class="main-content scrollable structures-page-shell" data-structures-page>
    <div class="page-toolbar">
        <div>
            <div class="page-title structures-page-title">STRUCTURES ORGANISATIONNELLES</div>
            <p class="structures-page-description">Sélectionnez une direction pour consulter les services qui y sont rattachés.</p>
        </div>
        <span class="structures-total"><?= $totalStructures ?> structure<?= $totalStructures === 1 ? '' : 's' ?></span>
    </div>

    <div class="content-container structures-content">
        <section class="org-structure-overview" aria-labelledby="orgStructureStatsTitle">
            <h2 class="org-structure-overview-title" id="orgStructureStatsTitle">Statistiques des structures</h2>
            <div class="org-structure-stats-grid">
                <?php foreach ($structureStats as $stat): ?>
                    <article class="org-structure-stat-card">
                        <span class="org-structure-stat-icon org-structure-stat-icon-<?= $stat['tone'] ?>" aria-hidden="true">
                            <i class="bi <?= $stat['icon'] ?>"></i>
                        </span>
                        <div class="org-structure-stat-copy">
                            <span class="org-structure-stat-label"><?= $stat['label'] ?></span>
                            <strong class="org-structure-stat-value"><?= number_format($stat['value'], 0, ',', ' ') ?></strong>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="section-card org-structure-card org-structure-directions">
            <div class="section-header">
                <span><i class="bi bi-diagram-3 me-2"></i>Directions et services</span>
                <?php if ($canWriteData): ?>
                    <button type="button" class="btn-record-add" data-structure-action="add" data-api-type="direction" data-structure-type="direction">
                        <i class="bi bi-plus"></i> Ajouter une direction
                    </button>
                <?php endif; ?>
                <?php if ($unassignedServices): ?>
                    <button type="button" class="org-unassigned-services-trigger" data-open-unassigned-services>
                        <i class="bi bi-exclamation-circle"></i> Services non rattachés (<?= count($unassignedServices) ?>)
                    </button>
                <?php endif; ?>
            </div>
            <div class="section-body org-structure-body">
                <?php if ($groups['direction']): ?>
                    <div class="org-direction-list">
                        <?php foreach ($groups['direction'] as $direction): ?>
                            <?php $directionId = (int)$direction['id_structure']; ?>
                            <article class="org-direction-unit">
                                <header class="org-structure-item-header">
                                    <button type="button" class="org-direction-select" data-open-direction data-direction-id="<?= $directionId ?>" data-direction-name="<?= $escapeStructure($direction['nom']) ?>" aria-label="Consulter les services de la direction <?= $escapeStructure($direction['nom']) ?>">
                                        <i class="bi bi-building"></i>
                                        <strong><?= $escapeStructure($direction['nom']) ?></strong>
                                        <span class="org-structure-count"><?= count($servicesByDirection[$directionId] ?? []) ?> service<?= count($servicesByDirection[$directionId] ?? []) === 1 ? '' : 's' ?></span>
                                        <i class="bi bi-chevron-right org-direction-chevron" aria-hidden="true"></i>
                                    </button>
                                    <?php if ($canWriteData): ?>
                                        <div class="record-actions">
                                            <button type="button" class="record-edit" data-structure-action="edit" data-api-type="direction" data-id="<?= $directionId ?>" data-libelle="<?= $escapeStructure($direction['nom']) ?>" data-structure-type="direction" aria-label="Modifier la direction <?= $escapeStructure($direction['nom']) ?>" title="Modifier"><i class="bi bi-pencil"></i></button>
                                            <button type="button" class="record-delete" data-structure-action="delete" data-api-type="direction" data-id="<?= $directionId ?>" data-libelle="<?= $escapeStructure($direction['nom']) ?>" aria-label="Supprimer la direction <?= $escapeStructure($direction['nom']) ?>" title="Supprimer"><i class="bi bi-trash"></i></button>
                                        </div>
                                    <?php endif; ?>
                                </header>
                            </article>
                        <?php endforeach; ?>
                    </div>
                    <?php foreach ($groups['direction'] as $direction): ?>
                        <?php
                        $directionId = (int)$direction['id_structure'];
                        $directionServices = $servicesByDirection[$directionId] ?? [];
                        ?>
                        <template id="orgDirectionServices-<?= $directionId ?>">
                            <?php if ($directionServices): ?>
                                <div class="org-modal-service-list">
                                    <?php foreach ($directionServices as $service): ?>
                                        <div class="org-structure-item org-service-item">
                                            <span><i class="bi bi-arrow-return-right"></i><?= $escapeStructure($service['nom']) ?></span>
                                            <?php if ($canWriteData): ?>
                                                <div class="record-actions">
                                                    <button type="button" class="record-edit" data-structure-action="edit" data-api-type="service" data-id="<?= (int)$service['id_structure'] ?>" data-libelle="<?= $escapeStructure($service['nom']) ?>" data-parent-id="<?= $directionId ?>" aria-label="Modifier le service <?= $escapeStructure($service['nom']) ?>" title="Modifier"><i class="bi bi-pencil"></i></button>
                                                    <button type="button" class="record-delete" data-structure-action="delete" data-api-type="service" data-id="<?= (int)$service['id_structure'] ?>" data-libelle="<?= $escapeStructure($service['nom']) ?>" aria-label="Supprimer le service <?= $escapeStructure($service['nom']) ?>" title="Supprimer"><i class="bi bi-trash"></i></button>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="org-structure-empty">Aucun service rattaché.</p>
                            <?php endif; ?>
                            <?php if ($canWriteData): ?>
                                <button type="button" class="org-add-service" data-structure-action="add" data-api-type="service" data-parent-id="<?= $directionId ?>">
                                    <i class="bi bi-plus"></i> Ajouter un service
                                </button>
                            <?php endif; ?>
                        </template>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="org-structure-empty">Aucune direction enregistrée.</p>
                <?php endif; ?>
                <?php if ($unassignedServices): ?>
                    <template id="orgUnassignedServices">
                        <div class="org-modal-service-list">
                        <?php foreach ($unassignedServices as $service): ?>
                            <div class="org-structure-item org-service-item">
                                <span><i class="bi bi-diagram-3"></i><?= $escapeStructure($service['nom']) ?></span>
                                <?php if ($canWriteData): ?>
                                    <div class="record-actions">
                                        <button type="button" class="record-edit" data-structure-action="edit" data-api-type="service" data-id="<?= (int)$service['id_structure'] ?>" data-libelle="<?= $escapeStructure($service['nom']) ?>" data-parent-id="" aria-label="Modifier le service <?= $escapeStructure($service['nom']) ?>" title="Modifier"><i class="bi bi-pencil"></i></button>
                                        <button type="button" class="record-delete" data-structure-action="delete" data-api-type="service" data-id="<?= (int)$service['id_structure'] ?>" data-libelle="<?= $escapeStructure($service['nom']) ?>" aria-label="Supprimer le service <?= $escapeStructure($service['nom']) ?>" title="Supprimer"><i class="bi bi-trash"></i></button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    </template>
                <?php endif; ?>
            </div>
        </section>

        <div class="org-structure-other-groups">
            <?php
            $otherGroups = [
                'cellule' => ['title' => 'Cellules', 'icon' => 'bi-grid-3x3-gap', 'empty' => 'Aucune cellule enregistrée.'],
                'parc' => ['title' => 'Parcs nationaux', 'icon' => 'bi-tree', 'empty' => 'Aucun parc national enregistré.'],
                'agence' => ['title' => 'Secrétariats & Agences', 'icon' => 'bi-buildings', 'empty' => 'Aucun secrétariat enregistré.'],
            ];
            foreach ($otherGroups as $type => $group):
                $items = $groups[$type];
                ?>
                <section class="section-card org-structure-card org-structure-group-<?= $type ?>">
                    <div class="section-header">
                        <span><i class="bi <?= $group['icon'] ?> me-2"></i><?= $group['title'] ?></span>
                        <?php if ($canWriteData): ?>
                            <button type="button" class="btn-record-add" data-structure-action="add" data-api-type="direction" data-structure-type="<?= $type ?>">
                                <i class="bi bi-plus"></i> Ajouter
                            </button>
                        <?php endif; ?>
                    </div>
                    <div class="section-body org-structure-list">
                        <?php if ($items): ?>
                            <?php foreach ($items as $item): ?>
                                <div class="org-structure-item">
                                    <span><i class="bi <?= $group['icon'] ?>"></i><?= $escapeStructure($item['nom']) ?></span>
                                    <?php if ($canWriteData): ?>
                                        <div class="record-actions">
                                            <button type="button" class="record-edit" data-structure-action="edit" data-api-type="direction" data-id="<?= (int)$item['id_structure'] ?>" data-libelle="<?= $escapeStructure($item['nom']) ?>" data-structure-type="<?= $type ?>" aria-label="Modifier <?= $escapeStructure($item['nom']) ?>" title="Modifier"><i class="bi bi-pencil"></i></button>
                                            <button type="button" class="record-delete" data-structure-action="delete" data-api-type="direction" data-id="<?= (int)$item['id_structure'] ?>" data-libelle="<?= $escapeStructure($item['nom']) ?>" aria-label="Supprimer <?= $escapeStructure($item['nom']) ?>" title="Supprimer"><i class="bi bi-trash"></i></button>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="org-structure-empty"><?= $group['empty'] ?></p>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="app-modal-backdrop org-services-modal-backdrop" id="orgServicesModal" role="dialog" aria-modal="true" aria-labelledby="orgServicesModalTitle">
        <div class="app-modal">
            <div class="app-modal-header">
                <h3 id="orgServicesModalTitle">Services de la direction</h3>
                <button type="button" data-close-services-modal class="app-modal-close" aria-label="Fermer"><i class="bi bi-x"></i></button>
            </div>
            <div class="app-modal-body">
                <div id="orgServicesModalList"></div>
            </div>
        </div>
    </div>

    <div class="app-modal-backdrop" id="orgStructureModal" role="dialog" aria-modal="true" aria-labelledby="orgStructureModalTitle">
        <div class="app-modal">
            <div class="app-modal-header">
                <h3 id="orgStructureModalTitle">Ajouter une structure</h3>
                <button type="button" data-close-structure-modal class="app-modal-close" aria-label="Fermer"><i class="bi bi-x"></i></button>
            </div>
            <form id="orgStructureForm">
                <div class="app-modal-body">
                    <div id="orgStructureError"></div>
                    <input type="hidden" name="action" id="orgStructureAction">
                    <input type="hidden" name="id" id="orgStructureId">
                    <input type="hidden" name="type" id="orgStructureApiType">
                    <input type="hidden" name="type_structure" id="orgStructureType">
                    <div class="form-field">
                        <label for="orgStructureName">Nom</label>
                        <input type="text" name="libelle" id="orgStructureName" required>
                    </div>
                    <div class="form-field" id="orgStructureParentField" hidden>
                        <label for="orgStructureParent">Direction</label>
                        <select name="id_direction" id="orgStructureParent">
                            <option value="">Sélectionnez une direction</option>
                            <?php foreach ($groups['direction'] as $direction): ?>
                                <option value="<?= (int)$direction['id_structure'] ?>"><?= $escapeStructure($direction['nom']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="app-modal-footer">
                    <button type="button" data-close-structure-modal class="btn-secondary-app">Annuler</button>
                    <button type="submit" class="btn-primary-app">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>
</div>
