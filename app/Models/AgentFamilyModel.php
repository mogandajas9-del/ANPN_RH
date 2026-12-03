<?php

namespace ANPN\Models;

use PDO;
use RuntimeException;

final class AgentFamilyModel
{
    private const UPLOADS_PATH = __DIR__ . '/../../public/uploads/agents/';

    public function __construct(private PDO $pdo)
    {
    }

    public function family(int $agentId): array
    {
        $exists = $this->pdo->prepare('SELECT 1 FROM agents WHERE id_agent = :id LIMIT 1');
        $exists->execute([':id' => $agentId]);
        if (!$exists->fetchColumn()) {
            throw new RuntimeException('Agent introuvable.');
        }

        $count = $this->pdo->prepare('SELECT COUNT(*) FROM enfants_agent WHERE id_agent = :id');
        $count->execute([':id' => $agentId]);
        $children = $this->pdo->prepare("SELECT e.id_enfant, e.ordre_enfant, e.nom, e.prenom, e.sexe, e.date_naissance, e.lieu_naissance,
            (SELECT COALESCE(d.adresse_url, d.chemin_stockage) FROM documents_agent d WHERE d.id_agent = e.id_agent AND d.nom_doc = CONCAT('Acte de naissance - Enfant ', e.ordre_enfant + 1) LIMIT 1) AS acte_naissance_url
            FROM enfants_agent e WHERE e.id_agent = :id ORDER BY e.ordre_enfant, e.id_enfant");
        $children->execute([':id' => $agentId]);
        $parents = $this->pdo->prepare("SELECT id_parent, CASE lien_parent WHEN 'pere' THEN 'Père' WHEN 'mere' THEN 'Mère' ELSE lien_parent END AS type_parent, nom, prenom, telephone FROM parents_agent WHERE id_agent = :id ORDER BY FIELD(lien_parent, 'pere', 'mere')");
        $parents->execute([':id' => $agentId]);

        return [
            'nombre_enfant' => (int)$count->fetchColumn(),
            'children' => $children->fetchAll(),
            'parents' => $parents->fetchAll(),
        ];
    }

    public function childCount(int $agentId): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM enfants_agent WHERE id_agent = :id');
        $statement->execute([':id' => $agentId]);
        return (int)$statement->fetchColumn();
    }

    public function childExistsAt(int $agentId, int $index): bool
    {
        $statement = $this->pdo->prepare('SELECT id_enfant FROM enfants_agent WHERE id_agent = :agent AND ordre_enfant = :ordre LIMIT 1');
        $statement->execute([':agent' => $agentId, ':ordre' => $index]);
        return (bool)$statement->fetchColumn();
    }

    public function saveChild(int $agentId, int $index, array $data, ?array $upload): array
    {
        $existing = $this->pdo->prepare('SELECT id_enfant FROM enfants_agent WHERE id_agent = :agent AND ordre_enfant = :ordre LIMIT 1');
        $existing->execute([':agent' => $agentId, ':ordre' => $index]);
        $childId = $existing->fetchColumn();
        $fileUrl = null;
        $oldUrl = null;
        $hasUpload = $upload !== null;
        $label = 'Acte de naissance - Enfant ' . ($index + 1);

        if ($hasUpload) {
            $folder = $this->agentFolder($agentId);
            $directory = self::UPLOADS_PATH . $folder;
            if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
                throw new RuntimeException('Dossier de l’agent inaccessible.');
            }
            $filename = 'acte_naissance_enfant_' . ($index + 1) . '_' . bin2hex(random_bytes(6)) . '.' . $upload['extension'];
            $fileUrl = 'uploads/agents/' . $folder . '/' . $filename;
            if (!move_uploaded_file($upload['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
                throw new RuntimeException('Impossible d’enregistrer l’acte de naissance.');
            }
            $upload['url'] = $fileUrl;
            $upload['size'] = (int)$upload['size'];
            $upload['hash'] = hash_file('sha256', $directory . DIRECTORY_SEPARATOR . $filename);
            if ($upload['hash'] === false) {
                $this->removeFile($fileUrl);
                throw new RuntimeException('Impossible de calculer l’empreinte du document.');
            }
        }

        try {
            $this->pdo->beginTransaction();
            if ($childId) {
                $this->pdo->prepare('UPDATE enfants_agent SET nom = :nom, prenom = :prenom, sexe = :sexe, date_naissance = :date, lieu_naissance = :lieu WHERE id_enfant = :id AND id_agent = :agent')
                    ->execute([':nom' => $data['nom'], ':prenom' => $data['prenom'], ':sexe' => $data['sexe'] ?: null, ':date' => $data['date'], ':lieu' => $data['lieu'], ':id' => $childId, ':agent' => $agentId]);
            } else {
                $this->pdo->prepare('INSERT INTO enfants_agent (id_agent, ordre_enfant, nom, prenom, sexe, date_naissance, lieu_naissance) VALUES (:agent, :ordre, :nom, :prenom, :sexe, :date, :lieu)')
                    ->execute([':agent' => $agentId, ':ordre' => $index, ':nom' => $data['nom'], ':prenom' => $data['prenom'], ':sexe' => $data['sexe'] ?: null, ':date' => $data['date'], ':lieu' => $data['lieu']]);
            }

            if ($hasUpload) {
                $old = $this->pdo->prepare('SELECT COALESCE(adresse_url, chemin_stockage) FROM documents_agent WHERE id_agent = :agent AND nom_doc = :nom LIMIT 1');
                $old->execute([':agent' => $agentId, ':nom' => $label]);
                $oldUrl = $old->fetchColumn();
                $type = $this->pdo->prepare("SELECT id_type_document FROM types_document WHERE libelle = 'Acte de naissance' LIMIT 1");
                $type->execute();
                $typeId = (int)$type->fetchColumn();
                if (!$typeId) {
                    $this->pdo->prepare("INSERT INTO types_document (libelle) VALUES ('Acte de naissance')
                        ON DUPLICATE KEY UPDATE id_type_document = LAST_INSERT_ID(id_type_document)")->execute();
                    $typeId = (int)$this->pdo->lastInsertId();
                }
                $params = [':type' => 'Acte de naissance', ':type_id' => $typeId, ':original' => $label, ':path' => $fileUrl, ':url' => $fileUrl, ':mime' => $upload['mime'], ':size' => $upload['size'], ':hash' => $upload['hash'], ':agent' => $agentId, ':nom' => $label];
                if ($oldUrl) {
                    $this->pdo->prepare('UPDATE documents_agent SET type_doc = :type, id_type_document = :type_id, nom_original = :original, chemin_stockage = :path, adresse_url = :url, type_mime = :mime, taille_octets = :size, empreinte_sha256 = :hash WHERE id_agent = :agent AND nom_doc = :nom')->execute($params);
                } else {
                    $this->pdo->prepare('INSERT INTO documents_agent (id_agent, id_type_document, nom_doc, type_doc, nom_original, chemin_stockage, adresse_url, type_mime, taille_octets, empreinte_sha256)
                        VALUES (:agent, :type_id, :nom, :type, :original, :path, :url, :mime, :size, :hash)')
                        ->execute($params + [':nom' => $label]);
                }
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($fileUrl !== null) {
                $this->removeFile($fileUrl);
            }
            throw $error;
        }

        if ($hasUpload && $oldUrl) {
            $this->removeFile((string)$oldUrl);
        }
        return ['child_index' => $index];
    }

    public function deleteChild(int $agentId, int $childId): void
    {
        $documentUrls = [];
        try {
            $this->pdo->beginTransaction();
            $child = $this->pdo->prepare('SELECT ordre_enfant FROM enfants_agent WHERE id_enfant = :child AND id_agent = :agent FOR UPDATE');
            $child->execute([':child' => $childId, ':agent' => $agentId]);
            $childOrder = $child->fetchColumn();
            if ($childOrder === false) {
                throw new RuntimeException('Enfant introuvable pour cet agent.');
            }

            $label = 'Acte de naissance - Enfant ' . ((int)$childOrder + 1);
            $documents = $this->pdo->prepare('SELECT COALESCE(adresse_url, chemin_stockage) FROM documents_agent WHERE id_agent = :agent AND nom_doc = :nom');
            $documents->execute([':agent' => $agentId, ':nom' => $label]);
            $documentUrls = $documents->fetchAll(PDO::FETCH_COLUMN);
            $this->pdo->prepare('DELETE FROM documents_agent WHERE id_agent = :agent AND nom_doc = :nom')->execute([':agent' => $agentId, ':nom' => $label]);
            $this->pdo->prepare('DELETE FROM enfants_agent WHERE id_enfant = :child AND id_agent = :agent')->execute([':child' => $childId, ':agent' => $agentId]);

            $remaining = $this->pdo->prepare('SELECT id_enfant, ordre_enfant FROM enfants_agent WHERE id_agent = :agent ORDER BY ordre_enfant, id_enfant');
            $remaining->execute([':agent' => $agentId]);
            $children = $remaining->fetchAll(PDO::FETCH_ASSOC);
            $maxOrder = $children ? max(array_map(static fn (array $child): int => (int)$child['ordre_enfant'], $children)) : 0;
            $temporaryBase = $maxOrder + count($children) + 1;
            $updateOrder = $this->pdo->prepare('UPDATE enfants_agent SET ordre_enfant = :new_order WHERE id_enfant = :child AND id_agent = :agent');
            $updateLabel = $this->pdo->prepare('UPDATE documents_agent SET nom_doc = :new_name, nom_original = :new_name WHERE id_agent = :agent AND nom_doc = :old_name');
            foreach ($children as $index => $remainingChild) {
                $oldOrder = (int)$remainingChild['ordre_enfant'];
                $temporaryOrder = $temporaryBase + $index;
                $updateOrder->execute([':new_order' => $temporaryOrder, ':child' => (int)$remainingChild['id_enfant'], ':agent' => $agentId]);
                $updateLabel->execute([':new_name' => 'Acte de naissance - Enfant ' . ($temporaryOrder + 1), ':agent' => $agentId, ':old_name' => 'Acte de naissance - Enfant ' . ($oldOrder + 1)]);
            }
            foreach ($children as $index => $remainingChild) {
                $temporaryOrder = $temporaryBase + $index;
                $updateOrder->execute([':new_order' => $index, ':child' => (int)$remainingChild['id_enfant'], ':agent' => $agentId]);
                $updateLabel->execute([':new_name' => 'Acte de naissance - Enfant ' . ($index + 1), ':agent' => $agentId, ':old_name' => 'Acte de naissance - Enfant ' . ($temporaryOrder + 1)]);
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        foreach ($documentUrls as $url) {
            $this->removeFile((string)$url);
        }
    }

    public function saveParent(int $agentId, string $type, string $name, string $firstName, string $telephone): void
    {
        $parentType = $type === 'Père' ? 'pere' : 'mere';
        $statement = $this->pdo->prepare('SELECT id_parent FROM parents_agent WHERE id_agent = :agent AND lien_parent = :type LIMIT 1');
        $statement->execute([':agent' => $agentId, ':type' => $parentType]);
        $parentId = $statement->fetchColumn();
        $params = [':agent' => $agentId, ':type' => $parentType, ':nom' => $name, ':prenom' => $firstName, ':telephone' => $telephone];
        if ($parentId) {
            $params[':id'] = $parentId;
            $this->pdo->prepare('UPDATE parents_agent SET nom = :nom, prenom = :prenom, telephone = :telephone WHERE id_parent = :id AND id_agent = :agent')->execute($params);
        } else {
            $this->pdo->prepare('INSERT INTO parents_agent (id_agent, lien_parent, nom, prenom, telephone) VALUES (:agent, :type, :nom, :prenom, :telephone)')->execute($params);
        }
    }

    public function validateChildUpload(array $file): array
    {
        $allowed = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
        $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK || (int)($file['size'] ?? 0) > 10 * 1024 * 1024) {
            throw new RuntimeException('Acte de naissance invalide ou supérieur à 10 Mo.');
        }
        $mime = mime_content_type((string)($file['tmp_name'] ?? ''));
        if (!isset($allowed[$mime])) {
            throw new RuntimeException('Format d’acte non supporté (PDF, JPG ou PNG).');
        }
        return ['tmp_name' => $file['tmp_name'], 'size' => $file['size'], 'mime' => $mime, 'extension' => $allowed[$mime]];
    }

    private function agentFolder(int $agentId): string
    {
        $statement = $this->pdo->prepare('SELECT nom, prenom FROM agents WHERE id_agent = ? LIMIT 1');
        $statement->execute([$agentId]);
        $agent = $statement->fetch(PDO::FETCH_ASSOC) ?: [];
        $folder = iconv('UTF-8', 'ASCII//TRANSLIT', trim(($agent['nom'] ?? '') . ' ' . ($agent['prenom'] ?? ''))) ?: 'agent';
        $folder = trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $folder), '-');
        $folder = strtolower($folder ?: 'agent');
        if (is_dir(self::UPLOADS_PATH . $folder)) {
            return $folder;
        }
        return is_dir(self::UPLOADS_PATH . $agentId) ? (string)$agentId : $folder;
    }

    private function removeFile(?string $url): void
    {
        $root = realpath(self::UPLOADS_PATH);
        $file = realpath(__DIR__ . '/../../public/' . ltrim((string)$url, '/'));
        if ($root && $file && str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file)) {
            unlink($file);
        }
    }
}
