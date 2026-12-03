<?php

namespace ANPN\Models;

use PDO;

final class SettingsModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function referenceData(bool $includeUsers): array
    {
        $contracts = $this->pdo->query(
            'SELECT id_type_contrat AS id_contrat, libelle AS libelle_type_contrat
             FROM types_contrat ORDER BY libelle'
        )->fetchAll(PDO::FETCH_ASSOC);
        $positions = $this->pdo->query(
            'SELECT p.id_poste, p.intitule AS libelle_poste, p.id_structure,
                    s.nom AS nom_structure, s.type AS type_structure
             FROM postes AS p
             LEFT JOIN structures AS s ON s.id_structure = p.id_structure
             ORDER BY p.intitule'
        )->fetchAll(PDO::FETCH_ASSOC);
        $positionStructures = $this->pdo->query(
            'SELECT s.id_structure, s.nom, s.type, parent.nom AS nom_parent
             FROM structures AS s
             LEFT JOIN structures AS parent ON parent.id_structure = s.parent_id
             ORDER BY s.type, parent.nom, s.nom'
        )->fetchAll(PDO::FETCH_ASSOC);
        $directions = $this->pdo->query(
            "SELECT id_structure AS id_direction, nom AS nom_direction, type AS type_structure
             FROM structures
             WHERE type IN ('direction', 'cellule', 'parc', 'agence')
             ORDER BY type, nom"
        )->fetchAll(PDO::FETCH_ASSOC);
        $documentTypes = $this->pdo->query(
            'SELECT id_type_document AS id, libelle FROM types_document ORDER BY libelle'
        )->fetchAll(PDO::FETCH_ASSOC);
        $roles = $this->pdo->query(
            'SELECT id_role AS id, nom AS nom_role FROM roles ORDER BY nom'
        )->fetchAll(PDO::FETCH_ASSOC);

        $users = [];
        $missingRoleCount = 0;
        $roleUserCounts = [];
        if ($includeUsers) {
            $users = $this->pdo->query(
                'SELECT id_utilisateur AS id, nom, prenom, email, id_role AS role_id
                 FROM utilisateurs ORDER BY nom, prenom'
            )->fetchAll(PDO::FETCH_ASSOC);
            foreach ($roles as $role) {
                $roleUserCounts[(int)$role['id']] = 0;
            }
            foreach ($users as $user) {
                $roleId = (int)($user['role_id'] ?? 0);
                if ($roleId > 0 && array_key_exists($roleId, $roleUserCounts)) {
                    $roleUserCounts[$roleId]++;
                }
            }
        }

        return [
            'contrats' => $contracts,
            'postes' => $positions,
            'posteStructures' => $positionStructures,
            'directions' => $directions,
            'documentTypes' => $documentTypes,
            'roles' => $roles,
            'utilisateurs' => $users,
            'missingRoleCount' => $missingRoleCount,
            'roleUserCounts' => $roleUserCounts,
        ];
    }
}
