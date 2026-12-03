<?php
/** Actualise l’activité utilisateur pour la session et son statut dans l’audit. */
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée.']);
    exit;
}

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/audit.php';
requireLogin();

try {
    logAction('auth.activity', 'user', (int)$_SESSION['user_id'], 'Activité de session');
    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    error_log('ANPN session activity: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Impossible d’actualiser la session.']);
}
