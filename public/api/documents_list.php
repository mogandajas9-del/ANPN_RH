<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('documents');

echo (new \ANPN\Controllers\DocumentsApiController(
    static function (): \ANPN\Models\DocumentModel {
        return new \ANPN\Models\DocumentModel(getPDO());
    }
))->list($_GET);
