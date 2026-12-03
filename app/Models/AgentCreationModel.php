<?php

namespace ANPN\Models;

use PDO;
use RuntimeException;

final class AgentCreationModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function resolvePosteId(string $label): ?int
    {
        $label = trim($label);
        if ($label === '') {
            return null;
        }
        $statement = $this->pdo->prepare('SELECT id_poste FROM postes WHERE intitule = :label LIMIT 1');
        $statement->execute([':label' => $label]);
        $id = (int)$statement->fetchColumn();
        if ($id) {
            return $id;
        }
        $statement = $this->pdo->prepare('INSERT INTO postes (intitule) VALUES (:label)');
        $statement->execute([':label' => $label]);
        return (int)$this->pdo->lastInsertId();
    }

    public function resolveServiceId(string $label): ?int
    {
        $label = trim($label);
        if ($label === '') {
            return null;
        }
        $statement = $this->pdo->prepare(
            "SELECT id_structure FROM structures WHERE nom = :label AND type = 'service'
             AND parent_id IS NOT NULL ORDER BY id_structure LIMIT 1"
        );
        $statement->execute([':label' => $label]);
        return (int)$statement->fetchColumn() ?: null;
    }

    public function situationLabel(int $id): string
    {
        $statement = $this->pdo->prepare('SELECT libelle FROM situations_familiales WHERE id_situation = :id LIMIT 1');
        $statement->execute([':id' => $id]);
        return (string)$statement->fetchColumn();
    }

    public function structureType(int $id): string
    {
        $statement = $this->pdo->prepare('SELECT type FROM structures WHERE id_structure = :id LIMIT 1');
        $statement->execute([':id' => $id]);
        return (string)$statement->fetchColumn();
    }

    public function serviceParentId(int $id): int
    {
        $statement = $this->pdo->prepare(
            "SELECT parent_id FROM structures WHERE id_structure = :service AND type = 'service' LIMIT 1"
        );
        $statement->execute([':service' => $id]);
        return (int)$statement->fetchColumn();
    }

    public function resolveStatusId(string $status): ?int
    {
        $statement = $this->pdo->prepare('SELECT id_statut FROM statuts_agent WHERE libelle = :status LIMIT 1');
        $statement->execute([':status' => $status]);
        $id = (int)$statement->fetchColumn() ?: null;
        if (!$id) {
            $statement = $this->pdo->prepare(
                'INSERT INTO statuts_agent (libelle) VALUES (:libelle)
                 ON DUPLICATE KEY UPDATE id_statut = LAST_INSERT_ID(id_statut)'
            );
            $statement->execute([':libelle' => $status]);
            $id = (int)$this->pdo->lastInsertId() ?: null;
        }
        return $id;
    }

    public function create(
        array $data,
        ?array $photoUpload,
        array $documentsUpload,
        ?int $userId
    ): int {
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO agents
                 (nom, prenom, date_naissance, lieu_naissance, sexe, nationalite, numero_carte_professionnelle, telephone, email, adresse, date_entree)
                 VALUES (:nom, :prenom, :date_naissance, :lieu_naissance, :sexe, :nationalite, :numero_carte_professionnelle, :telephone, :email, :adresse, :date_entree)'
            );
            $statement->execute([
                ':nom' => $data['nom'],
                ':prenom' => $data['prenom'],
                ':date_naissance' => $data['date_naiss'] ?: null,
                ':lieu_naissance' => $data['lieu_naiss'] ?: null,
                ':sexe' => $data['sexe'] ?: null,
                ':nationalite' => $data['nationalite'] ?: null,
                ':numero_carte_professionnelle' => $data['numero_carte_professionnelle'] !== ''
                    ? $data['numero_carte_professionnelle'] : null,
                ':telephone' => $data['telephone'] ?: null,
                ':email' => $data['email'] ?: null,
                ':adresse' => $data['adresse'] ?: null,
                ':date_entree' => $data['date_entree'] ?: date('Y-m-d'),
            ]);
            $agentId = (int)$this->pdo->lastInsertId();

            if ($data['id_situation_familiale'] !== null) {
                $this->pdo->prepare(
                    'INSERT INTO historique_situation_familiale (id_agent, id_situation, date_debut)
                     VALUES (:agent, :situation, :date_debut)'
                )->execute([
                    ':agent' => $agentId,
                    ':situation' => $data['id_situation_familiale'],
                    ':date_debut' => $data['date_entree'] ?: date('Y-m-d'),
                ]);
            }
            if ($data['conjoint_nom'] !== '' && $data['conjoint_prenom'] !== '') {
                $this->pdo->prepare(
                    'INSERT INTO conjoints_agent (id_agent, nom, prenom, telephone, profession, date_debut_union)
                     VALUES (:agent, :nom, :prenom, :telephone, :profession, :date_debut)'
                )->execute([
                    ':agent' => $agentId,
                    ':nom' => $data['conjoint_nom'],
                    ':prenom' => $data['conjoint_prenom'],
                    ':telephone' => $data['conjoint_telephone'] ?: null,
                    ':profession' => $data['conjoint_profession'] ?: null,
                    ':date_debut' => $data['date_entree'] ?: date('Y-m-d'),
                ]);
            }

            $folder = $this->resolveFolderName($agentId, $data['nom'], $data['prenom']);
            $directory = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR
                . 'uploads' . DIRECTORY_SEPARATOR . 'agents' . DIRECTORY_SEPARATOR . $folder;
            if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
                throw new RuntimeException("Impossible de créer le dossier personnel de l'agent.");
            }

            if ($photoUpload) {
                $filename = 'photo.' . $photoUpload['ext'];
                if (!move_uploaded_file($photoUpload['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
                    throw new RuntimeException('Impossible d\'enregistrer la photo sur le serveur.');
                }
                $path = 'uploads/agents/' . $folder . '/' . $filename;
                $this->pdo->prepare('UPDATE agents SET photo_chemin = :photo WHERE id_agent = :id')
                    ->execute([':photo' => $path, ':id' => $agentId]);
            }

            if ($documentsUpload) {
                $document = $this->pdo->prepare(
                    'INSERT INTO documents_agent
                     (id_agent, id_type_document, nom_doc, type_doc, nom_original, chemin_stockage, adresse_url,
                      type_mime, taille_octets, empreinte_sha256, televerse_par)
                     VALUES (:id_agent, :id_type_document, :nom_doc, :type_doc, :nom_original, :chemin_stockage,
                      :url, :mime_type, :taille_octets, :empreinte_sha256, :uploaded_by)'
                );
                $type = $this->pdo->prepare(
                    'INSERT INTO types_document (libelle) VALUES (:libelle)
                     ON DUPLICATE KEY UPDATE id_type_document = LAST_INSERT_ID(id_type_document)'
                );
                foreach ($documentsUpload as $doc) {
                    $slug = preg_replace('/[^a-z0-9]+/i', '_', $doc['type_doc']);
                    $filename = strtolower($slug) . '_' . bin2hex(random_bytes(6)) . '.' . $doc['ext'];
                    if (!move_uploaded_file($doc['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
                        throw new RuntimeException('Impossible d\'enregistrer le document « ' . $doc['type_doc'] . ' ».');
                    }
                    $path = 'uploads/agents/' . $folder . '/' . $filename;
                    $type->execute([':libelle' => $doc['type_doc']]);
                    $documentTypeId = (int)$this->pdo->lastInsertId();
                    $document->execute([
                        ':id_agent' => $agentId,
                        ':id_type_document' => $documentTypeId,
                        ':nom_doc' => $doc['type_doc'],
                        ':type_doc' => $doc['type_doc'],
                        ':url' => $path,
                        ':nom_original' => $doc['type_doc'],
                        ':chemin_stockage' => $path,
                        ':mime_type' => $doc['mime'] ?? null,
                        ':taille_octets' => $doc['size'] ?? null,
                        ':empreinte_sha256' => hash_file('sha256', $directory . DIRECTORY_SEPARATOR . $filename),
                        ':uploaded_by' => $userId,
                    ]);
                }
            }

            $this->pdo->prepare(
                'INSERT INTO periodes_agent
                 (id_agent, id_poste, id_type_contrat, id_structure, id_lieu, id_statut, date_debut, date_fin)
                 VALUES (:id_agent, :id_poste, :id_contrat, :id_structure, :id_lieu, :id_statut, :date_debut, :date_fin)'
            )->execute([
                ':id_agent' => $agentId,
                ':id_poste' => $data['id_poste'],
                ':id_contrat' => $data['id_contrat'],
                ':id_structure' => $data['id_structure'],
                ':id_lieu' => $data['id_affectation'],
                ':id_statut' => $data['id_statut'],
                ':date_debut' => $data['date_debut_contrat'] ?: ($data['date_entree'] ?: date('Y-m-d')),
                ':date_fin' => $data['date_fin_contrat'] ?: null,
            ]);

            $this->pdo->commit();
            return $agentId;
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function resolveFolderName(int $agentId, string $nom, string $prenom): string
    {
        $folder = trim($nom . ' ' . $prenom);
        $folder = iconv('UTF-8', 'ASCII//TRANSLIT', $folder) ?: $folder;
        $folder = preg_replace('/[^A-Za-z0-9]+/', '-', $folder);
        $folder = trim($folder, '-');
        $folder = $folder !== '' ? strtolower($folder) : 'agent';
        $base = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR
            . 'uploads' . DIRECTORY_SEPARATOR . 'agents' . DIRECTORY_SEPARATOR;
        return file_exists($base . $folder) ? $folder . '-' . $agentId : $folder;
    }
}
