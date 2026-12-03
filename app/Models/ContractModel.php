<?php

namespace ANPN\Models;

use PDO;

final class ContractModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function posteExists(int $id): bool
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM postes WHERE id_poste = :id');
        $statement->execute([':id' => $id]);
        return (int)$statement->fetchColumn() > 0;
    }

    public function serviceExists(int $id): bool
    {
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*) FROM structures WHERE id_structure = :id AND type = 'service'"
        );
        $statement->execute([':id' => $id]);
        return (int)$statement->fetchColumn() > 0;
    }

    public function createType(string $label, ?int $postId, ?int $serviceId): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO types_contrat (libelle, id_poste, id_service)
             VALUES (:libelle, :id_poste, :id_service)'
        );
        $statement->execute([
            ':libelle' => $label,
            ':id_poste' => $postId,
            ':id_service' => $serviceId,
        ]);
        return (int)$this->pdo->lastInsertId();
    }
}
