<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('agents');

echo (new \ANPN\Controllers\AgentAlertsApiController(
    static function (): \ANPN\Models\AgentModel {
        return new \ANPN\Models\AgentModel(getPDO());
    }
))->show($_GET);
