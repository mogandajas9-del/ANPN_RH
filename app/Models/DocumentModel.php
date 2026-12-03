<?php

namespace ANPN\Models;

use PDO;

final class DocumentModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function search(array $filters, int $page, int $perPage): array
    {
        $where = [];
        $parameters = [];
        if ($filters['agent'] !== '') {
            $where[] = '(a.nom LIKE :agent_nom OR a.prenom LIKE :agent_prenom OR a.email LIKE :agent_email)';
            $pattern = '%' . $filters['agent'] . '%';
            $parameters[':agent_nom'] = $pattern;
            $parameters[':agent_prenom'] = $pattern;
            $parameters[':agent_email'] = $pattern;
        }
        if ($filters['type_id'] !== '') {
            $where[] = 'd.id_type_document = :type_id';
            $parameters[':type_id'] = (int)$filters['type_id'];
        } elseif ($filters['type'] !== '') {
            $where[] = 'd.type_doc LIKE :type';
            $parameters[':type'] = '%' . $filters['type'] . '%';
        }
        if ($filters['q'] !== '') {
            $where[] = '(d.nom_doc LIKE :q_nom OR d.adresse_url LIKE :q_url OR a.nom LIKE :q_nom_agent OR a.prenom LIKE :q_prenom_agent)';
            $pattern = '%' . $filters['q'] . '%';
            $parameters[':q_nom'] = $pattern;
            $parameters[':q_url'] = $pattern;
            $parameters[':q_nom_agent'] = $pattern;
            $parameters[':q_prenom_agent'] = $pattern;
        }

        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $count = $this->pdo->prepare(
            'SELECT COUNT(*) FROM documents_agent d
             INNER JOIN agents a ON a.id_agent = d.id_agent ' . $whereSql
        );
        $count->execute($parameters);
        $total = (int)$count->fetchColumn();
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $statement = $this->pdo->prepare(
            'SELECT d.id_document AS id, d.nom_doc,
                    COALESCE(dt.libelle, d.type_doc) AS type_doc,
                    d.adresse_url AS url, d.ajoute_le AS date_ajout,
                    a.id_agent, a.nom, a.prenom, a.email
             FROM documents_agent d
             INNER JOIN agents a ON a.id_agent = d.id_agent
             LEFT JOIN types_document dt ON dt.id_type_document = d.id_type_document
             ' . $whereSql . '
             ORDER BY d.ajoute_le DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($parameters as $key => $value) {
            $statement->bindValue($key, $value);
        }
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return [
            'data' => $statement->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }
}
