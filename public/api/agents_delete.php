<?php
/** Supprime les agents sélectionnés et leurs données liées. */
require_once __DIR__ . '/../../config/database.php';
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../includes/auth.php';
requirePermission('agents.delete');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée']);
    exit;
}

$ids = $_POST['ids'] ?? [];
if (!is_array($ids) || count($ids) === 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Aucune sélection d\'agents fournie']);
    exit;
}

$ids = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
if (!$ids) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Sélection d\'agents invalide']);
    exit;
}

$pdo = getPDO();

/**
 * Normalise le nom de dossier associé à un agent afin d’identifier les fichiers
 * à supprimer de manière cohérente.
 */
function sanitizeAgentFolderName(string $nom, string $prenom): string {
    $folder = trim($nom . ' ' . $prenom);
    $folder = iconv('UTF-8', 'ASCII//TRANSLIT', $folder) ?: $folder;
    $folder = preg_replace('/[^A-Za-z0-9]+/', '-', $folder);
    $folder = trim($folder, '-');
    return $folder !== '' ? strtolower($folder) : 'agent';
}

/**
 * Résout le dossier physique associé à l’agent dans uploads/agents.
 */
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

/**
 * Supprime les fichiers physiques d’un agent et de son dossier de documents.
 *
 * Cette étape est exécutée avant la suppression en base pour éviter les objets
 * orphelins dans le système de fichiers.
 */
function deleteAgentFiles(int $idAgent): void {
    $pdo = getPDO();
    $folderName = resolveAgentUploadFolderName($pdo, $idAgent);
    $candidates = [
        __DIR__ . '/../uploads/agents/' . $idAgent,
        __DIR__ . '/../uploads/agents/' . $folderName,
    ];
    $seen = [];
    foreach ($candidates as $dir) {
        $dir = realpath($dir);
        if (!$dir || !is_dir($dir) || isset($seen[$dir])) {
            continue;
        }
        $seen[$dir] = true;
        $iterator = new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS);
        $files = new RecursiveIteratorIterator($iterator, RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            if ($file->isDir()) {
                @rmdir($file->getRealPath());
            } else {
                @unlink($file->getRealPath());
            }
        }
        @rmdir($dir);
    }
}

try {
    $pdo->beginTransaction();

    foreach ($ids as $idAgent) {
        // Suppression du contenu physique avant écriture métier pour garder la
        // cohérence entre les fichiers et les enregistrements.
        deleteAgentFiles($idAgent);
        
        // On supprime les données dépendantes avant l’agent lui-même :
        // formations, périodes, documents puis ligne principale.
        if (databaseTableExists($pdo, 'formations')) {
            $pdo->prepare('DELETE FROM formations WHERE id_agent = ?')->execute([$idAgent]);
        }
        $pdo->prepare('DELETE FROM periodes_agent WHERE id_agent = ?')->execute([$idAgent]);
        $pdo->prepare('DELETE FROM documents_agent WHERE id_agent = ?')->execute([$idAgent]);
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("DELETE FROM agents WHERE id_agent IN ($placeholders)");
    $stmt->execute($ids);

    $pdo->commit();
    echo json_encode(['success' => true, 'deleted' => $stmt->rowCount()]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Impossible de supprimer les agents : ' . $e->getMessage()]);
}
