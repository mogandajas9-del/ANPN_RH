<?php

namespace ANPN\Models;

use PDO;

final class AgentSectionsModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function load(int $agentId, string $group, string $tab): array
    {
        if ($group === 'admin' && $tab === 'contrats') {
            return ['rows' => $this->fetch('SELECT per.id_periode, per.id_poste, per.id_type_contrat AS id_contrat, per.id_lieu AS id_affectation, per.date_debut, per.date_fin, c.libelle AS libelle_type_contrat, p.intitule AS libelle_poste
                FROM periodes_agent per
                INNER JOIN types_contrat c ON per.id_type_contrat = c.id_type_contrat
                LEFT JOIN postes p ON per.id_poste = p.id_poste
                WHERE per.id_agent = :id ORDER BY (per.date_fin IS NULL OR per.date_fin >= CURDATE()) DESC, per.date_fin DESC, per.date_debut DESC', [':id' => $agentId])];
        }
        if ($group === 'admin' && $tab === 'historique') {
            return ['rows' => $this->fetch('SELECT per.id_periode, per.id_poste, per.id_type_contrat AS id_contrat, per.id_lieu AS id_affectation, per.date_debut, per.date_fin, p.intitule AS libelle_poste, aff.nom AS lieu_affectation
                FROM periodes_agent per
                INNER JOIN postes p ON per.id_poste = p.id_poste
                INNER JOIN lieux_affectation aff ON per.id_lieu = aff.id_lieu
                WHERE per.id_agent = :id ORDER BY (per.date_fin IS NULL OR per.date_fin >= CURDATE()) DESC, per.date_fin DESC, per.date_debut DESC', [':id' => $agentId])];
        }
        if ($group === 'structure' && $tab === 'postes') {
            return ['rows' => $this->fetch('SELECT per.id_periode, per.id_poste, per.id_type_contrat AS id_contrat, per.id_lieu AS id_affectation, per.date_debut, per.date_fin, p.intitule AS libelle_poste
                FROM periodes_agent per
                INNER JOIN postes p ON per.id_poste = p.id_poste
                WHERE per.id_agent = :id ORDER BY (per.date_fin IS NULL OR per.date_fin >= CURDATE()) DESC, per.date_fin DESC, per.date_debut DESC', [':id' => $agentId])];
        }
        if ($group === 'structure' && $tab === 'affectations') {
            return ['rows' => $this->fetch('SELECT per.id_periode, per.id_poste, per.id_type_contrat AS id_contrat, per.id_lieu AS id_affectation, per.date_debut, per.date_fin, aff.nom AS lieu_affectation, p.intitule AS libelle_poste
                FROM periodes_agent per
                INNER JOIN lieux_affectation aff ON per.id_lieu = aff.id_lieu
                LEFT JOIN postes p ON per.id_poste = p.id_poste
                WHERE per.id_agent = :id ORDER BY (per.date_fin IS NULL OR per.date_fin >= CURDATE()) DESC, per.date_fin DESC, per.date_debut DESC', [':id' => $agentId])];
        }
        if ($group === 'admin' && $tab === 'diplomes') {
            return ['rows' => $this->fetch("SELECT id_document AS id_doc, nom_doc, type_doc, ajoute_le AS date_ajout, adresse_url AS url FROM documents_agent WHERE id_agent = :id AND type_doc = 'Diplôme' ORDER BY ajoute_le DESC", [':id' => $agentId])];
        }
        if ($group === 'admin' && $tab === 'evaluations') {
            return ['rows' => $this->fetch("SELECT d.id_document AS id_doc, d.nom_doc, d.type_doc, d.ajoute_le AS date_ajout, d.adresse_url AS url
                FROM documents_agent d
                LEFT JOIN types_document dt ON dt.id_type_document = d.id_type_document
                WHERE d.id_agent = :id
                  AND LOWER(TRIM(COALESCE(dt.libelle, d.type_doc))) = 'evaluation'
                ORDER BY d.ajoute_le DESC, d.id_document DESC", [':id' => $agentId])];
        }
        if ($group === 'coord') {
            $statement = $this->pdo->prepare('SELECT adresse, telephone, email FROM agents WHERE id_agent = :id');
            $statement->execute([':id' => $agentId]);
            return ['agent' => $statement->fetch()];
        }
        if ($group === 'equip') {
            $categories = [
                'vehicule' => 'Véhicule',
                'armement' => 'Armement',
                'uniforme' => 'Uniforme',
                'outils' => 'Outils de travail',
            ];
            if (!isset($categories[$tab])) {
                return [];
            }
            if (!\databaseTableExists($this->pdo, 'equipements')) {
                return ['equipments_installed' => false];
            }
            return [
                'category' => $categories[$tab],
                'rows' => $this->fetch('SELECT id_equipement, designation, date_attribution, date_retrait FROM equipements WHERE id_agent = :id AND categorie = :cat ORDER BY date_attribution DESC', [':id' => $agentId, ':cat' => $categories[$tab]]),
            ];
        }
        return [];
    }

    private function fetch(string $sql, array $params): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }
}
