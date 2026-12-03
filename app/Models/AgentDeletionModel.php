<?php

namespace ANPN\Models;

use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class AgentDeletionModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function delete(array $ids): int
    {
        $this->pdo->beginTransaction();
        try {
            foreach ($ids as $agentId) {
                $this->deleteFiles($agentId);
                if (\databaseTableExists($this->pdo, 'formations')) {
                    $this->pdo->prepare('DELETE FROM formations WHERE id_agent = ?')->execute([$agentId]);
                }
                $this->pdo->prepare('DELETE FROM periodes_agent WHERE id_agent = ?')->execute([$agentId]);
                $this->pdo->prepare('DELETE FROM documents_agent WHERE id_agent = ?')->execute([$agentId]);
            }

            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $statement = $this->pdo->prepare("DELETE FROM agents WHERE id_agent IN ($placeholders)");
            $statement->execute($ids);
            $deleted = $statement->rowCount();
            $this->pdo->commit();
            return $deleted;
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function deleteFiles(int $agentId): void
    {
        $statement = $this->pdo->prepare('SELECT nom, prenom FROM agents WHERE id_agent = ? LIMIT 1');
        $statement->execute([$agentId]);
        $agent = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$agent) {
            return;
        }
        $folder = $this->sanitizeFolderName($agent['nom'], $agent['prenom']);
        $base = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads'
            . DIRECTORY_SEPARATOR . 'agents' . DIRECTORY_SEPARATOR;
        if (!is_dir($base . $folder) && is_dir($base . $agentId)) {
            $folder = (string)$agentId;
        }

        $root = realpath($base);
        if ($root === false) {
            return;
        }
        $seen = [];
        foreach ([$base . $agentId, $base . $folder] as $directory) {
            $directory = realpath($directory);
            if (!$directory
                || !is_dir($directory)
                || !str_starts_with($directory, $root . DIRECTORY_SEPARATOR)
                || isset($seen[$directory])) {
                continue;
            }
            $seen[$directory] = true;
            $iterator = new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS);
            $files = new RecursiveIteratorIterator($iterator, RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                if ($file->isLink()) {
                    if (!unlink($file->getPathname()) && is_link($file->getPathname())) {
                        throw new RuntimeException('Impossible de supprimer un lien dans le dossier de l’agent.');
                    }
                    continue;
                }
                if ($file->isDir()) {
                    if (!rmdir($file->getRealPath()) && is_dir($file->getRealPath())) {
                        throw new RuntimeException('Impossible de supprimer un sous-dossier de l’agent.');
                    }
                } elseif (!unlink($file->getRealPath()) && is_file($file->getRealPath())) {
                    throw new RuntimeException('Impossible de supprimer un fichier de l’agent.');
                }
            }
            if (!rmdir($directory) && is_dir($directory)) {
                throw new RuntimeException('Impossible de supprimer le dossier de l’agent.');
            }
        }
    }

    private function sanitizeFolderName(string $nom, string $prenom): string
    {
        $folder = trim($nom . ' ' . $prenom);
        $folder = iconv('UTF-8', 'ASCII//TRANSLIT', $folder) ?: $folder;
        $folder = preg_replace('/[^A-Za-z0-9]+/', '-', $folder);
        $folder = trim($folder, '-');
        return $folder !== '' ? strtolower($folder) : 'agent';
    }
}
