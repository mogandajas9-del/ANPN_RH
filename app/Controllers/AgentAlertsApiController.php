<?php

namespace ANPN\Controllers;

use ANPN\Core\View;
use Closure;

final class AgentAlertsApiController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function show(array $query): string
    {
        $agentId = (int)($query['id'] ?? 0);
        if (!$agentId) {
            return $this->respond(['success' => false, 'error' => 'Agent non spécifié'], 400);
        }

        $alerts = ($this->modelFactory)()->alerts($agentId);
        if ($alerts === null) {
            return $this->respond(['success' => false, 'error' => 'Agent introuvable'], 404);
        }

        return $this->respond([
            'success' => true,
            'html' => View::render('partials/agent_alerts', ['alerts' => $alerts]),
        ]);
    }

    private function respond(array $payload, int $status = 200): string
    {
        http_response_code($status);
        return (string)json_encode($payload);
    }
}
