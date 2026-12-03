<?php

namespace ANPN\Controllers;

use ANPN\Models\ContractModel;
use Closure;
use Throwable;

final class ContractApiController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function createType(array $post, string $method): string
    {
        if ($method !== 'POST') {
            return $this->respond(['success' => false, 'error' => 'Méthode non autorisée'], 405);
        }

        $label = trim((string)($post['libelle_type_contrat'] ?? ''));
        $postId = (int)($post['id_poste'] ?? 0) ?: null;
        $serviceId = (int)($post['id_service'] ?? 0) ?: null;
        if ($label === '') {
            return $this->respond(['success' => false, 'error' => 'Le libellé du contrat est requis'], 400);
        }

        $model = ($this->modelFactory)();
        if ($postId !== null && !$model->posteExists($postId)) {
            return $this->respond(['success' => false, 'error' => 'Le poste sélectionné est invalide'], 400);
        }
        if ($serviceId !== null && !$model->serviceExists($serviceId)) {
            return $this->respond(['success' => false, 'error' => 'Le service sélectionné est invalide'], 400);
        }

        try {
            $id = $model->createType($label, $postId, $serviceId);
            return $this->respond([
                'success' => true,
                'id' => $id,
                'id_contrat' => $id,
                'libelle' => $label,
                'libelle_type_contrat' => $label,
                'id_poste' => $postId,
                'id_service' => $serviceId,
            ]);
        } catch (Throwable $error) {
            if (isset($error->errorInfo[1]) && $error->errorInfo[1] === 1062) {
                return $this->respond(['success' => false, 'error' => 'Ce type de contrat existe déjà'], 409);
            }
            return $this->respond([
                'success' => false,
                'error' => 'Impossible d’enregistrer le contrat : ' . $error->getMessage(),
            ], 500);
        }
    }

    private function respond(array $payload, int $status = 200): string
    {
        http_response_code($status);
        return (string)json_encode($payload);
    }
}
