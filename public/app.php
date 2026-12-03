<?php
/**
 * Contrôleur principal de l’application.
 * Les requêtes fragmentées servent les changements d’onglet sans rechargement complet.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit.php';
const APP_CSS_PATH = 'assets/css/app.css';
const DISPLAY_DATE_FORMAT = 'd/m/Y';
const DASHBOARD_TAB_REDIRECT = 'Location: app?tab=agents';
const CONTRACTS_QUERY = 'SELECT id_type_contrat AS id_contrat, libelle AS libelle_type_contrat FROM types_contrat ORDER BY libelle';
const STATUS_LOOKUP_QUERY = 'SELECT id_statut FROM statuts_agent WHERE libelle = :libelle LIMIT 1';
const AGENT_STATUS_UPDATE_QUERY = 'UPDATE periodes_agent SET id_statut = :id_statut WHERE id_periode = (SELECT id_periode FROM (SELECT id_periode FROM periodes_agent WHERE id_agent = :id_agent AND date_fin IS NULL ORDER BY date_debut DESC, id_periode DESC LIMIT 1) AS current_period)';

// Normalise les libellés de contrat pour les statistiques et la hiérarchie du dashboard.
function normalizeContractLabel(string $label): string
{
    $label = trim($label);
    if (preg_match('/stagiaire|stage/i', $label)) {
        return 'Convention de stage';
    }
    return $label !== '' ? $label : 'Contrat non renseigné';
}

function loadDashboardPeriodData(PDO $pdo, string $periodStart, string $periodEnd, int $contractId): array
{
    $contractCondition = $contractId > 0 ? ' AND pa.id_type_contrat = :id_contrat' : '';
    $params = [
        ':overlap_start' => $periodStart,
        ':overlap_end' => $periodEnd,
        ':ended_start' => $periodStart,
        ':ended_end' => $periodEnd,
        ':alert_start' => $periodStart,
        ':alert_end' => $periodEnd,
    ];
    if ($contractId > 0) {
        $params[':id_contrat'] = $contractId;
    }

    $statsStmt = $pdo->prepare(
        "SELECT COUNT(DISTINCT pa.id_agent) AS agents,
                COUNT(DISTINCT CASE WHEN pa.id_type_contrat IS NOT NULL THEN pa.id_periode END) AS contracts,
                COUNT(DISTINCT CASE WHEN LOWER(TRIM(COALESCE(tc.libelle, ''))) LIKE '%stag%' THEN pa.id_agent END) AS stagiaires,
                COUNT(DISTINCT CASE WHEN LOWER(TRIM(COALESCE(tc.libelle, ''))) = 'cdd' THEN pa.id_agent END) AS cdd,
                COUNT(DISTINCT CASE WHEN LOWER(TRIM(COALESCE(tc.libelle, ''))) = 'cdi' THEN pa.id_agent END) AS cdi,
                COUNT(DISTINCT CASE WHEN pa.id_type_contrat IS NOT NULL AND pa.date_fin IS NOT NULL
                    AND pa.date_fin >= :ended_start AND pa.date_fin <= :ended_end THEN pa.id_periode END) AS contrat_a_terme,
                COUNT(DISTINCT CASE WHEN pa.id_type_contrat IS NOT NULL AND pa.date_fin IS NOT NULL
                    AND pa.date_fin >= :alert_start AND pa.date_fin <= :alert_end
                    AND pa.date_fin >= CURDATE()
                    AND pa.date_fin <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN pa.id_periode END) AS expiring_soon
         FROM periodes_agent pa
         LEFT JOIN types_contrat tc ON tc.id_type_contrat = pa.id_type_contrat
         WHERE pa.date_debut <= :overlap_end
           AND (pa.date_fin IS NULL OR pa.date_fin >= :overlap_start)" . $contractCondition
    );
    $statsStmt->execute($params);
    $statsRow = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $stats = [];
    foreach (['agents', 'contracts', 'stagiaires', 'cdd', 'cdi', 'contrat_a_terme', 'expiring_soon'] as $key) {
        $stats[$key] = (int)($statsRow[$key] ?? 0);
    }

    $expiringParams = [
        ':alert_start' => $periodStart,
        ':alert_end' => $periodEnd,
    ];
    if ($contractId > 0) {
        $expiringParams[':id_contrat'] = $contractId;
    }
    $expiringStmt = $pdo->prepare(
        'SELECT a.id_agent, a.nom, a.prenom, tc.libelle AS libelle_type_contrat, pa.date_fin
         FROM periodes_agent pa
         INNER JOIN agents a ON a.id_agent = pa.id_agent
         INNER JOIN types_contrat tc ON tc.id_type_contrat = pa.id_type_contrat
         WHERE pa.date_fin >= :alert_start
           AND pa.date_fin <= :alert_end
           AND pa.date_fin >= CURDATE()
           AND pa.date_fin <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)' . $contractCondition . '
         ORDER BY pa.date_fin ASC, a.nom ASC, a.prenom ASC'
    );
    $expiringStmt->execute($expiringParams);
    $expiringContracts = $expiringStmt->fetchAll(PDO::FETCH_ASSOC);

    $distributionParams = [
        ':overlap_start' => $periodStart,
        ':overlap_end' => $periodEnd,
    ];
    if ($contractId > 0) {
        $distributionParams[':id_contrat'] = $contractId;
    }
    $distributionStmt = $pdo->prepare(
        'SELECT tc.libelle AS libelle_type_contrat, COUNT(DISTINCT pa.id_agent) AS total
         FROM periodes_agent pa
         INNER JOIN types_contrat tc ON tc.id_type_contrat = pa.id_type_contrat
         WHERE pa.date_debut <= :overlap_end
           AND (pa.date_fin IS NULL OR pa.date_fin >= :overlap_start)' . $contractCondition . '
         GROUP BY tc.id_type_contrat, tc.libelle
         ORDER BY tc.libelle'
    );
    $distributionStmt->execute($distributionParams);
    $distributionRows = $distributionStmt->fetchAll(PDO::FETCH_ASSOC);

    $periodStartDate = new DateTimeImmutable($periodStart);
    $periodEndDate = new DateTimeImmutable($periodEnd);
    $monthCount = (((int)$periodEndDate->format('Y') - (int)$periodStartDate->format('Y')) * 12)
        + (int)$periodEndDate->format('n') - (int)$periodStartDate->format('n') + 1;
    $useYearlyBuckets = $monthCount > 24;
    $buckets = [];
    $cursor = $useYearlyBuckets
        ? $periodStartDate->setDate((int)$periodStartDate->format('Y'), 1, 1)
        : $periodStartDate->modify('first day of this month');
    while ($cursor <= $periodEndDate) {
        $bucketStart = $cursor;
        $bucketEnd = $useYearlyBuckets
            ? $cursor->setDate((int)$cursor->format('Y'), 12, 31)
            : $cursor->modify('last day of this month');
        if ($bucketStart < $periodStartDate) {
            $bucketStart = $periodStartDate;
        }
        if ($bucketEnd > $periodEndDate) {
            $bucketEnd = $periodEndDate;
        }

        $buckets[] = [
            'start' => $bucketStart,
            'end' => $bucketEnd,
            'label' => $useYearlyBuckets
                ? $cursor->format('Y')
                : ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'][(int)$cursor->format('n') - 1] . ' ' . $cursor->format('Y'),
        ];
        $cursor = $useYearlyBuckets
            ? $cursor->modify('first day of January next year')
            : $cursor->modify('first day of next month');
    }

    $chartParams = [];
    if ($contractId > 0) {
        $chartParams[':id_contrat'] = $contractId;
    }
    $chartStmt = $pdo->prepare(
        'SELECT COUNT(DISTINCT pa.id_agent)
         FROM periodes_agent pa
         WHERE pa.date_debut <= :bucket_end
           AND (pa.date_fin IS NULL OR pa.date_fin >= :bucket_start)' . $contractCondition
    );
    $monthsData = [];
    foreach ($buckets as $bucket) {
        $chartStmt->execute($chartParams + [
            ':bucket_start' => $bucket['start']->format('Y-m-d'),
            ':bucket_end' => $bucket['end']->format('Y-m-d'),
        ]);
        $monthsData[] = ['label' => $bucket['label'], 'count' => (int)$chartStmt->fetchColumn()];
    }

    $chartWidth = 760;
    $chartHeight = 260;
    $chartInnerHeight = $chartHeight - 30 - 40;
    $chartBaseY = 30 + $chartInnerHeight;
    $chartInnerWidth = $chartWidth - 30 - 30;
    $maxMonthCount = max(1, max(array_column($monthsData, 'count') ?: [0]));
    $chartPoints = [];
    $linePath = '';
    $areaPath = '';
    $stepX = count($monthsData) > 1 ? $chartInnerWidth / (count($monthsData) - 1) : 0;
    foreach ($monthsData as $index => $item) {
        $point = [
            'x' => round(30 + ($index * $stepX)),
            'y' => round($chartBaseY - (($item['count'] / $maxMonthCount) * $chartInnerHeight)),
            'label' => $item['label'],
            'count' => $item['count'],
        ];
        $chartPoints[] = $point;
        if ($index === 0) {
            $linePath = 'M ' . $point['x'] . ' ' . $point['y'];
            $areaPath = 'M ' . $point['x'] . ' ' . $chartBaseY . ' L ' . $point['x'] . ' ' . $point['y'];
            continue;
        }
        $previous = $chartPoints[$index - 1];
        $midX = ($previous['x'] + $point['x']) / 2;
        $linePath .= ' Q ' . $midX . ' ' . $previous['y'] . ' ' . $point['x'] . ' ' . $point['y'];
        $areaPath .= ' L ' . $point['x'] . ' ' . $point['y'];
    }
    $areaPath .= ' L ' . end($chartPoints)['x'] . ' ' . $chartBaseY . ' Z';

    $colors = ['#475569', '#7c3aed', '#d97706', '#0f766e', '#2563eb', '#be123c', '#65a30d', '#c2410c'];
    $distributionByLabel = [];
    foreach ($distributionRows as $row) {
        $label = normalizeContractLabel((string)($row['libelle_type_contrat'] ?? ''));
        $distributionByLabel[$label] = ($distributionByLabel[$label] ?? 0) + (int)$row['total'];
    }
    $contractDistribution = [];
    $offset = 0;
    $contractDistributionTotal = array_sum($distributionByLabel);
    foreach ($distributionByLabel as $label => $total) {
        $percentage = $contractDistributionTotal > 0 ? ($total / $contractDistributionTotal) * 100 : 0;
        $contractDistribution[] = [
            'label' => $label,
            'total' => $total,
            'color' => $colors[count($contractDistribution) % count($colors)],
            'start' => round($offset, 4),
            'end' => round($offset + $percentage, 4),
        ];
        $offset += $percentage;
    }

    return [
        'stats' => $stats,
        'chartPoints' => $chartPoints,
        'chartInnerHeight' => $chartInnerHeight,
        'chartBaseY' => $chartBaseY,
        'maxMonthCount' => $maxMonthCount,
        'areaPath' => $areaPath,
        'linePath' => $linePath,
        'expiringContracts' => $expiringContracts,
        'contractDistribution' => $contractDistribution,
        'contractDistributionTotal' => $contractDistributionTotal,
        'contractDistributionGradient' => $contractDistribution
            ? implode(', ', array_map(static fn(array $item): string => $item['color'] . ' ' . $item['start'] . '% ' . $item['end'] . '%', $contractDistribution))
            : '#e2e8f0 0 100%',
        'chartPeriodLabel' => $useYearlyBuckets ? 'Par année' : 'Par mois',
    ];
}

// Charge les indicateurs du tableau de bord, au besoin pour une période historique.
function loadDashboardData(?string $periodStart = null, ?string $periodEnd = null, int $contractId = 0): array
{
    $data = [
        'stats' => ['agents' => 0, 'contracts' => 0, 'stagiaires' => 0, 'cdd' => 0, 'cdi' => 0, 'contrat_a_terme' => 0, 'expiring_soon' => 0],
        'dbError' => null,
        'chartPoints' => [],
        'chartInnerHeight' => 0,
        'chartBaseY' => 0,
        'maxMonthCount' => 1,
        'areaPath' => '',
        'linePath' => '',
        'expiringContracts' => [],
        'dashboardContracts' => [],
        'contractDistribution' => [],
        'contractDistributionTotal' => 0,
        'contractDistributionGradient' => '#e2e8f0 0 100%',
    ];

    try {
        $pdo = getPDO();
        $data['dashboardContracts'] = $pdo->query(CONTRACTS_QUERY)->fetchAll(PDO::FETCH_ASSOC);
        if ($periodStart !== null && $periodEnd !== null) {
            return array_merge($data, loadDashboardPeriodData($pdo, $periodStart, $periodEnd, $contractId));
        }
        $data['stats']['agents'] = (int)$pdo->query('SELECT COUNT(*) FROM agents')->fetchColumn();

        $monthLabels = ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Jui', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'];
        $monthsData = [];
        $startDate = new DateTime('first day of this month');
        $startDate->modify('-11 months');
        $monthStmt = $pdo->prepare('SELECT COUNT(*) FROM agents WHERE date_entree IS NOT NULL AND date_entree <= :month_end');
        for ($index = 0; $index < 12; $index++) {
            $monthDate = (clone $startDate)->modify('+' . $index . ' months');
            $monthStmt->execute([':month_end' => $monthDate->format('Y-m-t')]);
            $monthsData[] = ['label' => $monthLabels[(int)$monthDate->format('n') - 1], 'count' => (int)$monthStmt->fetchColumn()];
        }

        $maxMonthCount = max(1, max(array_column($monthsData, 'count')));
        $data['maxMonthCount'] = $maxMonthCount;
        $chartWidth = 760;
        $chartHeight = 260;
        $chartPaddingLeft = 30;
        $chartPaddingRight = 30;
        $chartPaddingTop = 30;
        $chartPaddingBottom = 40;
        $chartInnerWidth = $chartWidth - $chartPaddingLeft - $chartPaddingRight;
        $data['chartInnerHeight'] = $chartHeight - $chartPaddingTop - $chartPaddingBottom;
        $data['chartBaseY'] = $chartPaddingTop + $data['chartInnerHeight'];
        $stepX = count($monthsData) > 1 ? $chartInnerWidth / (count($monthsData) - 1) : 0;
        foreach ($monthsData as $index => $item) {
            $x = $chartPaddingLeft + ($index * $stepX);
            $y = $data['chartBaseY'] - (($item['count'] / $maxMonthCount) * $data['chartInnerHeight']);
            $data['chartPoints'][] = ['x' => round($x), 'y' => round($y), 'label' => $item['label'], 'count' => $item['count']];
        }
        $firstPoint = $data['chartPoints'][0];
        $data['linePath'] = 'M ' . $firstPoint['x'] . ' ' . $firstPoint['y'];
        $data['areaPath'] = 'M ' . $firstPoint['x'] . ' ' . $data['chartBaseY'] . ' L ' . $firstPoint['x'] . ' ' . $firstPoint['y'];
        for ($index = 1; $index < count($data['chartPoints']); $index++) {
            $previous = $data['chartPoints'][$index - 1];
            $current = $data['chartPoints'][$index];
            $midX = ($previous['x'] + $current['x']) / 2;
            $data['linePath'] .= ' Q ' . $midX . ' ' . $previous['y'] . ' ' . $current['x'] . ' ' . $current['y'];
            $data['areaPath'] .= ' L ' . $current['x'] . ' ' . $current['y'];
        }
        $data['areaPath'] .= ' L ' . end($data['chartPoints'])['x'] . ' ' . $data['chartBaseY'] . ' Z';

        $statsRow = $pdo->query(<<<'SQL'
            SELECT
                COUNT(DISTINCT CASE WHEN (aa.date_fin IS NULL OR aa.date_fin >= CURDATE()) AND aa.date_debut IS NOT NULL AND aa.date_debut <= CURDATE() THEN aa.id_agent END) AS total_contrats,
                COUNT(DISTINCT CASE WHEN (aa.date_fin IS NULL OR aa.date_fin >= CURDATE()) AND aa.date_debut IS NOT NULL AND aa.date_debut <= CURDATE() AND (LOWER(TRIM(COALESCE(aa.libelle_type_contrat, ''))) = 'stagiaire' OR LOWER(TRIM(COALESCE(aa.libelle_type_contrat, ''))) LIKE '%stage%') THEN aa.id_agent END) AS stagiaires,
                COUNT(DISTINCT CASE WHEN (aa.date_fin IS NULL OR aa.date_fin >= CURDATE()) AND aa.date_debut IS NOT NULL AND aa.date_debut <= CURDATE() AND LOWER(TRIM(COALESCE(aa.libelle_type_contrat, ''))) = 'cdd' THEN aa.id_agent END) AS cdd,
                COUNT(DISTINCT CASE WHEN (aa.date_fin IS NULL OR aa.date_fin >= CURDATE()) AND aa.date_debut IS NOT NULL AND aa.date_debut <= CURDATE() AND LOWER(TRIM(COALESCE(aa.libelle_type_contrat, ''))) = 'cdi' THEN aa.id_agent END) AS cdi,
                COUNT(DISTINCT CASE WHEN aa.date_fin IS NOT NULL AND aa.date_fin < CURDATE() THEN aa.id_agent END) AS contrat_a_terme,
                COUNT(DISTINCT CASE WHEN aa.date_fin IS NOT NULL AND aa.date_debut IS NOT NULL AND aa.date_debut <= CURDATE() AND aa.date_fin >= CURDATE() AND aa.date_fin <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN aa.id_agent END) AS expiring_soon
            FROM agents_actuels aa
            WHERE aa.id_contrat IS NOT NULL
        SQL
        )->fetch(PDO::FETCH_ASSOC);
        $data['stats']['contracts'] = (int)($statsRow['total_contrats'] ?? 0);
        foreach (['stagiaires', 'cdd', 'cdi', 'contrat_a_terme', 'expiring_soon'] as $key) {
            $data['stats'][$key] = (int)($statsRow[$key] ?? 0);
        }
        $data['expiringContracts'] = $pdo->query("SELECT aa.id_agent, a.nom, a.prenom, aa.libelle_type_contrat, aa.date_fin FROM agents_actuels aa JOIN agents a ON a.id_agent = aa.id_agent WHERE aa.date_debut <= CURDATE() AND aa.date_fin >= CURDATE() AND aa.date_fin <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) ORDER BY aa.date_fin ASC, a.nom ASC, a.prenom ASC")->fetchAll(PDO::FETCH_ASSOC);
        $distributionRows = $pdo->query("SELECT c.libelle AS libelle_type_contrat, COUNT(DISTINCT CASE WHEN aa.date_debut IS NOT NULL AND aa.date_debut <= CURDATE() AND (aa.date_fin IS NULL OR aa.date_fin >= CURDATE()) THEN aa.id_agent END) AS total FROM types_contrat c LEFT JOIN agents_actuels aa ON aa.id_contrat = c.id_type_contrat GROUP BY c.id_type_contrat, c.libelle ORDER BY c.libelle")->fetchAll(PDO::FETCH_ASSOC);
        $colors = ['#475569', '#7c3aed', '#d97706', '#0f766e', '#2563eb', '#be123c', '#65a30d', '#c2410c'];
        $distributionByLabel = [];
        foreach ($distributionRows as $row) {
            $rawLabel = (string)($row['libelle_type_contrat'] ?? '');
            $label = normalizeContractLabel($rawLabel);
            $distributionByLabel[$label] = ($distributionByLabel[$label] ?? 0) + (int)$row['total'];
        }
        $data['contractDistributionTotal'] = array_sum($distributionByLabel);
        $offset = 0;
        foreach ($distributionByLabel as $index => $total) {
            $percentage = $data['contractDistributionTotal'] > 0 ? ($total / $data['contractDistributionTotal']) * 100 : 0;
            $data['contractDistribution'][] = ['label' => $index, 'total' => $total, 'color' => $colors[count($data['contractDistribution']) % count($colors)], 'start' => round($offset, 4), 'end' => round($offset + $percentage, 4)];
            $offset += $percentage;
        }
        if ($data['contractDistribution']) {
            $data['contractDistributionGradient'] = implode(', ', array_map(static fn(array $item): string => $item['color'] . ' ' . $item['start'] . '% ' . $item['end'] . '%', $data['contractDistribution']));
        }
    } catch (Throwable $exception) {
        $data['dbError'] = $exception->getMessage();
    }

    return $data;
}

function buildDashboard(): string
{
    $periodStart = trim((string)($_GET['date_debut'] ?? ''));
    $periodEnd = trim((string)($_GET['date_fin'] ?? ''));
    $periodContractId = max(0, (int)($_GET['id_contrat'] ?? 0));
    $periodStartDate = DateTimeImmutable::createFromFormat('!Y-m-d', $periodStart);
    $periodEndDate = DateTimeImmutable::createFromFormat('!Y-m-d', $periodEnd);
    $hasPeriodInput = $periodStart !== '' || $periodEnd !== '' || $periodContractId > 0;
    $showPeriodFilter = $hasPeriodInput;
    $periodFiltered = $periodStartDate !== false
        && $periodEndDate !== false
        && $periodStartDate->format('Y-m-d') === $periodStart
        && $periodEndDate->format('Y-m-d') === $periodEnd
        && $periodStart <= $periodEnd;
    $periodFilterError = $hasPeriodInput && !$periodFiltered
        ? 'Renseignez une période valide, avec une date de début antérieure ou égale à la date de fin.'
        : '';
    $dashboardData = loadDashboardData(
        $periodFiltered ? $periodStart : null,
        $periodFiltered ? $periodEnd : null,
        $periodContractId
    );
    $dashboardData['periodFiltered'] = $periodFiltered;
    $dashboardData['periodStart'] = $periodStart;
    $dashboardData['periodEnd'] = $periodEnd;
    $dashboardData['periodContractId'] = $periodContractId;
    $dashboardData['periodFilterError'] = $periodFilterError;
    $dashboardData['chartPeriodLabel'] = $dashboardData['chartPeriodLabel'] ?? 'Sur 12 mois';
    extract($dashboardData, EXTR_OVERWRITE);

    $periodStartValue = $periodStart !== '' ? $periodStart : date('Y-m-01');
    $periodEndValue = $periodEnd !== '' ? $periodEnd : date('Y-m-t');
    $periodMessage = $periodFilterError;
    if ($periodFiltered) {
        $periodMessage = 'Résultats du ' . date(DISPLAY_DATE_FORMAT, strtotime($periodStart))
            . ' au ' . date(DISPLAY_DATE_FORMAT, strtotime($periodEnd));
        if ($periodContractId > 0) {
            foreach ($dashboardContracts as $contract) {
                if ((int)$contract['id_contrat'] === $periodContractId) {
                    $periodMessage .= ' pour le contrat « ' . $contract['libelle_type_contrat'] . ' »';
                    break;
                }
            }
        }
        $periodMessage .= '.';
    }
    ob_start();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de Bord - ANPN</title>
</head>
<body data-csrf="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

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
                                        <span class="expiring-contract-date"><?= htmlspecialchars(date(DISPLAY_DATE_FORMAT, strtotime($contract['date_fin']))) ?><i class="bi bi-arrow-right"></i></span>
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
<?php
    return (string) ob_get_clean();
}

function buildAgents(): string
{
    $canWriteAgents = canWriteData();
    ob_start();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des agents - ANPN</title>
</head>
<body data-csrf="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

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
<?php
    return (string) ob_get_clean();
}

function buildAffectations(): string
{

    ob_start();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>affectations - ANPN</title>
</head>
<body data-csrf="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

    <div class="main-content scrollable">

        <!-- Toolbar -->
        <div class="page-toolbar">
            <div class="page-title affectations-page-title">Carte des Sites &amp; Répartition des agents</div>
            <div class="toolbar-actions">
                <?php if (canWriteData()): ?>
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
<?php
    return (string) ob_get_clean();
}

function buildGed(): string
{

    ob_start();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GED - ANPN</title>
</head>
<body data-csrf="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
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
<?php
    return (string) ob_get_clean();
}

function buildParametres(): string
{
    if (!canAccessSpace('parametres')) {
        http_response_code(403);
        return '<div class="main-content"><div class="page-toolbar"><div class="page-title parametres-page-title">PARAMÈTRES</div></div><div class="content-container"><div class="section-card"><div class="section-body"><div class="alert-item danger"><i class="bi bi-slash-circle me-2"></i> Accès refusé à cet espace.</div></div></div></div></div>';
    }

    $pdo = getPDO();
    $contrats = $pdo->query(CONTRACTS_QUERY)->fetchAll();
    $postes = $pdo->query("SELECT p.id_poste, p.intitule AS libelle_poste, p.id_structure,
        s.nom AS nom_structure, s.type AS type_structure
        FROM postes AS p
        LEFT JOIN structures AS s ON s.id_structure = p.id_structure
        ORDER BY p.intitule")->fetchAll();
    $posteStructures = $pdo->query("SELECT s.id_structure, s.nom, s.type, parent.nom AS nom_parent
        FROM structures AS s
        LEFT JOIN structures AS parent ON parent.id_structure = s.parent_id
        ORDER BY s.type, parent.nom, s.nom")->fetchAll();
    $directions = $pdo->query("SELECT id_structure AS id_direction, nom AS nom_direction, type AS type_structure
        FROM structures
        WHERE type IN ('direction', 'cellule', 'parc', 'agence')
        ORDER BY type, nom")->fetchAll();
    $documentTypes = $pdo->query('SELECT id_type_document AS id, libelle FROM types_document ORDER BY libelle')->fetchAll();
    $roles = $pdo->query('SELECT id_role AS id, nom AS nom_role FROM roles ORDER BY nom')->fetchAll();
    $canManageUsers = canManageUsers();
    $canWriteData = canWriteData();
    $utilisateurs = [];
    $missingRoleCount = 0;
    $roleUserCounts = [];
    if ($canManageUsers) {
        $utilisateurs = $pdo->query('SELECT id_utilisateur AS id, nom, prenom, email, id_role AS role_id FROM utilisateurs ORDER BY nom, prenom')->fetchAll();
        foreach ($roles as $role) {
            $roleUserCounts[(int)$role['id']] = 0;
        }
        foreach ($utilisateurs as $utilisateur) {
            $roleId = (int)($utilisateur['role_id'] ?? 0);
            if ($roleId > 0 && array_key_exists($roleId, $roleUserCounts)) {
                $roleUserCounts[$roleId]++;
            }
        }
    }

    $parametresView = compact('contrats', 'postes', 'posteStructures', 'directions', 'documentTypes', 'roles', 'canManageUsers', 'canWriteData', 'utilisateurs', 'missingRoleCount', 'roleUserCounts');
    ob_start();
    extract($parametresView, EXTR_SKIP);
    include_once __DIR__ . '/../views/parametres.php';
    return (string)ob_get_clean();
}

function buildStructures(): string
{
    if (!canAccessSpace('structures')) {
        http_response_code(403);
        return '<div class="main-content"><div class="page-toolbar"><div class="page-title">STRUCTURES ORGANISATIONNELLES</div></div><div class="content-container"><div class="section-card"><div class="section-body"><div class="alert-item danger"><i class="bi bi-slash-circle me-2"></i> Accès refusé à cet espace.</div></div></div></div></div>';
    }

    $structures = getPDO()->query(
        'SELECT id_structure, nom, type, parent_id
         FROM structures
         ORDER BY nom'
    )->fetchAll();
    $canWriteData = canWriteData();

    ob_start();
    include __DIR__ . '/../views/structures.php';
    return (string)ob_get_clean();
}

function buildProfil(): string
{
    $profileUser = currentUser();
    ob_start();
    include __DIR__ . '/../views/profil.php';
    return (string)ob_get_clean();
}

function buildAudit(): string
{

    ob_start();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Journal d'audit - ANPN</title>
</head>
<body data-csrf="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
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
<?php
    return (string) ob_get_clean();
}

function loadSessionDetailsData(): array
{
    $sessionKey = strtolower(trim((string)($_GET['session'] ?? '')));
    if (preg_match('/^[a-f0-9]{64}$/', $sessionKey) !== 1) {
        return ['session' => null, 'actions' => []];
    }

    $pdo = getPDO();
    ensureAuditTableExists($pdo);
    $sessions = getAuditSessionSummaries($pdo, $sessionKey);

    return [
        'session' => $sessions[0] ?? null,
        'actions' => getAuditSessionActions($pdo, $sessionKey),
    ];
}

function renderSessionActions(array $actions): string
{
    if (!$actions) {
        return '<tr><td colspan="5" class="table-empty">Aucune action enregistrée pour cette session.</td></tr>';
    }

    $actionLabels = [
        'auth.login' => 'Connexion',
        'auth.logout' => 'Déconnexion',
        'agent.create' => 'Ajout d’un agent',
        'agent.update' => 'Mise à jour d’un agent',
        'agent.delete' => 'Suppression d’un agent',
        'agents.import' => 'Importation d’agents',
        'contract.create' => 'Ajout d’un contrat',
        'contract.update' => 'Mise à jour d’un contrat',
        'contract.delete' => 'Suppression d’un contrat',
        'document.create' => 'Ajout d’un document',
        'document.update' => 'Mise à jour d’un document',
        'document.delete' => 'Suppression d’un document',
        'backup.download' => 'Téléchargement d’une sauvegarde',
        'audit.clear' => 'Effacement du journal d’audit',
        'audit.delete' => 'Suppression d’une entrée du journal',
    ];

    $html = '';
    foreach ($actions as $action) {
        $actionCode = (string)($action['action'] ?? '');
        $actionLabel = $actionLabels[$actionCode] ?? ucwords(str_replace(['.', '_', '-'], ' ', $actionCode));
        $target = htmlspecialchars($action['target_type'] ?: '—') . ($action['target_id'] ? ' #' . (int)$action['target_id'] : '');
        $html .= '<tr><td>' . htmlspecialchars($action['created_at']) . '</td>'
            . '<td>' . htmlspecialchars($actionLabel) . '</td>'
            . '<td>' . $target . '</td>'
            . '<td>' . htmlspecialchars($action['details'] ?: '—') . '</td>'
            . '<td>' . htmlspecialchars($action['ip_address'] ?: '—') . '</td></tr>';
    }
    return $html;
}

function buildSessionTab(): string
{
    requireRole('Administrateur');
    $sessionData = loadSessionDetailsData();
    $session = $sessionData['session'];
    $actions = $sessionData['actions'];

    ob_start();
    ?>
    <div class="main-content session-tab-content">
        <div class="toolbar">
            <div class="toolbar-title">DÉTAILS DE LA SESSION</div>
        </div>
        <?php if (!$session): ?>
            <div class="section-card"><div class="section-body"><div class="alert-item danger"><i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars($sessionData['error'] ?? 'Session introuvable.') ?></div></div></div>
        <?php else: ?>
            <div class="section-card session-summary-card">
                <div class="section-header"><i class="bi bi-person-check"></i> Session de <?= htmlspecialchars($session['user_email'] ?: 'Utilisateur #' . $session['user_id']) ?></div>
                <div class="section-body session-summary-grid">
                    <div><strong>Connexion</strong><span><?= htmlspecialchars($session['started_at']) ?></span></div>
                    <div><strong>Dernière activité</strong><span><?= htmlspecialchars($session['last_activity_at']) ?></span></div>
                    <div><strong>Déconnexion</strong><span><?= htmlspecialchars($session['ended_at'] ?: 'Session active') ?></span></div>
                    <div><strong>Adresse IP</strong><span><?= htmlspecialchars($session['ip_address'] ?: '—') ?></span></div>
                </div>
            </div>
            <div class="section-card">
                <div class="section-header"><i class="bi bi-list-check"></i> Actions effectuées durant cette session</div>
                <div class="table-wrapper"><table class="excel-table audit-session-actions-table"><thead><tr><th>Date</th><th>Action</th><th>Cible</th><th>Détails</th><th>Adresse IP</th></tr></thead><tbody><?= renderSessionActions($actions) ?></tbody></table></div>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return (string)ob_get_clean();
}

// Calcule le statut courant d’un agent à partir de son état actuel, en tenant compte des congés, formations et contrats actifs.
function resolveDossierStatus(PDO $pdo, int $idAgent, array &$agent): void
{
    $today = date('Y-m-d');
    $stmt = $pdo->prepare("SELECT libelle_statut FROM agents_actuels WHERE id_agent = :id AND date_debut <= :today_start AND (date_fin IS NULL OR date_fin >= :today_end) AND libelle_statut IN ('Congé', 'Conge', 'Permission') ORDER BY date_debut DESC LIMIT 1");
    $stmt->execute([':id' => $idAgent, ':today_start' => $today, ':today_end' => $today]);
    $status = $stmt->fetchColumn();
    if (!$status && databaseTableExists($pdo, 'formations')) {
        $stmt = $pdo->prepare('SELECT 1 FROM formations WHERE id_agent = :id AND date_debut <= :today_start AND (date_fin IS NULL OR date_fin >= :today_end) LIMIT 1');
        $stmt->execute([':id' => $idAgent, ':today_start' => $today, ':today_end' => $today]);
        $status = $stmt->fetchColumn() ? 'Formation' : null;
    }
    if (!$status) {
        $stmt = $pdo->prepare("SELECT libelle_statut FROM agents_actuels WHERE id_agent = :id AND id_contrat IS NOT NULL AND date_debut <= :today_start AND (date_fin IS NULL OR date_fin >= :today_end) ORDER BY date_debut DESC LIMIT 1");
        $stmt->execute([':id' => $idAgent, ':today_start' => $today, ':today_end' => $today]);
        $status = $stmt->fetchColumn() ?: null;
    }
    if ($status) {
        $agent['statut'] = $status;
        $stmt = $pdo->prepare(STATUS_LOOKUP_QUERY);
        $stmt->execute([':libelle' => $status]);
        $statusId = (int)$stmt->fetchColumn();
        if ($statusId) {
            $pdo->prepare(AGENT_STATUS_UPDATE_QUERY)->execute([':id_statut' => $statusId, ':id_agent' => $idAgent]);
        }
        return;
    }
    $stmt = $pdo->prepare(STATUS_LOOKUP_QUERY);
    $stmt->execute([':libelle' => 'Inactif']);
    $inactiveId = (int)$stmt->fetchColumn();
    if (!$inactiveId) {
        $stmt = $pdo->prepare('INSERT INTO statuts_agent (libelle) VALUES (:libelle)
            ON DUPLICATE KEY UPDATE id_statut = LAST_INSERT_ID(id_statut)');
        $stmt->execute([':libelle' => 'Inactif']);
        $inactiveId = (int)$pdo->lastInsertId();
    }
    if ($inactiveId) {
        $pdo->prepare(AGENT_STATUS_UPDATE_QUERY)->execute([':id_statut' => $inactiveId, ':id_agent' => $idAgent]);
    }
    $agent['statut'] = 'Inactif';
}

// Construit les alertes de dossier à partir des données réellement en vigueur pour l’agent.
function buildDossierAlerts(array $agent, array $conges, ?array $contract): array
{
    $alerts = [];
    if (empty($agent['telephone']) && empty($agent['email'])) {
        $alerts[] = ['ok' => false, 'text' => 'Coordonnées incomplètes (téléphone et email manquants)'];
    }
    if (in_array($agent['statut'], ['Congé', 'Conge', 'Permission'], true)) {
        $alerts[] = ['ok' => false, 'text' => 'Agent actuellement en ' . strtolower($agent['statut'])];
    }
    foreach ($conges as $leave) {
        if (empty($leave['date_fin']) || $leave['date_fin'] >= date('Y-m-d')) {
            $alerts[] = ['ok' => false, 'text' => $leave['type_conge'] . ' en cours'];
        }
    }
    if ($contract && $contract['date_fin'] <= date('Y-m-d', strtotime('+21 days'))) {
        $label = $contract['libelle_type_contrat'] ? ' (' . $contract['libelle_type_contrat'] . ')' : '';
        $alerts[] = ['ok' => false, 'text' => 'Contrat en cours' . $label . ' arrive à terme le ' . date(DISPLAY_DATE_FORMAT, strtotime($contract['date_fin']))];
    }
    return $alerts ?: [['ok' => true, 'text' => 'Aucune alerte pour cet agent']];
}

// Trouve la prochaine formation à venir pour afficher un rappel dans le dossier.
function findNextFormation(array $formations): ?array
{
    foreach ($formations as $formation) {
        if ($formation['date_debut'] >= date('Y-m-d')) {
            return $formation;
        }
    }
    return null;
}

// Charge les données complètes du dossier d’un agent : identité, contrat courant, service, affectation et alertes associées.
function loadDossierData(): array
{
$pdo = getPDO();

$idAgent = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare('SELECT a.*,
    a.date_naissance AS date_naiss,
    a.lieu_naissance AS lieu_naiss,
    a.photo_chemin AS photo,
    (SELECT COUNT(*) FROM enfants_agent AS child WHERE child.id_agent = a.id_agent) AS nombre_enfant,
    (SELECT h.id_situation FROM historique_situation_familiale AS h
     WHERE h.id_agent = a.id_agent AND h.date_fin IS NULL
     ORDER BY h.date_debut DESC, h.id_historique DESC LIMIT 1) AS id_situation_familiale,
    (SELECT spouse.nom FROM conjoints_agent AS spouse
     WHERE spouse.id_agent = a.id_agent AND spouse.date_fin_union IS NULL
     ORDER BY spouse.id_conjoint DESC LIMIT 1) AS conjoint_nom,
    (SELECT spouse.prenom FROM conjoints_agent AS spouse
     WHERE spouse.id_agent = a.id_agent AND spouse.date_fin_union IS NULL
     ORDER BY spouse.id_conjoint DESC LIMIT 1) AS conjoint_prenom,
    (SELECT spouse.telephone FROM conjoints_agent AS spouse
     WHERE spouse.id_agent = a.id_agent AND spouse.date_fin_union IS NULL
     ORDER BY spouse.id_conjoint DESC LIMIT 1) AS conjoint_telephone,
    (SELECT spouse.profession FROM conjoints_agent AS spouse
     WHERE spouse.id_agent = a.id_agent AND spouse.date_fin_union IS NULL
     ORDER BY spouse.id_conjoint DESC LIMIT 1) AS conjoint_profession,
    aa.id_poste AS id_poste_actuel,
    aa.id_structure AS id_service_actuel,
    aa.id_contrat AS id_contrat_actuel,
    aa.id_affectation AS id_affectation_actuel,
    aa.libelle_poste AS poste_actuel,
    aa.lieu_affectation AS affectation_actuelle,
    aa.libelle_type_contrat AS contrat_actuel,
    aa.nom_service AS service_actuel,
    aa.id_statut AS id_statut_actuel,
    aa.date_debut AS date_debut_contrat,
    aa.date_fin AS date_fin_contrat,
    s_statut.libelle AS statut,
    (SELECT sf.libelle FROM historique_situation_familiale AS h
     INNER JOIN situations_familiales AS sf ON sf.id_situation = h.id_situation
     WHERE h.id_agent = a.id_agent AND h.date_fin IS NULL
     ORDER BY h.date_debut DESC, h.id_historique DESC LIMIT 1) AS situation_familiale
    FROM agents a
    LEFT JOIN agents_actuels aa ON aa.id_agent = a.id_agent
    LEFT JOIN statuts_agent s_statut ON s_statut.id_statut = aa.id_statut
    WHERE a.id_agent = :id');
$stmt->execute([':id' => $idAgent]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$agent) {
    header(DASHBOARD_TAB_REDIRECT);
    exit;
}

$agent['id_poste_actuel'] = (int)($agent['id_poste_actuel'] ?? 0);
$agent['id_service_actuel'] = (int)($agent['id_service_actuel'] ?? 0);
$agent['id_contrat_actuel'] = (int)($agent['id_contrat_actuel'] ?? 0);
$agent['id_affectation_actuel'] = (int)($agent['id_affectation_actuel'] ?? 0);
$agent['service_actuel'] = $agent['service_actuel'] ?? null;
$agent['date_debut_contrat'] = $agent['date_debut_contrat'] ?? '';
$agent['date_fin_contrat'] = $agent['date_fin_contrat'] ?? '';

resolveDossierStatus($pdo, $idAgent, $agent);

$contractDueStmt = $pdo->prepare(
    'SELECT aa.date_debut, aa.date_fin, aa.libelle_type_contrat
     FROM agents_actuels aa
     WHERE aa.id_agent = :id
       AND aa.date_fin IS NOT NULL
       AND aa.date_fin >= CURDATE()
       AND aa.date_debut <= CURDATE()
     ORDER BY aa.date_fin ASC
     LIMIT 1'
);
$contractDueStmt->execute([':id' => $idAgent]);
$contractQuiExpire = $contractDueStmt->fetch(PDO::FETCH_ASSOC);

$matricule = 'ANPN' . str_pad($agent['id_agent'], 3, '0', STR_PAD_LEFT);
$nomComplet = strtoupper($agent['nom']) . ' ' . $agent['prenom'];
$canWriteDossier = canWriteData();

// formations
$formations = [];
if (databaseTableExists($pdo, 'formations')) {
    $stmtF = $pdo->prepare('SELECT id_formation, intitule, organisme, date_debut, date_fin FROM formations WHERE id_agent = :id ORDER BY date_debut DESC');
    $stmtF->execute([':id' => $idAgent]);
    $formations = $stmtF->fetchAll();
}

$services = $pdo->query("SELECT id_structure AS id_service, nom AS nom_service FROM structures WHERE type = 'service' ORDER BY nom")->fetchAll();
$situations = $pdo->query('SELECT id_situation, libelle AS libelle_situation FROM situations_familiales ORDER BY libelle')->fetchAll();

// Documents de l'agent
$stmtDocs = $pdo->prepare('SELECT d.id_document AS id_doc, d.nom_doc, d.type_doc, d.ajoute_le AS date_ajout, d.adresse_url AS url, dt.libelle FROM documents_agent d LEFT JOIN types_document dt ON dt.id_type_document = d.id_type_document WHERE d.id_agent = :id ORDER BY d.ajoute_le DESC');
$stmtDocs->execute([':id' => $idAgent]);
$documents = $stmtDocs->fetchAll();

// Les congés sont des périodes d'historique et peuvent avoir une date de fin.
$stmtC = $pdo->prepare("SELECT s.libelle AS type_conge, p.date_debut, p.date_fin
    FROM periodes_agent p
    INNER JOIN statuts_agent s ON s.id_statut = p.id_statut
    WHERE p.id_agent = :id
      AND UPPER(REPLACE(REPLACE(s.libelle, 'É', 'E'), 'é', 'e')) IN ('CONGE', 'PERMISSION')
    ORDER BY p.date_debut DESC, p.id_periode DESC");
$stmtC->execute([':id' => $idAgent]);
$conges = $stmtC->fetchAll();

// Alertes calculées dynamiquement à partir des données réellement en base
$alertes = buildDossierAlerts($agent, $conges, $contractQuiExpire ?: null);

// Prochaine formation (rappel)
$prochaine = findNextFormation($formations);
    return compact('agent', 'matricule', 'nomComplet', 'canWriteDossier', 'formations', 'services', 'situations', 'documents', 'conges', 'alertes', 'prochaine');
}

function buildDossier(): string
{
    extract(loadDossierData(), EXTR_SKIP);
    ob_start();
    include_once __DIR__ . '/../views/dossier.php';
    return (string)ob_get_clean();
}

if (!empty($_GET['session']) && ($_GET['tab'] ?? '') !== 'session') {
    $_GET['tab'] = 'session';
}

if ((string)($_GET['fragment'] ?? '') === 'tab') {
    $fragmentTab = (string)($_GET['tab'] ?? '');
    if ($fragmentTab !== '') {
        $tabs = [
            'dashboard' => ['label' => 'Tableau de bord', 'icon' => 'bi-speedometer2', 'builder' => 'buildDashboard', 'space' => 'dashboard'],
            'agents' => ['label' => 'Agents', 'icon' => 'bi-people-fill', 'builder' => 'buildAgents', 'space' => 'agents'],
            'affectations' => ['label' => 'Affectations', 'icon' => 'bi-geo-alt', 'builder' => 'buildAffectations', 'space' => 'affectations'],
            'structures' => ['label' => 'Structures organisationnelles', 'icon' => 'bi-diagram-3', 'builder' => 'buildStructures', 'space' => 'structures'],
            'ged' => ['label' => 'Documents', 'icon' => 'bi-folder2-open', 'builder' => 'buildGed', 'space' => 'documents'],
            'parametres' => ['label' => 'Paramètres', 'icon' => 'bi-sliders', 'builder' => 'buildParametres', 'space' => 'parametres'],
            'audit' => ['label' => 'Journal d\'audit', 'icon' => 'bi-person-badge', 'builder' => 'buildAudit', 'admin' => true],
            'profil' => ['label' => 'Mon profil', 'icon' => 'bi-person-circle', 'builder' => 'buildProfil'],
        ];
        if (!empty($_GET['session'])) {
            $tabs['session'] = ['label' => 'Détails de la session', 'icon' => 'bi-clock-history', 'builder' => 'buildSessionTab', 'admin' => true];
        }
        $agentId = (int)($_GET['id'] ?? 0);
        if ($agentId > 0) {
            $tabs['dossier'] = ['label' => 'Dossier agent', 'icon' => 'bi-person-vcard', 'builder' => 'buildDossier', 'space' => 'agents'];
        }
        $visibleTabs = array_filter($tabs, static function (array $tab): bool {
            if (!empty($tab['admin']) && !isAdmin()) {
                return false;
            }
            if (!empty($tab['space']) && !canAccessSpace($tab['space'])) {
                return false;
            }
            return true;
        });
        if (array_key_exists($fragmentTab, $visibleTabs)) {
            echo call_user_func($visibleTabs[$fragmentTab]['builder']);
            exit;
        }
    }
    http_response_code(400);
    exit('Onglet invalide.');
}

if ((string)($_GET['fragment'] ?? '') === 'dossier') {
    $fragmentAgentId = (int)($_GET['id'] ?? 0);
    if ($fragmentAgentId > 0 && canAccessSpace('agents')) {
        echo buildDossier();
        exit;
    }
    if ($fragmentAgentId > 0) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    http_response_code(400);
    exit('Agent invalide.');
}

$tabs = [
    'dashboard' => ['label' => 'Tableau de bord', 'icon' => 'bi-speedometer2', 'builder' => 'buildDashboard', 'space' => 'dashboard'],
    'agents' => ['label' => 'Agents', 'icon' => 'bi-people-fill', 'builder' => 'buildAgents', 'space' => 'agents'],
    'affectations' => ['label' => 'Affectations', 'icon' => 'bi-geo-alt', 'builder' => 'buildAffectations', 'space' => 'affectations'],
    'structures' => ['label' => 'Structures organisationnelles', 'icon' => 'bi-diagram-3', 'builder' => 'buildStructures', 'space' => 'structures'],
    'ged' => ['label' => 'Documents', 'icon' => 'bi-folder2-open', 'builder' => 'buildGed', 'space' => 'documents'],
    'parametres' => ['label' => 'Paramètres', 'icon' => 'bi-sliders', 'builder' => 'buildParametres', 'space' => 'parametres'],
    'audit' => ['label' => 'Journal d\'audit', 'icon' => 'bi-person-badge', 'builder' => 'buildAudit', 'admin' => true],
    'profil' => ['label' => 'Mon profil', 'icon' => 'bi-person-circle', 'builder' => 'buildProfil'],
];

if (!empty($_GET['session'])) {
    $tabs['session'] = ['label' => 'Détails de la session', 'icon' => 'bi-clock-history', 'builder' => 'buildSessionTab', 'admin' => true];
}

$agentId = (int)($_GET['id'] ?? 0);
if ($agentId > 0) {
    $tabs['dossier'] = ['label' => 'Dossier agent', 'icon' => 'bi-person-vcard', 'builder' => 'buildDossier', 'space' => 'agents'];
}
$visibleTabs = array_filter($tabs, static function (array $tab): bool {
    if (!empty($tab['admin']) && !isAdmin()) {
        return false;
    }
    if (!empty($tab['space']) && !canAccessSpace($tab['space'])) {
        return false;
    }
    return true;
});
$syncRevision = (int)getPDO()->query(
    'SELECT revision FROM revision_systeme WHERE id_revision = 1'
)->fetchColumn();
$requestedTab = (string)($_GET['tab'] ?? 'dashboard');
$activeTab = array_key_exists($requestedTab, $visibleTabs) ? $requestedTab : array_key_first($visibleTabs);

$modules = [];
foreach ($visibleTabs as $key => $tab) {
    $modules[$key] = call_user_func($tab['builder']);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ANPN - Espace de gestion</title>
    <link rel="icon" type="image/png" href="images/anpn.png">
    <link href="bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendor/bootstrap-icons/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/vendor/leaflet/leaflet.css">
    <link rel="stylesheet" href="<?= APP_CSS_PATH ?>?v=<?= filemtime(__DIR__ . '/' . APP_CSS_PATH) ?>">
    <style>
        .app-tabs-shell { display:flex; flex-direction:column; min-height:0; flex:1; background:var(--page-bg); }
        .app-tabs { display:none; }
        .app-tab { border:0; border-bottom:3px solid transparent; background:transparent; color:#526273; padding:11px 16px 10px; white-space:nowrap; cursor:pointer; font-weight:600; }
        .app-tab:hover { color:#1e3a5f; background:transparent; }
        .app-tab.active { color:#1e3a5f; border-bottom-color:#2c4c75; background:transparent; }
        .app-tab i { margin-right:7px; }
        .app-panel { display:none; flex:1; min-height:0; overflow:auto; background:var(--page-bg); }
        .app-panel.active { display:block; animation: app-panel-enter 0.22s ease-out both; }
        @keyframes app-panel-enter {
            from { opacity:0; }
            to { opacity:1; }
        }
        @media (prefers-reduced-motion: reduce) {
            .app-panel.active { animation:none; }
        }
        .app-panel > .main-content { min-height:100%; overflow:visible; }
        .app-panel[data-panel="parametres"] { overflow:hidden; }
        .app-panel[data-panel="parametres"] > .parametres-page-shell { height:100%; min-height:0; overflow-y:auto; overflow-x:hidden; }
    </style>
</head>
<body data-initial-tab="<?= htmlspecialchars($activeTab, ENT_QUOTES, 'UTF-8') ?>" data-can-write="<?= canWriteData() ? '1' : '0' ?>" data-sync-revision="<?= $syncRevision ?>" data-csrf="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <output class="page-loading" id="pageLoading" aria-label="Chargement">
        <div class="page-loading-content">
            <img src="images/anpn.png" alt="ANPN" class="page-loading-logo">
            <span class="page-loading-spinner" aria-hidden="true"></span>
        </div>
    </output>
    <?php include_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="main-content">
        <?php include_once __DIR__ . '/../includes/topheader.php'; ?>
        <div class="app-tabs-shell">
            <nav class="app-tabs" aria-label="Modules de l'application">
                <?php foreach ($visibleTabs as $key => $tab): ?>
                    <button type="button" class="app-tab <?= $key === $activeTab ? 'active' : '' ?>" data-tab="<?= htmlspecialchars($key) ?>">
                        <i class="bi <?= htmlspecialchars($tab['icon']) ?>"></i><?= htmlspecialchars($tab['label']) ?>
                    </button>
                <?php endforeach; ?>
            </nav>
            <?php foreach ($visibleTabs as $key => $tab): ?>
                <section class="app-panel <?= $key === $activeTab ? 'active' : '' ?>" data-panel="<?= htmlspecialchars($key) ?>" data-sync-revision="<?= $syncRevision ?>" aria-hidden="<?= $key === $activeTab ? 'false' : 'true' ?>">
                    <?= $modules[$key] ?>
                </section>
            <?php endforeach; ?>
        </div>
    </div>
    <script defer src="bootstrap/js/bootstrap.bundle.min.js"></script>
    <script defer src="assets/vendor/leaflet/leaflet.js"></script>
    <script defer src="assets/js/app.js?v=<?= filemtime(__DIR__ . '/assets/js/app.js') ?>"></script>
    <?php if (isset($visibleTabs['dossier'])): ?>
        <script defer src="assets/js/dossier_agent.js?v=<?= filemtime(__DIR__ . '/assets/js/dossier_agent.js') ?>"></script>
    <?php endif; ?>
    <script defer src="assets/js/app_bootstrap.js?v=<?= filemtime(__DIR__ . '/assets/js/app_bootstrap.js') ?>"></script>
</body>
</html>
