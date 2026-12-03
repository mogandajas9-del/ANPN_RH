<?php

namespace ANPN\Controllers;

use ANPN\Core\View;
use ANPN\Models\DashboardModel;
use DateTimeImmutable;

final class DashboardController
{
    public function __construct(private DashboardModel $dashboardModel)
    {
    }

    public function index(array $query): string
    {
        $periodStart = trim((string)($query['date_debut'] ?? ''));
        $periodEnd = trim((string)($query['date_fin'] ?? ''));
        $periodContractId = max(0, (int)($query['id_contrat'] ?? 0));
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
        $dashboardData = $this->dashboardModel->loadDashboardData(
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
        $dashboardData['periodStartValue'] = $periodStart !== '' ? $periodStart : date('Y-m-01');
        $dashboardData['periodEndValue'] = $periodEnd !== '' ? $periodEnd : date('Y-m-t');
        $dashboardData['periodMessage'] = $periodFilterError;

        if ($periodFiltered) {
            $dashboardData['periodMessage'] = 'Résultats du '
                . date('d/m/Y', strtotime($periodStart))
                . ' au ' . date('d/m/Y', strtotime($periodEnd));
            if ($periodContractId > 0) {
                foreach ($dashboardData['dashboardContracts'] as $contract) {
                    if ((int)$contract['id_contrat'] === $periodContractId) {
                        $dashboardData['periodMessage'] .= ' pour le contrat « '
                            . $contract['libelle_type_contrat'] . ' »';
                        break;
                    }
                }
            }
            $dashboardData['periodMessage'] .= '.';
        }

        $dashboardData['showPeriodFilter'] = $showPeriodFilter;
        $dashboardData['csrfToken'] = \csrfToken();
        return View::render('dashboard', $dashboardData);
    }
}
