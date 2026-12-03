<?php

namespace ANPN\Models;

use PDO;

final class AuditModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function sessionDetails(string $sessionKey): array
    {
        $sessionKey = strtolower(trim($sessionKey));
        if (preg_match('/^[a-f0-9]{64}$/', $sessionKey) !== 1) {
            return ['session' => null, 'actions' => []];
        }

        \ensureAuditTableExists($this->pdo);
        $sessions = \getAuditSessionSummaries($this->pdo, $sessionKey);
        return [
            'session' => $sessions[0] ?? null,
            'actions' => \getAuditSessionActions($this->pdo, $sessionKey),
        ];
    }

    public function ensureInstalled(): void
    {
        \ensureAuditTableExists($this->pdo);
    }

    public function sessionSummaries(): array
    {
        return \getAuditSessionSummaries($this->pdo);
    }

    public function sessionActions(string $sessionKey): array
    {
        return \getAuditSessionActions($this->pdo, $sessionKey);
    }

    public function deleteEndedSessions(array $sessionKeys): int
    {
        $placeholders = implode(',', array_fill(0, count($sessionKeys), '?'));
        $statement = $this->pdo->prepare(
            'DELETE FROM journal_audit
             WHERE cle_session IN (' . $placeholders . ')
               AND cle_session NOT IN (
                   SELECT active_sessions.cle_session
                   FROM (
                       SELECT cle_session
                       FROM journal_audit
                       WHERE cle_session IN (' . $placeholders . ')
                       GROUP BY cle_session
                       HAVING MAX(CASE WHEN action = \'auth.logout\' THEN cree_le END) IS NULL
                          AND MAX(cree_le) >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
                   ) AS active_sessions
               )'
        );
        $statement->execute(array_merge($sessionKeys, $sessionKeys));
        return $statement->rowCount();
    }

    public function clearEvents(): void
    {
        $this->pdo->prepare('DELETE FROM journal_audit')->execute();
    }

    public function deleteEvent(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM journal_audit WHERE id_evenement = :id');
        $statement->execute([':id' => $id]);
        return $statement->rowCount() > 0;
    }

    public function deleteEvents(array $ids): int
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->pdo->prepare(
            'DELETE FROM journal_audit WHERE id_evenement IN (' . $placeholders . ')'
        );
        $statement->execute($ids);
        return $statement->rowCount();
    }

    public function search(array $filters, int $page, int $perPage): array
    {
        $where = ["action <> 'auth.activity'"];
        $parameters = [];
        if ($filters['action'] !== '') {
            $where[] = 'action = :action';
            $parameters[':action'] = $filters['action'];
        }
        if ($filters['target_type'] !== '') {
            $where[] = 'type_cible = :target_type';
            $parameters[':target_type'] = $filters['target_type'];
        }
        if ($filters['user_email'] !== '') {
            $where[] = 'email_utilisateur LIKE :user_email';
            $parameters[':user_email'] = '%' . $filters['user_email'] . '%';
        }
        if ($filters['q'] !== '') {
            $where[] = '(details LIKE :q OR action LIKE :q OR type_cible LIKE :q OR email_utilisateur LIKE :q)';
            $parameters[':q'] = '%' . $filters['q'] . '%';
        }
        $whereSql = 'WHERE ' . implode(' AND ', $where);
        $count = $this->pdo->prepare(
            'SELECT COUNT(*) FROM journal_audit ' . $whereSql
        );
        $count->execute($parameters);
        $total = (int)$count->fetchColumn();
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $statement = $this->pdo->prepare(
            'SELECT id_evenement AS id, cree_le AS created_at,
                    id_utilisateur AS user_id, email_utilisateur AS user_email,
                    action, type_cible AS target_type, id_cible AS target_id,
                    details, adresse_ip AS ip_address
             FROM journal_audit ' . $whereSql . '
             ORDER BY cree_le DESC LIMIT :limit OFFSET :offset'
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
