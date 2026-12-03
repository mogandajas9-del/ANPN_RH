<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../app/bootstrap.php';

requirePermission('agents.delete');
header('Content-Type: application/json; charset=utf-8');

echo (new \ANPN\Controllers\AgentDeletionApiController(
    static function (): \ANPN\Models\AgentDeletionModel {
        return new \ANPN\Models\AgentDeletionModel(getPDO());
    }
))->delete($_POST, $_SERVER['REQUEST_METHOD'] ?? '');
