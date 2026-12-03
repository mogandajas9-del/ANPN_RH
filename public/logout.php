<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../app/bootstrap.php';

echo (new \ANPN\Controllers\LogoutController(
    static function (): \ANPN\Models\SessionActivityModel {
        return new \ANPN\Models\SessionActivityModel();
    }
))->logout($_GET, $_SESSION ?? []);
