<?php
/** Crée un type de contrat depuis le formulaire rapide de la gestion des agents. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
requirePermission('contracts.create');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée']);
    exit;
}

$libelle = trim($_POST['libelle_type_contrat'] ?? '');
$idPoste = (int)($_POST['id_poste'] ?? 0) ?: null;
$idService = (int)($_POST['id_service'] ?? 0) ?: null;
if ($libelle === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Le libellé du contrat est requis']);
    exit;
}

$pdo = getPDO();
if ($idPoste !== null) {
    $check = $pdo->prepare('SELECT COUNT(*) FROM postes WHERE id_poste = :id');
    $check->execute([':id' => $idPoste]);
    if ((int)$check->fetchColumn() === 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Le poste sélectionné est invalide']);
        exit;
    }
}
if ($idService !== null) {
    $check = $pdo->prepare("SELECT COUNT(*) FROM structures WHERE id_structure = :id AND type = 'service'");
    $check->execute([':id' => $idService]);
    if ((int)$check->fetchColumn() === 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Le service sélectionné est invalide']);
        exit;
    }
}

try {
    $stmt = $pdo->prepare('INSERT INTO types_contrat (libelle, id_poste, id_service) VALUES (:libelle, :id_poste, :id_service)');
    $stmt->execute([':libelle' => $libelle, ':id_poste' => $idPoste, ':id_service' => $idService]);
    echo json_encode([
        'success' => true,
        'id' => (int)$pdo->lastInsertId(),
        'id_contrat' => (int)$pdo->lastInsertId(),
        'libelle' => $libelle,
        'libelle_type_contrat' => $libelle,
        'id_poste' => $idPoste,
        'id_service' => $idService,
    ]);
} catch (Throwable $e) {
    if (isset($e->errorInfo[1]) && $e->errorInfo[1] === 1062) {
        http_response_code(409);
        echo json_encode(['success' => false, 'error' => 'Ce type de contrat existe déjà']);
        exit;
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Impossible d’enregistrer le contrat : ' . $e->getMessage()]);
}
