<?php
/** Gère les référentiels Paramètres, les directions, les services et les utilisateurs. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');

$pdo = getPDO();

$action = $_REQUEST['action'] ?? '';
$type = strtolower(trim((string)($_REQUEST['type'] ?? '')));
$type = str_replace(['_', '-'], ' ', $type);
$type = preg_replace('/\s+/', ' ', $type);
$type = match ($type) {
    'contrat', 'contrats' => 'contrat',
    'poste', 'postes' => 'poste',
    'service', 'services' => 'service',
    'direction', 'directions' => 'direction',
    'document', 'documents', 'type de document', 'types de documents' => 'document',
    'utilisateur', 'utilisateurs', 'user', 'users' => 'utilisateur',
    default => $type,
};
$id = (int)($_REQUEST['id'] ?? 0);
$libelle = trim($_REQUEST['libelle'] ?? '');
$nom = trim($_REQUEST['nom'] ?? '');
$prenom = trim($_REQUEST['prenom'] ?? '');
$email = trim($_REQUEST['email'] ?? '');
$idRole = (int)($_REQUEST['role_id'] ?? 0);
$motDePasse = (string)($_REQUEST['mot_de_passe'] ?? '');
$confirmationMotDePasse = (string)($_REQUEST['confirmation_mot_de_passe'] ?? '');
$idDirection = (int)($_REQUEST['id_direction'] ?? 0) ?: null;
$typeStructure = strtolower(trim((string)($_REQUEST['type_structure'] ?? 'direction')));
$idService = (int)($_REQUEST['id_service'] ?? 0) ?: null;

try {
    if (hasSpaceViewScope()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Accès refusé : lecture seule pour ce profil.']);
        exit;
    }

    $canWriteSettings = isAdmin() || isRegularUser();
    $dataTypes = ['contrat', 'poste', 'service', 'direction', 'document'];
    if (in_array($type, $dataTypes, true) && isReader()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Le lecteur ne peut que consulter les données.']);
        exit;
    }
    if (in_array($type, $dataTypes, true) && !$canWriteSettings) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Accès refusé pour ce type de données.']);
        exit;
    }

    if ($type === 'contrat') {
        if ($action === 'add') {
            if (!$libelle) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Le libellé est requis']);
                exit;
            }
            $stmt = $pdo->prepare('INSERT INTO types_contrat (libelle) VALUES (:libelle)');
            $stmt->execute([':libelle' => $libelle]);
            echo json_encode(['success' => true, 'id' => (int)$pdo->lastInsertId(), 'libelle' => $libelle]);
        } elseif ($action === 'edit') {
            if (!$id || !$libelle) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'L\'ID et le libellé sont requis']);
                exit;
            }
            $stmt = $pdo->prepare('UPDATE types_contrat SET libelle = :libelle WHERE id_type_contrat = :id');
            $stmt->execute([':libelle' => $libelle, ':id' => $id]);
            echo json_encode(['success' => true, 'id' => $id, 'libelle' => $libelle]);
        } elseif ($action === 'delete') {
            if (!$id) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'L\'ID est requis']);
                exit;
            }
            // Vérifier si le contrat est utilisé
            $check = $pdo->prepare('SELECT COUNT(*) FROM periodes_agent WHERE id_type_contrat = :id');
            $check->execute([':id' => $id]);
            if ($check->fetchColumn() > 0) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'Ce contrat est utilisé et ne peut pas être supprimé']);
                exit;
            }
            $stmt = $pdo->prepare('DELETE FROM types_contrat WHERE id_type_contrat = :id');
            $stmt->execute([':id' => $id]);
            echo json_encode(['success' => true, 'id' => $id]);
        }
    } elseif ($type === 'poste') {
        $idStructureProvided = array_key_exists('id_structure', $_REQUEST);
        $idStructure = null;
        if (in_array($action, ['add', 'edit'], true) && $idStructureProvided) {
            $structureValue = $_REQUEST['id_structure'];
            if (!is_string($structureValue) && !is_int($structureValue)) {
                http_response_code(422);
                echo json_encode(['success' => false, 'error' => 'La structure sélectionnée est invalide.']);
                exit;
            }
            $structureValue = trim((string)$structureValue);
            if ($structureValue !== '') {
                $idStructure = filter_var($structureValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($idStructure === false) {
                    http_response_code(422);
                    echo json_encode(['success' => false, 'error' => 'La structure sélectionnée est invalide.']);
                    exit;
                }
                $structureCheck = $pdo->prepare('SELECT COUNT(*) FROM structures WHERE id_structure = :id');
                $structureCheck->execute([':id' => $idStructure]);
                if ((int)$structureCheck->fetchColumn() === 0) {
                    http_response_code(422);
                    echo json_encode(['success' => false, 'error' => 'La structure sélectionnée n’existe pas.']);
                    exit;
                }
            }
        }

        if ($action === 'add') {
            if (!$libelle) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Le libellé est requis']);
                exit;
            }
            $stmt = $pdo->prepare('INSERT INTO postes (intitule, id_structure) VALUES (:libelle, :id_structure)');
            $stmt->execute([':libelle' => $libelle, ':id_structure' => $idStructure]);
            echo json_encode(['success' => true, 'id' => (int)$pdo->lastInsertId(), 'libelle' => $libelle, 'id_structure' => $idStructure]);
        } elseif ($action === 'edit') {
            if (!$id || !$libelle) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'L\'ID et le libellé sont requis']);
                exit;
            }
            if ($idStructureProvided) {
                $stmt = $pdo->prepare('UPDATE postes SET intitule = :libelle, id_structure = :id_structure WHERE id_poste = :id');
                $stmt->execute([':libelle' => $libelle, ':id_structure' => $idStructure, ':id' => $id]);
            } else {
                $stmt = $pdo->prepare('UPDATE postes SET intitule = :libelle WHERE id_poste = :id');
                $stmt->execute([':libelle' => $libelle, ':id' => $id]);
            }
            echo json_encode(['success' => true, 'id' => $id, 'libelle' => $libelle, 'id_structure' => $idStructure]);
        } elseif ($action === 'delete') {
            if (!$id) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'L\'ID est requis']);
                exit;
            }
            // Vérifier si le poste est utilisé
            $check = $pdo->prepare('SELECT COUNT(*) FROM periodes_agent WHERE id_poste = :id');
            $check->execute([':id' => $id]);
            if ($check->fetchColumn() > 0) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'Ce poste est utilisé et ne peut pas être supprimé']);
                exit;
            }
            $stmt = $pdo->prepare('DELETE FROM postes WHERE id_poste = :id');
            $stmt->execute([':id' => $id]);
            echo json_encode(['success' => true, 'id' => $id]);
        }
    } elseif ($type === 'service') {
        if (in_array($action, ['add', 'edit'], true)) {
            if ($idDirection === null) {
                http_response_code(422);
                echo json_encode(['success' => false, 'error' => 'Sélectionnez une direction pour ce service.']);
                exit;
            }
            $directionCheck = $pdo->prepare("SELECT type FROM structures WHERE id_structure = :id LIMIT 1");
            $directionCheck->execute([':id' => $idDirection]);
            if ((string)$directionCheck->fetchColumn() !== 'direction') {
                http_response_code(422);
                echo json_encode(['success' => false, 'error' => 'Un service doit être rattaché à une direction.']);
                exit;
            }
        }
        if ($action === 'add') {
            if (!$libelle) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Le libellé est requis']);
                exit;
            }
            $stmt = $pdo->prepare("INSERT INTO structures (nom, type, parent_id) VALUES (:libelle, 'service', :parent)");
            $stmt->execute([':libelle' => $libelle, ':parent' => $idDirection]);
            echo json_encode(['success' => true, 'id' => (int)$pdo->lastInsertId(), 'libelle' => $libelle]);
        } elseif ($action === 'edit') {
            if (!$id || !$libelle) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'L\'ID et le libellé sont requis']);
                exit;
            }
            $stmt = $pdo->prepare("UPDATE structures SET nom = :libelle, parent_id = :parent WHERE id_structure = :id AND type = 'service'");
            $stmt->execute([':libelle' => $libelle, ':parent' => $idDirection, ':id' => $id]);
            echo json_encode(['success' => true, 'id' => $id, 'libelle' => $libelle]);
        } elseif ($action === 'delete') {
            if (!$id) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'L\'ID est requis']);
                exit;
            }
            $usage = $pdo->prepare('SELECT COUNT(*) FROM periodes_agent WHERE id_structure = :id');
            $usage->execute([':id' => $id]);
            if ((int)$usage->fetchColumn() > 0) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'Cette structure est utilisée par une période et ne peut pas être supprimée.']);
                exit;
            }
            $stmt = $pdo->prepare("DELETE FROM structures WHERE id_structure = :id AND type = 'service'");
            $stmt->execute([':id' => $id]);
            echo json_encode(['success' => true, 'id' => $id]);
        }
    } elseif ($type === 'direction') {
        $typeStructure = match ($typeStructure) {
            'secretariat_executif' => 'agence',
            'unite' => 'parc',
            default => $typeStructure,
        };
        if (!in_array($typeStructure, ['direction', 'cellule', 'parc', 'agence'], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Type de structure invalide.']);
            exit;
        }
        if (in_array($action, ['add', 'edit'], true) && !$libelle) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Le libellé est requis']);
            exit;
        }
        if ($action === 'add') {
            $stmt = $pdo->prepare('INSERT INTO structures (nom, type, parent_id) VALUES (:libelle, :type_structure, :parent)');
            $stmt->execute([':libelle' => $libelle, ':type_structure' => $typeStructure, ':parent' => $idDirection]);
            echo json_encode(['success' => true, 'id' => (int)$pdo->lastInsertId(), 'libelle' => $libelle]);
        } elseif ($action === 'edit' && $id) {
            $stmt = $pdo->prepare('UPDATE structures SET nom = :libelle, type = :type_structure, parent_id = :parent WHERE id_structure = :id');
            $stmt->execute([':libelle' => $libelle, ':type_structure' => $typeStructure, ':parent' => $idDirection, ':id' => $id]);
            echo json_encode(['success' => true, 'id' => $id, 'libelle' => $libelle]);
        } elseif ($action === 'delete' && $id) {
            $check = $pdo->prepare('SELECT COUNT(*) FROM structures WHERE parent_id = :id');
            $check->execute([':id' => $id]);
            if ((int)$check->fetchColumn() > 0) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'Cette direction contient encore des services et ne peut pas être supprimée.']);
                exit;
            }
            $stmt = $pdo->prepare('DELETE FROM structures WHERE id_structure = :id');
            $stmt->execute([':id' => $id]);
            echo json_encode(['success' => true, 'id' => $id]);
        }
    } elseif ($type === 'document') {
        if ($action === 'add') {
            if (!$libelle) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Le libellé est requis']);
                exit;
            }
            $stmt = $pdo->prepare('INSERT INTO types_document (libelle) VALUES (:libelle)');
            $stmt->execute([':libelle' => $libelle]);
            echo json_encode(['success' => true, 'id' => (int)$pdo->lastInsertId(), 'libelle' => $libelle]);
        } elseif ($action === 'edit') {
            if (!$id || !$libelle) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'L\'ID et le libellé sont requis']);
                exit;
            }
            $stmt = $pdo->prepare('UPDATE types_document SET libelle = :libelle WHERE id_type_document = :id');
            $stmt->execute([':libelle' => $libelle, ':id' => $id]);
            echo json_encode(['success' => true, 'id' => $id, 'libelle' => $libelle]);
        } elseif ($action === 'delete') {
            if (!$id) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'L\'ID est requis']);
                exit;
            }
            $check = $pdo->prepare('SELECT COUNT(*) FROM documents_agent WHERE id_type_document = :id');
            $check->execute([':id' => $id]);
            if ($check->fetchColumn() > 0) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'Ce type de document est utilisé et ne peut pas être supprimé']);
                exit;
            }
            $stmt = $pdo->prepare('DELETE FROM types_document WHERE id_type_document = :id');
            $stmt->execute([':id' => $id]);
            echo json_encode(['success' => true, 'id' => $id]);
        }
    } elseif ($type === 'utilisateur') {
        if (!isAdmin()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Accès réservé aux administrateurs']);
            exit;
        }

        if ($action === 'add' || $action === 'edit') {
            if (!$nom || !$prenom || !$email || !$idRole || ($action === 'add' && !$motDePasse)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Tous les champs requis doivent être remplis']);
                exit;
            }
            if (($action === 'add' || $motDePasse !== '' || $confirmationMotDePasse !== '')
                && !hash_equals($motDePasse, $confirmationMotDePasse)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Les mots de passe ne correspondent pas.']);
                exit;
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'L’adresse e-mail est invalide']);
                exit;
            }
            $roleCheck = $pdo->prepare('SELECT COUNT(*) FROM roles WHERE id_role = :role_id');
            $roleCheck->execute([':role_id' => $idRole]);
            if ($roleCheck->fetchColumn() === 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Le rôle sélectionné est invalide']);
                exit;
            }

            if ($action === 'add') {
                $check = $pdo->prepare('SELECT COUNT(*) FROM utilisateurs WHERE email = :email');
                $check->execute([':email' => $email]);
                if ($check->fetchColumn() > 0) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'error' => 'Un utilisateur avec cette adresse e-mail existe déjà']);
                    exit;
                }
                $stmt = $pdo->prepare('INSERT INTO utilisateurs (nom, prenom, email, id_role, mot_de_passe_hash) VALUES (:nom, :prenom, :email, :role_id, :mot_de_passe)');
                $stmt->execute([
                    ':nom' => $nom,
                    ':prenom' => $prenom,
                    ':email' => $email,
                    ':role_id' => $idRole,
                    ':mot_de_passe' => password_hash($motDePasse, PASSWORD_DEFAULT),
                ]);
                echo json_encode(['success' => true, 'id' => (int)$pdo->lastInsertId(), 'email' => $email]);
            } else {
                if (!$id) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'L’ID de l’utilisateur est requis']);
                    exit;
                }
                $check = $pdo->prepare('SELECT COUNT(*) FROM utilisateurs WHERE email = :email AND id_utilisateur != :id');
                $check->execute([':email' => $email, ':id' => $id]);
                if ($check->fetchColumn() > 0) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'error' => 'Un autre utilisateur utilise cette adresse e-mail']);
                    exit;
                }

                $sql = 'UPDATE utilisateurs SET nom = :nom, prenom = :prenom, email = :email, id_role = :role_id';
                $params = [
                    ':nom' => $nom,
                    ':prenom' => $prenom,
                    ':email' => $email,
                    ':role_id' => $idRole,
                    ':id' => $id,
                ];
                if ($motDePasse) {
                    $sql .= ', mot_de_passe_hash = :mot_de_passe';
                    $params[':mot_de_passe'] = password_hash($motDePasse, PASSWORD_DEFAULT);
                }
                $sql .= ' WHERE id_utilisateur = :id';
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);

                echo json_encode(['success' => true, 'id' => $id, 'email' => $email]);
            }
        } elseif ($action === 'delete') {
            if (!$id) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'L’ID de l’utilisateur est requis']);
                exit;
            }
            $current = currentUser();
            if ($current && isset($current['id']) && (int)$current['id'] === $id) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Vous ne pouvez pas supprimer votre propre compte']);
                exit;
            }
            $stmt = $pdo->prepare('DELETE FROM utilisateurs WHERE id_utilisateur = :id');
            $stmt->execute([':id' => $id]);
            echo json_encode(['success' => true, 'id' => $id]);
        } else {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Action non valide']);
        }
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Type non valide']);
    }
} catch (Throwable $e) {
    if (isset($e->errorInfo[1]) && $e->errorInfo[1] === 1062) {
        http_response_code(409);
        echo json_encode(['success' => false, 'error' => 'Ce libellé existe déjà']);
        exit;
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur serveur : ' . $e->getMessage()]);
}
?>
