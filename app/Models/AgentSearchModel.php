<?php

namespace ANPN\Models;

use PDO;

final class AgentSearchModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function search(
        string $query,
        string $post,
        string $assignment,
        string $contract,
        string $status,
        int $page,
        ?int $perPage
    ): array {
        $where = [];
        $parameters = [];
        $formationStatusSql = \databaseTableExists($this->pdo, 'formations')
            ? "(SELECT 'Formation' FROM formations f
               WHERE f.id_agent = a.id_agent
                 AND f.date_debut <= CURDATE()
                 AND (f.date_fin IS NULL OR f.date_fin >= CURDATE())
               LIMIT 1)"
            : 'NULL';
        $computedStatusSql = "COALESCE(
            (SELECT 'Actif' FROM periodes_agent contrat
             WHERE contrat.id_agent = a.id_agent
               AND contrat.id_type_contrat IS NOT NULL
               AND contrat.date_debut <= CURDATE()
               AND (contrat.date_fin IS NULL OR contrat.date_fin >= CURDATE())
             ORDER BY contrat.date_debut DESC LIMIT 1),
            (SELECT aa.libelle_statut FROM agents_actuels aa
             WHERE aa.id_agent = a.id_agent
               AND aa.date_debut <= CURDATE()
               AND (aa.date_fin IS NULL OR aa.date_fin >= CURDATE())
               AND aa.libelle_statut IN ('Congé', 'Conge', 'Permission')
             ORDER BY aa.date_debut DESC LIMIT 1),
            $formationStatusSql,
            'Inactif'
        )";

        if ($query !== '') {
            $where[] = 'CONCAT_WS(\' \', CONCAT(\'ANPN\', LPAD(a.id_agent,3,\'0\')), a.nom, a.prenom, a.telephone, a.email) LIKE :q';
            $parameters[':q'] = '%' . $query . '%';
        }
        if ($post !== '') {
            $where[] = 'p_poste.intitule = :poste';
            $parameters[':poste'] = $post;
        }
        if ($assignment !== '') {
            $where[] = 'aff.nom = :affectation';
            $parameters[':affectation'] = $assignment;
        }
        if ($contract !== '') {
            $where[] = "(SELECT aa.libelle_type_contrat FROM agents_actuels aa
                         WHERE aa.id_agent = a.id_agent AND aa.id_contrat IS NOT NULL
                           AND aa.date_debut <= CURDATE()
                           AND (aa.date_fin IS NULL OR aa.date_fin >= CURDATE())
                         ORDER BY aa.date_debut DESC LIMIT 1) = :contrat";
            $parameters[':contrat'] = $contract;
        }
        if ($status !== '') {
            $where[] = $computedStatusSql . ' = :statut';
            $parameters[':statut'] = $status;
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $currentPeriodJoin = 'LEFT JOIN periodes_agent current_period
             ON current_period.id_periode = (
                 SELECT candidate_period.id_periode
                 FROM periodes_agent candidate_period
                 WHERE candidate_period.id_agent = a.id_agent
                   AND candidate_period.id_type_contrat IS NOT NULL
                   AND candidate_period.date_debut <= CURDATE()
                   AND (candidate_period.date_fin IS NULL OR candidate_period.date_fin >= CURDATE())
                 ORDER BY candidate_period.date_debut DESC, candidate_period.id_periode DESC
                 LIMIT 1
             )
             LEFT JOIN postes p_poste ON p_poste.id_poste = current_period.id_poste
             LEFT JOIN lieux_affectation aff ON aff.id_lieu = current_period.id_lieu';

        $count = $this->pdo->prepare(
            "SELECT COUNT(*) AS total
             FROM agents a
             $currentPeriodJoin
             $whereSql"
        );
        $count->execute($parameters);
        $total = (int)$count->fetchColumn();
        $totalPages = $perPage === null ? 1 : max(1, (int)ceil($total / $perPage));
        $page = $perPage === null ? 1 : min($page, $totalPages);
        $offset = $perPage === null ? 0 : ($page - 1) * $perPage;

        $sql = "SELECT a.id_agent, a.nom, a.prenom, a.date_naissance AS date_naiss,
                       a.sexe, a.telephone, a.email, $computedStatusSql AS statut,
                       p_poste.intitule AS poste_actuel, aff.nom AS affectation_actuelle
                FROM agents a
                $currentPeriodJoin
                $whereSql
                ORDER BY a.id_agent ASC";
        if ($perPage !== null) {
            $sql .= ' LIMIT :limit OFFSET :offset';
        }
        $statement = $this->pdo->prepare($sql);
        foreach ($parameters as $key => $value) {
            $statement->bindValue($key, $value);
        }
        if ($perPage !== null) {
            $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        }
        $statement->execute();

        return [
            'rows' => $statement->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => $totalPages,
            'allResults' => $perPage === null,
        ];
    }
}
