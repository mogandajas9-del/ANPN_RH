<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('agents');

echo (new \ANPN\Controllers\AgentsListApiController(
    static function (): \ANPN\Models\AgentSearchModel {
        return new \ANPN\Models\AgentSearchModel(getPDO());
    }
))->list($_GET);
