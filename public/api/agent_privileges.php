<?php
/** Retourne les privilèges calculés pour un agent. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('agents');
$pdo = getPDO();
$idAgent = (int)($_REQUEST['id_agent'] ?? 0);
if (!$idAgent) { http_response_code(400); echo json_encode(['success'=>false,'error'=>'Agent non spécifié']); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    requireWriteAccess();
}
try {
    if (!databaseTableExists($pdo, 'avantages') || !databaseTableExists($pdo, 'agents_avantages')) {
        throw new RuntimeException('Le module des avantages n’est pas installé dans la base de données.');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $all = $pdo->query('SELECT id_avantage, libelle_avantage FROM avantages ORDER BY libelle_avantage')->fetchAll();
        $have = $pdo->prepare('SELECT aa.id_attribution, aa.id_avantage, a.libelle_avantage, aa.date_attribution FROM agents_avantages aa JOIN avantages a ON a.id_avantage=aa.id_avantage WHERE aa.id_agent=? AND aa.date_retrait IS NULL ORDER BY a.libelle_avantage');
        $have->execute([$idAgent]); echo json_encode(['success'=>true,'all'=>$all,'assigned'=>$have->fetchAll()]); exit;
    }
    $action=$_POST['action']??'';
    if ($action === 'create') {
        $label = trim($_POST['libelle_avantage'] ?? '');
        if (!$label) throw new RuntimeException('Le nom du privilège est obligatoire.');
        $existing = $pdo->prepare('SELECT id_avantage FROM avantages WHERE libelle_avantage=?'); $existing->execute([$label]);
        $idAvantage = (int)$existing->fetchColumn();
        if (!$idAvantage) { $pdo->prepare('INSERT INTO avantages (libelle_avantage) VALUES (?)')->execute([$label]); $idAvantage = (int)$pdo->lastInsertId(); }
        $pdo->prepare('INSERT INTO agents_avantages (id_agent,id_avantage,date_attribution) SELECT ?,?,CURDATE() WHERE NOT EXISTS (SELECT 1 FROM agents_avantages WHERE id_agent=? AND id_avantage=? AND date_retrait IS NULL)')->execute([$idAgent,$idAvantage,$idAgent,$idAvantage]);
        echo json_encode(['success'=>true]); exit;
    }
    $idAvantage=(int)($_POST['id_avantage']??0);
    if (!$idAvantage) throw new RuntimeException('Privilège invalide.');
    $name=$pdo->prepare('SELECT libelle_avantage FROM avantages WHERE id_avantage=?'); $name->execute([$idAvantage]); $label=$name->fetchColumn();
    if (!$label) throw new RuntimeException('Privilège introuvable.');
    if ($action==='add') { $check=$pdo->prepare('SELECT id_attribution FROM agents_avantages WHERE id_agent=? AND id_avantage=? AND date_retrait IS NULL'); $check->execute([$idAgent,$idAvantage]); if(!$check->fetchColumn()) $pdo->prepare('INSERT INTO agents_avantages (id_agent,id_avantage,date_attribution) VALUES (?,?,CURDATE())')->execute([$idAgent,$idAvantage]); }
    elseif ($action==='remove') { $pdo->prepare('UPDATE agents_avantages SET date_retrait=CURDATE() WHERE id_agent=? AND id_avantage=? AND date_retrait IS NULL')->execute([$idAgent,$idAvantage]); }
    else throw new RuntimeException('Action invalide.');
    echo json_encode(['success'=>true]);
} catch (Throwable $e) { http_response_code(422); echo json_encode(['success'=>false,'error'=>$e->getMessage()]); }
