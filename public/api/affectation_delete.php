<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
requireWriteAccess();
requirePermission('agents.edit');

$controller = new \ANPN\Controllers\AffectationApiController(
    static function (): \ANPN\Models\AffectationModel {
        return new \ANPN\Models\AffectationModel(getPDO());
    }
);
echo $controller->delete($_POST, $_SERVER['REQUEST_METHOD'] ?? '');
