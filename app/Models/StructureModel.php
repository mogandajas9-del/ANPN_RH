<?php

namespace ANPN\Models;

use PDO;

final class StructureModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(): array
    {
        return $this->pdo->query(
            'SELECT id_structure, nom, type, parent_id
             FROM structures
             ORDER BY nom'
        )->fetchAll(PDO::FETCH_ASSOC);
    }
}
