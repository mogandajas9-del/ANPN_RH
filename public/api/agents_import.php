<?php
/** Importe des agents depuis un fichier CSV et journalise chaque création. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/audit.php';
requirePermission('agents.create');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée']);
    exit;
}

if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Aucun fichier CSV reçu']);
    exit;
}

$csv = file_get_contents($_FILES['file']['tmp_name']);
if ($csv === false) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Impossible de lire le fichier CSV']);
    exit;
}

$rows = preg_split('/\r\n|\n|\r/', trim($csv));
if (!$rows || count($rows) < 2) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Le fichier CSV doit contenir au moins une ligne d’en-tête et une ligne de données']);
    exit;
}

$headers = array_map('trim', str_getcsv(array_shift($rows), ';'));
$expectedColumns = ['nom', 'prenom', 'email', 'telephone', 'date_naiss', 'sexe', 'date_entree', 'date_debut_contrat', 'date_fin_contrat', 'poste', 'service', 'contrat', 'affectation', 'statut'];
$headerMap = array_change_key_case(array_flip($headers), CASE_LOWER);

foreach ($expectedColumns as $column) {
    if (!isset($headerMap[$column])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Colonne manquante dans l’en-tête : ' . $column]);
        exit;
    }
}

$pdo = getPDO();
$created = 0;
$errors = [];

/**
 * Résout ou crée une référence dans une table de référence métier.
 *
 * Cette méthode sert à l’import des postes, services, contrats, affectations et
 * autres libellés standardisés sans créer de doublons.
 */
function resolveReference(PDO $pdo, string $reference, string $value): ?int {
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    $definitions = [
        'poste' => ['postes', 'id_poste', 'intitule'],
        'service' => ['structures', 'id_structure', 'nom'],
        'contrat' => ['types_contrat', 'id_type_contrat', 'libelle'],
        'affectation' => ['lieux_affectation', 'id_lieu', 'nom'],
    ];
    if (!isset($definitions[$reference])) {
        throw new InvalidArgumentException('Référentiel inconnu.');
    }
    [$table, $idField, $field] = $definitions[$reference];
    $whereType = $reference === 'service' ? " AND type = 'service'" : '';
    $stmt = $pdo->prepare("SELECT {$idField} FROM {$table} WHERE {$field} = :value{$whereType} LIMIT 1");
    $stmt->execute([':value' => $value]);
    $id = (int)$stmt->fetchColumn();
    if ($id > 0) {
        return $id;
    }
    if ($reference === 'service') {
        $insert = $pdo->prepare("INSERT INTO structures (nom, type) VALUES (:value, 'service')");
    } elseif ($reference === 'poste') {
        $insert = $pdo->prepare('INSERT INTO postes (intitule) VALUES (:value)');
    } elseif ($reference === 'contrat') {
        $insert = $pdo->prepare('INSERT INTO types_contrat (libelle) VALUES (:value)');
    } else {
        $insert = $pdo->prepare('INSERT INTO lieux_affectation (nom) VALUES (:value)');
    }
    $insert->execute([':value' => $value]);
    return (int)$pdo->lastInsertId();
}

$statutCache = [];
/**
 * Résout ou crée un statut à partir d’un libellé texte.
 *
 * Le cache local évite de relancer des requêtes identiques sur les lignes d’un
 * même CSV, ce qui accélère la création massive d’agents.
 */
function resolveStatutId(PDO $pdo, string $value) {
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    global $statutCache;
    $key = mb_strtolower($value);
    if (isset($statutCache[$key])) {
        return $statutCache[$key];
    }
    $stmt = $pdo->prepare('SELECT id_statut FROM statuts_agent WHERE LOWER(libelle) = :value LIMIT 1');
    $stmt->execute([':value' => $key]);
    $id = (int)$stmt->fetchColumn();
    if ($id === 0) {
        $stmt = $pdo->prepare('INSERT INTO statuts_agent (libelle) VALUES (:value)
            ON DUPLICATE KEY UPDATE id_statut = LAST_INSERT_ID(id_statut)');
        $stmt->execute([':value' => $value]);
        $id = (int)$pdo->lastInsertId();
    }
    $statutCache[$key] = $id;
    return $id;
}

try {
    $pdo->beginTransaction();
    foreach ($rows as $rowIndex => $line) {
        if (trim($line) === '') {
            continue;
        }
        $cols = array_map('trim', str_getcsv($line, ';'));
        if (count($cols) !== count($headers)) {
            $errors[] = 'Ligne ' . ($rowIndex + 2) . ' : nombre de colonnes incorrect';
            continue;
        }

        $data = [];
        foreach ($expectedColumns as $column) {
            $data[$column] = $cols[$headerMap[$column]] ?? '';
        }

        if ($data['nom'] === '' || $data['prenom'] === '' || $data['email'] === '') {
            $errors[] = 'Ligne ' . ($rowIndex + 2) . ' : nom, prénom et email sont requis';
            continue;
        }
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Ligne ' . ($rowIndex + 2) . ' : email invalide';
            continue;
        }

        $check = $pdo->prepare('SELECT COUNT(*) FROM utilisateurs WHERE email = :email');
        $check->execute([':email' => $data['email']]);
        if ((int)$check->fetchColumn() > 0) {
            $errors[] = 'Ligne ' . ($rowIndex + 2) . ' : email déjà utilisé';
            continue;
        }

        $idPoste = resolveReference($pdo, 'poste', $data['poste']);
        $idStructure = resolveReference($pdo, 'service', $data['service']);
        $idContrat = resolveReference($pdo, 'contrat', $data['contrat']);
        $idAffectation = resolveReference($pdo, 'affectation', $data['affectation']);
        $idStatut = resolveStatutId($pdo, $data['statut'] ?: 'Actif');

        // Création du profil agent principal.
        $stmt = $pdo->prepare('INSERT INTO agents (nom, prenom, date_naissance, sexe, telephone, email, date_entree)
            VALUES (:nom, :prenom, :date_naissance, :sexe, :telephone, :email, :date_entree)');
        $stmt->execute([
            ':nom' => $data['nom'],
            ':prenom' => $data['prenom'],
            ':date_naissance' => $data['date_naiss'] ?: null,
            ':sexe' => in_array($data['sexe'], ['M', 'F'], true) ? $data['sexe'] : null,
            ':telephone' => $data['telephone'] ?: null,
            ':email' => $data['email'],
            ':date_entree' => $data['date_entree'] ?: date('Y-m-d'),
        ]);

        $idAgent = (int)$pdo->lastInsertId();
        // L’import crée immédiatement une période initiale pour engager le
        // contrat, le poste, le service et l’affectation de l’agent.
        $stmt2 = $pdo->prepare('INSERT INTO periodes_agent (id_agent, id_poste, id_type_contrat, id_structure, id_lieu, id_statut, date_debut, date_fin)
            VALUES (:id_agent, :id_poste, :id_contrat, :id_structure, :id_lieu, :id_statut, :date_debut, :date_fin)');
        $stmt2->execute([
            ':id_agent' => $idAgent,
            ':id_poste' => $idPoste,
            ':id_contrat' => $idContrat,
            ':id_structure' => $idStructure,
            ':id_lieu' => $idAffectation,
            ':id_statut' => $idStatut,
            ':date_debut' => $data['date_debut_contrat'] ?: ($data['date_entree'] ?: date('Y-m-d')),
            ':date_fin' => $data['date_fin_contrat'] ?: null,
        ]);

        logAction('agents.import', 'agent', $idAgent, 'Import CSV ligne ' . ($rowIndex + 2));
        $created++;
    }

    $pdo->commit();
    echo json_encode(['success' => true, 'created' => $created, 'errors' => $errors]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Import impossible : ' . $e->getMessage()]);
}
