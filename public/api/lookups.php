<?php
/** Fournit les listes de référence utilisées par les formulaires et filtres. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
requireLogin();

$pdo = getPDO();

try {
    $statuts = $pdo->query('SELECT libelle AS libelle_statut FROM statuts_agent ORDER BY libelle')->fetchAll(PDO::FETCH_COLUMN);
    $idAgent = (int)($_GET['id_agent'] ?? 0);
    $allContracts = filter_var($_GET['all_contracts'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $contrats = [];
    
    // Si all_contracts est true, retourner TOUS les contrats
    // Sinon, retourner seulement les contrats liés à l'agent
    if ($allContracts) {
        $contrats = $pdo->query('SELECT id_type_contrat AS id, libelle FROM types_contrat ORDER BY libelle')->fetchAll();
    } else {
        if ($idAgent) {
            $stmt = $pdo->prepare("SELECT DISTINCT c.id_type_contrat AS id, c.libelle AS libelle
                FROM types_contrat c
                JOIN periodes_agent p ON p.id_type_contrat = c.id_type_contrat
                WHERE p.id_agent = :id_agent
                ORDER BY c.libelle");
            $stmt->execute([':id_agent' => $idAgent]);
            $contrats = $stmt->fetchAll();
        }
        if (!$contrats) {
            $contrats = $pdo->query('SELECT id_type_contrat AS id, libelle FROM types_contrat ORDER BY libelle')->fetchAll();
        }
    }
    $out = [];
    if (!hasSpaceViewScope()) {
        $out = [
            'postes'       => $pdo->query('SELECT id_poste AS id, intitule AS libelle, id_structure FROM postes ORDER BY intitule')->fetchAll(),
            'directions'   => $pdo->query("SELECT id_structure AS id, nom AS libelle, type AS type_structure
                FROM structures
                WHERE type IN ('direction', 'cellule', 'parc', 'agence')
                ORDER BY type, nom")->fetchAll(),
            'services'     => $pdo->query("SELECT id_structure AS id, parent_id AS id_direction, nom AS libelle FROM structures WHERE type = 'service' ORDER BY nom")->fetchAll(),
            'utilisateurs' => $pdo->query('SELECT id_utilisateur AS id, nom, prenom, email FROM utilisateurs ORDER BY nom, prenom')->fetchAll(),
            'affectations' => $pdo->query('SELECT id_lieu AS id, nom AS libelle FROM lieux_affectation ORDER BY nom')->fetchAll(),
            'contrats'       => $contrats,
            'situations'     => $pdo->query('SELECT id_situation AS id, libelle FROM situations_familiales ORDER BY libelle')->fetchAll(),
            'document_types' => $pdo->query('SELECT id_type_document AS id, libelle FROM types_document ORDER BY libelle')->fetchAll(),
            'statuts'        => $statuts,
        ];
    } else {
        if (canAccessSpace('agents')) {
            $out['postes'] = $pdo->query('SELECT id_poste AS id, intitule AS libelle, id_structure FROM postes ORDER BY intitule')->fetchAll();
            $out['affectations'] = $pdo->query('SELECT id_lieu AS id, nom AS libelle FROM lieux_affectation ORDER BY nom')->fetchAll();
            $out['contrats'] = $contrats;
            $out['situations'] = $pdo->query('SELECT id_situation AS id, libelle FROM situations_familiales ORDER BY libelle')->fetchAll();
            $out['statuts'] = $statuts;
        }
        if (canAccessSpace('dashboard')) {
            $out['contrats'] = $contrats;
            $out['statuts'] = $statuts;
        }
        if (canAccessSpace('affectations')) {
            $out['affectations'] = $pdo->query('SELECT id_lieu AS id, nom AS libelle FROM lieux_affectation ORDER BY nom')->fetchAll();
        }
        if (canAccessSpace('structures')) {
            $out['postes'] = $pdo->query('SELECT id_poste AS id, intitule AS libelle, id_structure FROM postes ORDER BY intitule')->fetchAll();
            $out['directions'] = $pdo->query("SELECT id_structure AS id, nom AS libelle, type AS type_structure
                FROM structures
                WHERE type IN ('direction', 'cellule', 'parc', 'agence')
                ORDER BY type, nom")->fetchAll();
            $out['services'] = $pdo->query("SELECT id_structure AS id, parent_id AS id_direction, nom AS libelle FROM structures WHERE type = 'service' ORDER BY nom")->fetchAll();
        }
        if (canAccessSpace('documents')) {
            $out['document_types'] = $pdo->query('SELECT id_type_document AS id, libelle FROM types_document ORDER BY libelle')->fetchAll();
        }
    }
    echo json_encode(['success' => true] + $out);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
