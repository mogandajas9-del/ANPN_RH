<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../app/bootstrap.php';

requirePermission('agents.create');
header('Content-Type: application/json; charset=utf-8');

echo (new \ANPN\Controllers\AgentImportApiController(
    static function (): \ANPN\Models\AgentImportModel {
        return new \ANPN\Models\AgentImportModel(getPDO());
    }
))->import($_FILES, $_SERVER['REQUEST_METHOD'] ?? '');
