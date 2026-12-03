<?php
/** Calcule les alertes affichées dans le dossier d’un agent. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('agents');

$pdo = getPDO();
$idAgent = (int)($_GET['id'] ?? 0);
if (!$idAgent) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Agent non spécifié']);
    exit;
}

$alertes = [];
$stmt = $pdo->prepare("SELECT a.telephone, a.email, COALESCE(aa.libelle_statut, 'Inactif') AS statut
    FROM agents a LEFT JOIN agents_actuels aa ON aa.id_agent = a.id_agent
    WHERE a.id_agent = :id");
$stmt->execute([':id' => $idAgent]);
$agent = $stmt->fetch();
if (!$agent) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Agent introuvable']);
    exit;
}

if (empty($agent['telephone']) && empty($agent['email'])) {
    $alertes[] = ['ok' => false, 'text' => 'Coordonnées incomplètes (téléphone et email manquants)'];
}
if (in_array($agent['statut'], ['Congé', 'Conge', 'Permission'], true)) {
    $alertes[] = ['ok' => false, 'text' => 'Agent actuellement en ' . strtolower($agent['statut'])];
}
$stmt = $pdo->prepare("SELECT aa.libelle_statut AS type_conge, aa.date_debut, aa.date_fin
    FROM agents_actuels aa
    WHERE aa.id_agent = :id AND UPPER(aa.libelle_statut) IN ('CONGÉ', 'CONGE', 'PERMISSION')
    ORDER BY aa.date_debut DESC");
$stmt->execute([':id' => $idAgent]);
$conges = $stmt->fetchAll();
foreach ($conges as $c) {
    if (empty($c['date_fin']) || $c['date_fin'] >= date('Y-m-d')) {
        $alertes[] = ['ok' => false, 'text' => $c['type_conge'] . ' en cours'];
    }
}
$contractStmt = $pdo->prepare(
    'SELECT aa.date_debut, aa.date_fin, aa.libelle_type_contrat
     FROM agents_actuels aa
     WHERE aa.id_agent = :id
       AND aa.date_fin IS NOT NULL
       AND aa.date_fin >= CURDATE()
       AND aa.date_debut <= CURDATE()
     ORDER BY aa.date_fin ASC
     LIMIT 1'
);
$contractStmt->execute([':id' => $idAgent]);
$contract = $contractStmt->fetch();
if ($contract && $contract['date_fin'] <= date('Y-m-d', strtotime('+21 days'))) {
    $contractLabel = $contract['libelle_type_contrat'] ? ' (' . $contract['libelle_type_contrat'] . ')' : '';
    $alertes[] = ['ok' => false, 'text' => 'Contrat en cours' . $contractLabel . ' arrive à terme le ' . date('d/m/Y', strtotime($contract['date_fin']))];
}
if (!$alertes) {
    $alertes[] = ['ok' => true, 'text' => 'Aucune alerte pour cet agent'];
}

$firstAlert = $alertes[0];
$html = '<div class="alert-item ' . ($firstAlert['ok'] ? 'ok' : '') . '">';
$html .= '<i class="bi ' . ($firstAlert['ok'] ? 'bi-check-circle' : 'bi-exclamation-triangle-fill') . '"></i> ' . htmlspecialchars($firstAlert['text']);
$html .= '</div>';
if (count($alertes) > 1) {
    $html .= '<button type="button" class="alert-more-toggle">+ ' . (count($alertes) - 1) . ' autre(s) alerte(s) gérée(s)</button>';
    $html .= '<div class="alert-more-list">';
    for ($i = 1; $i < count($alertes); $i++) {
        $item = $alertes[$i];
        $html .= '<div class="alert-item ' . ($item['ok'] ? 'ok' : '') . '"><i class="bi ' . ($item['ok'] ? 'bi-check-circle' : 'bi-exclamation-triangle-fill') . '"></i> ' . htmlspecialchars($item['text']) . '</div>';
    }
    $html .= '</div>';
}

echo json_encode(['success' => true, 'html' => $html]);
