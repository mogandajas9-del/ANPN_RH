<?php

namespace ANPN\Models;

use PDO;
use RuntimeException;

final class SystemModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function syncRevision(): int
    {
        return (int)$this->pdo->query(
            'SELECT revision FROM revision_systeme WHERE id_revision = 1'
        )->fetchColumn();
    }

    public function syncRevisionOrFail(): int
    {
        $revision = $this->pdo->query(
            'SELECT revision FROM revision_systeme WHERE id_revision = 1'
        )->fetchColumn();
        if ($revision === false) {
            throw new RuntimeException('La révision de synchronisation est absente.');
        }
        return (int)$revision;
    }
}
