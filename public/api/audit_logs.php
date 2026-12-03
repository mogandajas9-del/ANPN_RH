<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../app/bootstrap.php';

echo (new \ANPN\Controllers\AuditApiController(
    static function (): \ANPN\Models\AuditModel {
        return new \ANPN\Models\AuditModel(getPDO());
    }
))->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $_GET, $_POST);
