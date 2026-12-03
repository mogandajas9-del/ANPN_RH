<?php
/** Recherche paginée des documents accessibles dans la GED. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('documents');

$pdo = getPDO();
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = min(100, max(10, (int)($_GET['per_page'] ?? 25)));
$filters = [
    'agent' => trim($_GET['agent'] ?? ''),
    'type_id' => trim($_GET['type_id'] ?? ''),
    'type' => trim($_GET['type'] ?? ''),
    'q' => trim($_GET['q'] ?? ''),
];
$where = [];
$params = [];

if ($filters['agent'] !== '') {
    $where[] = '(a.nom LIKE :agent_nom OR a.prenom LIKE :agent_prenom OR a.email LIKE :agent_email)';
    $params[':agent_nom'] = '%' . $filters['agent'] . '%';
    $params[':agent_prenom'] = '%' . $filters['agent'] . '%';
    $params[':agent_email'] = '%' . $filters['agent'] . '%';
}
if ($filters['type_id'] !== '') {
    $where[] = 'd.id_type_document = :type_id';
    $params[':type_id'] = (int)$filters['type_id'];
} elseif ($filters['type'] !== '') {
    $where[] = 'd.type_doc LIKE :type';
    $params[':type'] = '%' . $filters['type'] . '%';
}
if ($filters['q'] !== '') {
    $where[] = '(d.nom_doc LIKE :q_nom OR d.adresse_url LIKE :q_url OR a.nom LIKE :q_nom_agent OR a.prenom LIKE :q_prenom_agent)';
    $params[':q_nom'] = '%' . $filters['q'] . '%';
    $params[':q_url'] = '%' . $filters['q'] . '%';
    $params[':q_nom_agent'] = '%' . $filters['q'] . '%';
    $params[':q_prenom_agent'] = '%' . $filters['q'] . '%';
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

try {
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM documents_agent d INNER JOIN agents a ON a.id_agent = d.id_agent ' . $whereSql);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        'SELECT d.id_document AS id, d.nom_doc, COALESCE(dt.libelle, d.type_doc) AS type_doc, d.adresse_url AS url, d.ajoute_le AS date_ajout, a.id_agent, a.nom, a.prenom, a.email
         FROM documents_agent d
         INNER JOIN agents a ON a.id_agent = d.id_agent
         LEFT JOIN types_document dt ON dt.id_type_document = d.id_type_document
         ' . $whereSql . '
         ORDER BY d.ajoute_le DESC
         LIMIT :limit OFFSET :offset'
    );
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'data' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'total_pages' => $totalPages]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
