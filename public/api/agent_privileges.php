<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('agents');

echo (new \ANPN\Controllers\AgentPrivilegesController(
    static function (): \ANPN\Models\AgentPrivilegesModel {
        return new \ANPN\Models\AgentPrivilegesModel(getPDO());
    }
))->handle($_REQUEST, $_POST, $_SERVER['REQUEST_METHOD'] ?? '');
