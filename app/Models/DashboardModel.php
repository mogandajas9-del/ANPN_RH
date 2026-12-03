<?php

namespace ANPN\Models;

use DateTime;
use DateTimeImmutable;
use PDO;
use Throwable;

final class DashboardModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function countActiveAgents(string $startDate, string $endDate, int $contractId): int
    {
        $contractCondition = '';
        $parameters = [':date_debut' => $startDate, ':date_fin' => $endDate];
        if ($contractId > 0) {
            $contractCondition = ' AND aa.id_contrat = :id_contrat';
            $parameters[':id_contrat'] = $contractId;
        }

        $statement = $this->pdo->prepare(
            'SELECT COUNT(DISTINCT aa.id_agent)
             FROM agents_actuels aa
             WHERE aa.id_contrat IS NOT NULL
               AND aa.date_debut IS NOT NULL
               AND aa.date_debut <= :date_fin
               AND (aa.date_fin IS NULL OR aa.date_fin >= :date_debut)' . $contractCondition
        );
        $statement->execute($parameters);
        return (int)$statement->fetchColumn();
    }

    public function loadDashboardPeriodData(PDO $pdo, string $periodStart, string $periodEnd, int $contractId): array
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
            $label = \ANPN\Support\ContractLabel::normalize((string)($row['libelle_type_contrat'] ?? ''));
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

    public function loadDashboardData(?string $periodStart = null, ?string $periodEnd = null, int $contractId = 0): array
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
            $pdo = $this->pdo;
            $data['dashboardContracts'] = $pdo->query(
                'SELECT id_type_contrat AS id_contrat, libelle AS libelle_type_contrat
                 FROM types_contrat ORDER BY libelle'
            )->fetchAll(PDO::FETCH_ASSOC);
            if ($periodStart !== null && $periodEnd !== null) {
                return array_merge($data, $this->loadDashboardPeriodData($pdo, $periodStart, $periodEnd, $contractId));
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
                $label = \ANPN\Support\ContractLabel::normalize($rawLabel);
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

}
