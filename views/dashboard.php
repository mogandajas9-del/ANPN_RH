<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de Bord - ANPN</title>
</head>
<body data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

    <div class="main-content">

        <div class="dashboard-page">
            <div class="dashboard-header">
                <div>
                    <h2 class="dashboard-title">Vue d’ensemble</h2>
                    <p class="dashboard-subtitle"><?= $periodFiltered ? htmlspecialchars($periodMessage) : 'Synthèse rapide des effectifs et des types de contrats.' ?></p>
                </div>
                <div class="dashboard-header-actions">
                    <button type="button" class="btn-secondary-app dashboard-filter-toggle" id="activeAgentsFilterToggle" aria-controls="activeAgentsPeriodFilter" aria-expanded="<?= $showPeriodFilter ? 'true' : 'false' ?>">
                        <i class="bi bi-funnel"></i> Filtre
                    </button>
                                    <a href="app?tab=agents" class="btn-primary-app dashboard-link">
                        <i class="bi bi-people-fill"></i> Voir la liste des agents
                    </a>
                </div>
            </div>

            <?php if ($dbError): ?>
                <div class="dashboard-alert">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    Les indicateurs ne peuvent pas être chargés pour le moment : <?= htmlspecialchars($dbError) ?>
                </div>
            <?php endif; ?>

            <?php if ($stats['expiring_soon'] > 0): ?>
                <button type="button" class="dashboard-alert dashboard-alert-action" id="btnExpiringContracts">
                    <i class="bi bi-bell"></i>
                    <?= number_format($stats['expiring_soon'], 0, ',', ' ') ?> contrat(s) arrivent à terme dans les 30 prochains jours<?= $periodFiltered ? ' et la période sélectionnée' : '' ?>.
                    <i class="bi bi-chevron-right dashboard-alert-arrow" aria-hidden="true"></i>
                </button>
            <?php endif; ?>

            <?php if ($expiringContracts): ?>
                <div class="app-modal-backdrop" id="expiringContractsModal">
                    <div class="app-modal">
                        <div class="app-modal-header">
                            <h3><i class="bi bi-hourglass-split"></i> Contrats arrivant à terme</h3>
                            <button type="button" class="app-modal-close" data-close-modal="expiringContractsModal">&times;</button>
                        </div>
                        <div class="app-modal-body">
                            <div class="expiring-contract-list">
                                <?php foreach ($expiringContracts as $contract): ?>
                                    <a class="expiring-contract-item" href="app?tab=dossier&amp;id=<?= (int)$contract['id_agent'] ?>">
                                        <span><strong><?= htmlspecialchars($contract['nom'] . ' ' . $contract['prenom']) ?></strong><small><?= htmlspecialchars($contract['libelle_type_contrat']) ?></small></span>
                                        <span class="expiring-contract-date"><?= htmlspecialchars(date('d/m/Y', strtotime($contract['date_fin']))) ?><i class="bi bi-arrow-right"></i></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <section class="dashboard-active-filter" id="activeAgentsPeriodFilter" aria-labelledby="activeAgentsPeriodTitle" <?= $showPeriodFilter ? '' : 'hidden' ?>>
                <div class="dashboard-active-filter-heading">
                    <span class="dashboard-active-filter-icon"><i class="bi bi-person-check"></i></span>
                    <div>
                        <h3 id="activeAgentsPeriodTitle">Agents actifs sur une période</h3>
                    </div>
                </div>
                <form id="activeAgentsPeriodForm" class="dashboard-active-filter-form">
                    <label for="activeAgentsDateStart">Du
                        <input type="date" id="activeAgentsDateStart" name="date_debut" value="<?= htmlspecialchars($periodStartValue, ENT_QUOTES, 'UTF-8') ?>" required>
                    </label>
                    <label for="activeAgentsDateEnd">Au
                        <input type="date" id="activeAgentsDateEnd" name="date_fin" value="<?= htmlspecialchars($periodEndValue, ENT_QUOTES, 'UTF-8') ?>" required>
                    </label>
                    <label for="activeAgentsContract">Type de contrat
                        <select id="activeAgentsContract" name="id_contrat">
                            <option value="">Tous</option>
                            <?php foreach ($dashboardContracts as $contract): ?>
                                <option value="<?= (int)$contract['id_contrat'] ?>" <?= $periodContractId === (int)$contract['id_contrat'] ? 'selected' : '' ?>><?= htmlspecialchars($contract['libelle_type_contrat']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="submit" class="btn-primary-app" id="activeAgentsPeriodSubmit">
                        <i class="bi bi-funnel"></i> Appliquer
                    </button>
                    <div class="dashboard-active-filter-result" aria-live="polite">
                        <span>Agents actifs</span>
                        <strong id="activeAgentsPeriodCount"><?= $periodFiltered ? number_format($stats['agents'], 0, ',', ' ') : '—' ?></strong>
                    </div>
                </form>
                <p class="dashboard-active-filter-message" id="activeAgentsPeriodMessage"><?= htmlspecialchars($periodMessage) ?></p>
            </section>

            <div class="dashboard-grid">
                <div class="dashboard-card">
                    <div class="dashboard-card-icon agents"><i class="bi bi-people-fill"></i></div>
                    <div>
                        <div class="dashboard-card-label"><?= $periodFiltered ? 'Agents actifs sur la période' : "Nombre d'agents" ?></div>
                        <div class="dashboard-card-value"><?= number_format($stats['agents'], 0, ',', ' ') ?></div>
                    </div>
                </div>

                <div class="dashboard-card">
                    <div class="dashboard-card-icon contracts"><i class="bi bi-file-earmark-text"></i></div>
                    <div>
                        <div class="dashboard-card-label"><?= $periodFiltered ? 'Contrats actifs sur la période' : 'Contrats en cours' ?></div>
                        <div class="dashboard-card-value"><?= number_format($stats['contracts'], 0, ',', ' ') ?></div>
                    </div>
                </div>

                <?php foreach ($contractDistribution as $distributionItem): ?>
                    <?php
                    $distributionIcon = match (strtolower($distributionItem['label'])) {
                        'convention de stage' => 'bi-mortarboard',
                        'cdd' => 'bi-calendar3',
                        'cdi' => 'bi-shield-shaded',
                        default => 'bi-file-earmark-text',
                    };
                    ?>
                    <div class="dashboard-card">
                        <div class="dashboard-card-icon contract-type"><i class="bi <?= $distributionIcon ?>"></i></div>
                        <div>
                            <div class="dashboard-card-label"><?= htmlspecialchars($distributionItem['label']) ?></div>
                            <div class="dashboard-card-value"><?= number_format($distributionItem['total'], 0, ',', ' ') ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div class="dashboard-card">
                    <div class="dashboard-card-icon term"><i class="bi bi-hourglass-split"></i></div>
                    <div>
                        <div class="dashboard-card-label"><?= $periodFiltered ? 'Contrats terminés pendant la période' : 'Contrats à terme' ?></div>
                        <div class="dashboard-card-value"><?= number_format($stats['contrat_a_terme'], 0, ',', ' ') ?></div>
                    </div>
                </div>
            </div>

            <div class="dashboard-charts">
                <div class="dashboard-chart-card">
                    <div class="dashboard-chart-header">
                        <div>
                            <h4>Évolution des effectifs</h4>
                            <span><?= htmlspecialchars($chartPeriodLabel) ?></span>
                        </div>
                        <button type="button" class="chart-toggle" data-chart-toggle="effectifs" aria-expanded="false">
                            <i class="bi bi-bar-chart"></i>
                            <span class="toggle-label">Afficher l'histogramme</span>
                        </button>
                    </div>
                    <div class="chart-line-wrap" aria-label="Courbe d'évolution des effectifs <?= $periodFiltered ? 'sur la période sélectionnée' : 'sur 12 mois' ?>">
                        <div class="chart-histogram-layer" id="effectifs-histogram" aria-hidden="true">
                            <svg class="chart-histogram" viewBox="0 0 760 260" aria-hidden="true">
                                <?php foreach ($chartPoints as $point): ?>
                                    <?php $barHeight = $chartInnerHeight > 0 ? max(6, round(($point['count'] / $maxMonthCount) * $chartInnerHeight)) : 0; ?>
                                    <rect x="<?= max(30, $point['x'] - 16) ?>" y="<?= $chartBaseY - $barHeight ?>" width="32" height="<?= $barHeight ?>" rx="4" class="chart-bar"></rect>
                                <?php endforeach; ?>
                            </svg>
                        </div>
                        <svg class="chart-line" viewBox="0 0 760 260" role="img" aria-label="Courbe d'évolution des effectifs <?= $periodFiltered ? 'sur la période sélectionnée' : 'sur 12 mois' ?>">
                            <line x1="30" y1="220" x2="730" y2="220" class="chart-axis" />
                            <line x1="30" y1="30" x2="30" y2="220" class="chart-axis" />
                            <path d="<?= htmlspecialchars($areaPath) ?>" class="chart-area" />
                            <path d="<?= htmlspecialchars($linePath) ?>" class="chart-line-path" />
                            <?php foreach ($chartPoints as $point): ?>
                                <circle cx="<?= $point['x'] ?>" cy="<?= $point['y'] ?>" r="5" class="chart-point" />
                                <text x="<?= $point['x'] ?>" y="<?= $point['y'] - 12 ?>" class="chart-value" text-anchor="middle"><?= htmlspecialchars((string) $point['count']) ?></text>
                            <?php endforeach; ?>
                            <?php foreach ($chartPoints as $point): ?>
                                <text x="<?= $point['x'] ?>" y="245" class="chart-label" text-anchor="middle"><?= htmlspecialchars($point['label']) ?></text>
                            <?php endforeach; ?>
                        </svg>
                    </div>
                </div>

                <div class="dashboard-chart-card">
                    <div class="dashboard-chart-header">
                        <h4>Répartition des contrats</h4>
                        <span><?= $periodFiltered ? 'Sur la période sélectionnée' : 'Par type' ?></span>
                    </div>
                    <div class="contract-pie" style="background: conic-gradient(<?= htmlspecialchars($contractDistributionGradient, ENT_QUOTES) ?>);">
                        <?php if (!$contractDistribution): ?>
                            <div class="contract-segment"></div>
                        <?php endif; ?>
                    </div>
                    <div class="contract-legend">
                        <?php foreach ($contractDistribution as $distributionItem): ?>
                            <div>
                                <span class="legend-dot" style="background: <?= htmlspecialchars($distributionItem['color'], ENT_QUOTES) ?>;"></span>
                                <?= htmlspecialchars($distributionItem['label']) ?>
                                <strong><?= number_format($distributionItem['total'], 0, ',', ' ') ?></strong>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$contractDistribution): ?>
                            <div class="text-muted"><?= $periodFiltered ? 'Aucun contrat sur la période sélectionnée' : 'Aucun contrat en cours' ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
