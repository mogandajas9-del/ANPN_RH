<?php

namespace ANPN\Controllers;

use ANPN\Models\AgentUpdateException;
use Closure;
use Throwable;

final class AgentUpdateApiController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function handle(string $method, array $post, array $files): string
    {
        header('Content-Type: application/json; charset=utf-8');
        if ($method !== 'POST') {
            return $this->respond(['success' => false, 'error' => 'Méthode non autorisée'], 405);
        }
        $agentId = (int)($post['id_agent'] ?? 0);
        if ($agentId < 1) {
            return $this->respond(['success' => false, 'error' => 'Agent non spécifié'], 400);
        }

        try {
            ($this->modelFactory)()->update($agentId, $post, $files);
            return $this->respond(['success' => true]);
        } catch (AgentUpdateException $error) {
            return $this->respond(['success' => false, 'error' => $error->getMessage()], $error->status);
        } catch (Throwable $error) {
            error_log('ANPN agent update failed: ' . $error->getMessage());
            return $this->respond(['success' => false, 'error' => $error->getMessage()], 500);
        }
    }

    private function respond(array $payload, int $status): string
    {
        http_response_code($status);
        return (string)json_encode($payload);
    }
}
