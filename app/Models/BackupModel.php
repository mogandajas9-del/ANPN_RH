<?php

namespace ANPN\Models;

use PDO;

final class BackupModel
{
    private const TABLES = [
        'roles', 'utilisateurs', 'structures', 'postes', 'types_contrat',
        'statuts_agent', 'lieux_affectation', 'agents', 'periodes_agent',
        'situations_familiales', 'historique_situation_familiale',
        'conjoints_agent', 'parents_agent', 'enfants_agent', 'types_document',
        'documents_agent', 'journal_audit', 'permissions', 'roles_permissions',
        'formations', 'equipements', 'avantages', 'agents_avantages',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    public function snapshot(): array
    {
        \ensureAuditTableExists($this->pdo);
        $data = ['generated_at' => date('c'), 'tables' => []];
        foreach (self::TABLES as $table) {
            if (\databaseTableExists($this->pdo, $table)) {
                $data['tables'][$table] = $this->pdo
                    ->query('SELECT * FROM `' . $table . '`')
                    ->fetchAll(PDO::FETCH_ASSOC);
            }
        }
        return $data;
    }
}
