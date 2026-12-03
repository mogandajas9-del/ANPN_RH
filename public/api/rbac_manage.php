<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../app/bootstrap.php';

echo (new \ANPN\Controllers\RbacApiController(
    static function (): \ANPN\Models\RbacModel {
        return new \ANPN\Models\RbacModel(getPDO());
    }
))->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $_GET, $_POST);
