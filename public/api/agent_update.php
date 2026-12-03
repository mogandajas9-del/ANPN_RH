<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../app/bootstrap.php';

requirePermission('agents.edit');

echo (new \ANPN\Controllers\AgentUpdateApiController(
    static function (): \ANPN\Models\AgentUpdateModel {
        return new \ANPN\Models\AgentUpdateModel(
            getPDO(),
            __DIR__ . '/../uploads/agents'
        );
    }
))->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $_POST, $_FILES);
