<?php

namespace ANPN\Models;

use PDO;
use RuntimeException;

final class AgentRecordsModel
{
    private const UPLOADS_DIRECTORY = __DIR__ . '/../../public/uploads/agents/';
    private const UPLOADS_URL = 'uploads/agents/';
    private array $post = [];
    private array $files = [];

    public function __construct(private PDO $pdo)
    {
    }

    public function process(string $action, int $agentId, array $post, array $files): void
    {
        $this->post = $post;
        $this->files = $files;
        if ($action === 'coord_save') {
            $field = $this->value('field');
            if (!in_array($field, ['adresse', 'telephone', 'email'], true)) {
                throw new RuntimeException('Champ de coordonnées invalide.');
            }
            $this->pdo->prepare("UPDATE agents SET $field = :value WHERE id_agent = :id")
                ->execute([':value' => $this->nullable('value'), ':id' => $agentId]);
        } elseif ($action === 'periode_save') {
            $this->savePeriod($agentId);
        } elseif ($action === 'formation_save') {
            if (!\databaseTableExists($this->pdo, 'formations')) {
                throw new RuntimeException('Le module de formation n’est pas installé dans la base de données.');
            }
            $id = (int)($this->post['id'] ?? 0);
            $data = [':agent' => $agentId, ':intitule' => $this->value('intitule'), ':organisme' => $this->nullable('organisme'), ':debut' => $this->nullable('date_debut'), ':fin' => $this->nullable('date_fin')];
            if (!$data[':intitule'] || !$data[':debut']) {
                throw new RuntimeException('L’intitulé et la date de début sont obligatoires.');
            }
            if ($id) {
                $data[':id'] = $id;
                $this->pdo->prepare('UPDATE formations SET intitule=:intitule,organisme=:organisme,date_debut=:debut,date_fin=:fin WHERE id_formation=:id AND id_agent=:agent')->execute($data);
            } else {
                $this->pdo->prepare('INSERT INTO formations (id_agent,intitule,organisme,date_debut,date_fin) VALUES (:agent,:intitule,:organisme,:debut,:fin)')->execute($data);
            }
            $this->syncCurrentStatus($agentId);
        } elseif ($action === 'equipement_save') {
            if (!\databaseTableExists($this->pdo, 'equipements')) {
                throw new RuntimeException('Le module d’équipement n’est pas installé dans la base de données.');
            }
            $id = (int)($this->post['id'] ?? 0);
            $categories = ['Véhicule', 'Armement', 'Uniforme', 'Outils de travail'];
            $category = $this->value('categorie');
            if (!in_array($category, $categories, true) || !$this->value('designation')) {
                throw new RuntimeException('La catégorie et la désignation sont obligatoires.');
            }
            $data = [':agent' => $agentId, ':cat' => $category, ':designation' => $this->value('designation'), ':attribution' => $this->nullable('date_attribution'), ':retrait' => $this->nullable('date_retrait')];
            if ($id) {
                $data[':id'] = $id;
                $this->pdo->prepare('UPDATE equipements SET categorie=:cat,designation=:designation,date_attribution=:attribution,date_retrait=:retrait WHERE id_equipement=:id AND id_agent=:agent')->execute($data);
            } else {
                $this->pdo->prepare('INSERT INTO equipements (id_agent,categorie,designation,date_attribution,date_retrait) VALUES (:agent,:cat,:designation,:attribution,:retrait)')->execute($data);
            }
        } elseif ($action === 'document_save') {
            $this->saveDocument($agentId);
        } elseif ($action === 'delete') {
            $this->deleteRecord($agentId);
        } else {
            throw new RuntimeException('Action invalide.');
        }
    }

    private function savePeriod(int $agentId): void
    {
        $id = (int)($this->post['id'] ?? 0);
        $statusName = trim($this->post['statut'] ?? '');
        $contractId = (int)($this->post['id_contrat'] ?? 0) ?: null;
        $startDate = $this->nullable('date_debut');
        $endDate = $this->nullable('date_fin');
        if ($contractId !== null) {
            $today = date('Y-m-d');
            $autoStatus = $startDate !== null && $startDate <= $today && ($endDate === null || $endDate >= $today) ? 'Actif' : 'Inactif';
            $statusStatement = $this->pdo->prepare('SELECT id_statut FROM statuts_agent WHERE libelle = ? LIMIT 1');
            $statusStatement->execute([$autoStatus]);
            $statusId = (int)$statusStatement->fetchColumn() ?: null;
            if (!$statusId) {
                $this->pdo->prepare('INSERT INTO statuts_agent (libelle) VALUES (?) ON DUPLICATE KEY UPDATE id_statut = LAST_INSERT_ID(id_statut)')->execute([$autoStatus]);
                $statusId = (int)$this->pdo->lastInsertId();
            }
            if (!$statusId) {
                throw new RuntimeException('Statut automatique introuvable.');
            }
        } elseif ($statusName !== '') {
            $statusStatement = $this->pdo->prepare('SELECT id_statut FROM statuts_agent WHERE libelle = ? LIMIT 1');
            $statusStatement->execute([$statusName]);
            $statusId = (int)$statusStatement->fetchColumn() ?: null;
            if (!$statusId) {
                throw new RuntimeException('Statut de congé invalide dans le référentiel statuts.');
            }
        } else {
            $statusStatement = $this->pdo->prepare('SELECT id_statut FROM periodes_agent WHERE id_agent = ? AND date_fin IS NULL ORDER BY date_debut DESC, id_periode DESC LIMIT 1');
            $statusStatement->execute([$agentId]);
            $statusId = (int)$statusStatement->fetchColumn() ?: null;
            if (!$statusId) {
                throw new RuntimeException('Statut de l’agent introuvable dans le référentiel statuts.');
            }
        }

        $postId = null;
        if (array_key_exists('poste_libelle', $this->post)) {
            $postLabel = trim($this->post['poste_libelle']);
            if ($postLabel !== '') {
                $postStatement = $this->pdo->prepare('SELECT id_poste FROM postes WHERE intitule = :libelle LIMIT 1');
                $postStatement->execute([':libelle' => $postLabel]);
                $postId = (int)$postStatement->fetchColumn();
                if (!$postId) {
                    $this->pdo->prepare('INSERT INTO postes (intitule) VALUES (:libelle)')->execute([':libelle' => $postLabel]);
                    $postId = (int)$this->pdo->lastInsertId();
                }
            }
        } else {
            $postId = (int)($this->post['id_poste'] ?? 0) ?: null;
        }
        $assignmentId = (int)($this->post['id_affectation'] ?? 0) ?: null;
        $requireJustification = trim($this->post['require_justificatif'] ?? '');
        $data = [':agent' => $agentId, ':poste' => $postId, ':contrat' => $contractId, ':affectation' => $assignmentId, ':statut' => $statusId, ':debut' => $startDate, ':fin' => $endDate];
        if (!$data[':debut']) {
            throw new RuntimeException('La date de début est obligatoire.');
        }
        if ($id) {
            $data[':id'] = $id;
            $this->pdo->prepare('UPDATE periodes_agent SET id_poste=:poste,id_type_contrat=:contrat,id_lieu=:affectation,id_statut=:statut,date_debut=:debut,date_fin=:fin WHERE id_periode=:id AND id_agent=:agent')->execute($data);
        } else {
            $this->pdo->prepare('INSERT INTO periodes_agent (id_agent,id_poste,id_type_contrat,id_lieu,id_statut,date_debut,date_fin) VALUES (:agent,:poste,:contrat,:affectation,:statut,:debut,:fin)')->execute($data);
        }
        $this->syncCurrentStatus($agentId);

        $needsJustification = in_array($statusName, ['Congé', 'Permission'], true) || $requireJustification === '1';
        if ($needsJustification && (empty($this->files['justificatif_file']) || $this->files['justificatif_file']['error'] === UPLOAD_ERR_NO_FILE)) {
            throw new RuntimeException('Un justificatif est requis pour les congés, permissions et affectations.');
        }
        if (!empty($this->files['contract_file']) && $this->files['contract_file']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $this->files['contract_file'];
            $allowed = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Erreur lors du téléversement du contrat physique.');
            }
            if ($file['size'] > 5 * 1024 * 1024) {
                throw new RuntimeException('Le contrat physique dépasse 5 Mo.');
            }
            $mime = mime_content_type($file['tmp_name']);
            if (!isset($allowed[$mime])) {
                throw new RuntimeException('Type de fichier invalide pour le contrat physique.');
            }
            $folder = $this->resolveUploadFolder($agentId);
            $directory = self::UPLOADS_DIRECTORY . $folder;
            if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
                throw new RuntimeException('Impossible de créer le dossier de l\'agent.');
            }
            $filename = 'contrat_physique_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
            if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
                throw new RuntimeException('Impossible de déplacer le contrat physique.');
            }
            $url = self::UPLOADS_URL . $folder . '/' . $filename;
            $hash = hash_file('sha256', $directory . DIRECTORY_SEPARATOR . $filename);
            if ($hash === false) {
                throw new RuntimeException('Impossible de calculer l’empreinte du contrat physique.');
            }
            $this->insertDocument($agentId, 'Contrat physique', $url, $mime, (int)$file['size'], $hash, null, basename((string)($file['name'] ?? 'Contrat physique')));
        }
        if (!empty($this->files['justificatif_file']) && $this->files['justificatif_file']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $this->files['justificatif_file'];
            $allowed = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Erreur lors du téléversement du justificatif.');
            }
            if ($file['size'] > 5 * 1024 * 1024) {
                throw new RuntimeException('Le justificatif dépasse 5 Mo.');
            }
            $mime = mime_content_type($file['tmp_name']);
            if (!isset($allowed[$mime])) {
                throw new RuntimeException('Type de fichier invalide pour le justificatif.');
            }
            $folder = $this->resolveUploadFolder($agentId);
            $directory = self::UPLOADS_DIRECTORY . $folder;
            if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
                throw new RuntimeException('Impossible de créer le dossier de l\'agent.');
            }
            $filename = 'justificatif_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
            if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
                throw new RuntimeException('Impossible de déplacer le justificatif.');
            }
            $url = self::UPLOADS_URL . $folder . '/' . $filename;
            $documentLabel = 'Justificatif';
            if ($statusName === 'Congé') {
                $documentLabel = 'Justificatif de congé';
            } elseif ($statusName === 'Permission') {
                $documentLabel = 'Justificatif de permission';
            } elseif ($assignmentId !== null) {
                $documentLabel = 'Justificatif d\'affectation';
            }
            $hash = hash_file('sha256', $directory . DIRECTORY_SEPARATOR . $filename);
            if ($hash === false) {
                throw new RuntimeException('Impossible de calculer l’empreinte du justificatif.');
            }
            $this->insertDocument($agentId, $documentLabel, $url, $mime, (int)$file['size'], $hash, null, basename((string)($file['name'] ?? $documentLabel)));
        }
    }

    private function saveDocument(int $agentId): void
    {
        $id = (int)($this->post['id'] ?? 0);
        $typeId = (int)($this->post['type_doc'] ?? 0);
        $name = $this->value('nom_doc');
        if (!$typeId || !$name) {
            throw new RuntimeException('Le nom et le type du document sont obligatoires.');
        }
        $typeStatement = $this->pdo->prepare('SELECT libelle FROM types_document WHERE id_type_document = ? LIMIT 1');
        $typeStatement->execute([$typeId]);
        $typeLabel = $typeStatement->fetchColumn();
        if (!$typeLabel) {
            throw new RuntimeException('Type de document introuvable dans la base.');
        }
        $row = null;
        if ($id) {
            $statement = $this->pdo->prepare('SELECT * FROM documents_agent WHERE id_document=? AND id_agent=?');
            $statement->execute([$id, $agentId]);
            $row = $statement->fetch();
            if (!$row) {
                throw new RuntimeException('Document introuvable.');
            }
        }
        $url = $row['adresse_url'] ?? null;
        $originalName = $row['nom_original'] ?? null;
        $storedMime = $row['type_mime'] ?? null;
        $storedSize = $row['taille_octets'] ?? null;
        $storedHash = $row['empreinte_sha256'] ?? null;
        $uploadedBy = (int)(\currentUser()['id'] ?? 0) ?: null;
        if (!empty($this->files['file']) && $this->files['file']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $this->files['file'];
            $allowed = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
            $storedMime = mime_content_type($file['tmp_name']);
            if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024 || !isset($allowed[$storedMime])) {
                throw new RuntimeException('Fichier invalide (PDF, JPG ou PNG, 5 Mo maximum).');
            }
            $folder = $this->resolveUploadFolder($agentId);
            $directory = self::UPLOADS_DIRECTORY . $folder;
            if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
                throw new RuntimeException('Dossier agent inaccessible.');
            }
            $filename = $this->resolveDocumentFileName($name, $allowed[$storedMime], $directory);
            if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
                throw new RuntimeException('Téléversement impossible.');
            }
            if ($url) {
                $this->removeLocalFile($url);
            }
            $url = self::UPLOADS_URL . $folder . '/' . $filename;
            $originalName = basename((string)($file['name'] ?? $name));
            $storedSize = (int)$file['size'];
            $storedHash = hash_file('sha256', $directory . DIRECTORY_SEPARATOR . $filename);
            if ($storedHash === false) {
                throw new RuntimeException('Impossible de calculer l’empreinte du document.');
            }
        }
        if (!$id && !$url) {
            throw new RuntimeException('Sélectionnez un fichier à téléverser.');
        }
        if ($id) {
            $this->pdo->prepare('UPDATE documents_agent
                SET nom_doc = :name, type_doc = :type, id_type_document = :type_id,
                    adresse_url = :url, nom_original = :original, chemin_stockage = :path,
                    type_mime = :mime, taille_octets = :size, empreinte_sha256 = :hash,
                    televerse_par = :user
                WHERE id_document = :id AND id_agent = :agent')
                ->execute([
                    ':name' => $name, ':type' => $typeLabel, ':type_id' => $typeId,
                    ':url' => $url, ':original' => $originalName ?: basename((string)$url),
                    ':path' => $url, ':mime' => $storedMime, ':size' => $storedSize,
                    ':hash' => $storedHash, ':user' => $uploadedBy, ':id' => $id, ':agent' => $agentId,
                ]);
        } else {
            $this->pdo->prepare('INSERT INTO documents_agent
                (id_agent, nom_doc, type_doc, id_type_document, adresse_url, nom_original,
                 chemin_stockage, type_mime, taille_octets, empreinte_sha256, televerse_par)
                VALUES (:agent, :name, :type, :type_id, :url, :original,
                        :path, :mime, :size, :hash, :user)')
                ->execute([
                    ':agent' => $agentId, ':name' => $name, ':type' => $typeLabel,
                    ':type_id' => $typeId, ':url' => $url,
                    ':original' => $originalName ?: basename((string)$url), ':path' => $url,
                    ':mime' => $storedMime, ':size' => $storedSize, ':hash' => $storedHash,
                    ':user' => $uploadedBy,
                ]);
        }
        if (mb_strtolower(trim((string)$typeLabel), 'UTF-8') === 'contrat' && !$id) {
            $contractId = (int)($this->post['id_contrat'] ?? 0) ?: null;
            $postId = (int)($this->post['id_poste'] ?? 0) ?: null;
            $assignmentId = (int)($this->post['id_affectation'] ?? 0) ?: null;
            $startDate = $this->nullable('date_debut');
            if (!$startDate || !$contractId) {
                throw new RuntimeException('Le contrat, le poste et la date de début sont obligatoires.');
            }
            $status = $this->pdo->prepare('SELECT id_statut FROM statuts_agent WHERE libelle = ? LIMIT 1');
            $today = date('Y-m-d');
            $status->execute([$startDate <= $today && ($this->nullable('date_fin') === null || $this->nullable('date_fin') >= $today) ? 'Actif' : 'Inactif']);
            $statusId = (int)$status->fetchColumn() ?: null;
            if (!$statusId) {
                throw new RuntimeException('Statut de période invalide.');
            }
            $this->pdo->prepare('INSERT INTO periodes_agent (id_agent,id_poste,id_type_contrat,id_lieu,id_statut,date_debut,date_fin) VALUES (?,?,?,?,?,?,?)')
                ->execute([$agentId, $postId, $contractId, $assignmentId, $statusId, $startDate, $this->nullable('date_fin')]);
            $this->syncCurrentStatus($agentId);
        }
    }

    private function deleteRecord(int $agentId): void
    {
        $type = $this->value('type');
        $id = (int)($this->post['id'] ?? 0);
        $map = ['periode' => ['periodes_agent', 'id_periode'], 'formation' => ['formations', 'id_formation'], 'equipement' => ['equipements', 'id_equipement']];
        if ($type === 'document') {
            $statement = $this->pdo->prepare('SELECT COALESCE(adresse_url, chemin_stockage) FROM documents_agent WHERE id_document=? AND id_agent=?');
            $statement->execute([$id, $agentId]);
            if ($url = $statement->fetchColumn()) {
                $this->removeLocalFile($url);
            }
            $this->pdo->prepare('DELETE FROM documents_agent WHERE id_document=? AND id_agent=?')->execute([$id, $agentId]);
        } elseif ($type === 'photo') {
            $statement = $this->pdo->prepare('SELECT photo_chemin FROM agents WHERE id_agent=?');
            $statement->execute([$agentId]);
            if ($row = $statement->fetch()) {
                $this->removeLocalFile($row['photo_chemin']);
            }
            $this->pdo->prepare('UPDATE agents SET photo_chemin=NULL WHERE id_agent=?')->execute([$agentId]);
        } elseif (isset($map[$type])) {
            [$table, $key] = $map[$type];
            if ($type === 'formation' && !\databaseTableExists($this->pdo, $table)) {
                throw new RuntimeException('Le module de formation n’est pas installé dans la base de données.');
            }
            if ($type === 'equipement' && !\databaseTableExists($this->pdo, $table)) {
                throw new RuntimeException('Le module d’équipement n’est pas installé dans la base de données.');
            }
            $this->pdo->prepare("DELETE FROM $table WHERE $key=? AND id_agent=?")->execute([$id, $agentId]);
            if (in_array($type, ['periode', 'formation'], true)) {
                $this->syncCurrentStatus($agentId);
            }
        } else {
            throw new RuntimeException('Action invalide.');
        }
    }

    private function syncCurrentStatus(int $agentId): void
    {
        $periodStatement = $this->pdo->prepare("SELECT per.id_periode, per.id_type_contrat AS id_contrat, s.libelle AS libelle_statut FROM periodes_agent per LEFT JOIN statuts_agent s ON s.id_statut = per.id_statut WHERE per.id_agent = :id AND per.date_debut <= CURDATE() AND (per.date_fin IS NULL OR per.date_fin >= CURDATE()) ORDER BY per.date_debut DESC");
        $periodStatement->execute([':id' => $agentId]);
        $activePeriods = $periodStatement->fetchAll(PDO::FETCH_ASSOC);
        $activeContractId = null;
        $statusLabel = null;
        foreach ($activePeriods as $period) {
            if ($period['id_contrat'] !== null) {
                $activeContractId = (int)$period['id_periode'];
                $statusLabel = 'Actif';
                break;
            }
        }
        if ($statusLabel === null) {
            foreach ($activePeriods as $period) {
                if (in_array($period['libelle_statut'], ['Congé', 'Conge', 'Permission'], true)) {
                    $statusLabel = $period['libelle_statut'];
                    break;
                }
            }
        }
        if ($statusLabel === null && \databaseTableExists($this->pdo, 'formations')) {
            $formation = $this->pdo->prepare('SELECT 1 FROM formations WHERE id_agent = :id AND date_debut <= CURDATE() AND (date_fin IS NULL OR date_fin >= CURDATE()) LIMIT 1');
            $formation->execute([':id' => $agentId]);
            if ($formation->fetchColumn()) {
                $statusLabel = 'Formation';
            }
        }
        if ($statusLabel === null) {
            $statusLabel = 'Inactif';
        }
        $status = $this->pdo->prepare('SELECT id_statut FROM statuts_agent WHERE libelle = :libelle LIMIT 1');
        $status->execute([':libelle' => $statusLabel]);
        $currentStatus = (int)$status->fetchColumn() ?: null;
        if (!$currentStatus) {
            $this->pdo->prepare('INSERT INTO statuts_agent (libelle) VALUES (:libelle)
                ON DUPLICATE KEY UPDATE id_statut = LAST_INSERT_ID(id_statut)')->execute([':libelle' => $statusLabel]);
            $currentStatus = (int)$this->pdo->lastInsertId();
        }
        if ($activeContractId && $currentStatus) {
            $this->pdo->prepare('UPDATE periodes_agent SET id_statut = :id_statut WHERE id_periode = :id')->execute([':id_statut' => $currentStatus, ':id' => $activeContractId]);
        }
    }

    private function insertDocument(int $agentId, string $label, string $path, string $mime, int $size, string $hash, ?int $uploadedBy = null, ?string $originalName = null): void
    {
        $this->pdo->prepare('INSERT INTO types_document (libelle) VALUES (:label)
            ON DUPLICATE KEY UPDATE id_type_document = LAST_INSERT_ID(id_type_document)')->execute([':label' => $label]);
        $typeId = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO documents_agent
            (id_agent, id_type_document, nom_doc, type_doc, nom_original, chemin_stockage, adresse_url, type_mime, taille_octets, empreinte_sha256, televerse_par)
            VALUES (:agent, :type_id, :name, :type, :original, :path, :url, :mime, :size, :hash, :user)')
            ->execute([
                ':agent' => $agentId, ':type_id' => $typeId, ':name' => $label, ':type' => $label,
                ':original' => $originalName ?? $label, ':path' => $path, ':url' => $path,
                ':mime' => $mime, ':size' => $size, ':hash' => $hash, ':user' => $uploadedBy,
            ]);
    }

    private function resolveUploadFolder(int $agentId): string
    {
        $statement = $this->pdo->prepare('SELECT nom, prenom FROM agents WHERE id_agent = ? LIMIT 1');
        $statement->execute([$agentId]);
        $agent = $statement->fetch(PDO::FETCH_ASSOC);
        $folder = 'agent';
        if ($agent) {
            $folder = trim($agent['nom'] . ' ' . $agent['prenom']);
            $folder = iconv('UTF-8', 'ASCII//TRANSLIT', $folder) ?: $folder;
            $folder = trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $folder), '-');
            $folder = $folder !== '' ? strtolower($folder) : 'agent';
        }
        if ($folder && is_dir(self::UPLOADS_DIRECTORY . $folder)) {
            return $folder;
        }
        return is_dir(self::UPLOADS_DIRECTORY . $agentId) ? (string)$agentId : $folder;
    }

    private function resolveDocumentFileName(string $documentName, string $extension, string $directory): string
    {
        $baseName = trim($documentName);
        $baseName = preg_replace('~[<>:"\\/|?*\x00-\x1F]~u', '', $baseName) ?: '';
        $baseName = trim($baseName, " .\t\n\r\0\x0B");
        $baseName = preg_replace('/\s+/u', ' ', $baseName) ?: '';
        if ($baseName === '') {
            $baseName = 'document';
        }
        if (preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])$/iu', $baseName)) {
            $baseName = 'document_' . $baseName;
        }
        $extension = strtolower(ltrim($extension, '.'));
        $candidate = $baseName . ($extension !== '' ? '.' . $extension : '');
        $counter = 2;
        while (is_file($directory . DIRECTORY_SEPARATOR . $candidate)) {
            $candidate = $baseName . ' (' . $counter++ . ')' . ($extension !== '' ? '.' . $extension : '');
        }
        return $candidate;
    }

    private function removeLocalFile(?string $url): void
    {
        $root = realpath(self::UPLOADS_DIRECTORY);
        $file = realpath(__DIR__ . '/../../public/' . ltrim((string)$url, '/'));
        if ($root && $file && str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file)) {
            unlink($file);
        }
    }

    private function value(string $key): string
    {
        return trim((string)($this->post[$key] ?? ''));
    }

    private function nullable(string $key): ?string
    {
        $value = $this->value($key);
        return $value === '' ? null : $value;
    }
}
