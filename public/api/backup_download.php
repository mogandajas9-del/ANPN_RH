<?php
/** Génère et télécharge une sauvegarde JSON des données autorisées. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/audit.php';
requireRole('Administrateur');

$pdo = getPDO();
ensureAuditTableExists($pdo);

$tables = [
    'roles', 'utilisateurs', 'structures', 'postes', 'types_contrat',
    'statuts_agent', 'lieux_affectation', 'agents', 'periodes_agent',
    'situations_familiales', 'historique_situation_familiale',
    'conjoints_agent', 'parents_agent', 'enfants_agent', 'types_document',
    'documents_agent', 'journal_audit', 'permissions', 'roles_permissions',
    'formations', 'equipements', 'avantages', 'agents_avantages',
];

$data = ['generated_at' => date('c'), 'tables' => []];
foreach ($tables as $table) {
    if (databaseTableExists($pdo, $table)) {
        $data['tables'][$table] = $pdo->query('SELECT * FROM `' . $table . '`')->fetchAll(PDO::FETCH_ASSOC);
    }
}

logAction('backup.download', 'backup', null, 'Export de la sauvegarde JSON');

$filename = 'anpn-backup-' . date('Ymd-His') . '.json';
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
