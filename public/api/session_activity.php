<?php

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../app/bootstrap.php';

echo (new \ANPN\Controllers\SessionActivityController(
    static function (): \ANPN\Models\SessionActivityModel {
        return new \ANPN\Models\SessionActivityModel();
    }
))->update($_SERVER['REQUEST_METHOD'] ?? '', $_SESSION ?? []);
