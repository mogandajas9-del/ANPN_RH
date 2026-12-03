<?php

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../app/bootstrap.php';

requireLogin();

echo (new \ANPN\Controllers\SyncRevisionController(
    static function (): \ANPN\Models\SystemModel {
        return new \ANPN\Models\SystemModel(getPDO());
    }
))->show();
