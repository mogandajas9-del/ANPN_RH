<?php

namespace ANPN\Models;

use PDO;

final class LookupModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function statuses(): array
    {
        return $this->pdo->query(
            'SELECT libelle AS libelle_statut FROM statuts_agent ORDER BY libelle'
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    public function contracts(int $agentId, bool $allContracts): array
    {
        if ($allContracts || $agentId <= 0) {
            return $this->allContracts();
        }

        $statement = $this->pdo->prepare(
            'SELECT DISTINCT c.id_type_contrat AS id, c.libelle
             FROM types_contrat c
             JOIN periodes_agent p ON p.id_type_contrat = c.id_type_contrat
             WHERE p.id_agent = :id_agent
             ORDER BY c.libelle'
        );
        $statement->execute([':id_agent' => $agentId]);
        $contracts = $statement->fetchAll(PDO::FETCH_ASSOC);
        return $contracts ?: $this->allContracts();
    }

    public function allContracts(): array
    {
        return $this->pdo->query(
            'SELECT id_type_contrat AS id, libelle FROM types_contrat ORDER BY libelle'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function positions(): array
    {
        return $this->pdo->query(
            'SELECT id_poste AS id, intitule AS libelle, id_structure
             FROM postes ORDER BY intitule'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function directions(): array
    {
        return $this->pdo->query(
            "SELECT id_structure AS id, nom AS libelle, type AS type_structure
             FROM structures
             WHERE type IN ('direction', 'cellule', 'parc', 'agence')
             ORDER BY type, nom"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function services(): array
    {
        return $this->pdo->query(
            "SELECT id_structure AS id, parent_id AS id_direction, nom AS libelle
             FROM structures WHERE type = 'service' ORDER BY nom"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function users(): array
    {
        return $this->pdo->query(
            'SELECT id_utilisateur AS id, nom, prenom, email
             FROM utilisateurs ORDER BY nom, prenom'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function assignments(): array
    {
        return $this->pdo->query(
            'SELECT id_lieu AS id, nom AS libelle
             FROM lieux_affectation ORDER BY nom'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function familySituations(): array
    {
        return $this->pdo->query(
            'SELECT id_situation AS id, libelle
             FROM situations_familiales ORDER BY libelle'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function documentTypes(): array
    {
        return $this->pdo->query(
            'SELECT id_type_document AS id, libelle
             FROM types_document ORDER BY libelle'
        )->fetchAll(PDO::FETCH_ASSOC);
    }
}
