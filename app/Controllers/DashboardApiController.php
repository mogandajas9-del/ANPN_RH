<?php

namespace ANPN\Controllers;

use ANPN\Models\DashboardModel;
use Closure;
use DateTime;
use Throwable;

final class DashboardApiController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function activeAgents(array $query): string
    {
        $startDate = trim((string)($query['date_debut'] ?? ''));
        $endDate = trim((string)($query['date_fin'] ?? ''));
        $contractId = (int)($query['id_contrat'] ?? 0);

        if (!$this->validDate($startDate) || !$this->validDate($endDate)) {
            return $this->respond([
                'success' => false,
                'error' => 'Les dates de début et de fin sont obligatoires et doivent être valides.',
            ], 422);
        }
        if ($startDate > $endDate) {
            return $this->respond([
                'success' => false,
                'error' => 'La date de début doit être antérieure ou égale à la date de fin.',
            ], 422);
        }
        if ($contractId < 0) {
            return $this->respond(['success' => false, 'error' => 'Type de contrat invalide.'], 422);
        }

        try {
            $model = ($this->modelFactory)();
            return $this->respond([
                'success' => true,
                'date_debut' => $startDate,
                'date_fin' => $endDate,
                'id_contrat' => $contractId ?: null,
                'agents_actifs' => $model->countActiveAgents($startDate, $endDate, $contractId),
            ]);
        } catch (Throwable $error) {
            return $this->respond(['success' => false, 'error' => $error->getMessage()], 500);
        }
    }

    private function validDate(string $date): bool
    {
        $parsed = DateTime::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private function respond(array $payload, int $status = 200): string
    {
        http_response_code($status);
        return (string)json_encode($payload);
    }
}
