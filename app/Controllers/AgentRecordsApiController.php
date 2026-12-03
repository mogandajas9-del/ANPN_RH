<?php

namespace ANPN\Controllers;

use ANPN\Models\AgentRecordsModel;
use Throwable;

final class AgentRecordsApiController
{
    public function __construct(private AgentRecordsModel $model)
    {
    }

    public function handle(array $post, array $files): string
    {
        $action = $post['action'] ?? '';
        if ($action === 'delete') {
            \requirePermission('agents.delete');
        } else {
            \requirePermission('agents.edit');
        }

        $agentId = (int)($post['id_agent'] ?? 0);
        if (!$agentId) {
            http_response_code(400);
            return (string)json_encode(['success' => false, 'error' => 'Agent non spécifié']);
        }

        try {
            $this->model->process((string)$action, $agentId, $post, $files);
            return (string)json_encode(['success' => true]);
        } catch (Throwable $error) {
            http_response_code(422);
            return (string)json_encode(['success' => false, 'error' => $error->getMessage()]);
        }
    }
}
