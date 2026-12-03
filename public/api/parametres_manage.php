<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../app/bootstrap.php';

echo (new \ANPN\Controllers\SettingsApiController(
    static function (): \ANPN\Models\SettingsApiModel {
        return new \ANPN\Models\SettingsApiModel(getPDO());
    }
))->handle($_REQUEST);
