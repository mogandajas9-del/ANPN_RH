<?php

namespace ANPN\Controllers;

use Closure;
use PDOException;
use Throwable;

final class RbacApiController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function handle(string $method, array $query, array $post): string
    {
        \requireRole('Administrateur');
        header('Content-Type: application/json; charset=utf-8');
        $model = ($this->modelFactory)();
        try {
            $model->ensureInstalled();
        } catch (PDOException $error) {
            error_log('ANPN role management unavailable: ' . $error->getMessage());
            return $this->respond([
                'success' => false,
                'error' => 'Le module des permissions n’est pas installé dans la base de données.',
            ], 503);
        }

        if ($method === 'GET') {
            return $this->respond(['success' => true] + $model->all());
        }
        if ($method !== 'POST') {
            return $this->respond(['success' => false, 'error' => 'Méthode non autorisée'], 405);
        }

        $action = (string)($post['action'] ?? '');
        try {
            if ($action === 'create_role') {
                $name = trim((string)($post['nom'] ?? ''));
                $description = trim((string)($post['description'] ?? ''));
                $permissions = $this->permissionInput($post['permissions'] ?? []);
                if ($name === '') {
                    throw new \Exception('Nom de rôle requis');
                }
                $id = $model->createRole($name, $description, $permissions);
                return $this->respond(['success' => true, 'id' => $id, 'nom' => $name]);
            }
            if ($action === 'update_role') {
                $id = (int)($post['id'] ?? 0);
                $name = trim((string)($post['nom'] ?? ''));
                $description = trim((string)($post['description'] ?? ''));
                if (!$id || $name === '') {
                    throw new \Exception('Données invalides');
                }
                $model->updateRole($id, $name, $description);
                return $this->respond(['success' => true]);
            }
            if ($action === 'delete_role') {
                $id = (int)($post['id'] ?? 0);
                if (!$id) {
                    throw new \Exception('Rôle invalide');
                }
                $model->deleteRole($id);
                return $this->respond(['success' => true]);
            }
            if ($action === 'create_permission') {
                $name = trim((string)($post['nom'] ?? ''));
                $description = trim((string)($post['description'] ?? ''));
                if ($name === '') {
                    throw new \Exception('Nom de permission requis');
                }
                return $this->respond(['success' => true, 'id' => $model->createPermission($name, $description)]);
            }
            if ($action === 'update_permission') {
                $id = (int)($post['id'] ?? 0);
                $name = trim((string)($post['nom'] ?? ''));
                $description = trim((string)($post['description'] ?? ''));
                if (!$id || $name === '') {
                    throw new \Exception('Données invalides');
                }
                $model->updatePermission($id, $name, $description);
                return $this->respond(['success' => true]);
            }
            if ($action === 'delete_permission') {
                $id = (int)($post['id'] ?? 0);
                if (!$id) {
                    throw new \Exception('Permission invalide');
                }
                $model->deletePermission($id);
                return $this->respond(['success' => true]);
            }
            if ($action === 'set_role_permissions') {
                $roleId = (int)($post['role_id'] ?? 0);
                $permissions = $post['permissions'] ?? [];
                if (!$roleId) {
                    throw new \Exception('Rôle invalide');
                }
                if (!is_array($permissions)) {
                    throw new \Exception('Liste des accès invalide');
                }
                $model->setRolePermissions($roleId, $permissions);
                return $this->respond(['success' => true]);
            }
            throw new \Exception('Action inconnue');
        } catch (Throwable $error) {
            return $this->respond(['success' => false, 'error' => $error->getMessage()], 400);
        }
    }

    private function permissionInput($permissions): array
    {
        if (is_string($permissions) && $permissions !== '') {
            $decoded = json_decode($permissions, true);
            if (is_array($decoded)) {
                $permissions = $decoded;
            } else {
                $permissions = array_values(array_filter(array_map('trim', explode(',', $permissions))));
            }
        }
        return is_array($permissions) ? $permissions : [];
    }

    private function respond(array $payload, int $status = 200): string
    {
        http_response_code($status);
        return (string)json_encode($payload);
    }
}
