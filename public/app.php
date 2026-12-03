<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../app/bootstrap.php';

echo (new \ANPN\Controllers\AppController(
    new \ANPN\Models\SystemModel(getPDO())
))->handle();
