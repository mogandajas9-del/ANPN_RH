<?php
/** Endpoint JSON de recherche et filtrage des agents, avec pagination optionnelle. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';
header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('agents');

$pdo = getPDO();

$q          = trim($_GET['q'] ?? '');
$poste      = trim($_GET['poste'] ?? '');
$affectation = trim($_GET['affectation'] ?? '');
$contrat    = trim($_GET['contrat'] ?? '');
$statut     = trim($_GET['statut'] ?? '');
$page       = max(1, (int)($_GET['page'] ?? 1));
$requestedPerPage = strtolower(trim((string)($_GET['per_page'] ?? '15')));
$allResults = $requestedPerPage === 'all';
$perPage    = $allResults ? null : min(100, max(5, (int)$requestedPerPage));

$where  = [];
$params = [];
$formationStatusSql = databaseTableExists($pdo, 'formations')
    ? "(SELECT 'Formation' FROM formations f
         WHERE f.id_agent = a.id_agent
           AND f.date_debut <= CURDATE()
           AND (f.date_fin IS NULL OR f.date_fin >= CURDATE())
         LIMIT 1)"
    : 'NULL';
$computedStatusSql = "COALESCE(
        (SELECT aa.libelle_statut
         FROM agents_actuels aa
         WHERE aa.id_agent = a.id_agent
             AND aa.date_debut <= CURDATE()
             AND (aa.date_fin IS NULL OR aa.date_fin >= CURDATE())
             AND aa.libelle_statut IN ('Congé', 'Conge', 'Permission')
         ORDER BY aa.date_debut DESC LIMIT 1),
        $formationStatusSql,
        (SELECT 'Actif'
         FROM agents_actuels aa
         WHERE aa.id_agent = a.id_agent
             AND aa.id_contrat IS NOT NULL
             AND aa.date_debut <= CURDATE()
             AND (aa.date_fin IS NULL OR aa.date_fin >= CURDATE())
         ORDER BY aa.date_debut DESC LIMIT 1),
        'Inactif'
)";

if ($q !== '') {
    $where[] = 'CONCAT_WS(\' \', CONCAT(\'ANPN\', LPAD(a.id_agent,3,\'0\')), a.nom, a.prenom, a.telephone, a.email) LIKE :q';
    $params[':q'] = '%' . $q . '%';
}
if ($poste !== '') {
    $where[] = 'p_poste.intitule = :poste';
    $params[':poste'] = $poste;
}
if ($affectation !== '') {
    $where[] = 'aff.nom = :affectation';
    $params[':affectation'] = $affectation;
}
if ($contrat !== '') {
    $where[] = "(SELECT aa.libelle_type_contrat FROM agents_actuels aa WHERE aa.id_agent = a.id_agent AND aa.id_contrat IS NOT NULL AND aa.date_debut <= CURDATE() AND (aa.date_fin IS NULL OR aa.date_fin >= CURDATE()) ORDER BY aa.date_debut DESC LIMIT 1) = :contrat";
    $params[':contrat'] = $contrat;
}
if ($statut !== '') {
    $where[] = $computedStatusSql . ' = :statut';
    $params[':statut'] = $statut;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

try {
    // Total
    $countStmt = $pdo->prepare(
        "        SELECT COUNT(*) AS total
        FROM agents a
        LEFT JOIN agents_actuels aa ON aa.id_agent = a.id_agent
         LEFT JOIN postes p_poste ON p_poste.id_poste = aa.id_poste
         LEFT JOIN lieux_affectation aff ON aff.id_lieu = aa.id_affectation
         $whereSql"
    );
    $countStmt->execute($params);
    $total = (int)$countStmt->fetch()['total'];
    $totalPages = $allResults ? 1 : max(1, (int)ceil($total / $perPage));
    $page = $allResults ? 1 : min($page, $totalPages);
    $offset = $allResults ? 0 : ($page - 1) * $perPage;

    $sql = "SELECT a.id_agent, a.nom, a.prenom, a.date_naissance AS date_naiss, a.sexe, a.telephone, a.email,
                                     $computedStatusSql AS statut,
                   aa.libelle_poste AS poste_actuel,
                   aa.lieu_affectation AS affectation_actuelle
            FROM agents a
            LEFT JOIN agents_actuels aa ON aa.id_agent = a.id_agent
            LEFT JOIN postes p_poste ON p_poste.id_poste = aa.id_poste
            LEFT JOIN lieux_affectation aff ON aff.id_lieu = aa.id_affectation
            $whereSql
            ORDER BY a.id_agent ASC";
    if (!$allResults) {
        $sql .= ' LIMIT :limit OFFSET :offset';
    }
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    if (!$allResults) {
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    }
    $stmt->execute();
    $rows = $stmt->fetchAll();

    $data = array_map(function ($r) {
        return [
            'id'           => (int)$r['id_agent'],
            'matricule'    => 'ANPN' . str_pad($r['id_agent'], 3, '0', STR_PAD_LEFT),
            'nom_complet'  => $r['nom'] . ' ' . $r['prenom'],
            'poste'        => $r['poste_actuel'] ?: '—',
            'affectation'  => $r['affectation_actuelle'] ?: '—',
            'date_naiss'   => $r['date_naiss'] ? date('d/m/Y', strtotime($r['date_naiss'])) : '—',
            'sexe'         => $r['sexe'] ?: '—',
            'contact'      => $r['telephone'] ?: ($r['email'] ?: '—'),
            'statut'       => $r['statut'] ?: 'Actif',
        ];
    }, $rows);

    echo json_encode([
        'success'    => true,
        'data'       => $data,
        'total'      => $total,
        'page'       => $page,
        'per_page'   => $allResults ? $total : $perPage,
        'total_pages' => $totalPages,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
