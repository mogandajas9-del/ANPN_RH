<?php

namespace ANPN\Controllers;

use ANPN\Models\AgentDeletionModel;
use Closure;
use Throwable;

final class AgentDeletionApiController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function delete(array $post, string $method): string
    {
        if ($method !== 'POST') {
            return $this->respond(['success' => false, 'error' => 'Méthode non autorisée'], 405);
        }

        $ids = $post['ids'] ?? [];
        if (!is_array($ids) || count($ids) === 0) {
            return $this->respond(['success' => false, 'error' => 'Aucune sélection d\'agents fournie'], 400);
        }

        $ids = array_values(array_filter(array_map('intval', $ids), static fn($id) => $id > 0));
        if (!$ids) {
            return $this->respond(['success' => false, 'error' => 'Sélection d\'agents invalide'], 400);
        }

        try {
            $deleted = ($this->modelFactory)()->delete($ids);
            return $this->respond(['success' => true, 'deleted' => $deleted]);
        } catch (Throwable $error) {
            return $this->respond([
                'success' => false,
                'error' => 'Impossible de supprimer les agents : ' . $error->getMessage(),
            ], 500);
        }
    }

    private function respond(array $payload, int $status = 200): string
    {
        http_response_code($status);
        return (string)json_encode($payload);
    }
}
