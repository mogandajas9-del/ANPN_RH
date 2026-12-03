<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../app/bootstrap.php';

requirePermission('agents.create');
header('Content-Type: application/json; charset=utf-8');

echo (new \ANPN\Controllers\AgentCreationApiController(
    static function (): \ANPN\Models\AgentCreationModel {
        return new \ANPN\Models\AgentCreationModel(getPDO());
    }
))->create($_POST, $_FILES, $_SERVER['REQUEST_METHOD'] ?? '');
