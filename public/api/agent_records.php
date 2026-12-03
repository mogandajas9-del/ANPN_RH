<?php
/** API CRUD des éléments du dossier agent : contrats, formations, congés et documents. */
require_once __DIR__ . '/../../config/database.php';
header('Content-Type: application/json; charset=utf-8');

const AGENT_UPLOADS_DIRECTORY = '/../uploads/agents/';
const AGENT_UPLOADS_URL = 'uploads/agents/';
const STATUS_LOOKUP_SQL = 'SELECT id_statut FROM statuts_agent WHERE libelle = ? LIMIT 1';

class AgentRecordException extends RuntimeException
{
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
$pdo = getPDO();
$action = $_POST['action'] ?? '';
require_once __DIR__ . '/../../includes/auth.php';
// require specific permissions per action
if ($action === 'delete') {
    requirePermission('agents.delete');
} else {
    requirePermission('agents.edit');
}
$idAgent = (int)($_POST['id_agent'] ?? 0);
if (!$idAgent) { http_response_code(400); echo json_encode(['success'=>false,'error'=>'Agent non spécifié']); exit; }

function sanitizeAgentFolderName(string $nom, string $prenom): string {
    $folder = trim($nom . ' ' . $prenom);
    $folder = iconv('UTF-8', 'ASCII//TRANSLIT', $folder) ?: $folder;
    $folder = preg_replace('/[^A-Za-z0-9]+/', '-', $folder);
    $folder = trim($folder, '-');
    return $folder !== '' ? strtolower($folder) : 'agent';
}

function resolveAgentUploadFolderName(PDO $pdo, int $idAgent): string {
    $stmt = $pdo->prepare('SELECT nom, prenom FROM agents WHERE id_agent = ? LIMIT 1');
    $stmt->execute([$idAgent]);
    $agent = $stmt->fetch(PDO::FETCH_ASSOC);
    $folder = 'agent';
    if ($agent) {
        $folder = sanitizeAgentFolderName($agent['nom'], $agent['prenom']);
    }
    $base = __DIR__ . AGENT_UPLOADS_DIRECTORY;
    if ($folder && is_dir($base . $folder)) {
        return $folder;
    }
    if (is_dir($base . $idAgent)) {
        return (string)$idAgent;
    }
    return $folder;
}

function value($key) { return trim($_POST[$key] ?? ''); }
function nullable($key) { $v = value($key); return $v === '' ? null : $v; }
function removeLocalFile($url) {
    $root = realpath(__DIR__ . '/../uploads/agents');
    $file = realpath(__DIR__ . '/../' . ltrim((string)$url, '/'));
    if ($root && $file && str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file)) {
        unlink($file);
    }
}

function resolveDocumentTypeId(PDO $pdo, string $label): int
{
    $pdo->prepare('INSERT INTO types_document (libelle) VALUES (:label)
        ON DUPLICATE KEY UPDATE id_type_document = LAST_INSERT_ID(id_type_document)')
        ->execute([':label' => $label]);
    return (int)$pdo->lastInsertId();
}

function insertAgentDocument(PDO $pdo, int $idAgent, string $label, string $path, string $mime, int $size, string $hash, ?int $uploadedBy = null, ?string $originalName = null): void
{
    $typeId = resolveDocumentTypeId($pdo, $label);
    $stmt = $pdo->prepare('INSERT INTO documents_agent
        (id_agent, id_type_document, nom_doc, type_doc, nom_original, chemin_stockage, adresse_url, type_mime, taille_octets, empreinte_sha256, televerse_par)
        VALUES (:agent, :type_id, :name, :type, :original, :path, :url, :mime, :size, :hash, :user)');
    $stmt->execute([
        ':agent' => $idAgent,
        ':type_id' => $typeId,
        ':name' => $label,
        ':type' => $label,
        ':original' => $originalName ?? $label,
        ':path' => $path,
        ':url' => $path,
        ':mime' => $mime,
        ':size' => $size,
        ':hash' => $hash,
        ':user' => $uploadedBy,
    ]);
}

/**
 * Construit un nom de fichier sûr à partir du titre saisi dans le dossier agent.
 *
 * Les caractères interdits par Windows et les espaces inutiles sont retirés,
 * mais les espaces entre les mots sont conservés pour garder un nom lisible.
 * Un suffixe est ajouté si un fichier portant déjà ce nom existe.
 */
function resolveDocumentFileName(string $documentName, string $extension, string $directory): string
{
    $baseName = trim($documentName);
    $baseName = preg_replace('~[<>:"\\/|?*\x00-\x1F]~u', '', $baseName) ?: '';
    $baseName = trim($baseName, " .\t\n\r\0\x0B");
    $baseName = preg_replace('/\s+/u', ' ', $baseName) ?: '';
    if ($baseName === '') {
        $baseName = 'document';
    }

    // Windows réserve certains noms de périphériques, même avec une extension.
    if (preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])$/iu', $baseName)) {
        $baseName = 'document_' . $baseName;
    }

    $extension = strtolower(ltrim($extension, '.'));
    $candidate = $baseName . ($extension !== '' ? '.' . $extension : '');
    $counter = 2;
    while (is_file($directory . DIRECTORY_SEPARATOR . $candidate)) {
        $candidate = $baseName . ' (' . $counter++ . ')' . ($extension !== '' ? '.' . $extension : '');
    }

    return $candidate;
}

// Recalcule le statut courant d’un agent à partir de sa dernière période active, des congés et des formations.
function syncAgentCurrentStatus(PDO $pdo, int $idAgent): void {
    $periodStmt = $pdo->prepare("SELECT per.id_periode, per.id_type_contrat AS id_contrat, s.libelle AS libelle_statut FROM periodes_agent per JOIN statuts_agent s ON s.id_statut = per.id_statut WHERE per.id_agent = :id AND per.date_debut <= CURDATE() AND (per.date_fin IS NULL OR per.date_fin >= CURDATE()) ORDER BY per.date_debut DESC");
    $periodStmt->execute([':id' => $idAgent]);
    $activePeriods = $periodStmt->fetchAll(PDO::FETCH_ASSOC);
    $activeContractId = null;
    $statusLabel = null;
    foreach ($activePeriods as $period) {
        if (in_array($period['libelle_statut'], ['Congé', 'Conge', 'Permission'], true)) {
            $statusLabel = $period['libelle_statut'];
            break;
        }
    }
    if ($statusLabel === null) {
        if (databaseTableExists($pdo, 'formations')) {
            $formationStmt = $pdo->prepare('SELECT 1 FROM formations WHERE id_agent = :id AND date_debut <= CURDATE() AND (date_fin IS NULL OR date_fin >= CURDATE()) LIMIT 1');
            $formationStmt->execute([':id' => $idAgent]);
            if ($formationStmt->fetchColumn()) {
                $statusLabel = 'Formation';
            }
        }
    }
    if ($statusLabel === null) {
        foreach ($activePeriods as $period) {
            if ($period['id_contrat'] !== null) {
                $activeContractId = (int)$period['id_periode'];
                $statusLabel = 'Actif';
                break;
            }
        }
    }
    $statusLabel ??= 'Inactif';
    $statusStmt = $pdo->prepare('SELECT id_statut FROM statuts_agent WHERE libelle = :libelle LIMIT 1');
    $statusStmt->execute([':libelle' => $statusLabel]);
    $currentStatus = (int)$statusStmt->fetchColumn() ?: null;
    if (!$currentStatus && $statusLabel === 'Inactif') {
        $pdo->prepare('INSERT INTO statuts_agent (libelle) VALUES (:libelle)
            ON DUPLICATE KEY UPDATE id_statut = LAST_INSERT_ID(id_statut)')
            ->execute([':libelle' => 'Inactif']);
        $currentStatus = (int)$pdo->lastInsertId();
    }
    if ($activeContractId && $currentStatus) {
        $pdo->prepare('UPDATE periodes_agent SET id_statut = :id_statut WHERE id_periode = :id')->execute([':id_statut' => $currentStatus, ':id' => $activeContractId]);
    }
}

try {
    // Mise à jour des coordonnées de l’agent.
    if ($action === 'coord_save') {
        $field = value('field');
        if (!in_array($field, ['adresse', 'telephone', 'email'], true)) {
            throw new AgentRecordException('Champ de coordonnées invalide.');
        }
        $pdo->prepare("UPDATE agents SET $field = :value WHERE id_agent = :id")->execute([':value'=>nullable('value'), ':id'=>$idAgent]);
    // Enregistrement ou modification d’une période d’emploi, avec recalcul du statut courant.
    } elseif ($action === 'periode_save') {
        $id = (int)($_POST['id'] ?? 0);
        $statutName = trim($_POST['statut'] ?? '');
        $contractId = (int)($_POST['id_contrat'] ?? 0) ?: null;
        $dateDebut = nullable('date_debut');
        $dateFin = nullable('date_fin');
        if ($contractId !== null) {
            $today = date('Y-m-d');
            $autoStatus = $dateDebut !== null && $dateDebut <= $today && ($dateFin === null || $dateFin >= $today) ? 'Actif' : 'Inactif';
            $stmtStatut = $pdo->prepare('SELECT id_statut FROM statuts_agent WHERE libelle = ? LIMIT 1');
            $stmtStatut->execute([$autoStatus]);
            $idStatut = (int)$stmtStatut->fetchColumn() ?: null;
            if (!$idStatut) {
                $pdo->prepare('INSERT INTO statuts_agent (libelle) VALUES (?)
                    ON DUPLICATE KEY UPDATE id_statut = LAST_INSERT_ID(id_statut)')
                    ->execute([$autoStatus]);
                $idStatut = (int)$pdo->lastInsertId();
            }
            if (!$idStatut) throw new RuntimeException('Statut automatique introuvable.');
        } elseif ($statutName !== '') {
            $stmtStatut = $pdo->prepare('SELECT id_statut FROM statuts_agent WHERE libelle = ? LIMIT 1');
            $stmtStatut->execute([$statutName]);
            $idStatut = (int)$stmtStatut->fetchColumn() ?: null;
            if (!$idStatut) throw new RuntimeException('Statut de congé invalide dans le référentiel statuts.');
        } else {
            $statut = $pdo->prepare('SELECT id_statut FROM periodes_agent WHERE id_agent = ? AND date_fin IS NULL ORDER BY date_debut DESC, id_periode DESC LIMIT 1');
            $statut->execute([$idAgent]);
            $idStatut = (int)$statut->fetchColumn() ?: null;
            if (!$idStatut) throw new RuntimeException('Statut de l’agent introuvable dans le référentiel statuts.');
        }
        $idPoste = null;
        if (array_key_exists('poste_libelle', $_POST)) {
            $posteLibelle = trim($_POST['poste_libelle']);
            if ($posteLibelle !== '') {
                $stmtPoste = $pdo->prepare('SELECT id_poste FROM postes WHERE intitule = :libelle LIMIT 1');
                $stmtPoste->execute([':libelle' => $posteLibelle]);
                $idPoste = (int)$stmtPoste->fetchColumn();
                if (!$idPoste) {
                    $pdo->prepare('INSERT INTO postes (intitule) VALUES (:libelle)')->execute([':libelle' => $posteLibelle]);
                    $idPoste = (int)$pdo->lastInsertId();
                }
            }
        } else {
            $idPoste = (int)($_POST['id_poste'] ?? 0) ?: null;
        }
        $idAffectation = (int)($_POST['id_affectation'] ?? 0) ?: null;
        $requireJustificatif = trim($_POST['require_justificatif'] ?? '');
        $data = [':agent'=>$idAgent, ':poste'=>$idPoste, ':contrat'=>$contractId, ':affectation'=>$idAffectation, ':statut'=>$idStatut, ':debut'=>$dateDebut, ':fin'=>$dateFin];
        if (!$data[':debut']) throw new RuntimeException('La date de début est obligatoire.');
        if ($id) { $data[':id']=$id; $pdo->prepare('UPDATE periodes_agent SET id_poste=:poste,id_type_contrat=:contrat,id_lieu=:affectation,id_statut=:statut,date_debut=:debut,date_fin=:fin WHERE id_periode=:id AND id_agent=:agent')->execute($data); }
        else $pdo->prepare('INSERT INTO periodes_agent (id_agent,id_poste,id_type_contrat,id_lieu,id_statut,date_debut,date_fin) VALUES (:agent,:poste,:contrat,:affectation,:statut,:debut,:fin)')->execute($data);

        syncAgentCurrentStatus($pdo, $idAgent);

        $needsJustificatif = in_array($statutName, ['Congé', 'Permission'], true) || $requireJustificatif === '1';
        if ($needsJustificatif && (empty($_FILES['justificatif_file']) || $_FILES['justificatif_file']['error'] === UPLOAD_ERR_NO_FILE)) {
            throw new RuntimeException('Un justificatif est requis pour les congés, permissions et affectations.');
        }
        if (!empty($_FILES['contract_file']) && $_FILES['contract_file']['error'] !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES['contract_file'];
            $allowed = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
            if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Erreur lors du téléversement du contrat physique.');
            if ($f['size'] > 5 * 1024 * 1024) throw new RuntimeException('Le contrat physique dépasse 5 Mo.');
            $mime = mime_content_type($f['tmp_name']);
            if (!isset($allowed[$mime])) throw new RuntimeException('Type de fichier invalide pour le contrat physique.');
            $folderName = resolveAgentUploadFolderName($pdo, $idAgent);
            $dir = __DIR__ . AGENT_UPLOADS_DIRECTORY . $folderName;
            if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('Impossible de créer le dossier de l\'agent.');
            $filename = 'contrat_physique_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
            if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $filename)) throw new RuntimeException('Impossible de déplacer le contrat physique.');
            $url = AGENT_UPLOADS_URL . $folderName . '/' . $filename;
            $storedHash = hash_file('sha256', $dir . '/' . $filename);
            if ($storedHash === false) throw new RuntimeException('Impossible de calculer l’empreinte du contrat physique.');
            insertAgentDocument($pdo, $idAgent, 'Contrat physique', $url, $mime, (int)$f['size'], $storedHash, null, basename((string)($f['name'] ?? 'Contrat physique')));
        }
        if (!empty($_FILES['justificatif_file']) && $_FILES['justificatif_file']['error'] !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES['justificatif_file'];
            $allowed = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
            if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Erreur lors du téléversement du justificatif.');
            if ($f['size'] > 5 * 1024 * 1024) throw new RuntimeException('Le justificatif dépasse 5 Mo.');
            $mime = mime_content_type($f['tmp_name']);
            if (!isset($allowed[$mime])) throw new RuntimeException('Type de fichier invalide pour le justificatif.');
            $folderName = resolveAgentUploadFolderName($pdo, $idAgent);
            $dir = __DIR__ . AGENT_UPLOADS_DIRECTORY . $folderName;
            if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('Impossible de créer le dossier de l\'agent.');
            $filename = 'justificatif_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
            if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $filename)) throw new RuntimeException('Impossible de déplacer le justificatif.');
            $url = AGENT_UPLOADS_URL . $folderName . '/' . $filename;
            $docLabel = 'Justificatif';
            if ($statutName === 'Congé') {
                $docLabel = 'Justificatif de congé';
            } elseif ($statutName === 'Permission') {
                $docLabel = 'Justificatif de permission';
            } elseif ($idAffectation !== null) {
                $docLabel = 'Justificatif d\'affectation';
            }
            $storedHash = hash_file('sha256', $dir . '/' . $filename);
            if ($storedHash === false) throw new RuntimeException('Impossible de calculer l’empreinte du justificatif.');
            insertAgentDocument($pdo, $idAgent, $docLabel, $url, $mime, (int)$f['size'], $storedHash, null, basename((string)($f['name'] ?? $docLabel)));
        }
    // Ajout ou mise à jour d’une formation, puis recalcul du statut de l’agent.
    } elseif ($action === 'formation_save') {
        if (!databaseTableExists($pdo, 'formations')) {
            throw new RuntimeException('Le module de formation n’est pas installé dans la base de données.');
        }
        $id=(int)($_POST['id']??0); $data=[':agent'=>$idAgent,':intitule'=>value('intitule'),':organisme'=>nullable('organisme'),':debut'=>nullable('date_debut'),':fin'=>nullable('date_fin')];
        if (!$data[':intitule'] || !$data[':debut']) throw new RuntimeException('L’intitulé et la date de début sont obligatoires.');
        if ($id) { $data[':id']=$id; $pdo->prepare('UPDATE formations SET intitule=:intitule,organisme=:organisme,date_debut=:debut,date_fin=:fin WHERE id_formation=:id AND id_agent=:agent')->execute($data); }
        else $pdo->prepare('INSERT INTO formations (id_agent,intitule,organisme,date_debut,date_fin) VALUES (:agent,:intitule,:organisme,:debut,:fin)')->execute($data);
        syncAgentCurrentStatus($pdo, $idAgent);
    // Ajout ou mise à jour d’un équipement affecté à l’agent.
    } elseif ($action === 'equipement_save') {
        if (!databaseTableExists($pdo, 'equipements')) {
            throw new RuntimeException('Le module d’équipement n’est pas installé dans la base de données.');
        }
        $id=(int)($_POST['id']??0); $categories=['Véhicule','Armement','Uniforme','Outils de travail']; $cat=value('categorie');
        if (!in_array($cat,$categories,true) || !value('designation')) throw new RuntimeException('La catégorie et la désignation sont obligatoires.');
        $data=[':agent'=>$idAgent,':cat'=>$cat,':designation'=>value('designation'),':attribution'=>nullable('date_attribution'),':retrait'=>nullable('date_retrait')];
        if ($id) { $data[':id']=$id; $pdo->prepare('UPDATE equipements SET categorie=:cat,designation=:designation,date_attribution=:attribution,date_retrait=:retrait WHERE id_equipement=:id AND id_agent=:agent')->execute($data); }
        else $pdo->prepare('INSERT INTO equipements (id_agent,categorie,designation,date_attribution,date_retrait) VALUES (:agent,:cat,:designation,:attribution,:retrait)')->execute($data);
    // Permet d’ajouter ou d’éditer un document de l’agent et de l’associer à une période de contrat si nécessaire.
    } elseif ($action === 'document_save') {
        $id=(int)($_POST['id']??0); $typeId=(int)($_POST['type_doc'] ?? 0); $name=value('nom_doc');
        if (!$typeId || !$name) throw new RuntimeException('Le nom et le type du document sont obligatoires.');
        $typeStmt = $pdo->prepare('SELECT libelle FROM types_document WHERE id_type_document = ? LIMIT 1');
        $typeStmt->execute([$typeId]);
        $typeLabel = $typeStmt->fetchColumn();
        if (!$typeLabel) throw new RuntimeException('Type de document introuvable dans la base.');
        $typeLabel = (string)$typeLabel;
        $row=null; if ($id) { $s=$pdo->prepare('SELECT * FROM documents_agent WHERE id_document=? AND id_agent=?'); $s->execute([$id,$idAgent]); $row=$s->fetch(); if(!$row) throw new RuntimeException('Document introuvable.'); }
        $url=$row['adresse_url']??null;
        $originalName = $row['nom_original'] ?? null;
        $storedMime = $row['type_mime'] ?? null;
        $storedSize = $row['taille_octets'] ?? null;
        $storedHash = $row['empreinte_sha256'] ?? null;
        $uploadedBy = (int)(currentUser()['id'] ?? 0) ?: null;
        if (!empty($_FILES['file']) && $_FILES['file']['error'] !== UPLOAD_ERR_NO_FILE) {
            $f=$_FILES['file']; $allowed=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'];
            $storedMime = mime_content_type($f['tmp_name']);
            if ($f['error']!==UPLOAD_ERR_OK || $f['size']>5*1024*1024 || !isset($allowed[$storedMime])) throw new RuntimeException('Fichier invalide (PDF, JPG ou PNG, 5 Mo maximum).');
            $folderName = resolveAgentUploadFolderName($pdo, $idAgent);
            $dir=__DIR__.AGENT_UPLOADS_DIRECTORY.$folderName; if(!is_dir($dir) && !mkdir($dir,0755,true)) throw new AgentRecordException('Dossier agent inaccessible.');
            $filename = resolveDocumentFileName($name, $allowed[$storedMime], $dir);
            if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$filename)) throw new RuntimeException('Téléversement impossible.');
            if($url) removeLocalFile($url);
            $url='uploads/agents/'.$folderName.'/'.$filename;
            $originalName = basename((string)($f['name'] ?? $name));
            $storedSize = (int)$f['size'];
            $storedHash = hash_file('sha256', $dir.'/'.$filename);
            if ($storedHash === false) throw new RuntimeException('Impossible de calculer l’empreinte du document.');
        }
        if (!$id && !$url) throw new RuntimeException('Sélectionnez un fichier à téléverser.');
        if ($id) {
            $pdo->prepare('UPDATE documents_agent
                SET nom_doc = :name, type_doc = :type, id_type_document = :type_id,
                    adresse_url = :url, nom_original = :original, chemin_stockage = :path,
                    type_mime = :mime, taille_octets = :size, empreinte_sha256 = :hash,
                    televerse_par = :user
                WHERE id_document = :id AND id_agent = :agent')
                ->execute([
                    ':name' => $name, ':type' => $typeLabel, ':type_id' => $typeId,
                    ':url' => $url, ':original' => $originalName ?: basename((string)$url),
                    ':path' => $url, ':mime' => $storedMime, ':size' => $storedSize,
                    ':hash' => $storedHash, ':user' => $uploadedBy, ':id' => $id, ':agent' => $idAgent,
                ]);
        } else {
            $pdo->prepare('INSERT INTO documents_agent
                (id_agent, nom_doc, type_doc, id_type_document, adresse_url, nom_original,
                 chemin_stockage, type_mime, taille_octets, empreinte_sha256, televerse_par)
                VALUES (:agent, :name, :type, :type_id, :url, :original,
                        :path, :mime, :size, :hash, :user)')
                ->execute([
                    ':agent' => $idAgent, ':name' => $name, ':type' => $typeLabel,
                    ':type_id' => $typeId, ':url' => $url,
                    ':original' => $originalName ?: basename((string)$url), ':path' => $url,
                    ':mime' => $storedMime, ':size' => $storedSize, ':hash' => $storedHash,
                    ':user' => $uploadedBy,
                ]);
        }
        if (mb_strtolower(trim((string)$typeLabel), 'UTF-8') === 'contrat' && !$id) {
            $idContrat = (int)($_POST['id_contrat'] ?? 0) ?: null;
            $idPoste = (int)($_POST['id_poste'] ?? 0) ?: null;
            $idAffectation = (int)($_POST['id_affectation'] ?? 0) ?: null;
            $dateDebut = nullable('date_debut');
            if (!$dateDebut || !$idContrat) throw new RuntimeException('Le contrat, le poste et la date de début sont obligatoires.');
            $statusStmt = $pdo->prepare('SELECT id_statut FROM statuts_agent WHERE libelle = ? LIMIT 1');
            $today = date('Y-m-d');
            $statusStmt->execute([$dateDebut <= $today && (nullable('date_fin') === null || nullable('date_fin') >= $today) ? 'Actif' : 'Inactif']);
            $idStatut = (int)$statusStmt->fetchColumn() ?: null;
            if (!$idStatut) throw new RuntimeException('Statut de période invalide.');
            $pdo->prepare('INSERT INTO periodes_agent (id_agent,id_poste,id_type_contrat,id_lieu,id_statut,date_debut,date_fin) VALUES (?,?,?,?,?,?,?)')
                ->execute([$idAgent,$idPoste,$idContrat,$idAffectation,$idStatut,$dateDebut,nullable('date_fin')]);
            syncAgentCurrentStatus($pdo, $idAgent);
        }
    } elseif ($action === 'delete') {
        $type=value('type'); $id=(int)($_POST['id']??0);
        $map=['periode'=>['periodes_agent','id_periode'],'formation'=>['formations','id_formation'],'equipement'=>['equipements','id_equipement']];
        if ($type==='document') { $s=$pdo->prepare('SELECT COALESCE(adresse_url, chemin_stockage) FROM documents_agent WHERE id_document=? AND id_agent=?');$s->execute([$id,$idAgent]); if($r=$s->fetchColumn()) removeLocalFile($r); $pdo->prepare('DELETE FROM documents_agent WHERE id_document=? AND id_agent=?')->execute([$id,$idAgent]); }
        elseif ($type==='photo') { $s=$pdo->prepare('SELECT photo_chemin FROM agents WHERE id_agent=?');$s->execute([$idAgent]); if($r=$s->fetch()) removeLocalFile($r['photo_chemin']); $pdo->prepare('UPDATE agents SET photo_chemin=NULL WHERE id_agent=?')->execute([$idAgent]); }
        elseif(isset($map[$type])) {
            [$table,$key]=$map[$type];
            if ($type === 'formation' && !databaseTableExists($pdo, $table)) {
                throw new RuntimeException('Le module de formation n’est pas installé dans la base de données.');
            }
            if ($type === 'equipement' && !databaseTableExists($pdo, $table)) {
                throw new RuntimeException('Le module d’équipement n’est pas installé dans la base de données.');
            }
            $pdo->prepare("DELETE FROM $table WHERE $key=? AND id_agent=?")->execute([$id,$idAgent]);
            if (in_array($type, ['periode', 'formation'], true)) { syncAgentCurrentStatus($pdo, $idAgent); }
        }
        else throw new RuntimeException('Action invalide.');
    }
    echo json_encode(['success'=>true]);
} catch (Throwable $e) { http_response_code(422); echo json_encode(['success'=>false,'error'=>$e->getMessage()]); }
