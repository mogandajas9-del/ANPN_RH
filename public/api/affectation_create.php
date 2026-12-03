<?php
/** Crée ou met à jour un site d’affectation géolocalisé. */
/**
 * Création d'un nouveau site ANPN (table affectations) avec ses coordonnées.
 * La couleur du marqueur est générée automatiquement (angle doré en HSL)
 * pour rester visuellement distincte des sites déjà enregistrés.
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('affectations');
requireWriteAccess();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée']);
    exit;
}

$pdo = getPDO();

$nom = trim($_POST['nom'] ?? '');
$lat = $_POST['latitude'] ?? '';
$lng = $_POST['longitude'] ?? '';
$siteNameTranslations = [
    'libreville hq' => 'Siège de l’ANPN - Libreville',
    'akanda np' => 'Parc National d’Akanda',
    'pongara np' => 'Parc National de Pongara',
    'monts de cristal np' => 'Parc National des Monts de Cristal',
    'ivindo np' => 'Parc National de l’Ivindo',
    'minkébé np' => 'Parc National de Minkébé',
    'mwagna np' => 'Parc National de Mwagna',
    'lopé np' => 'Parc National de la Lopé',
    'waka np' => 'Parc National de Waka',
    'birougou np' => 'Parc National de Birougou',
    'moukalaba-doudou np' => 'Parc National de Moukalaba-Doudou',
    'loango np' => 'Parc National de Loango',
    'mayumba np' => 'Parc National de Mayumba',
    'plateaux batéké np' => 'Parc National des Plateaux Batéké',
];
$nom = $siteNameTranslations[mb_strtolower($nom, 'UTF-8')] ?? $nom;

$errors = [];
if ($nom === '') $errors[] = 'Le nom du site est obligatoire.';
if ($lat === '' || !is_numeric($lat) || (float)$lat < -90 || (float)$lat > 90) $errors[] = 'Latitude invalide.';
if ($lng === '' || !is_numeric($lng) || (float)$lng < -180 || (float)$lng > 180) $errors[] = 'Longitude invalide.';

if ($errors) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => implode(' ', $errors)]);
    exit;
}

function hslToHex(float $h, float $s, float $l): string
{
    $s /= 100; $l /= 100;
    $c = (1 - abs(2 * $l - 1)) * $s;
    $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
    $m = $l - $c / 2;
    [$r, $g, $b] = match (true) {
        $h < 60  => [$c, $x, 0],
        $h < 120 => [$x, $c, 0],
        $h < 180 => [0, $c, $x],
        $h < 240 => [0, $x, $c],
        $h < 300 => [$x, 0, $c],
        default  => [$c, 0, $x],
    };
    $r = round(($r + $m) * 255); $g = round(($g + $m) * 255); $b = round(($b + $m) * 255);
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}

try {
    $countStmt = $pdo->query('SELECT COUNT(*) AS n FROM lieux_affectation');
    $count = (int)$countStmt->fetch()['n'];

    // Angle doré (~137.508°) : répartit les teintes de façon uniforme et distincte
    // quel que soit le nombre de sites déjà présents.
    $hue = fmod($count * 137.508, 360);
    $couleur = hslToHex($hue, 68, 45);

    $stmt = $pdo->prepare('INSERT INTO lieux_affectation (nom, latitude, longitude, couleur) VALUES (:nom, :lat, :lng, :couleur)');
    $stmt->execute([
        ':nom' => $nom,
        ':lat' => (float)$lat,
        ':lng' => (float)$lng,
        ':couleur' => $couleur,
    ]);
    $id = (int)$pdo->lastInsertId();

    echo json_encode([
        'success' => true,
        'site' => [
            'id' => $id,
            'nom' => $nom,
            'latitude' => (float)$lat,
            'longitude' => (float)$lng,
            'couleur' => $couleur,
            'nb_agents' => 0,
        ],
    ]);
} catch (Throwable $e) {
    if ((int)$e->getCode() === 23000) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Un site portant ce nom existe déjà.']);
        exit;
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
