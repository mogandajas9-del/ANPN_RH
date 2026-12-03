<?php
/** Fournit les indicateurs d’agents actifs affichés sur le tableau de bord. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';
header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('dashboard');

$debut = trim($_GET['date_debut'] ?? '');
$fin = trim($_GET['date_fin'] ?? '');
$idContrat = (int)($_GET['id_contrat'] ?? 0);

// Vérifie qu’une date est bien au format attendu pour les filtres de calcul d’agents actifs.
function validDate(string $date): bool
{
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

// Calcule le nombre d’agents actifs sur une période donnée, avec éventuel filtre sur le type de contrat.

if (!validDate($debut) || !validDate($fin)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Les dates de début et de fin sont obligatoires et doivent être valides.']);
    exit;
}

if ($debut > $fin) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'La date de début doit être antérieure ou égale à la date de fin.']);
    exit;
}

if ($idContrat < 0) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Type de contrat invalide.']);
    exit;
}

try {
    $pdo = getPDO();
    $contractCondition = '';
    $params = [':date_debut' => $debut, ':date_fin' => $fin];
    if ($idContrat > 0) {
        $contractCondition = ' AND aa.id_contrat = :id_contrat';
        $params[':id_contrat'] = $idContrat;
    }
    $stmt = $pdo->prepare(
        'SELECT COUNT(DISTINCT aa.id_agent)
         FROM agents_actuels aa
         WHERE aa.id_contrat IS NOT NULL
           AND aa.date_debut IS NOT NULL
           AND aa.date_debut <= :date_fin
           AND (aa.date_fin IS NULL OR aa.date_fin >= :date_debut)' . $contractCondition
    );
    $stmt->execute($params);

    echo json_encode([
        'success' => true,
        'date_debut' => $debut,
        'date_fin' => $fin,
        'id_contrat' => $idContrat ?: null,
        'agents_actifs' => (int)$stmt->fetchColumn(),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
