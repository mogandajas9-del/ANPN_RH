<?php

require_once __DIR__ . '/../../config/database.php';
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit;
}

$pdo = getPDO();
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../app/bootstrap.php';

echo (new \ANPN\Controllers\AgentRecordsApiController(
    new \ANPN\Models\AgentRecordsModel($pdo)
))->handle($_POST, $_FILES);
