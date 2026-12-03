<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../app/bootstrap.php';

requirePermission('contracts.create');
header('Content-Type: application/json; charset=utf-8');

echo (new \ANPN\Controllers\ContractApiController(
    static function (): \ANPN\Models\ContractModel {
        return new \ANPN\Models\ContractModel(getPDO());
    }
))->createType($_POST, $_SERVER['REQUEST_METHOD'] ?? '');
