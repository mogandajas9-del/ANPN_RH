<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../app/bootstrap.php';

echo (new \ANPN\Controllers\AuthController(
    static function (): \ANPN\Models\AuthModel {
        return new \ANPN\Models\AuthModel(getPDO());
    }
))->login($_SERVER['REQUEST_METHOD'] ?? 'GET', $_POST, $_GET);
