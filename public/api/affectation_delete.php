<?php
/** Supprime un site d’affectation après vérification de ses dépendances métier. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/audit.php';

header('Content-Type: application/json; charset=utf-8');
requireWriteAccess();
requirePermission('agents.edit');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée']);
    exit;
}

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Site non spécifié.']);
    exit;
}

try {
    $pdo = getPDO();
    $siteStmt = $pdo->prepare('SELECT nom FROM lieux_affectation WHERE id_lieu = :id LIMIT 1');
    $siteStmt->execute([':id' => $id]);
    $siteName = $siteStmt->fetchColumn();
    if ($siteName === false) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Site introuvable.']);
        exit;
    }

    $usageStmt = $pdo->prepare('SELECT COUNT(*) FROM periodes_agent WHERE id_lieu = :id');
    $usageStmt->execute([':id' => $id]);
    if ((int)$usageStmt->fetchColumn() > 0) {
        http_response_code(409);
        echo json_encode(['success' => false, 'error' => 'Ce site est utilisé par une ou plusieurs périodes et ne peut pas être supprimé.']);
        exit;
    }

    $deleteStmt = $pdo->prepare('DELETE FROM lieux_affectation WHERE id_lieu = :id');
    $deleteStmt->execute([':id' => $id]);
    logAction('affectation.delete', 'affectation', $id, 'Suppression du site : ' . $siteName);

    echo json_encode(['success' => true, 'id' => $id]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Impossible de supprimer le site : ' . $e->getMessage()]);
}
