<?php

namespace ANPN\Models;

use PDO;
use Throwable;

final class RbacModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function ensureInstalled(): void
    {
        \ensureRbacTables($this->pdo);
    }

    public function all(): array
    {
        $roles = $this->pdo->query(
            'SELECT id_role AS id, nom AS libelle, description FROM roles ORDER BY nom'
        )->fetchAll(PDO::FETCH_ASSOC);
        $permissions = $this->pdo->query(
            'SELECT id_permission AS id, nom_permission AS libelle, description
             FROM permissions ORDER BY nom_permission'
        )->fetchAll(PDO::FETCH_ASSOC);
        $rolePermissions = $this->pdo->query(
            'SELECT id_role, id_permission FROM roles_permissions'
        )->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($rolePermissions as $row) {
            $map[$row['id_role']][] = (int)$row['id_permission'];
        }
        return ['roles' => $roles, 'permissions' => $permissions, 'role_permissions' => $map];
    }

    public function validatePermissionIds(array $permissionIds): array
    {
        $ids = [];
        foreach ($permissionIds as $permissionId) {
            $validatedId = filter_var($permissionId, FILTER_VALIDATE_INT);
            if ($validatedId === false || $validatedId < 1) {
                throw new \Exception('Liste des accès invalide.');
            }
            $ids[] = $validatedId;
        }
        $ids = array_values(array_unique($ids));
        if (!$ids) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->pdo->prepare(
            "SELECT id_permission, nom_permission FROM permissions WHERE id_permission IN ($placeholders)"
        );
        $statement->execute($ids);
        $permissions = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (count($permissions) !== count($ids)) {
            throw new \Exception('Une permission sélectionnée est invalide.');
        }

        $hasSpaceView = false;
        $hasOtherPermission = false;
        foreach ($permissions as $permission) {
            if (preg_match('/^spaces\.[a-z_]+\.view$/D', $permission['nom_permission']) === 1) {
                $hasSpaceView = true;
            } else {
                $hasOtherPermission = true;
            }
        }
        if ($hasSpaceView && $hasOtherPermission) {
            throw new \Exception('Les espaces en lecture seule ne peuvent pas être combinés avec des droits d’action.');
        }
        return $ids;
    }

    public function createRole(string $name, string $description, array $permissionIds): int
    {
        $permissionIds = $this->validatePermissionIds($permissionIds);
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO roles (nom, description) VALUES (:nom, :description)'
            );
            $statement->execute([':nom' => $name, ':description' => $description]);
            $roleId = (int)$this->pdo->lastInsertId();
            $insert = $this->pdo->prepare(
                'INSERT INTO roles_permissions (id_role, id_permission)
                 VALUES (:role_id, :permission_id)'
            );
            foreach ($permissionIds as $permissionId) {
                $insert->execute([':role_id' => $roleId, ':permission_id' => $permissionId]);
            }
            $this->pdo->commit();
            return $roleId;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function updateRole(int $id, string $name, string $description): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE roles SET nom = :nom, description = :description WHERE id_role = :id'
        );
        $statement->execute([':nom' => $name, ':description' => $description, ':id' => $id]);
    }

    public function deleteRole(int $id): void
    {
        $this->pdo->prepare('DELETE FROM roles WHERE id_role = ?')->execute([$id]);
    }

    public function createPermission(string $name, string $description): string
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO permissions (nom_permission, description) VALUES (:nom, :description)'
        );
        $statement->execute([':nom' => $name, ':description' => $description]);
        return (string)$this->pdo->lastInsertId();
    }

    public function updatePermission(int $id, string $name, string $description): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE permissions SET nom_permission = :nom, description = :description
             WHERE id_permission = :id'
        );
        $statement->execute([':nom' => $name, ':description' => $description, ':id' => $id]);
    }

    public function deletePermission(int $id): void
    {
        $this->pdo->prepare('DELETE FROM permissions WHERE id_permission = ?')->execute([$id]);
    }

    public function setRolePermissions(int $roleId, array $permissionIds): void
    {
        $permissionIds = $this->validatePermissionIds($permissionIds);
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM roles_permissions WHERE id_role = ?')
                ->execute([$roleId]);
            $insert = $this->pdo->prepare(
                'INSERT INTO roles_permissions (id_role, id_permission) VALUES (:role_id, :permission_id)'
            );
            foreach ($permissionIds as $permissionId) {
                $insert->execute([':role_id' => $roleId, ':permission_id' => $permissionId]);
            }
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }
}
