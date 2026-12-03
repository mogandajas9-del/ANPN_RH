<?php
/** Met à jour les informations générales et la photo d’un agent existant. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/audit.php';
requirePermission('agents.edit');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée']);
    exit;
}

$pdo = getPDO();

// Crée ou récupère l’identifiant d’un poste lors d’une mise à jour de l’agent.
function resolvePosteId(PDO $pdo, string $libelle): ?int {
    $libelle = trim($libelle);
    if ($libelle === '') {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id_poste FROM postes WHERE intitule = :libelle LIMIT 1');
    $stmt->execute([':libelle' => $libelle]);
    $id = (int)$stmt->fetchColumn();
    if ($id) {
        return $id;
    }
    $stmt = $pdo->prepare('INSERT INTO postes (intitule) VALUES (:libelle)');
    $stmt->execute([':libelle' => $libelle]);
    return (int)$pdo->lastInsertId();
}

// Crée ou récupère l’identifiant d’un service lors d’une modification d’agent.
function resolveServiceId(PDO $pdo, string $libelle): ?int {
    $libelle = trim($libelle);
    if ($libelle === '') {
        return null;
    }
    $stmt = $pdo->prepare("SELECT id_structure FROM structures WHERE nom = :libelle AND type = 'service' AND parent_id IS NOT NULL ORDER BY id_structure LIMIT 1");
    $stmt->execute([':libelle' => $libelle]);
    return (int)$stmt->fetchColumn() ?: null;
}

// Normalise le dossier physique de stockage d’un agent pour les documents et la photo.
function sanitizeAgentFolderName(string $nom, string $prenom): string {
    $folder = trim($nom . ' ' . $prenom);
    $folder = iconv('UTF-8', 'ASCII//TRANSLIT', $folder) ?: $folder;
    $folder = preg_replace('/[^A-Za-z0-9]+/', '-', $folder);
    $folder = trim($folder, '-');
    return $folder !== '' ? strtolower($folder) : 'agent';
}

// Détermine le dossier de stockage effectif d’un agent pour les fichiers associés.
function resolveAgentUploadFolderName(PDO $pdo, int $idAgent): string {
    $stmt = $pdo->prepare('SELECT nom, prenom FROM agents WHERE id_agent = ? LIMIT 1');
    $stmt->execute([$idAgent]);
    $agent = $stmt->fetch(PDO::FETCH_ASSOC);
    $folder = 'agent';
    if ($agent) {
        $folder = sanitizeAgentFolderName($agent['nom'], $agent['prenom']);
    }
    $base = __DIR__ . '/../uploads/agents/';
    if ($folder && is_dir($base . $folder)) {
        return $folder;
    }
    if (is_dir($base . $idAgent)) {
        return (string)$idAgent;
    }
    return $folder;
}

$idAgent = (int)($_POST['id_agent'] ?? 0);

if (!$idAgent) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Agent non spécifié']);
    exit;
}

$fields = ['nom', 'prenom', 'date_naiss', 'lieu_naiss', 'sexe', 'nationalite', 'numero_carte_professionnelle', 'telephone', 'email', 'adresse', 'date_entree'];
$fieldMap = ['date_naiss' => 'date_naissance', 'lieu_naiss' => 'lieu_naissance'];
$set = [];
$params = [':id' => $idAgent];
foreach ($fields as $f) {
    if (array_key_exists($f, $_POST)) {
        $column = $fieldMap[$f] ?? $f;
        $set[] = "$column = :$f";
        $params[":$f"] = trim($_POST[$f]) !== '' ? trim($_POST[$f]) : null;
    }
}

$statutValue = trim($_POST['statut'] ?? '');
$serviceLibelle = trim($_POST['service_libelle'] ?? '');
$dateDebutContrat = trim($_POST['date_debut_contrat'] ?? '');
$dateFinContrat = trim($_POST['date_fin_contrat'] ?? '');
$idService = null;
if ($serviceLibelle !== '') {
    $idService = resolveServiceId($pdo, $serviceLibelle);
} elseif (!empty($_POST['id_service'])) {
    $idService = (int)$_POST['id_service'];
}
$idStatut = null;
if ($statutValue !== '') {
    $statusStmt = $pdo->prepare('SELECT id_statut FROM statuts_agent WHERE libelle = ? LIMIT 1');
    $statusStmt->execute([$statutValue]);
    $idStatut = (int)$statusStmt->fetchColumn() ?: null;
    if (!$idStatut) {
        echo json_encode(['success' => false, 'error' => 'Statut invalide dans le référentiel statuts.']);
        exit;
    }
}

if (!$set && $idStatut === null && !array_key_exists('id_situation_familiale', $_POST)) {
    echo json_encode(['success' => false, 'error' => 'Aucune donnée à mettre à jour']);
    exit;
}

try {
    $sql = 'UPDATE agents SET ' . implode(', ', $set) . ' WHERE id_agent = :id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    if (!empty($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['photo'];
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 3 * 1024 * 1024 || !isset($allowed[mime_content_type($file['tmp_name'])])) {
            throw new UploadValidationException('Photo invalide (JPG, PNG ou WEBP, 3 Mo maximum).');
        }
        $folderName = resolveAgentUploadFolderName($pdo, $idAgent);
        $dir = __DIR__ . '/../uploads/agents/' . $folderName;
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            throw new UploadValidationException('Dossier agent inaccessible.');
        }
        $old = $pdo->prepare('SELECT photo_chemin FROM agents WHERE id_agent=?'); $old->execute([$idAgent]); $oldPath = $old->fetchColumn();
        $filename = 'photo.' . $allowed[mime_content_type($file['tmp_name'])];
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
            throw new UploadValidationException('Impossible d’enregistrer la photo.');
        }
        if ($oldPath && $oldPath !== 'uploads/agents/'.$folderName.'/'.$filename) {
            $oldFile = realpath(__DIR__ . '/../' . $oldPath); $root = realpath(__DIR__ . '/../uploads/agents');
            if ($oldFile && $root && str_starts_with($oldFile, $root . DIRECTORY_SEPARATOR) && is_file($oldFile)) {
                unlink($oldFile);
            }
        }
        $pdo->prepare('UPDATE agents SET photo_chemin=? WHERE id_agent=?')->execute(['uploads/agents/'.$folderName.'/'.$filename, $idAgent]);
    }
    // Les champs de période font partie du même formulaire que l'ajout.
    $hasPosteField = array_key_exists('poste_libelle', $_POST) || isset($_POST['id_poste']);
    if ($hasPosteField || isset($_POST['id_contrat']) || isset($_POST['id_affectation']) || isset($_POST['id_service'])) {
        $periode = $pdo->prepare('SELECT id_periode, id_poste, id_type_contrat AS id_contrat, id_structure AS id_service, id_lieu AS id_affectation, id_statut, date_debut, date_fin FROM periodes_agent WHERE id_agent=? AND date_debut <= CURDATE() AND (date_fin IS NULL OR date_fin >= CURDATE()) ORDER BY date_debut DESC LIMIT 1');
        $periode->execute([$idAgent]); $current = $periode->fetch(PDO::FETCH_ASSOC);
        $idPeriode = $current['id_periode'] ?? null;
        $idPoste = $current['id_poste'] ?? null;
        if (array_key_exists('poste_libelle', $_POST)) {
            $idPoste = trim($_POST['poste_libelle']) !== '' ? resolvePosteId($pdo, $_POST['poste_libelle']) : null;
        } elseif (isset($_POST['id_poste'])) {
            $idPoste = (int)$_POST['id_poste'] ?: null;
        }
        $idContrat = $current['id_contrat'] ?? null;
        if (array_key_exists('id_contrat', $_POST)) {
            $idContrat = (int)$_POST['id_contrat'] ?: null;
        }
        $idService = $current['id_service'] ?? null;
        if (array_key_exists('service_libelle', $_POST)) {
            $idService = $serviceLibelle !== '' ? resolveServiceId($pdo, $serviceLibelle) : null;
        } elseif (array_key_exists('id_service', $_POST)) {
            $idService = (int)$_POST['id_service'] ?: null;
        }
        $idAffectation = $current['id_affectation'] ?? null;
        if (array_key_exists('id_affectation', $_POST)) {
            $idAffectation = (int)$_POST['id_affectation'] ?: null;
        }
        $idStatut = $idStatut ?? ($current['id_statut'] ?? null);
        if ($idStatut === null) {
            $currentStmt = $pdo->prepare('SELECT id_statut FROM periodes_agent WHERE id_agent = ? AND date_fin IS NULL ORDER BY date_debut DESC, id_periode DESC LIMIT 1');
            $currentStmt->execute([$idAgent]);
            $idStatut = (int)$currentStmt->fetchColumn() ?: null;
            if (!$idStatut) {
                throw new UploadValidationException('Statut de l’agent introuvable.');
            }
        }

        $dateDebut = $current['date_debut'] ?? (trim($_POST['date_entree'] ?? '') ?: date('Y-m-d'));
        if (array_key_exists('date_debut_contrat', $_POST) && $dateDebutContrat !== '') {
            $dateDebut = $dateDebutContrat;
        }
        $dateFin = $current['date_fin'] ?? null;
        if (array_key_exists('date_fin_contrat', $_POST)) {
            $dateFin = $dateFinContrat !== '' ? $dateFinContrat : null;
        }
        $data = [$idPoste, $idContrat, $idService, $idAffectation, $idStatut, $dateDebut, $dateFin];
        if ($idPeriode) {
            $pdo->prepare('UPDATE periodes_agent SET id_poste=?, id_type_contrat=?, id_structure=?, id_lieu=?, id_statut=?, date_debut=?, date_fin=? WHERE id_periode=?')
                ->execute([...$data, $idPeriode]);
        } else {
            $pdo->prepare('INSERT INTO periodes_agent (id_agent,id_poste,id_type_contrat,id_structure,id_lieu,id_statut,date_debut,date_fin) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$idAgent, ...$data]);
        }
    }
    if (array_key_exists('id_situation_familiale', $_POST)) {
        $newSituation = (int)$_POST['id_situation_familiale'] ?: null;
        $currentSituationStmt = $pdo->prepare('SELECT id_situation FROM historique_situation_familiale WHERE id_agent = ? AND date_fin IS NULL ORDER BY date_debut DESC, id_historique DESC LIMIT 1');
        $currentSituationStmt->execute([$idAgent]);
        $currentSituation = (int)$currentSituationStmt->fetchColumn() ?: null;
        if ($currentSituation !== $newSituation) {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE historique_situation_familiale SET date_fin = CURDATE() WHERE id_agent = ? AND date_fin IS NULL')->execute([$idAgent]);
            if ($newSituation !== null) {
                $pdo->prepare('INSERT INTO historique_situation_familiale (id_agent, id_situation, date_debut) VALUES (?, ?, CURDATE())')->execute([$idAgent, $newSituation]);
            }
            $pdo->commit();
        }
    }
    logAction('agent.update', 'agent', $idAgent, 'Agent mis à jour via formulaire');
    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
