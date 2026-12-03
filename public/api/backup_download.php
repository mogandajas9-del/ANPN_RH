<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../app/bootstrap.php';

requireRole('Administrateur');
(new \ANPN\Controllers\BackupController(
    static function (): \ANPN\Models\BackupModel {
        return new \ANPN\Models\BackupModel(getPDO());
    }
))->download();
