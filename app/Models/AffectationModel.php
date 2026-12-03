<?php

namespace ANPN\Models;

use PDO;

final class AffectationModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function createSite(string $name, float $latitude, float $longitude): array
    {
        $count = (int)$this->pdo->query('SELECT COUNT(*) FROM lieux_affectation')->fetchColumn();
        $color = self::hslToHex(fmod($count * 137.508, 360), 68, 45);
        $statement = $this->pdo->prepare(
            'INSERT INTO lieux_affectation (nom, latitude, longitude, couleur)
             VALUES (:nom, :latitude, :longitude, :couleur)'
        );
        $statement->execute([
            ':nom' => $name,
            ':latitude' => $latitude,
            ':longitude' => $longitude,
            ':couleur' => $color,
        ]);

        return [
            'id' => (int)$this->pdo->lastInsertId(),
            'nom' => $name,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'couleur' => $color,
            'nb_agents' => 0,
        ];
    }

    public function siteName(int $id): ?string
    {
        $statement = $this->pdo->prepare(
            'SELECT nom FROM lieux_affectation WHERE id_lieu = :id LIMIT 1'
        );
        $statement->execute([':id' => $id]);
        $name = $statement->fetchColumn();
        return $name === false ? null : (string)$name;
    }

    public function siteUsageCount(int $id): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM periodes_agent WHERE id_lieu = :id'
        );
        $statement->execute([':id' => $id]);
        return (int)$statement->fetchColumn();
    }

    public function deleteSite(int $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM lieux_affectation WHERE id_lieu = :id');
        $statement->execute([':id' => $id]);
    }

    public function mapData(): array
    {
        $rows = $this->pdo->query(
            'SELECT af.id_lieu, af.nom, af.latitude, af.longitude, af.couleur,
                    COUNT(aa.id_agent) AS nb_agents
             FROM lieux_affectation af
             LEFT JOIN agents_actuels aa ON aa.id_affectation = af.id_lieu
             GROUP BY af.id_lieu, af.nom, af.latitude, af.longitude, af.couleur
             ORDER BY af.nom ASC'
        )->fetchAll(PDO::FETCH_ASSOC);

        $sites = array_map(static function (array $row): array {
            return [
                'id' => (int)$row['id_lieu'],
                'nom' => $row['nom'],
                'latitude' => $row['latitude'] !== null ? (float)$row['latitude'] : null,
                'longitude' => $row['longitude'] !== null ? (float)$row['longitude'] : null,
                'couleur' => $row['couleur'] ?: '#2c4c75',
                'nb_agents' => (int)$row['nb_agents'],
            ];
        }, $rows);

        $unassigned = (int)$this->pdo->query(
            'SELECT COUNT(*)
             FROM agents a
             LEFT JOIN agents_actuels aa ON aa.id_agent = a.id_agent
             WHERE aa.id_affectation IS NULL'
        )->fetchColumn();
        $totalAgents = (int)$this->pdo->query('SELECT COUNT(*) FROM agents')->fetchColumn();

        return [
            'sites' => $sites,
            'total_agents' => $totalAgents,
            'sans_affectation' => $unassigned,
            'total_sites' => count($sites),
        ];
    }

    private static function hslToHex(float $hue, float $saturation, float $lightness): string
    {
        $saturation /= 100;
        $lightness /= 100;
        $chroma = (1 - abs(2 * $lightness - 1)) * $saturation;
        $x = $chroma * (1 - abs(fmod($hue / 60, 2) - 1));
        $offset = $lightness - $chroma / 2;
        [$red, $green, $blue] = match (true) {
            $hue < 60 => [$chroma, $x, 0],
            $hue < 120 => [$x, $chroma, 0],
            $hue < 180 => [0, $chroma, $x],
            $hue < 240 => [0, $x, $chroma],
            $hue < 300 => [$x, 0, $chroma],
            default => [$chroma, 0, $x],
        };

        return sprintf(
            '#%02x%02x%02x',
            (int)round(($red + $offset) * 255),
            (int)round(($green + $offset) * 255),
            (int)round(($blue + $offset) * 255)
        );
    }
}
