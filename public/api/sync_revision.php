<?php
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

try {
    $revision = getPDO()->query(
        'SELECT revision FROM revision_systeme WHERE id_revision = 1'
    )->fetchColumn();

    if ($revision === false) {
        throw new RuntimeException('La révision de synchronisation est absente.');
    }

    echo json_encode(['success' => true, 'revision' => (int)$revision]);
} catch (PDOException | RuntimeException $e) {
    error_log('ANPN sync_revision: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'État de synchronisation indisponible.']);
}
