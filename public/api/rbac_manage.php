<?php
/** Administre les rôles et leurs permissions. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');

// Only administrators can manage RBAC
requireRole('Administrateur');
$pdo = getPDO();
try {
    ensureRbacTables($pdo);
} catch (PDOException $e) {
    error_log('ANPN role management unavailable: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'Le module des permissions n’est pas installé dans la base de données.']);
    exit;
}

function validateRolePermissionIds(PDO $pdo, array $permissionIds): array
{
    $ids = [];
    foreach ($permissionIds as $permissionId) {
        $validatedId = filter_var($permissionId, FILTER_VALIDATE_INT);
        if ($validatedId === false || $validatedId < 1) {
            throw new Exception('Liste des accès invalide.');
        }
        $ids[] = $validatedId;
    }
    $ids = array_values(array_unique($ids));
    if (!$ids) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id_permission, nom_permission FROM permissions WHERE id_permission IN ($placeholders)");
    $stmt->execute($ids);
    $permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (count($permissions) !== count($ids)) {
        throw new Exception('Une permission sélectionnée est invalide.');
    }

    $hasSpaceView = false;
    $hasOtherPermission = false;
    foreach ($permissions as $permission) {
        if (preg_match('/^spaces\.[a-z_]+\.view$/D', $permission['nom_permission']) === 1) {
            $hasSpaceView = true;
        } else {
            $hasOtherPermission = true;
        }
    }
    if ($hasSpaceView && $hasOtherPermission) {
        throw new Exception('Les espaces en lecture seule ne peuvent pas être combinés avec des droits d’action.');
    }

    return $ids;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $roles = $pdo->query('SELECT id_role AS id, nom AS libelle, description FROM roles ORDER BY nom')->fetchAll(PDO::FETCH_ASSOC);
    $perms = $pdo->query('SELECT id_permission AS id, nom_permission AS libelle, description FROM permissions ORDER BY nom_permission')->fetchAll(PDO::FETCH_ASSOC);
    $rp = $pdo->query('SELECT id_role, id_permission FROM roles_permissions')->fetchAll(PDO::FETCH_ASSOC);
    $map = [];
    foreach ($rp as $r) {
        $map[$r['id_role']][] = (int)$r['id_permission'];
    }
    echo json_encode(['success'=>true,'roles'=>$roles,'permissions'=>$perms,'role_permissions'=>$map]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['success'=>false,'error'=>'Méthode non autorisée']); exit; }
$action = $_POST['action'] ?? '';
try {
    if ($action === 'create_role') {
        $nom = trim($_POST['nom'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $permissions = $_POST['permissions'] ?? [];
        if (is_string($permissions) && $permissions !== '') {
            $decoded = json_decode($permissions, true);
            if (is_array($decoded)) {
                $permissions = $decoded;
            } else {
                $permissions = array_values(array_filter(array_map('trim', explode(',', $permissions))));
            }
        }
        if (!is_array($permissions)) {
            $permissions = [];
        }
        if ($nom === '') throw new Exception('Nom de rôle requis');
        $permissions = validateRolePermissionIds($pdo, $permissions);

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO roles (nom, description) VALUES (:nom, :desc)');
        $stmt->execute([':nom'=>$nom,':desc'=>$desc]);
        $roleId = (int)$pdo->lastInsertId();

        $permInsert = $pdo->prepare('INSERT INTO roles_permissions (id_role, id_permission) VALUES (:role_id, :permission_id)');
        foreach ($permissions as $permissionId) {
            $permissionId = (int)$permissionId;
            if ($permissionId <= 0) {
                continue;
            }
            $permInsert->execute([':role_id' => $roleId, ':permission_id' => $permissionId]);
        }
        $pdo->commit();

        echo json_encode(['success'=>true,'id'=>$roleId,'nom'=>$nom]);
        exit;
    }
    if ($action === 'update_role') {
        $id = (int)($_POST['id']??0); $nom = trim($_POST['nom'] ?? ''); $desc = trim($_POST['description'] ?? '');
        if (!$id || $nom === '') throw new Exception('Données invalides');
        $stmt = $pdo->prepare('UPDATE roles SET nom=:nom, description=:desc WHERE id_role=:id');
        $stmt->execute([':nom'=>$nom,':desc'=>$desc,':id'=>$id]);
        echo json_encode(['success'=>true]); exit;
    }
    if ($action === 'delete_role') {
        $id = (int)($_POST['id']??0); if (!$id) throw new Exception('Rôle invalide');
        $pdo->prepare('DELETE FROM roles WHERE id_role=?')->execute([$id]);
        echo json_encode(['success'=>true]); exit;
    }
    if ($action === 'create_permission') {
        $nom = trim($_POST['nom'] ?? ''); $desc = trim($_POST['description'] ?? '');
        if ($nom === '') throw new Exception('Nom de permission requis');
        $stmt = $pdo->prepare('INSERT INTO permissions (nom_permission, description) VALUES (:nom, :desc)');
        $stmt->execute([':nom'=>$nom,':desc'=>$desc]);
        echo json_encode(['success'=>true,'id'=>$pdo->lastInsertId()]); exit;
    }
    if ($action === 'update_permission') {
        $id = (int)($_POST['id']??0); $nom = trim($_POST['nom'] ?? ''); $desc = trim($_POST['description'] ?? '');
        if (!$id || $nom === '') throw new Exception('Données invalides');
        $stmt = $pdo->prepare('UPDATE permissions SET nom_permission=:nom, description=:desc WHERE id_permission=:id');
        $stmt->execute([':nom'=>$nom,':desc'=>$desc,':id'=>$id]);
        echo json_encode(['success'=>true]); exit;
    }
    if ($action === 'delete_permission') {
        $id = (int)($_POST['id']??0); if (!$id) throw new Exception('Permission invalide');
        $pdo->prepare('DELETE FROM permissions WHERE id_permission=?')->execute([$id]);
        echo json_encode(['success'=>true]); exit;
    }
    if ($action === 'set_role_permissions') {
        $id = (int)($_POST['role_id']??0);
        $perms = $_POST['permissions'] ?? [];
        if (!$id) throw new Exception('Rôle invalide');
        if (!is_array($perms)) throw new Exception('Liste des accès invalide');
        $perms = validateRolePermissionIds($pdo, $perms);
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM roles_permissions WHERE id_role = ?')->execute([$id]);
        $stmt = $pdo->prepare('INSERT INTO roles_permissions (id_role, id_permission) VALUES (:r,:p)');
        foreach ($perms as $p) {
            $stmt->execute([':r'=>$id,':p'=>(int)$p]);
        }
        $pdo->commit();
        echo json_encode(['success'=>true]); exit;
    }
    throw new Exception('Action inconnue');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(400);
    echo json_encode(['success'=>false,'error'=>$e->getMessage()]);
}
