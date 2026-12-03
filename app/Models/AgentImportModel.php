<?php

namespace ANPN\Models;

use PDO;

final class AgentImportModel
{
    private array $statusCache = [];

    public function __construct(private PDO $pdo)
    {
    }

    public function import(array $rows, array $headers, array $headerMap, array $expectedColumns): array
    {
        $created = 0;
        $errors = [];
        try {
            $this->pdo->beginTransaction();
            foreach ($rows as $rowIndex => $line) {
                if (trim($line) === '') {
                    continue;
                }
                $columns = array_map('trim', str_getcsv($line, ';'));
                if (count($columns) !== count($headers)) {
                    $errors[] = 'Ligne ' . ($rowIndex + 2) . ' : nombre de colonnes incorrect';
                    continue;
                }

                $data = [];
                foreach ($expectedColumns as $column) {
                    $data[$column] = $columns[$headerMap[$column]] ?? '';
                }
                if ($data['nom'] === '' || $data['prenom'] === '' || $data['email'] === '') {
                    $errors[] = 'Ligne ' . ($rowIndex + 2) . ' : nom, prénom et email sont requis';
                    continue;
                }
                if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'Ligne ' . ($rowIndex + 2) . ' : email invalide';
                    continue;
                }

                $check = $this->pdo->prepare('SELECT COUNT(*) FROM utilisateurs WHERE email = :email');
                $check->execute([':email' => $data['email']]);
                if ((int)$check->fetchColumn() > 0) {
                    $errors[] = 'Ligne ' . ($rowIndex + 2) . ' : email déjà utilisé';
                    continue;
                }

                $posteId = $this->resolveReference('poste', $data['poste']);
                $structureId = $this->resolveReference('service', $data['service']);
                $contractId = $this->resolveReference('contrat', $data['contrat']);
                $affectationId = $this->resolveReference('affectation', $data['affectation']);
                $statusId = $this->resolveStatusId($data['statut'] ?: 'Actif');

                $statement = $this->pdo->prepare(
                    'INSERT INTO agents (nom, prenom, date_naissance, sexe, telephone, email, date_entree)
                     VALUES (:nom, :prenom, :date_naissance, :sexe, :telephone, :email, :date_entree)'
                );
                $statement->execute([
                    ':nom' => $data['nom'],
                    ':prenom' => $data['prenom'],
                    ':date_naissance' => $data['date_naiss'] ?: null,
                    ':sexe' => in_array($data['sexe'], ['M', 'F'], true) ? $data['sexe'] : null,
                    ':telephone' => $data['telephone'] ?: null,
                    ':email' => $data['email'],
                    ':date_entree' => $data['date_entree'] ?: date('Y-m-d'),
                ]);
                $agentId = (int)$this->pdo->lastInsertId();

                $period = $this->pdo->prepare(
                    'INSERT INTO periodes_agent (id_agent, id_poste, id_type_contrat, id_structure, id_lieu, id_statut, date_debut, date_fin)
                     VALUES (:id_agent, :id_poste, :id_contrat, :id_structure, :id_lieu, :id_statut, :date_debut, :date_fin)'
                );
                $period->execute([
                    ':id_agent' => $agentId,
                    ':id_poste' => $posteId,
                    ':id_contrat' => $contractId,
                    ':id_structure' => $structureId,
                    ':id_lieu' => $affectationId,
                    ':id_statut' => $statusId,
                    ':date_debut' => $data['date_debut_contrat'] ?: ($data['date_entree'] ?: date('Y-m-d')),
                    ':date_fin' => $data['date_fin_contrat'] ?: null,
                ]);
                \logAction('agents.import', 'agent', $agentId, 'Import CSV ligne ' . ($rowIndex + 2));
                $created++;
            }
            $this->pdo->commit();
            return ['created' => $created, 'errors' => $errors];
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function resolveReference(string $reference, string $value): ?int
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $definitions = [
            'poste' => ['postes', 'id_poste', 'intitule'],
            'service' => ['structures', 'id_structure', 'nom'],
            'contrat' => ['types_contrat', 'id_type_contrat', 'libelle'],
            'affectation' => ['lieux_affectation', 'id_lieu', 'nom'],
        ];
        if (!isset($definitions[$reference])) {
            throw new \InvalidArgumentException('Référentiel inconnu.');
        }
        [$table, $idField, $field] = $definitions[$reference];
        $whereType = $reference === 'service' ? " AND type = 'service'" : '';
        $statement = $this->pdo->prepare(
            "SELECT {$idField} FROM {$table} WHERE {$field} = :value{$whereType} LIMIT 1"
        );
        $statement->execute([':value' => $value]);
        $id = (int)$statement->fetchColumn();
        if ($id > 0) {
            return $id;
        }
        if ($reference === 'service') {
            $insert = $this->pdo->prepare("INSERT INTO structures (nom, type) VALUES (:value, 'service')");
        } elseif ($reference === 'poste') {
            $insert = $this->pdo->prepare('INSERT INTO postes (intitule) VALUES (:value)');
        } elseif ($reference === 'contrat') {
            $insert = $this->pdo->prepare('INSERT INTO types_contrat (libelle) VALUES (:value)');
        } else {
            $insert = $this->pdo->prepare('INSERT INTO lieux_affectation (nom) VALUES (:value)');
        }
        $insert->execute([':value' => $value]);
        return (int)$this->pdo->lastInsertId();
    }

    private function resolveStatusId(string $value): ?int
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $key = mb_strtolower($value);
        if (isset($this->statusCache[$key])) {
            return $this->statusCache[$key];
        }
        $statement = $this->pdo->prepare(
            'SELECT id_statut FROM statuts_agent WHERE LOWER(libelle) = :value LIMIT 1'
        );
        $statement->execute([':value' => $key]);
        $id = (int)$statement->fetchColumn();
        if ($id === 0) {
            $statement = $this->pdo->prepare(
                'INSERT INTO statuts_agent (libelle) VALUES (:value)
                 ON DUPLICATE KEY UPDATE id_statut = LAST_INSERT_ID(id_statut)'
            );
            $statement->execute([':value' => $value]);
            $id = (int)$this->pdo->lastInsertId();
        }
        $this->statusCache[$key] = $id;
        return $id;
    }
}
