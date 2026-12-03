<?php
/** Met à jour le statut courant d’un agent. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('agents');
requireWriteAccess();

// Met à jour le statut courant d’un agent et synchronise le contrat et la période active associée.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
$idAgent = (int)($_POST['id_agent'] ?? 0);
$statut = trim($_POST['statut'] ?? '');
if (!$idAgent || !$statut) { http_response_code(400); echo json_encode(['success'=>false,'error'=>'Informations manquantes.']); exit; }

try {
    $pdo = getPDO();
    $hasContractStmt = $pdo->prepare('SELECT 1 FROM periodes_agent WHERE id_agent = ? AND id_type_contrat IS NOT NULL AND date_debut <= CURDATE() AND (date_fin IS NULL OR date_fin >= CURDATE()) LIMIT 1');
    $hasContractStmt->execute([$idAgent]);
    $hasActiveContract = (bool)$hasContractStmt->fetchColumn();

    $effectiveStatut = $hasActiveContract ? $statut : 'Inactif';
    $find = $pdo->prepare('SELECT id_statut FROM statuts_agent WHERE libelle=?');
    $find->execute([$effectiveStatut]); $idStatut = (int)$find->fetchColumn();
    if (!$idStatut) throw new RuntimeException('Statut invalide.');
    $pdo->beginTransaction();
    $old = $pdo->prepare('SELECT id_agent FROM agents WHERE id_agent=? FOR UPDATE'); $old->execute([$idAgent]);
    if ($old->fetchColumn() === false) throw new RuntimeException('Agent introuvable.');
    $periode = $pdo->prepare('SELECT * FROM periodes_agent WHERE id_agent=? AND date_debut <= CURDATE() AND (date_fin IS NULL OR date_fin >= CURDATE()) ORDER BY date_debut DESC LIMIT 1');
    $periode->execute([$idAgent]); $courante = $periode->fetch();
    if ($courante) {
        if ((int)$courante['id_statut'] !== $idStatut) {
            // Ne pas ouvrir une nouvelle période simplement pour un changement de statut :
            // le contrat reste le même, on met à jour la période courante.
            $pdo->prepare('UPDATE periodes_agent SET id_statut=? WHERE id_periode=?')->execute([$idStatut, $courante['id_periode']]);
        }
    } else {
        $pdo->prepare('INSERT INTO periodes_agent (id_agent,id_statut,date_debut) VALUES (?,?,CURDATE())')->execute([$idAgent,$idStatut]);
    }
    $pdo->commit();
    echo json_encode(['success'=>true]);
} catch (Throwable $e) { if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack(); http_response_code(422); echo json_encode(['success'=>false,'error'=>$e->getMessage()]); }
