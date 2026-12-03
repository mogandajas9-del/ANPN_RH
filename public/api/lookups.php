<?php
/** Fournit les listes de référence utilisées par les formulaires et filtres. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../app/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
requireLogin();

echo (new \ANPN\Controllers\LookupController(
    new \ANPN\Models\LookupModel(getPDO())
))->index($_GET);
