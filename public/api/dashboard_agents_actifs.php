<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('dashboard');

echo (new \ANPN\Controllers\DashboardApiController(
    static function (): \ANPN\Models\DashboardModel {
        return new \ANPN\Models\DashboardModel(getPDO());
    }
))->activeAgents($_GET);
