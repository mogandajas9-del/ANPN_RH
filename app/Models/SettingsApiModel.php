<?php

namespace ANPN\Models;

use PDO;
use RuntimeException;

final class SettingsApiModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function manage(string $type, string $action, array $input, ?array $currentUser): array
    {
        $id = (int)($input['id'] ?? 0);
        $label = trim((string)($input['libelle'] ?? ''));

        if ($type === 'contrat') {
            if ($action === 'add') {
                $this->requireLabel($label);
                $this->pdo->prepare('INSERT INTO types_contrat (libelle) VALUES (?)')->execute([$label]);
                return ['success' => true, 'id' => (int)$this->pdo->lastInsertId(), 'libelle' => $label];
            }
            if ($action === 'edit') {
                $this->requireIdAndLabel($id, $label);
                $this->pdo->prepare('UPDATE types_contrat SET libelle = ? WHERE id_type_contrat = ?')->execute([$label, $id]);
                return ['success' => true, 'id' => $id, 'libelle' => $label];
            }
            if ($action === 'delete') {
                $this->requireId($id);
                $this->deleteWhenUnused('SELECT COUNT(*) FROM periodes_agent WHERE id_type_contrat = ?', [$id], 'Ce contrat est utilisé et ne peut pas être supprimé');
                $this->pdo->prepare('DELETE FROM types_contrat WHERE id_type_contrat = ?')->execute([$id]);
                return ['success' => true, 'id' => $id];
            }
        } elseif ($type === 'poste') {
            $structureProvided = array_key_exists('id_structure', $input);
            $structureId = $this->optionalReferenceId(
                $input,
                'id_structure',
                $structureProvided && in_array($action, ['add', 'edit'], true)
            );
            if ($action === 'add') {
                $this->requireLabel($label);
                $this->pdo->prepare('INSERT INTO postes (intitule, id_structure) VALUES (?, ?)')->execute([$label, $structureId]);
                return ['success' => true, 'id' => (int)$this->pdo->lastInsertId(), 'libelle' => $label, 'id_structure' => $structureId];
            }
            if ($action === 'edit') {
                $this->requireIdAndLabel($id, $label);
                if ($structureProvided) {
                    $this->pdo->prepare('UPDATE postes SET intitule = ?, id_structure = ? WHERE id_poste = ?')->execute([$label, $structureId, $id]);
                } else {
                    $this->pdo->prepare('UPDATE postes SET intitule = ? WHERE id_poste = ?')->execute([$label, $id]);
                }
                return ['success' => true, 'id' => $id, 'libelle' => $label, 'id_structure' => $structureId];
            }
            if ($action === 'delete') {
                $this->requireId($id);
                $this->deleteWhenUnused('SELECT COUNT(*) FROM periodes_agent WHERE id_poste = ?', [$id], 'Ce poste est utilisé et ne peut pas être supprimé');
                $this->pdo->prepare('DELETE FROM postes WHERE id_poste = ?')->execute([$id]);
                return ['success' => true, 'id' => $id];
            }
        } elseif ($type === 'service') {
            $directionId = (int)($input['id_direction'] ?? 0);
            if (in_array($action, ['add', 'edit'], true)) {
                if ($directionId < 1) {
                    throw new SettingsApiException('Sélectionnez une direction pour ce service.', 422);
                }
                $direction = $this->pdo->prepare('SELECT type FROM structures WHERE id_structure = ? LIMIT 1');
                $direction->execute([$directionId]);
                if ($direction->fetchColumn() !== 'direction') {
                    throw new SettingsApiException('Un service doit être rattaché à une direction.', 422);
                }
            }
            if ($action === 'add') {
                $this->requireLabel($label);
                $this->pdo->prepare("INSERT INTO structures (nom, type, parent_id) VALUES (?, 'service', ?)")->execute([$label, $directionId]);
                return ['success' => true, 'id' => (int)$this->pdo->lastInsertId(), 'libelle' => $label];
            }
            if ($action === 'edit') {
                $this->requireIdAndLabel($id, $label);
                $this->pdo->prepare("UPDATE structures SET nom = ?, parent_id = ? WHERE id_structure = ? AND type = 'service'")->execute([$label, $directionId, $id]);
                return ['success' => true, 'id' => $id, 'libelle' => $label];
            }
            if ($action === 'delete') {
                $this->requireId($id);
                $this->deleteWhenUnused('SELECT COUNT(*) FROM periodes_agent WHERE id_structure = ?', [$id], 'Cette structure est utilisée par une période et ne peut pas être supprimée.');
                $this->pdo->prepare("DELETE FROM structures WHERE id_structure = ? AND type = 'service'")->execute([$id]);
                return ['success' => true, 'id' => $id];
            }
        } elseif ($type === 'direction') {
            $structureType = strtolower(trim((string)($input['type_structure'] ?? 'direction')));
            $structureType = match ($structureType) {
                'secretariat_executif' => 'agence',
                'unite' => 'parc',
                default => $structureType,
            };
            if (!in_array($structureType, ['direction', 'cellule', 'parc', 'agence'], true)) {
                throw new SettingsApiException('Type de structure invalide.', 400);
            }
            if (in_array($action, ['add', 'edit'], true) && $label === '') {
                throw new SettingsApiException('Le libellé est requis', 400);
            }
            $parentId = (int)($input['id_direction'] ?? 0) ?: null;
            if ($action === 'add') {
                $this->pdo->prepare('INSERT INTO structures (nom, type, parent_id) VALUES (?, ?, ?)')->execute([$label, $structureType, $parentId]);
                return ['success' => true, 'id' => (int)$this->pdo->lastInsertId(), 'libelle' => $label];
            }
            if ($action === 'edit' && $id > 0) {
                $this->pdo->prepare('UPDATE structures SET nom = ?, type = ?, parent_id = ? WHERE id_structure = ?')->execute([$label, $structureType, $parentId, $id]);
                return ['success' => true, 'id' => $id, 'libelle' => $label];
            }
            if ($action === 'delete' && $id > 0) {
                $children = $this->pdo->prepare('SELECT COUNT(*) FROM structures WHERE parent_id = ?');
                $children->execute([$id]);
                if ((int)$children->fetchColumn() > 0) {
                    throw new SettingsApiException('Cette direction contient encore des services et ne peut pas être supprimée.', 409);
                }
                $this->pdo->prepare('DELETE FROM structures WHERE id_structure = ?')->execute([$id]);
                return ['success' => true, 'id' => $id];
            }
        } elseif ($type === 'document') {
            if ($action === 'add') {
                $this->requireLabel($label);
                $this->pdo->prepare('INSERT INTO types_document (libelle) VALUES (?)')->execute([$label]);
                return ['success' => true, 'id' => (int)$this->pdo->lastInsertId(), 'libelle' => $label];
            }
            if ($action === 'edit') {
                $this->requireIdAndLabel($id, $label);
                $this->pdo->prepare('UPDATE types_document SET libelle = ? WHERE id_type_document = ?')->execute([$label, $id]);
                return ['success' => true, 'id' => $id, 'libelle' => $label];
            }
            if ($action === 'delete') {
                $this->requireId($id);
                $this->deleteWhenUnused('SELECT COUNT(*) FROM documents_agent WHERE id_type_document = ?', [$id], 'Ce type de document est utilisé et ne peut pas être supprimé');
                $this->pdo->prepare('DELETE FROM types_document WHERE id_type_document = ?')->execute([$id]);
                return ['success' => true, 'id' => $id];
            }
        } elseif ($type === 'utilisateur') {
            return $this->manageUser($action, $input, $currentUser, $id);
        } else {
            throw new SettingsApiException('Type non valide', 400);
        }

        throw new SettingsApiException('Action non valide', 400);
    }

    private function manageUser(string $action, array $input, ?array $currentUser, int $id): array
    {
        if (!in_array($action, ['add', 'edit', 'delete'], true)) {
            throw new SettingsApiException('Action non valide', 400);
        }
        if ($action === 'delete') {
            $this->requireId($id, 'L’ID de l’utilisateur est requis');
            if ($currentUser && isset($currentUser['id']) && (int)$currentUser['id'] === $id) {
                throw new SettingsApiException('Vous ne pouvez pas supprimer votre propre compte', 400);
            }
            $this->pdo->prepare('DELETE FROM utilisateurs WHERE id_utilisateur = ?')->execute([$id]);
            return ['success' => true, 'id' => $id];
        }

        $name = trim((string)($input['nom'] ?? ''));
        $firstName = trim((string)($input['prenom'] ?? ''));
        $email = trim((string)($input['email'] ?? ''));
        $roleId = (int)($input['role_id'] ?? 0);
        $password = (string)($input['mot_de_passe'] ?? '');
        $confirmation = (string)($input['confirmation_mot_de_passe'] ?? '');
        if (!$name || !$firstName || !$email || !$roleId || ($action === 'add' && !$password)) {
            throw new SettingsApiException('Tous les champs requis doivent être remplis', 400);
        }
        if (($action === 'add' || $password !== '' || $confirmation !== '') && !hash_equals($password, $confirmation)) {
            throw new SettingsApiException('Les mots de passe ne correspondent pas.', 400);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new SettingsApiException('L’adresse e-mail est invalide', 400);
        }
        $roleCheck = $this->pdo->prepare('SELECT COUNT(*) FROM roles WHERE id_role = ?');
        $roleCheck->execute([$roleId]);
        if ((int)$roleCheck->fetchColumn() === 0) {
            throw new SettingsApiException('Le rôle sélectionné est invalide', 400);
        }

        if ($action === 'add') {
            $check = $this->pdo->prepare('SELECT COUNT(*) FROM utilisateurs WHERE email = ?');
            $check->execute([$email]);
            if ((int)$check->fetchColumn() > 0) {
                throw new SettingsApiException('Un utilisateur avec cette adresse e-mail existe déjà', 409);
            }
            $this->pdo->prepare(
                'INSERT INTO utilisateurs (nom, prenom, email, id_role, mot_de_passe_hash)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$name, $firstName, $email, $roleId, password_hash($password, PASSWORD_DEFAULT)]);
            return ['success' => true, 'id' => (int)$this->pdo->lastInsertId(), 'email' => $email];
        }

        $this->requireId($id, 'L’ID de l’utilisateur est requis');
        $check = $this->pdo->prepare('SELECT COUNT(*) FROM utilisateurs WHERE email = ? AND id_utilisateur != ?');
        $check->execute([$email, $id]);
        if ((int)$check->fetchColumn() > 0) {
            throw new SettingsApiException('Un autre utilisateur utilise cette adresse e-mail', 409);
        }
        $sql = 'UPDATE utilisateurs SET nom = ?, prenom = ?, email = ?, id_role = ?';
        $parameters = [$name, $firstName, $email, $roleId];
        if ($password !== '') {
            $sql .= ', mot_de_passe_hash = ?';
            $parameters[] = password_hash($password, PASSWORD_DEFAULT);
        }
        $sql .= ' WHERE id_utilisateur = ?';
        $parameters[] = $id;
        $this->pdo->prepare($sql)->execute($parameters);
        return ['success' => true, 'id' => $id, 'email' => $email];
    }

    private function optionalReferenceId(array $input, string $key, bool $provided): ?int
    {
        if (!$provided) {
            return null;
        }
        $value = $input[$key];
        if (!is_string($value) && !is_int($value)) {
            throw new SettingsApiException('La structure sélectionnée est invalide.', 422);
        }
        $value = trim((string)$value);
        if ($value === '') {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new SettingsApiException('La structure sélectionnée est invalide.', 422);
        }
        $check = $this->pdo->prepare('SELECT COUNT(*) FROM structures WHERE id_structure = ?');
        $check->execute([$id]);
        if ((int)$check->fetchColumn() === 0) {
            throw new SettingsApiException('La structure sélectionnée n’existe pas.', 422);
        }
        return $id;
    }

    private function deleteWhenUnused(string $sql, array $parameters, string $message): void
    {
        $check = $this->pdo->prepare($sql);
        $check->execute($parameters);
        if ((int)$check->fetchColumn() > 0) {
            throw new SettingsApiException($message, 409);
        }
    }

    private function requireLabel(string $label): void
    {
        if ($label === '') {
            throw new SettingsApiException('Le libellé est requis', 400);
        }
    }

    private function requireIdAndLabel(int $id, string $label): void
    {
        if ($id < 1 || $label === '') {
            throw new SettingsApiException('L’ID et le libellé sont requis', 400);
        }
    }

    private function requireId(int $id, string $message = 'L’ID est requis'): void
    {
        if ($id < 1) {
            throw new SettingsApiException($message, 400);
        }
    }
}

final class SettingsApiException extends RuntimeException
{
    public function __construct(string $message, public int $status)
    {
        parent::__construct($message);
    }
}
