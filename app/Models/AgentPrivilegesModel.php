<?php

namespace ANPN\Models;

use PDO;
use RuntimeException;

final class AgentPrivilegesModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function assertTablesInstalled(): void
    {
        if (!\databaseTableExists($this->pdo, 'avantages')
            || !\databaseTableExists($this->pdo, 'agents_avantages')) {
            throw new RuntimeException('Le module des avantages n’est pas installé dans la base de données.');
        }
    }

    public function assignedTo(int $agentId): array
    {
        $all = $this->pdo->query(
            'SELECT id_avantage, libelle_avantage FROM avantages ORDER BY libelle_avantage'
        )->fetchAll(PDO::FETCH_ASSOC);
        $assigned = $this->pdo->prepare(
            'SELECT aa.id_attribution, aa.id_avantage, a.libelle_avantage, aa.date_attribution
             FROM agents_avantages aa
             JOIN avantages a ON a.id_avantage = aa.id_avantage
             WHERE aa.id_agent = ? AND aa.date_retrait IS NULL
             ORDER BY a.libelle_avantage'
        );
        $assigned->execute([$agentId]);
        return ['all' => $all, 'assigned' => $assigned->fetchAll(PDO::FETCH_ASSOC)];
    }

    public function create(int $agentId, string $label): void
    {
        $statement = $this->pdo->prepare(
            'SELECT id_avantage FROM avantages WHERE libelle_avantage = ?'
        );
        $statement->execute([$label]);
        $privilegeId = (int)$statement->fetchColumn();
        if (!$privilegeId) {
            $this->pdo->prepare('INSERT INTO avantages (libelle_avantage) VALUES (?)')
                ->execute([$label]);
            $privilegeId = (int)$this->pdo->lastInsertId();
        }
        $this->pdo->prepare(
            'INSERT INTO agents_avantages (id_agent, id_avantage, date_attribution)
             SELECT ?, ?, CURDATE()
             WHERE NOT EXISTS (
                 SELECT 1 FROM agents_avantages
                 WHERE id_agent = ? AND id_avantage = ? AND date_retrait IS NULL
             )'
        )->execute([$agentId, $privilegeId, $agentId, $privilegeId]);
    }

    public function change(int $agentId, int $privilegeId, string $action): void
    {
        $name = $this->pdo->prepare(
            'SELECT libelle_avantage FROM avantages WHERE id_avantage = ?'
        );
        $name->execute([$privilegeId]);
        if (!$name->fetchColumn()) {
            throw new RuntimeException('Privilège introuvable.');
        }

        if ($action === 'add') {
            $check = $this->pdo->prepare(
                'SELECT id_attribution FROM agents_avantages
                 WHERE id_agent = ? AND id_avantage = ? AND date_retrait IS NULL'
            );
            $check->execute([$agentId, $privilegeId]);
            if (!$check->fetchColumn()) {
                $this->pdo->prepare(
                    'INSERT INTO agents_avantages (id_agent, id_avantage, date_attribution)
                     VALUES (?, ?, CURDATE())'
                )->execute([$agentId, $privilegeId]);
            }
            return;
        }
        if ($action === 'remove') {
            $this->pdo->prepare(
                'UPDATE agents_avantages SET date_retrait = CURDATE()
                 WHERE id_agent = ? AND id_avantage = ? AND date_retrait IS NULL'
            )->execute([$agentId, $privilegeId]);
            return;
        }
        throw new RuntimeException('Action invalide.');
    }
}
