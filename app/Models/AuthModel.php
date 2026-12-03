<?php

namespace ANPN\Models;

use PDO;
use RuntimeException;

final class AuthModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findActiveUser(string $email): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id_utilisateur AS id, nom, prenom, email,
                    mot_de_passe_hash AS mot_de_passe
             FROM utilisateurs
             WHERE email = :email AND actif = 1
             LIMIT 1'
        );
        $statement->execute([':email' => $email]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);
        return $user ?: null;
    }

    public function createLdapUser(string $email): array
    {
        $roleStatement = $this->pdo->prepare(
            'SELECT id_role FROM roles WHERE LOWER(nom) = :role LIMIT 1'
        );
        $roleStatement->execute([':role' => 'utilisateur']);
        $roleId = (int)$roleStatement->fetchColumn() ?: null;
        if (!$roleId) {
            throw new RuntimeException('Aucun rôle Utilisateur n’est configuré pour les nouveaux comptes.');
        }

        $parts = preg_split('/[._-]/', explode('@', $email)[0]);
        $firstName = ucfirst(strtolower($parts[0] ?? 'Utilisateur'));
        $lastName = ucfirst(strtolower($parts[count($parts) - 1] ?? 'ANPN'));
        $statement = $this->pdo->prepare(
            'INSERT INTO utilisateurs (nom, prenom, email, mot_de_passe_hash, id_role)
             VALUES (:nom, :prenom, :email, :pass, :role_id)'
        );
        $statement->execute([
            ':nom' => $lastName,
            ':prenom' => $firstName,
            ':email' => $email,
            ':pass' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
            ':role_id' => $roleId,
        ]);
        return [
            'id' => (int)$this->pdo->lastInsertId(),
            'nom' => $lastName,
            'prenom' => $firstName,
            'email' => $email,
        ];
    }

    public function activePasswordHash(int $userId): ?string
    {
        $statement = $this->pdo->prepare(
            'SELECT mot_de_passe_hash
             FROM utilisateurs
             WHERE id_utilisateur = :id AND actif = 1
             LIMIT 1'
        );
        $statement->execute([':id' => $userId]);
        $passwordHash = $statement->fetchColumn();
        return is_string($passwordHash) && $passwordHash !== '' ? $passwordHash : null;
    }

    public function updatePasswordHash(int $userId, string $passwordHash): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE utilisateurs
             SET mot_de_passe_hash = :mot_de_passe
             WHERE id_utilisateur = :id AND actif = 1'
        );
        $statement->execute([':mot_de_passe' => $passwordHash, ':id' => $userId]);
        return $statement->rowCount() === 1;
    }
}
