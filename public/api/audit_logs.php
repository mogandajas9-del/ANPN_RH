<?php
/** Fournit les sessions et actions d’audit aux écrans réservés aux administrateurs. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/audit.php';
requireRole('Administrateur');
header('Content-Type: application/json; charset=utf-8');

$pdo = getPDO();
ensureAuditTableExists($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['view'] ?? '') === 'sessions') {
    try {
        $sessionKey = trim((string)($_GET['session'] ?? ''));
        if ($sessionKey !== '') {
            echo json_encode(['success' => true, 'session' => $sessionKey, 'data' => getAuditSessionActions($pdo, $sessionKey)]);
            exit;
        }

        echo json_encode(['success' => true, 'data' => getAuditSessionSummaries($pdo)]);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));
    if ($action === 'delete_ended_sessions') {
        $submittedKeys = $_POST['session_keys'] ?? [];
        if (!is_array($submittedKeys)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'La sélection des sessions est invalide.']);
            exit;
        }

        $sessionKeys = [];
        foreach ($submittedKeys as $sessionKey) {
            if (!is_string($sessionKey) && !is_int($sessionKey)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Une clé de session est invalide.']);
                exit;
            }
            $sessionKey = strtolower(trim((string)$sessionKey));
            if (preg_match('/^[a-f0-9]{64}$/', $sessionKey) !== 1) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Une clé de session est invalide.']);
                exit;
            }
            $sessionKeys[$sessionKey] = $sessionKey;
        }
        $sessionKeys = array_values($sessionKeys);
        if ($sessionKeys === []) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Sélectionnez au moins une session terminée.']);
            exit;
        }
        if (count($sessionKeys) > 1000) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'La sélection est trop importante.']);
            exit;
        }

        try {
            $selectedPlaceholders = implode(',', array_fill(0, count($sessionKeys), '?'));
            $activePlaceholders = implode(',', array_fill(0, count($sessionKeys), '?'));
            $stmt = $pdo->prepare(
                'DELETE FROM journal_audit
                 WHERE cle_session IN (' . $selectedPlaceholders . ')
                   AND cle_session NOT IN (
                       SELECT active_sessions.cle_session
                       FROM (
                           SELECT cle_session
                           FROM journal_audit
                           WHERE cle_session IN (' . $activePlaceholders . ')
                           GROUP BY cle_session
                           HAVING MAX(CASE WHEN action = \'auth.logout\' THEN cree_le END) IS NULL
                              AND MAX(cree_le) >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
                       ) AS active_sessions
                   )'
            );
            $stmt->execute(array_merge($sessionKeys, $sessionKeys));
            if ($stmt->rowCount() === 0) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'Aucune session terminée n’a été supprimée. Les sessions actives sont conservées.']);
                exit;
            }

            echo json_encode([
                'success' => true,
                'deleted_events' => $stmt->rowCount(),
                'message' => 'Les sessions terminées sélectionnées ont été supprimées. Les sessions actives sont conservées.',
            ]);
            exit;
        } catch (PDOException $e) {
            error_log('ANPN audit session deletion failed: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Impossible de supprimer les sessions sélectionnées.']);
            exit;
        }
    }

    if ($action === 'clear') {
        try {
            $pdo->prepare('DELETE FROM journal_audit')->execute();
            echo json_encode(['success' => true, 'message' => 'Journal d’audit vidé.']);
            exit;
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Identifiant invalide.']);
            exit;
        }

        try {
            $stmt = $pdo->prepare('DELETE FROM journal_audit WHERE id_evenement = :id');
            $stmt->execute([':id' => $id]);
            echo json_encode(['success' => true, 'deleted' => $stmt->rowCount() > 0]);
            exit;
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }

    if ($action === 'delete_selected') {
        $ids = $_POST['ids'] ?? [];
        if (!is_array($ids)) {
            $ids = [$ids];
        }
        $ids = array_values(array_filter(array_map('intval', $ids), static fn ($value) => $value > 0));
        if ($ids === []) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Aucune ligne sélectionnée.']);
            exit;
        }

        try {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare('DELETE FROM journal_audit WHERE id_evenement IN (' . $placeholders . ')');
            $stmt->execute($ids);
            echo json_encode(['success' => true, 'deleted' => $stmt->rowCount()]);
            exit;
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Action invalide.']);
    exit;
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = min(100, max(10, (int)($_GET['per_page'] ?? 25)));
$filters = [
    'action' => trim($_GET['action'] ?? ''),
    'target_type' => trim($_GET['target_type'] ?? ''),
    'user_email' => trim($_GET['user_email'] ?? ''),
    'q' => trim($_GET['q'] ?? ''),
];
$where = ["action <> 'auth.activity'"];
$params = [];

if ($filters['action'] !== '') {
    $where[] = 'action = :action';
    $params[':action'] = $filters['action'];
}
if ($filters['target_type'] !== '') {
    $where[] = 'type_cible = :target_type';
    $params[':target_type'] = $filters['target_type'];
}
if ($filters['user_email'] !== '') {
    $where[] = 'email_utilisateur LIKE :user_email';
    $params[':user_email'] = '%' . $filters['user_email'] . '%';
}
if ($filters['q'] !== '') {
    $where[] = '(details LIKE :q OR action LIKE :q OR type_cible LIKE :q OR email_utilisateur LIKE :q)';
    $params[':q'] = '%' . $filters['q'] . '%';
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

try {
    $countStmt = $pdo->prepare('SELECT COUNT(*) AS total FROM journal_audit ' . $whereSql);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        'SELECT id_evenement AS id, cree_le AS created_at, id_utilisateur AS user_id, email_utilisateur AS user_email, action, type_cible AS target_type, id_cible AS target_id, details, adresse_ip AS ip_address
         FROM journal_audit ' . $whereSql . ' ORDER BY cree_le DESC LIMIT :limit OFFSET :offset'
    );
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'data' => $rows,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => $totalPages,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
