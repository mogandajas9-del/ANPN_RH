<?php

namespace ANPN\Models;

use PDO;
use RuntimeException;
use Throwable;

final class AgentUpdateModel
{
    public function __construct(private PDO $pdo, private string $uploadsPath)
    {
    }

    public function update(int $agentId, array $post, array $files): void
    {
        $fields = [
            'nom' => 'nom',
            'prenom' => 'prenom',
            'date_naiss' => 'date_naissance',
            'lieu_naiss' => 'lieu_naissance',
            'sexe' => 'sexe',
            'nationalite' => 'nationalite',
            'numero_carte_professionnelle' => 'numero_carte_professionnelle',
            'telephone' => 'telephone',
            'email' => 'email',
            'adresse' => 'adresse',
            'date_entree' => 'date_entree',
        ];
        $set = [];
        $parameters = [];
        foreach ($fields as $input => $column) {
            if (array_key_exists($input, $post)) {
                $set[] = $column . ' = :' . $input;
                $value = trim((string)$post[$input]);
                $parameters[':' . $input] = $value !== '' ? $value : null;
            }
        }

        $statusLabel = trim((string)($post['statut'] ?? ''));
        $serviceLabel = trim((string)($post['service_libelle'] ?? ''));
        $startDateInput = trim((string)($post['date_debut_contrat'] ?? ''));
        $endDateInput = trim((string)($post['date_fin_contrat'] ?? ''));
        $statusId = null;
        if ($statusLabel !== '') {
            $status = $this->pdo->prepare('SELECT id_statut FROM statuts_agent WHERE libelle = ? LIMIT 1');
            $status->execute([$statusLabel]);
            $statusId = (int)$status->fetchColumn() ?: null;
            if (!$statusId) {
                throw new AgentUpdateException('Statut invalide dans le référentiel statuts.', 200);
            }
        }

        $hasPeriodInput = array_key_exists('poste_libelle', $post)
            || isset($post['id_poste'])
            || array_key_exists('id_contrat', $post)
            || array_key_exists('id_affectation', $post)
            || array_key_exists('service_libelle', $post)
            || array_key_exists('id_service', $post)
            || array_key_exists('date_debut_contrat', $post)
            || array_key_exists('date_fin_contrat', $post);
        $hasPhoto = isset($files['photo']) && ($files['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $hasFamilyInput = array_key_exists('id_situation_familiale', $post);
        if (!$set && $statusId === null && !$hasFamilyInput && !$hasPeriodInput && !$hasPhoto) {
            throw new AgentUpdateException('Aucune donnée à mettre à jour', 200);
        }

        if ($set) {
            $parameters[':id'] = $agentId;
            $this->pdo->prepare(
                'UPDATE agents SET ' . implode(', ', $set) . ' WHERE id_agent = :id'
            )->execute($parameters);
        }

        if ($hasPhoto) {
            $this->updatePhoto($agentId, $files['photo']);
        }
        if ($hasPeriodInput) {
            $this->updatePeriod($agentId, $post, $serviceLabel, $startDateInput, $endDateInput, $statusId);
        }
        if ($hasFamilyInput) {
            $this->updateFamilySituation($agentId, $post['id_situation_familiale']);
        }

        \logAction('agent.update', 'agent', $agentId, 'Agent mis à jour via formulaire');
    }

    private function updatePhoto(int $agentId, array $file): void
    {
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime = isset($file['tmp_name']) ? mime_content_type($file['tmp_name']) : false;
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || (int)($file['size'] ?? 0) > 3 * 1024 * 1024
            || !isset($allowed[$mime])) {
            throw new AgentUpdateException('Photo invalide (JPG, PNG ou WEBP, 3 Mo maximum).', 422);
        }

        $folder = $this->resolveUploadFolderName($agentId);
        $directory = rtrim($this->uploadsPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $folder;
        if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
            throw new AgentUpdateException('Dossier agent inaccessible.', 500);
        }
        $current = $this->pdo->prepare('SELECT photo_chemin FROM agents WHERE id_agent = ?');
        $current->execute([$agentId]);
        $oldPath = $current->fetchColumn();
        $filename = 'photo.' . $allowed[$mime];
        if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
            throw new AgentUpdateException('Impossible d’enregistrer la photo.', 500);
        }

        $relativePath = 'uploads/agents/' . $folder . '/' . $filename;
        if ($oldPath && $oldPath !== $relativePath) {
            $publicRoot = dirname(dirname($this->uploadsPath));
            $oldRelativePath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string)$oldPath);
            $oldFile = realpath($publicRoot . DIRECTORY_SEPARATOR . $oldRelativePath);
            $root = realpath($this->uploadsPath);
            if ($oldFile && $root
                && str_starts_with($oldFile, $root . DIRECTORY_SEPARATOR)
                && is_file($oldFile)) {
                unlink($oldFile);
            }
        }
        $this->pdo->prepare('UPDATE agents SET photo_chemin = ? WHERE id_agent = ?')
            ->execute([$relativePath, $agentId]);
    }

    private function updatePeriod(
        int $agentId,
        array $post,
        string $serviceLabel,
        string $startDateInput,
        string $endDateInput,
        ?int $statusId
    ): void {
        $period = $this->pdo->prepare(
            'SELECT id_periode, id_poste, id_type_contrat AS id_contrat,
                    id_structure AS id_service, id_lieu AS id_affectation,
                    id_statut, date_debut, date_fin
             FROM periodes_agent
             WHERE id_agent = ? AND date_debut <= CURDATE()
               AND (date_fin IS NULL OR date_fin >= CURDATE())
             ORDER BY date_debut DESC LIMIT 1'
        );
        $period->execute([$agentId]);
        $current = $period->fetch(PDO::FETCH_ASSOC) ?: [];
        $periodId = $current['id_periode'] ?? null;
        $positionId = $current['id_poste'] ?? null;
        if (array_key_exists('poste_libelle', $post)) {
            $positionId = trim((string)$post['poste_libelle']) !== ''
                ? $this->resolvePositionId((string)$post['poste_libelle'])
                : null;
        } elseif (isset($post['id_poste'])) {
            $positionId = (int)$post['id_poste'] ?: null;
        }

        $contractId = $current['id_contrat'] ?? null;
        if (array_key_exists('id_contrat', $post)) {
            $contractId = (int)$post['id_contrat'] ?: null;
        }
        $serviceId = $current['id_service'] ?? null;
        if (array_key_exists('service_libelle', $post)) {
            $serviceId = $serviceLabel !== '' ? $this->resolveServiceId($serviceLabel) : null;
        } elseif (array_key_exists('id_service', $post)) {
            $serviceId = (int)$post['id_service'] ?: null;
        }
        $assignmentId = $current['id_affectation'] ?? null;
        if (array_key_exists('id_affectation', $post)) {
            $assignmentId = (int)$post['id_affectation'] ?: null;
        }
        $statusId = $statusId ?? ($current['id_statut'] ?? null);
        if ($statusId === null) {
            $status = $this->pdo->prepare(
                'SELECT id_statut FROM periodes_agent
                 WHERE id_agent = ? AND date_fin IS NULL
                 ORDER BY date_debut DESC, id_periode DESC LIMIT 1'
            );
            $status->execute([$agentId]);
            $statusId = (int)$status->fetchColumn() ?: null;
            if (!$statusId) {
                throw new AgentUpdateException('Statut de l’agent introuvable.', 500);
            }
        }

        $startDate = $current['date_debut'] ?? (trim((string)($post['date_entree'] ?? '')) ?: date('Y-m-d'));
        if (array_key_exists('date_debut_contrat', $post) && $startDateInput !== '') {
            $startDate = $startDateInput;
        }
        $endDate = $current['date_fin'] ?? null;
        if (array_key_exists('date_fin_contrat', $post)) {
            $endDate = $endDateInput !== '' ? $endDateInput : null;
        }

        if ($contractId !== null && $startDate <= date('Y-m-d') && ($endDate === null || $endDate >= date('Y-m-d'))) {
            $status = $this->pdo->prepare('SELECT id_statut FROM statuts_agent WHERE libelle = ? LIMIT 1');
            $status->execute(['Actif']);
            $statusId = (int)$status->fetchColumn() ?: null;
            if (!$statusId) {
                $this->pdo->prepare(
                    'INSERT INTO statuts_agent (libelle) VALUES (?)
                     ON DUPLICATE KEY UPDATE id_statut = LAST_INSERT_ID(id_statut)'
                )->execute(['Actif']);
                $statusId = (int)$this->pdo->lastInsertId() ?: null;
            }
            if ($statusId === null) {
                throw new AgentUpdateException('Statut de l’agent introuvable.', 500);
            }
        }

        $values = [$positionId, $contractId, $serviceId, $assignmentId, $statusId, $startDate, $endDate];
        if ($periodId) {
            $this->pdo->prepare(
                'UPDATE periodes_agent
                 SET id_poste = ?, id_type_contrat = ?, id_structure = ?, id_lieu = ?,
                     id_statut = ?, date_debut = ?, date_fin = ?
                 WHERE id_periode = ?'
            )->execute([...$values, $periodId]);
        } else {
            $this->pdo->prepare(
                'INSERT INTO periodes_agent
                 (id_agent, id_poste, id_type_contrat, id_structure, id_lieu, id_statut, date_debut, date_fin)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$agentId, ...$values]);
        }
    }

    private function updateFamilySituation(int $agentId, $newSituationInput): void
    {
        $newSituation = (int)$newSituationInput ?: null;
        $current = $this->pdo->prepare(
            'SELECT id_situation FROM historique_situation_familiale
             WHERE id_agent = ? AND date_fin IS NULL
             ORDER BY date_debut DESC, id_historique DESC LIMIT 1'
        );
        $current->execute([$agentId]);
        $currentSituation = (int)$current->fetchColumn() ?: null;
        if ($currentSituation === $newSituation) {
            return;
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                'UPDATE historique_situation_familiale
                 SET date_fin = CURDATE() WHERE id_agent = ? AND date_fin IS NULL'
            )->execute([$agentId]);
            if ($newSituation !== null) {
                $this->pdo->prepare(
                    'INSERT INTO historique_situation_familiale (id_agent, id_situation, date_debut)
                     VALUES (?, ?, CURDATE())'
                )->execute([$agentId, $newSituation]);
            }
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function resolvePositionId(string $label): ?int
    {
        $label = trim($label);
        if ($label === '') {
            return null;
        }
        $statement = $this->pdo->prepare('SELECT id_poste FROM postes WHERE intitule = ? LIMIT 1');
        $statement->execute([$label]);
        $id = (int)$statement->fetchColumn();
        if ($id) {
            return $id;
        }
        $this->pdo->prepare('INSERT INTO postes (intitule) VALUES (?)')->execute([$label]);
        return (int)$this->pdo->lastInsertId();
    }

    private function resolveServiceId(string $label): ?int
    {
        $statement = $this->pdo->prepare(
            "SELECT id_structure FROM structures
             WHERE nom = ? AND type = 'service' AND parent_id IS NOT NULL
             ORDER BY id_structure LIMIT 1"
        );
        $statement->execute([trim($label)]);
        return (int)$statement->fetchColumn() ?: null;
    }

    private function resolveUploadFolderName(int $agentId): string
    {
        $statement = $this->pdo->prepare('SELECT nom, prenom FROM agents WHERE id_agent = ? LIMIT 1');
        $statement->execute([$agentId]);
        $agent = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$agent) {
            throw new RuntimeException('Agent introuvable.');
        }
        $name = iconv('UTF-8', 'ASCII//TRANSLIT', trim($agent['nom'] . ' ' . $agent['prenom']));
        $folder = strtolower(trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $name ?: 'agent'), '-'));
        $folder = $folder !== '' ? $folder : 'agent';
        if (is_dir(rtrim($this->uploadsPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $folder)) {
            return $folder;
        }
        if (is_dir(rtrim($this->uploadsPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $agentId)) {
            return (string)$agentId;
        }
        return $folder;
    }
}

final class AgentUpdateException extends RuntimeException
{
    public function __construct(string $message, public int $status)
    {
        parent::__construct($message);
    }
}
