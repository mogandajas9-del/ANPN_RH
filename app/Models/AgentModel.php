<?php

namespace ANPN\Models;

use PDO;

final class AgentModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function alerts(int $agentId): ?array
    {
        $statement = $this->pdo->prepare(
            "SELECT a.telephone, a.email, COALESCE(aa.libelle_statut, 'Inactif') AS statut
             FROM agents a
             LEFT JOIN agents_actuels aa ON aa.id_agent = a.id_agent
             WHERE a.id_agent = :id"
        );
        $statement->execute([':id' => $agentId]);
        $agent = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$agent) {
            return null;
        }

        $alerts = [];
        if (empty($agent['telephone']) && empty($agent['email'])) {
            $alerts[] = ['ok' => false, 'text' => 'Coordonnées incomplètes (téléphone et email manquants)'];
        }
        if (in_array($agent['statut'], ['Congé', 'Conge', 'Permission'], true)) {
            $alerts[] = ['ok' => false, 'text' => 'Agent actuellement en ' . strtolower($agent['statut'])];
        }

        $leaveStatement = $this->pdo->prepare(
            "SELECT aa.libelle_statut AS type_conge, aa.date_debut, aa.date_fin
             FROM agents_actuels aa
             WHERE aa.id_agent = :id
               AND UPPER(aa.libelle_statut) IN ('CONGÉ', 'CONGE', 'PERMISSION')
             ORDER BY aa.date_debut DESC"
        );
        $leaveStatement->execute([':id' => $agentId]);
        foreach ($leaveStatement->fetchAll(PDO::FETCH_ASSOC) as $leave) {
            if (empty($leave['date_fin']) || $leave['date_fin'] >= date('Y-m-d')) {
                $alerts[] = ['ok' => false, 'text' => $leave['type_conge'] . ' en cours'];
            }
        }

        $contractStatement = $this->pdo->prepare(
            'SELECT aa.date_debut, aa.date_fin, aa.libelle_type_contrat
             FROM agents_actuels aa
             WHERE aa.id_agent = :id
               AND aa.date_fin IS NOT NULL
               AND aa.date_fin >= CURDATE()
               AND aa.date_debut <= CURDATE()
             ORDER BY aa.date_fin ASC
             LIMIT 1'
        );
        $contractStatement->execute([':id' => $agentId]);
        $contract = $contractStatement->fetch(PDO::FETCH_ASSOC);
        if ($contract && $contract['date_fin'] <= date('Y-m-d', strtotime('+21 days'))) {
            $label = $contract['libelle_type_contrat']
                ? ' (' . $contract['libelle_type_contrat'] . ')'
                : '';
            $alerts[] = [
                'ok' => false,
                'text' => 'Contrat en cours' . $label . ' arrive à terme le '
                    . date('d/m/Y', strtotime($contract['date_fin'])),
            ];
        }

        return $alerts ?: [['ok' => true, 'text' => 'Aucune alerte pour cet agent']];
    }

    public function updateStatus(int $agentId): void
    {
        $activeContract = $this->pdo->prepare(
            'SELECT id_periode FROM periodes_agent
             WHERE id_agent = ? AND id_type_contrat IS NOT NULL
               AND date_debut <= CURDATE() AND (date_fin IS NULL OR date_fin >= CURDATE())
             ORDER BY date_debut DESC, id_periode DESC LIMIT 1'
        );
        $activeContract->execute([$agentId]);
        $activeContractPeriodId = (int)$activeContract->fetchColumn() ?: null;

        $effectiveStatus = $activeContractPeriodId ? 'Actif' : 'Inactif';
        $findStatus = $this->pdo->prepare('SELECT id_statut FROM statuts_agent WHERE libelle = ?');
        $findStatus->execute([$effectiveStatus]);
        $statusId = (int)$findStatus->fetchColumn();
        if (!$statusId) {
            $this->pdo->prepare(
                'INSERT INTO statuts_agent (libelle) VALUES (?)
                 ON DUPLICATE KEY UPDATE id_statut = LAST_INSERT_ID(id_statut)'
            )->execute([$effectiveStatus]);
            $statusId = (int)$this->pdo->lastInsertId();
        }
        if (!$statusId) {
            throw new \RuntimeException('Statut invalide.');
        }

        $this->pdo->beginTransaction();
        try {
            $agent = $this->pdo->prepare('SELECT id_agent FROM agents WHERE id_agent = ? FOR UPDATE');
            $agent->execute([$agentId]);
            if ($agent->fetchColumn() === false) {
                throw new \RuntimeException('Agent introuvable.');
            }

            $period = $this->pdo->prepare(
                'SELECT * FROM periodes_agent
                 WHERE id_agent = ? AND date_debut <= CURDATE()
                   AND (date_fin IS NULL OR date_fin >= CURDATE())
                 ORDER BY date_debut DESC, id_periode DESC LIMIT 1'
            );
            $period->execute([$agentId]);
            $currentPeriod = $period->fetch(PDO::FETCH_ASSOC);
            if ($activeContractPeriodId) {
                $currentPeriod = ['id_periode' => $activeContractPeriodId, 'id_statut' => $statusId];
                $this->pdo->prepare('UPDATE periodes_agent SET id_statut = ? WHERE id_periode = ?')
                    ->execute([$statusId, $activeContractPeriodId]);
            }
            if ($currentPeriod) {
                if ((int)$currentPeriod['id_statut'] !== $statusId) {
                    $this->pdo->prepare('UPDATE periodes_agent SET id_statut = ? WHERE id_periode = ?')
                        ->execute([$statusId, $currentPeriod['id_periode']]);
                }
            } else {
                $this->pdo->prepare(
                    'INSERT INTO periodes_agent (id_agent, id_statut, date_debut) VALUES (?, ?, CURDATE())'
                )->execute([$agentId, $statusId]);
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }
}
