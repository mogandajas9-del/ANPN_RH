<?php

namespace ANPN\Controllers;

use Closure;
use Throwable;

final class AgentStatusApiController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function update(array $post, string $method): string
    {
        if ($method !== 'POST') {
            http_response_code(405);
            return '';
        }

        $agentId = (int)($post['id_agent'] ?? 0);
        $status = trim((string)($post['statut'] ?? ''));
        if (!$agentId || !$status) {
            http_response_code(400);
            return (string)json_encode(['success' => false, 'error' => 'Informations manquantes.']);
        }

        try {
            ($this->modelFactory)()->updateStatus($agentId);
            return (string)json_encode(['success' => true]);
        } catch (Throwable $error) {
            http_response_code(422);
            return (string)json_encode(['success' => false, 'error' => $error->getMessage()]);
        }
    }
}
