<?php

namespace ANPN\Controllers;

use ANPN\Models\AuthModel;
use Closure;
use PDOException;

final class ProfilePasswordController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function update(string $method, array $post, int $userId): string
    {
        header('Content-Type: application/json; charset=utf-8');
        if ($method !== 'POST') {
            header('Allow: POST');
            return $this->respond(['success' => false, 'error' => 'Méthode non autorisée.'], 405);
        }

        $currentPassword = (string)($post['current_password'] ?? '');
        $newPassword = (string)($post['new_password'] ?? '');
        $confirmation = (string)($post['new_password_confirmation'] ?? '');
        if ($userId < 1 || $currentPassword === '' || $newPassword === '' || $confirmation === '') {
            return $this->respond(['success' => false, 'error' => 'Tous les champs du formulaire sont requis.'], 400);
        }
        if (!hash_equals($newPassword, $confirmation)) {
            return $this->respond(['success' => false, 'error' => 'La confirmation du nouveau mot de passe ne correspond pas.'], 400);
        }

        $passwordLength = function_exists('mb_strlen')
            ? mb_strlen($newPassword, 'UTF-8')
            : strlen($newPassword);
        if ($passwordLength < 8 || strlen($newPassword) > 72) {
            return $this->respond(['success' => false, 'error' => 'Le nouveau mot de passe doit comporter au moins 8 caractères'], 400);
        }
        if (hash_equals($currentPassword, $newPassword)) {
            return $this->respond(['success' => false, 'error' => 'Le nouveau mot de passe doit être différent du mot de passe actuel.'], 400);
        }

        try {
            $model = ($this->modelFactory)();
            $storedPassword = $model->activePasswordHash($userId);
            if ($storedPassword === null) {
                return $this->respond(['success' => false, 'error' => 'Compte utilisateur introuvable ou inactif.'], 401);
            }
            if (!\isPasswordValid($storedPassword, $currentPassword)) {
                return $this->respond(['success' => false, 'error' => 'Le mot de passe actuel est incorrect.'], 403);
            }

            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            if ($passwordHash === false) {
                error_log('ANPN: échec du hachage du nouveau mot de passe.');
                return $this->respond(['success' => false, 'error' => 'Impossible de modifier le mot de passe pour le moment.'], 500);
            }
            if (!$model->updatePasswordHash($userId, $passwordHash)) {
                return $this->respond(['success' => false, 'error' => 'Le compte a changé. Rechargez la page et réessayez.'], 409);
            }

            session_regenerate_id(true);
            return $this->respond(['success' => true]);
        } catch (PDOException $error) {
            error_log('ANPN profile password update failed: ' . $error->getMessage());
            return $this->respond(['success' => false, 'error' => 'Une erreur est survenue pendant la modification du mot de passe.'], 500);
        }
    }

    private function respond(array $payload, int $status): string
    {
        http_response_code($status);
        return (string)json_encode($payload);
    }
}
