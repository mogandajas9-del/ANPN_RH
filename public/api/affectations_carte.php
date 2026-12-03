<?php
/** Retourne les sites d’affectation et leurs effectifs pour la carte. */
require_once __DIR__ . '/../../includes/auth.php';
/**
 * Données du module "affectations" :
 *  - la liste des sites ANPN géolocalisés (pour la carte)
 *  - le nombre d'agents actuellement affectés à chaque site (pour le récapitulatif)
 *
 * L'affectation "actuelle" d'un agent est déduite de la dernière période
 * (periodes.date_debut la plus récente).
 */
require_once __DIR__ . '/../../config/database.php';
header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('affectations');

$pdo = getPDO();

try {
    $sql = "
        SELECT
            af.id_lieu,
            af.nom,
            af.latitude,
            af.longitude,
            af.couleur,
            COUNT(aa.id_agent) AS nb_agents
        FROM lieux_affectation af
        LEFT JOIN agents_actuels aa ON aa.id_affectation = af.id_lieu
        GROUP BY af.id_lieu, af.nom, af.latitude, af.longitude, af.couleur
        ORDER BY af.nom ASC
    ";
    $rows = $pdo->query($sql)->fetchAll();

    $sites = array_map(function ($r) {
        return [
            'id'        => (int)$r['id_lieu'],
            'nom'       => $r['nom'],
            'latitude'  => $r['latitude'] !== null ? (float)$r['latitude'] : null,
            'longitude' => $r['longitude'] !== null ? (float)$r['longitude'] : null,
            'couleur'   => $r['couleur'] ?: '#2c4c75',
            'nb_agents' => (int)$r['nb_agents'],
        ];
    }, $rows);

    // agents dont l'affectation actuelle est introuvable / non renseignée
    $sansAffectationStmt = $pdo->query("
        SELECT COUNT(*) AS n
        FROM agents a
        LEFT JOIN agents_actuels aa ON aa.id_agent = a.id_agent
        WHERE aa.id_affectation IS NULL
    ");
    $sansAffectation = (int)$sansAffectationStmt->fetch()['n'];

    $totalAgents = (int)$pdo->query('SELECT COUNT(*) AS n FROM agents')->fetch()['n'];

    echo json_encode([
        'success'           => true,
        'sites'             => $sites,
        'total_agents'      => $totalAgents,
        'sans_affectation'  => $sansAffectation,
        'total_sites'       => count($sites),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
