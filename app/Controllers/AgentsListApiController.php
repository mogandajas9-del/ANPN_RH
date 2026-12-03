<?php

namespace ANPN\Controllers;

use Closure;
use Throwable;

final class AgentsListApiController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function list(array $query): string
    {
        $search = trim((string)($query['q'] ?? ''));
        $post = trim((string)($query['poste'] ?? ''));
        $assignment = trim((string)($query['affectation'] ?? ''));
        $contract = trim((string)($query['contrat'] ?? ''));
        $status = trim((string)($query['statut'] ?? ''));
        $page = max(1, (int)($query['page'] ?? 1));
        $requestedPerPage = strtolower(trim((string)($query['per_page'] ?? '15')));
        $perPage = $requestedPerPage === 'all'
            ? null
            : min(100, max(5, (int)$requestedPerPage));

        try {
            $result = ($this->modelFactory)()->search(
                $search,
                $post,
                $assignment,
                $contract,
                $status,
                $page,
                $perPage
            );
            $data = array_map(static function (array $row): array {
                return [
                    'id' => (int)$row['id_agent'],
                    'matricule' => 'ANPN' . str_pad($row['id_agent'], 3, '0', STR_PAD_LEFT),
                    'nom_complet' => $row['nom'] . ' ' . $row['prenom'],
                    'poste' => $row['poste_actuel'] ?: '—',
                    'affectation' => $row['affectation_actuelle'] ?: '—',
                    'date_naiss' => $row['date_naiss']
                        ? date('d/m/Y', strtotime($row['date_naiss']))
                        : '—',
                    'sexe' => $row['sexe'] ?: '—',
                    'contact' => $row['telephone'] ?: ($row['email'] ?: '—'),
                    'statut' => $row['statut'] ?: 'Actif',
                ];
            }, $result['rows']);

            return (string)json_encode([
                'success' => true,
                'data' => $data,
                'total' => $result['total'],
                'page' => $result['page'],
                'per_page' => $result['allResults'] ? $result['total'] : $result['perPage'],
                'total_pages' => $result['totalPages'],
            ]);
        } catch (Throwable $error) {
            http_response_code(500);
            return (string)json_encode(['success' => false, 'error' => $error->getMessage()]);
        }
    }
}
