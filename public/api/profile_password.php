<?php

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../app/bootstrap.php';

echo (new \ANPN\Controllers\ProfilePasswordController(
    static function (): \ANPN\Models\AuthModel {
        return new \ANPN\Models\AuthModel(getPDO());
    }
))->update(
    $_SERVER['REQUEST_METHOD'] ?? '',
    $_POST,
    (int)($_SESSION['user_id'] ?? 0)
);
