<?php
/** Lit et enregistre les enfants, parents et actes de naissance associés à un agent. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('agents');
$pdo = getPDO();
$idAgent = (int)($_REQUEST['id_agent'] ?? 0);
const AGENT_UPLOADS_PATH = '/../uploads/agents/';
const AGENT_CHILDREN_QUERY = 'SELECT COUNT(*) FROM enfants_agent WHERE id_agent = :id';

class FamilyValidationException extends RuntimeException
{
}

/**
 * Détermine le dossier d’upload d’un agent à partir de son nom et prénom.
 *
 * Le dossier est normalisé pour rester compatible avec les chemins existants,
 * tout en gardant un nom lisible par humain.
 */
function familyAgentFolder(PDO $pdo, int $idAgent): string {
    $stmt = $pdo->prepare('SELECT nom, prenom FROM agents WHERE id_agent = ? LIMIT 1');
    $stmt->execute([$idAgent]);
    $agent = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $folder = iconv('UTF-8', 'ASCII//TRANSLIT', trim(($agent['nom'] ?? '') . ' ' . ($agent['prenom'] ?? ''))) ?: 'agent';
    $folder = trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $folder), '-');
    $folder = strtolower($folder ?: 'agent');
    $folderPath = __DIR__ . AGENT_UPLOADS_PATH . $folder;
    if (is_dir($folderPath)) {
        return $folder;
    }
    $numericFolderPath = __DIR__ . AGENT_UPLOADS_PATH . $idAgent;
    if (is_dir($numericFolderPath)) {
        return (string)$idAgent;
    }
    return $folder;
}

/**
 * Supprime un fichier document associé à l’agent si celui-ci existe.
 */
function removeFamilyFile(?string $url): void {
    $root = realpath(__DIR__ . AGENT_UPLOADS_PATH);
    $file = realpath(__DIR__ . '/../' . ltrim((string)$url, '/'));
    if ($root && $file && str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file)) {
        unlink($file);
    }
}

if (!$idAgent) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Agent non spécifié.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Lecture du dossier familial : enfants, parents et documents associés.
    try {
        $agentExists = $pdo->prepare('SELECT 1 FROM agents WHERE id_agent = :id LIMIT 1');
        $agentExists->execute([':id' => $idAgent]);
        if (!$agentExists->fetchColumn()) {
            throw new FamilyValidationException('Agent introuvable.');
        }
        $agentStmt = $pdo->prepare(AGENT_CHILDREN_QUERY);
        $agentStmt->execute([':id' => $idAgent]);
        $nombreEnfant = (int)$agentStmt->fetchColumn();

        $childrenStmt = $pdo->prepare("SELECT e.id_enfant, e.ordre_enfant, e.nom, e.prenom, e.sexe, e.date_naissance, e.lieu_naissance,
            (SELECT COALESCE(d.adresse_url, d.chemin_stockage) FROM documents_agent d WHERE d.id_agent = e.id_agent AND d.nom_doc = CONCAT('Acte de naissance - Enfant ', e.ordre_enfant + 1) LIMIT 1) AS acte_naissance_url
            FROM enfants_agent e WHERE e.id_agent = :id ORDER BY e.ordre_enfant, e.id_enfant");
        $childrenStmt->execute([':id' => $idAgent]);
        $parentsStmt = $pdo->prepare("SELECT id_parent, CASE lien_parent WHEN 'pere' THEN 'Père' WHEN 'mere' THEN 'Mère' ELSE lien_parent END AS type_parent, nom, prenom, telephone FROM parents_agent WHERE id_agent = :id ORDER BY FIELD(lien_parent, 'pere', 'mere')");
        $parentsStmt->execute([':id' => $idAgent]);

        echo json_encode([
            'success' => true,
            'nombre_enfant' => (int)$nombreEnfant,
            'children' => $childrenStmt->fetchAll(),
            'parents' => $parentsStmt->fetchAll(),
        ]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

requireWriteAccess();
requirePermission('agents.edit');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($_POST['action'] ?? '', ['save_child', 'delete_child', 'save_parent'], true)) {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Requête non autorisée.']);
    exit;
}

if (($_POST['action'] ?? '') === 'save_child') {
    // Enregistrement ou mise à jour d’un enfant dans le dossier de l’agent.
    $newFileUrl = null;
    $oldUrl = null;
    try {
        $agentStmt = $pdo->prepare(AGENT_CHILDREN_QUERY);
        $agentStmt->execute([':id' => $idAgent]);
        $nombreEnfant = $agentStmt->fetchColumn();
        $index = filter_var($_POST['child_index'] ?? null, FILTER_VALIDATE_INT);
        if ($index === false || $index < 0 || $index > (int)$nombreEnfant) {
            throw new FamilyValidationException('Enfant invalide.');
        }
        $nom = trim((string)($_POST['nom'] ?? ''));
        $prenom = trim((string)($_POST['prenom'] ?? ''));
        $date = trim((string)($_POST['date_naissance'] ?? ''));
        $sexe = strtoupper(trim((string)($_POST['sexe'] ?? '')));
        $lieu = trim((string)($_POST['lieu_naissance'] ?? ''));
        if ($nom === '' || $prenom === '' || $date === '' || $lieu === '') {
            throw new FamilyValidationException('Les quatre informations de l’enfant sont obligatoires.');
        }
        if ($sexe !== '' && !in_array($sexe, ['M', 'F'], true)) {
            throw new FamilyValidationException('Sexe d’enfant invalide.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new FamilyValidationException('Date de naissance d’enfant invalide.');
        }
        $existingStmt = $pdo->prepare('SELECT id_enfant FROM enfants_agent WHERE id_agent = :agent AND ordre_enfant = :ordre LIMIT 1');
        $existingStmt->execute([':agent' => $idAgent, ':ordre' => $index]);
        $idEnfant = $existingStmt->fetchColumn();
        $file = $_FILES['acte_naissance'] ?? null;
        $fileError = is_array($file) ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        $hasUpload = $fileError !== UPLOAD_ERR_NO_FILE;
        if (!$idEnfant && !$hasUpload) {
            throw new FamilyValidationException('L’acte de naissance est obligatoire pour ajouter un enfant.');
        }

        $allowed = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
        $mime = null;
        if ($hasUpload) {
            if ($fileError !== UPLOAD_ERR_OK || (int)($file['size'] ?? 0) > 10 * 1024 * 1024) {
                throw new FamilyValidationException('Acte de naissance invalide ou supérieur à 10 Mo.');
            }
            $mime = mime_content_type((string)($file['tmp_name'] ?? ''));
            if (!isset($allowed[$mime])) {
                throw new FamilyValidationException('Format d’acte non supporté (PDF, JPG ou PNG).');
            }
        }

        $label = 'Acte de naissance - Enfant ' . ((int)$index + 1);
        $url = null;
        $storedSize = 0;
        $hash = null;
        if ($hasUpload) {
            $folder = familyAgentFolder($pdo, $idAgent);
            $dir = __DIR__ . '/../uploads/agents/' . $folder;
            if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
                throw new FamilyValidationException('Dossier de l’agent inaccessible.');
            }
            $filename = 'acte_naissance_enfant_' . ((int)$index + 1) . '_' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
            $newFileUrl = 'uploads/agents/' . $folder . '/' . $filename;
            if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
                throw new FamilyValidationException('Impossible d’enregistrer l’acte de naissance.');
            }
            $url = $newFileUrl;
            $storedSize = (int)$file['size'];
            $hash = hash_file('sha256', $dir . '/' . $filename);
            if ($hash === false) {
                throw new FamilyValidationException('Impossible de calculer l’empreinte du document.');
            }
        }

        $pdo->beginTransaction();
        if ($idEnfant) {
            $pdo->prepare('UPDATE enfants_agent SET nom = :nom, prenom = :prenom, sexe = :sexe, date_naissance = :date, lieu_naissance = :lieu WHERE id_enfant = :id AND id_agent = :agent')->execute([':nom' => $nom, ':prenom' => $prenom, ':sexe' => $sexe ?: null, ':date' => $date, ':lieu' => $lieu, ':id' => $idEnfant, ':agent' => $idAgent]);
        } else {
            $pdo->prepare('INSERT INTO enfants_agent (id_agent, ordre_enfant, nom, prenom, sexe, date_naissance, lieu_naissance) VALUES (:agent, :ordre, :nom, :prenom, :sexe, :date, :lieu)')->execute([':agent' => $idAgent, ':ordre' => $index, ':nom' => $nom, ':prenom' => $prenom, ':sexe' => $sexe ?: null, ':date' => $date, ':lieu' => $lieu]);
        }
        if ($hasUpload) {
            $oldStmt = $pdo->prepare('SELECT COALESCE(adresse_url, chemin_stockage) FROM documents_agent WHERE id_agent = :agent AND nom_doc = :nom LIMIT 1');
            $oldStmt->execute([':agent' => $idAgent, ':nom' => $label]);
            $oldUrl = $oldStmt->fetchColumn();
            $typeStmt = $pdo->prepare("SELECT id_type_document FROM types_document WHERE libelle = 'Acte de naissance' LIMIT 1");
            $typeStmt->execute();
            $documentTypeId = (int)$typeStmt->fetchColumn();
            if (!$documentTypeId) {
                $pdo->prepare("INSERT INTO types_document (libelle) VALUES ('Acte de naissance')
                    ON DUPLICATE KEY UPDATE id_type_document = LAST_INSERT_ID(id_type_document)")->execute();
                $documentTypeId = (int)$pdo->lastInsertId();
            }
            if ($oldUrl) {
                $pdo->prepare('UPDATE documents_agent SET type_doc = :type, id_type_document = :type_id, nom_original = :original, chemin_stockage = :path, adresse_url = :url, type_mime = :mime, taille_octets = :size, empreinte_sha256 = :hash WHERE id_agent = :agent AND nom_doc = :nom')
                    ->execute([':type' => 'Acte de naissance', ':type_id' => $documentTypeId, ':original' => $label, ':path' => $url, ':url' => $url, ':mime' => $mime, ':size' => $storedSize, ':hash' => $hash, ':agent' => $idAgent, ':nom' => $label]);
            } else {
                $pdo->prepare('INSERT INTO documents_agent (id_agent, id_type_document, nom_doc, type_doc, nom_original, chemin_stockage, adresse_url, type_mime, taille_octets, empreinte_sha256)
                    VALUES (:agent, :type_id, :nom, :type, :original, :path, :url, :mime, :size, :hash)')
                    ->execute([':agent' => $idAgent, ':type_id' => $documentTypeId, ':nom' => $label, ':type' => 'Acte de naissance', ':original' => $label, ':path' => $url, ':url' => $url, ':mime' => $mime, ':size' => $storedSize, ':hash' => $hash]);
            }
        }
        $pdo->commit();
        $newFileUrl = null;
        if ($hasUpload && $oldUrl) {
            removeFamilyFile((string)$oldUrl);
        }
        echo json_encode(['success' => true, 'child_index' => (int)$index]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($newFileUrl !== null) {
            removeFamilyFile($newFileUrl);
        }
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

if (($_POST['action'] ?? '') === 'delete_child') {
    $documentUrls = [];
    try {
        $childId = filter_var($_POST['child_id'] ?? null, FILTER_VALIDATE_INT);
        if ($childId === false || $childId < 1) {
            throw new FamilyValidationException('Enfant invalide.');
        }

        $pdo->beginTransaction();
        $childStmt = $pdo->prepare('SELECT ordre_enfant FROM enfants_agent WHERE id_enfant = :child AND id_agent = :agent FOR UPDATE');
        $childStmt->execute([':child' => $childId, ':agent' => $idAgent]);
        $childOrder = $childStmt->fetchColumn();
        if ($childOrder === false) {
            throw new FamilyValidationException('Enfant introuvable pour cet agent.');
        }
        $childOrder = (int)$childOrder;
        $label = 'Acte de naissance - Enfant ' . ($childOrder + 1);
        $documentStmt = $pdo->prepare('SELECT COALESCE(adresse_url, chemin_stockage) FROM documents_agent WHERE id_agent = :agent AND nom_doc = :nom');
        $documentStmt->execute([':agent' => $idAgent, ':nom' => $label]);
        $documentUrls = $documentStmt->fetchAll(PDO::FETCH_COLUMN);

        $pdo->prepare('DELETE FROM documents_agent WHERE id_agent = :agent AND nom_doc = :nom')->execute([':agent' => $idAgent, ':nom' => $label]);
        $pdo->prepare('DELETE FROM enfants_agent WHERE id_enfant = :child AND id_agent = :agent')->execute([':child' => $childId, ':agent' => $idAgent]);

        $remainingStmt = $pdo->prepare('SELECT id_enfant, ordre_enfant FROM enfants_agent WHERE id_agent = :agent ORDER BY ordre_enfant, id_enfant');
        $remainingStmt->execute([':agent' => $idAgent]);
        $remainingChildren = $remainingStmt->fetchAll(PDO::FETCH_ASSOC);
        $maxOrder = $remainingChildren ? max(array_map(static fn (array $child): int => (int)$child['ordre_enfant'], $remainingChildren)) : 0;
        $temporaryBase = $maxOrder + count($remainingChildren) + 1;
        $updateOrderStmt = $pdo->prepare('UPDATE enfants_agent SET ordre_enfant = :new_order WHERE id_enfant = :child AND id_agent = :agent');
        $updateDocumentLabelStmt = $pdo->prepare('UPDATE documents_agent SET nom_doc = :new_name, nom_original = :new_name WHERE id_agent = :agent AND nom_doc = :old_name');
        foreach ($remainingChildren as $index => $remainingChild) {
            $oldOrder = (int)$remainingChild['ordre_enfant'];
            $temporaryOrder = $temporaryBase + $index;
            $updateOrderStmt->execute([':new_order' => $temporaryOrder, ':child' => (int)$remainingChild['id_enfant'], ':agent' => $idAgent]);
            $updateDocumentLabelStmt->execute([
                ':new_name' => 'Acte de naissance - Enfant ' . ($temporaryOrder + 1),
                ':agent' => $idAgent,
                ':old_name' => 'Acte de naissance - Enfant ' . ($oldOrder + 1),
            ]);
        }
        foreach ($remainingChildren as $index => $remainingChild) {
            $temporaryOrder = $temporaryBase + $index;
            $updateOrderStmt->execute([':new_order' => $index, ':child' => (int)$remainingChild['id_enfant'], ':agent' => $idAgent]);
            $updateDocumentLabelStmt->execute([
                ':new_name' => 'Acte de naissance - Enfant ' . ($index + 1),
                ':agent' => $idAgent,
                ':old_name' => 'Acte de naissance - Enfant ' . ($temporaryOrder + 1),
            ]);
        }

        $pdo->commit();
        foreach ($documentUrls as $documentUrl) {
            removeFamilyFile((string)$documentUrl);
        }
        echo json_encode(['success' => true]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

if (($_POST['action'] ?? '') === 'save_parent') {
    // Mise à jour d’un parent (père ou mère) dans le dossier familial.
    try {
        $type = trim((string)($_POST['type_parent'] ?? ''));
        $nom = trim((string)($_POST['nom'] ?? ''));
        $prenom = trim((string)($_POST['prenom'] ?? ''));
        $telephone = trim((string)($_POST['telephone'] ?? ''));
        if (!in_array($type, ['Père', 'Mère'], true)) {
            throw new FamilyValidationException('Parent invalide.');
        }
        if ($nom === '' || $prenom === '' || $telephone === '') {
            throw new FamilyValidationException('Le nom, le prénom et le téléphone sont obligatoires.');
        }
        $parentType = $type === 'Père' ? 'pere' : 'mere';
        $stmt = $pdo->prepare('SELECT id_parent FROM parents_agent WHERE id_agent = :agent AND lien_parent = :type LIMIT 1');
        $stmt->execute([':agent' => $idAgent, ':type' => $parentType]);
        $idParent = $stmt->fetchColumn();
        $params = [':agent' => $idAgent, ':type' => $parentType, ':nom' => $nom, ':prenom' => $prenom, ':telephone' => $telephone];
        if ($idParent) {
            $params[':id'] = $idParent;
            $pdo->prepare('UPDATE parents_agent SET nom = :nom, prenom = :prenom, telephone = :telephone WHERE id_parent = :id AND id_agent = :agent')->execute($params);
        } else {
            $pdo->prepare('INSERT INTO parents_agent (id_agent, lien_parent, nom, prenom, telephone) VALUES (:agent, :type, :nom, :prenom, :telephone)')->execute($params);
        }
        echo json_encode(['success' => true, 'type_parent' => $type]);
    } catch (Throwable $e) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}
