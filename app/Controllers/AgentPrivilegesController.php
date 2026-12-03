<?php

namespace ANPN\Controllers;

use Closure;
use RuntimeException;
use Throwable;

final class AgentPrivilegesController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function handle(array $request, array $post, string $method): string
    {
        $agentId = (int)($request['id_agent'] ?? 0);
        if (!$agentId) {
            return $this->respond(['success' => false, 'error' => 'Agent non spécifié'], 400);
        }
        if ($method !== 'GET') {
            \requireWriteAccess();
        }

        try {
            $model = ($this->modelFactory)();
            $model->assertTablesInstalled();
            if ($method === 'GET') {
                return $this->respond(['success' => true] + $model->assignedTo($agentId));
            }

            $action = (string)($post['action'] ?? '');
            if ($action === 'create') {
                $label = trim((string)($post['libelle_avantage'] ?? ''));
                if (!$label) {
                    throw new RuntimeException('Le nom du privilège est obligatoire.');
                }
                $model->create($agentId, $label);
                return $this->respond(['success' => true]);
            }

            $privilegeId = (int)($post['id_avantage'] ?? 0);
            if (!$privilegeId) {
                throw new RuntimeException('Privilège invalide.');
            }
            $model->change($agentId, $privilegeId, $action);
            return $this->respond(['success' => true]);
        } catch (Throwable $error) {
            return $this->respond(['success' => false, 'error' => $error->getMessage()], 422);
        }
    }

    private function respond(array $payload, int $status = 200): string
    {
        http_response_code($status);
        return (string)json_encode($payload);
    }
}
