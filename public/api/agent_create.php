<?php
/** Crée un agent, sa période initiale et ses éventuels fichiers de recrutement. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
// Permissions: only users with 'agents.create' can create agents
requirePermission('agents.create');
header('Content-Type: application/json; charset=utf-8');

const AGENT_DATE_PATTERN = '/^\d{4}-\d{2}-\d{2}$/';

class AgentCreationException extends RuntimeException
{
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée']);
    exit;
}

$pdo = getPDO();

// Crée ou retrouve un poste existant pour lier un agent à son poste courant.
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

// Crée ou retrouve un service existant pour rattacher l’agent à sa structure.
function resolveServiceId(PDO $pdo, string $libelle): ?int {
    $libelle = trim($libelle);
    if ($libelle === '') {
        return null;
    }
    $stmt = $pdo->prepare("SELECT id_structure FROM structures WHERE nom = :libelle AND type = 'service' AND parent_id IS NOT NULL ORDER BY id_structure LIMIT 1");
    $stmt->execute([':libelle' => $libelle]);
    return (int)$stmt->fetchColumn() ?: null;
}

// Normalise le nom du dossier personnel de l’agent pour le stockage des documents et photos.
function sanitizeAgentFolderName(string $nom, string $prenom): string {
    $folder = trim($nom . ' ' . $prenom);
    $folder = iconv('UTF-8', 'ASCII//TRANSLIT', $folder) ?: $folder;
    $folder = preg_replace('/[^A-Za-z0-9]+/', '-', $folder);
    $folder = trim($folder, '-');
    return $folder !== '' ? strtolower($folder) : 'agent';
}

// Génère un dossier unique pour l’agent, en évitant les collisions et en préservant l’archivage des fichiers.
function resolveNewAgentFolderName(int $idAgent, string $nom, string $prenom): string {
    $folder = sanitizeAgentFolderName($nom, $prenom);
    $base = __DIR__ . '/../uploads/agents/';
    if (!file_exists($base . $folder)) {
        return $folder;
    }
    return $folder . '-' . $idAgent;
}

$nom             = trim($_POST['nom'] ?? '');
$prenom          = trim($_POST['prenom'] ?? '');
$dateNaiss       = trim($_POST['date_naiss'] ?? '');
$lieuNaiss       = trim($_POST['lieu_naiss'] ?? '');
$sexe            = trim($_POST['sexe'] ?? '');
$nationalite     = trim($_POST['nationalite'] ?? '');
$numeroCarteProfessionnelle = trim($_POST['numero_carte_professionnelle'] ?? '');
$nombreEnfant    = trim($_POST['nombre_enfant'] ?? '');
$idSituationFam  = (int)($_POST['id_situation_familiale'] ?? 0) ?: null;
$conjointNom     = trim($_POST['conjoint_nom'] ?? '');
$conjointPrenom  = trim($_POST['conjoint_prenom'] ?? '');
$conjointTelephone = trim($_POST['conjoint_telephone'] ?? '');
$conjointProfession = trim($_POST['conjoint_profession'] ?? '');
$telephone       = trim($_POST['telephone'] ?? '');
$email           = trim($_POST['email'] ?? '');
$adresse         = trim($_POST['adresse'] ?? '');
$dateEntree      = trim($_POST['date_entree'] ?? '');
$dateDebutContrat = trim($_POST['date_debut_contrat'] ?? '');
$dateFinContrat   = trim($_POST['date_fin_contrat'] ?? '');
$idDirection                   = (int)($_POST['id_direction'] ?? 0) ?: null;
$typeStructure                 = strtolower(trim((string)($_POST['type_structure'] ?? 'direction')));
$posteLibelle                  = trim($_POST['poste_libelle'] ?? '');
$serviceLibelle                = trim($_POST['service_libelle'] ?? '');
$idPoste = $posteLibelle !== '' ? resolvePosteId($pdo, $posteLibelle) : null;
$idPoste ??= (int)($_POST['id_poste'] ?? 0) ?: null;
$idService = array_key_exists('id_service', $_POST)
    ? ((int)$_POST['id_service'] ?: null)
    : ($serviceLibelle !== '' ? resolveServiceId($pdo, $serviceLibelle) : null);
$idContrat                     = (int)($_POST['id_contrat'] ?? 0) ?: null;
$idAffectation                 = (int)($_POST['id_affectation'] ?? 0) ?: null;

$errors = [];
if ($nom === '') { $errors[] = 'Le nom est obligatoire.'; }
if ($prenom === '') { $errors[] = 'Le prénom est obligatoire.'; }
if (!in_array($typeStructure, ['direction', 'cellule', 'parc', 'agence'], true)) { $errors[] = 'Type de structure invalide.'; }
if ($sexe !== '' && !in_array($sexe, ['M', 'F'], true)) { $errors[] = 'Sexe invalide.'; }
if ($nombreEnfant !== '' && !preg_match('/^\d+$/', $nombreEnfant)) { $errors[] = 'Le nombre d\'enfants doit être un entier positif ou nul.'; }
if ($idSituationFam !== null) {
    $situationStmt = $pdo->prepare('SELECT libelle FROM situations_familiales WHERE id_situation = :id LIMIT 1');
    $situationStmt->execute([':id' => $idSituationFam]);
    $situationLabel = (string)$situationStmt->fetchColumn();
    $normalizedSituation = strtolower(trim(iconv('UTF-8', 'ASCII//TRANSLIT', $situationLabel) ?: $situationLabel));
    if ($normalizedSituation !== 'marie' && $normalizedSituation !== 'marie(e)') {
        $conjointNom = $conjointPrenom = $conjointTelephone = $conjointProfession = '';
    }
}
if ($idDirection !== null && $idService !== null) {
    $structureStmt = $pdo->prepare('SELECT type FROM structures WHERE id_structure = :id LIMIT 1');
    $structureStmt->execute([':id' => $idDirection]);
    if ((string)$structureStmt->fetchColumn() !== $typeStructure) {
        $errors[] = 'La structure sélectionnée ne correspond pas au type choisi.';
    }
    $serviceDirectionStmt = $pdo->prepare('SELECT parent_id FROM structures WHERE id_structure = :service AND type = \'service\' LIMIT 1');
    $serviceDirectionStmt->execute([':service' => $idService]);
    if ((int)$serviceDirectionStmt->fetchColumn() !== $idDirection) {
        $errors[] = 'Le service sélectionné ne correspond pas à la direction choisie.';
    }
}
if ($idDirection !== null && $idService === null) {
    $structureStmt = $pdo->prepare('SELECT type FROM structures WHERE id_structure = :id LIMIT 1');
    $structureStmt->execute([':id' => $idDirection]);
    if ((string)$structureStmt->fetchColumn() !== $typeStructure) {
        $errors[] = 'La structure sélectionnée ne correspond pas au type choisi.';
    }
}
if ($idService !== null && $idDirection === null) {
    $errors[] = 'Sélectionnez une direction avant de choisir un service.';
}
if ($typeStructure !== 'direction' && $idService !== null) {
    $errors[] = 'Seule une direction peut être rattachée à un service.';
}
if ($dateEntree !== '' && !preg_match(AGENT_DATE_PATTERN, $dateEntree)) { $errors[] = 'Date d\'entrée invalide.'; }
if ($dateDebutContrat !== '' && !preg_match(AGENT_DATE_PATTERN, $dateDebutContrat)) { $errors[] = 'Date de début de contrat invalide.'; }
if ($dateFinContrat !== '' && !preg_match(AGENT_DATE_PATTERN, $dateFinContrat)) { $errors[] = 'Date de fin de contrat invalide.'; }
if ($dateDebutContrat !== '' && $dateFinContrat !== '' && $dateFinContrat < $dateDebutContrat) { $errors[] = 'La date de fin de contrat doit être postérieure ou égale à la date de début.'; }

// Le statut est automatique : un agent sans contrat en cours est inactif.
$today = date('Y-m-d');
$contractStart = $dateDebutContrat ?: ($dateEntree ?: $today);
$statut = ($idContrat !== null
    && $contractStart <= $today
    && ($dateFinContrat === '' || $dateFinContrat >= $today)) ? 'Actif' : 'Inactif';
$idStatut = null;
try {
    $statutStmt = $pdo->prepare('SELECT id_statut FROM statuts_agent WHERE libelle = :statut LIMIT 1');
    $statutStmt->execute([':statut' => $statut]);
    $idStatut = (int)$statutStmt->fetchColumn() ?: null;
    if (!$idStatut) {
        $insertStatusStmt = $pdo->prepare('INSERT INTO statuts_agent (libelle) VALUES (:libelle)
            ON DUPLICATE KEY UPDATE id_statut = LAST_INSERT_ID(id_statut)');
        $insertStatusStmt->execute([':libelle' => $statut]);
        $idStatut = (int)$pdo->lastInsertId();
    }
    if (!$idStatut) { $errors[] = 'Le statut automatique est introuvable.'; }
} catch (PDOException $e) {
    $errors[] = 'La table de référence statuts est introuvable.';
}

// ---- documents de recrutement téléversables (optionnels) ----
$documentLabels = ['CV', 'Couverture sociale', 'Dossier médical', 'Demande', "Pièce d'identité", 'Acte de naissance'];
$allowedDocMimes = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
$maxDocSize = 5 * 1024 * 1024; // 5 Mo

// ---- Validation de la photo (optionnelle) — le déplacement se fait après création de l'agent ----
$photoUpload = null;
if (!empty($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
    $file = $_FILES['photo'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Erreur lors du téléversement de la photo.';
    } elseif ($file['size'] > 3 * 1024 * 1024) {
        $errors[] = 'La photo dépasse la taille maximale autorisée (3 Mo).';
    } else {
        $allowedPhoto = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime = mime_content_type($file['tmp_name']);
        if (!isset($allowedPhoto[$mime])) {
            $errors[] = 'Format de photo non supporté (JPG, PNG ou WEBP uniquement).';
        } else {
            $photoUpload = ['tmp_name' => $file['tmp_name'], 'ext' => $allowedPhoto[$mime]];
        }
    }
}

// ---- Validation des documents de recrutement (optionnels) ----
$documentsUpload = [];
$recruitmentTypes = is_array($_POST['recruitment_types'] ?? null) ? $_POST['recruitment_types'] : [];
$recruitmentFiles = $_FILES['recruitment_files'] ?? null;
foreach ($recruitmentTypes as $index => $label) {
    $label = trim((string)$label);
    if (!in_array($label, $documentLabels, true) || isset($documentsUpload[$label])) {
        $errors[] = 'Type de document de recrutement invalide ou dupliqué.';
        continue;
    }
    $file = [
        'error' => $recruitmentFiles['error'][$index] ?? UPLOAD_ERR_NO_FILE,
        'size' => $recruitmentFiles['size'][$index] ?? 0,
        'tmp_name' => $recruitmentFiles['tmp_name'][$index] ?? '',
    ];
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        $errors[] = "Le fichier du document « $label » est manquant.";
        continue;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = "Erreur lors du téléversement du document « $label ».";
        continue;
    }
    if ($file['size'] > $maxDocSize) {
        $errors[] = "Le document « $label » dépasse la taille maximale autorisée (5 Mo).";
        continue;
    }
    $mime = mime_content_type($file['tmp_name']);
    if (!isset($allowedDocMimes[$mime])) {
        $errors[] = "Format non supporté pour « $label » (PDF, JPG ou PNG uniquement).";
        continue;
    }
    $documentsUpload[$label] = [
        'tmp_name' => $file['tmp_name'],
        'size'     => $file['size'],
        'mime'     => $mime,
        'ext'      => $allowedDocMimes[$mime],
        'type_doc' => $label,
    ];
}

if ($errors) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => implode(' ', $errors)]);
    exit;
}

$idStructure = $idService ?? $idDirection;

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('INSERT INTO agents
        (nom, prenom, date_naissance, lieu_naissance, sexe, nationalite, numero_carte_professionnelle, telephone, email, adresse, date_entree)
        VALUES (:nom, :prenom, :date_naissance, :lieu_naissance, :sexe, :nationalite, :numero_carte_professionnelle, :telephone, :email, :adresse, :date_entree)');
    $stmt->execute([
        ':nom' => $nom,
        ':prenom' => $prenom,
        ':date_naissance' => $dateNaiss ?: null,
        ':lieu_naissance' => $lieuNaiss ?: null,
        ':sexe' => $sexe ?: null,
        ':nationalite' => $nationalite ?: null,
        ':numero_carte_professionnelle' => $numeroCarteProfessionnelle !== '' ? $numeroCarteProfessionnelle : null,
        ':telephone' => $telephone ?: null,
        ':email' => $email ?: null,
        ':adresse' => $adresse ?: null,
        ':date_entree' => $dateEntree ?: date('Y-m-d'),
    ]);
    $idAgent = (int)$pdo->lastInsertId();

    if ($idSituationFam !== null) {
        $pdo->prepare('INSERT INTO historique_situation_familiale (id_agent, id_situation, date_debut) VALUES (:agent, :situation, :date_debut)')
            ->execute([':agent' => $idAgent, ':situation' => $idSituationFam, ':date_debut' => $dateEntree ?: date('Y-m-d')]);
    }
    if ($conjointNom !== '' && $conjointPrenom !== '') {
        $pdo->prepare('INSERT INTO conjoints_agent (id_agent, nom, prenom, telephone, profession, date_debut_union) VALUES (:agent, :nom, :prenom, :telephone, :profession, :date_debut)')
            ->execute([
                ':agent' => $idAgent,
                ':nom' => $conjointNom,
                ':prenom' => $conjointPrenom,
                ':telephone' => $conjointTelephone ?: null,
                ':profession' => $conjointProfession ?: null,
                ':date_debut' => $dateEntree ?: date('Y-m-d'),
            ]);
    }

    // ---- Dossier personnalisé de l'agent : uploads/agents/{nom-prenom}/ ----
    // Tous les documents téléversés pour cet agent (photo + documents de recrutement) y sont regroupés.
    $agentFolder = resolveNewAgentFolderName($idAgent, $nom, $prenom);
    $agentDir = __DIR__ . '/../uploads/agents/' . $agentFolder;
    if (!is_dir($agentDir) && !mkdir($agentDir, 0755, true)) {
        throw new AgentCreationException("Impossible de créer le dossier personnel de l'agent.");
    }

    // Déplacement de la photo dans le dossier de l'agent
    if ($photoUpload) {
        $photoFilename = 'photo.' . $photoUpload['ext'];
        if (!move_uploaded_file($photoUpload['tmp_name'], $agentDir . '/' . $photoFilename)) {
            throw new AgentCreationException('Impossible d\'enregistrer la photo sur le serveur.');
        }
        $photoRelPath = 'uploads/agents/' . $agentFolder . '/' . $photoFilename;
        $updPhoto = $pdo->prepare('UPDATE agents SET photo_chemin = :photo WHERE id_agent = :id');
        $updPhoto->execute([':photo' => $photoRelPath, ':id' => $idAgent]);
    }

    // Enregistrement des documents de recrutement dans le dossier de l'agent et dans la table documents
    if ($documentsUpload) {
        $docStmt = $pdo->prepare('INSERT INTO documents_agent (id_agent, id_type_document, nom_doc, type_doc, nom_original, chemin_stockage, adresse_url, type_mime, taille_octets, empreinte_sha256, televerse_par)
            VALUES (:id_agent, :id_type_document, :nom_doc, :type_doc, :nom_original, :chemin_stockage, :url, :mime_type, :taille_octets, :empreinte_sha256, :uploaded_by)');
        $typeStmt = $pdo->prepare('INSERT INTO types_document (libelle) VALUES (:libelle)
            ON DUPLICATE KEY UPDATE id_type_document = LAST_INSERT_ID(id_type_document)');
        foreach ($documentsUpload as $doc) {
            $slug = preg_replace('/[^a-z0-9]+/i', '_', $doc['type_doc']);
            $filename = strtolower($slug) . '_' . bin2hex(random_bytes(6)) . '.' . $doc['ext'];
            if (!move_uploaded_file($doc['tmp_name'], $agentDir . '/' . $filename)) {
                throw new AgentCreationException('Impossible d\'enregistrer le document « ' . $doc['type_doc'] . ' ».');
            }
            $storedPath = 'uploads/agents/' . $agentFolder . '/' . $filename;
            $typeStmt->execute([':libelle' => $doc['type_doc']]);
            $documentTypeId = (int)$pdo->lastInsertId();
            $docStmt->execute([
                ':id_agent' => $idAgent,
                ':id_type_document' => $documentTypeId,
                ':nom_doc'  => $doc['type_doc'],
                ':type_doc' => $doc['type_doc'],
                ':url'      => $storedPath,
                ':nom_original' => $doc['type_doc'],
                ':chemin_stockage' => $storedPath,
                ':mime_type' => $doc['mime'] ?? null,
                ':taille_octets' => $doc['size'] ?? null,
                ':empreinte_sha256' => hash_file('sha256', $agentDir . '/' . $filename),
                ':uploaded_by' => (int)(currentUser()['id'] ?? 0) ?: null,
            ]);
        }
    }

    // On initialise l’historique de contrat de l’agent en créant sa première période.
    // Les valeurs non renseignées restent NULL, ce qui permet de conserver la trace sans casser l’intégrité du dossier.
    $stmt2 = $pdo->prepare('INSERT INTO periodes_agent (id_agent, id_poste, id_type_contrat, id_structure, id_lieu, id_statut, date_debut, date_fin)
        VALUES (:id_agent, :id_poste, :id_contrat, :id_structure, :id_lieu, :id_statut, :date_debut, :date_fin)');
    $stmt2->execute([
        ':id_agent' => $idAgent,
        ':id_poste' => $idPoste,
        ':id_contrat' => $idContrat,
        ':id_structure' => $idStructure,
        ':id_lieu' => $idAffectation,
        ':id_statut' => $idStatut,
        ':date_debut' => $dateDebutContrat ?: ($dateEntree ?: date('Y-m-d')),
        ':date_fin' => $dateFinContrat ?: null,
    ]);

    $pdo->commit();

    echo json_encode(['success' => true, 'id' => $idAgent, 'matricule' => 'ANPN' . str_pad($idAgent, 3, '0', STR_PAD_LEFT)]);
} catch (Throwable $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
