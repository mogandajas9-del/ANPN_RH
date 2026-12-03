<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('agents');
requireWriteAccess();

echo (new \ANPN\Controllers\AgentStatusApiController(
    static function (): \ANPN\Models\AgentModel {
        return new \ANPN\Models\AgentModel(getPDO());
    }
))->update($_POST, $_SERVER['REQUEST_METHOD'] ?? '');
