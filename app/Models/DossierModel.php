<?php

namespace ANPN\Models;

use PDO;

final class DossierModel
{
    private const STATUS_LOOKUP_QUERY = 'SELECT id_statut FROM statuts_agent WHERE libelle = :libelle LIMIT 1';
    private const AGENT_STATUS_UPDATE_QUERY = 'UPDATE periodes_agent SET id_statut = :id_statut WHERE id_periode = (SELECT id_periode FROM (SELECT id_periode FROM periodes_agent WHERE id_agent = :id_agent AND date_fin IS NULL ORDER BY date_debut DESC, id_periode DESC LIMIT 1) AS current_period)';

    public function __construct(private PDO $pdo)
    {
    }

    private function resolveDossierStatus(PDO $pdo, int $idAgent, array &$agent): void
    {
        $today = date('Y-m-d');
        $stmt = $pdo->prepare("SELECT id_periode FROM periodes_agent WHERE id_agent = :id AND id_type_contrat IS NOT NULL AND date_debut <= :today_start AND (date_fin IS NULL OR date_fin >= :today_end) ORDER BY date_debut DESC, id_periode DESC LIMIT 1");
        $stmt->execute([':id' => $idAgent, ':today_start' => $today, ':today_end' => $today]);
        $activeContractPeriodId = (int)$stmt->fetchColumn() ?: null;
        if ($activeContractPeriodId) {
            $status = 'Actif';
            $stmt = $pdo->prepare(self::STATUS_LOOKUP_QUERY);
            $stmt->execute([':libelle' => $status]);
            $statusId = (int)$stmt->fetchColumn();
            if (!$statusId) {
                $stmt = $pdo->prepare('INSERT INTO statuts_agent (libelle) VALUES (:libelle)
                    ON DUPLICATE KEY UPDATE id_statut = LAST_INSERT_ID(id_statut)');
                $stmt->execute([':libelle' => $status]);
                $statusId = (int)$pdo->lastInsertId();
            }
            if ($statusId) {
                $pdo->prepare('UPDATE periodes_agent SET id_statut = :id_statut WHERE id_periode = :id_periode')
                    ->execute([':id_statut' => $statusId, ':id_periode' => $activeContractPeriodId]);
            }
            $agent['statut'] = $status;
            return;
        }
    
        $stmt = $pdo->prepare("SELECT libelle_statut FROM agents_actuels WHERE id_agent = :id AND date_debut <= :today_start AND (date_fin IS NULL OR date_fin >= :today_end) AND libelle_statut IN ('Congé', 'Conge', 'Permission') ORDER BY date_debut DESC LIMIT 1");
        $stmt->execute([':id' => $idAgent, ':today_start' => $today, ':today_end' => $today]);
        $status = $stmt->fetchColumn();
        if (!$status && \databaseTableExists($pdo, 'formations')) {
            $stmt = $pdo->prepare('SELECT 1 FROM formations WHERE id_agent = :id AND date_debut <= :today_start AND (date_fin IS NULL OR date_fin >= :today_end) LIMIT 1');
            $stmt->execute([':id' => $idAgent, ':today_start' => $today, ':today_end' => $today]);
            $status = $stmt->fetchColumn() ? 'Formation' : null;
        }
        if (!$status) {
            $stmt = $pdo->prepare("SELECT libelle_statut FROM agents_actuels WHERE id_agent = :id AND id_contrat IS NOT NULL AND date_debut <= :today_start AND (date_fin IS NULL OR date_fin >= :today_end) ORDER BY date_debut DESC LIMIT 1");
            $stmt->execute([':id' => $idAgent, ':today_start' => $today, ':today_end' => $today]);
            $status = $stmt->fetchColumn() ?: null;
        }
        if ($status) {
            $agent['statut'] = $status;
            $stmt = $pdo->prepare(self::STATUS_LOOKUP_QUERY);
            $stmt->execute([':libelle' => $status]);
            $statusId = (int)$stmt->fetchColumn();
            if ($statusId) {
                $pdo->prepare(self::AGENT_STATUS_UPDATE_QUERY)->execute([':id_statut' => $statusId, ':id_agent' => $idAgent]);
            }
            return;
        }
        $stmt = $pdo->prepare(self::STATUS_LOOKUP_QUERY);
        $stmt->execute([':libelle' => 'Inactif']);
        $inactiveId = (int)$stmt->fetchColumn();
        if (!$inactiveId) {
            $stmt = $pdo->prepare('INSERT INTO statuts_agent (libelle) VALUES (:libelle)
                ON DUPLICATE KEY UPDATE id_statut = LAST_INSERT_ID(id_statut)');
            $stmt->execute([':libelle' => 'Inactif']);
            $inactiveId = (int)$pdo->lastInsertId();
        }
        if ($inactiveId) {
            $pdo->prepare(self::AGENT_STATUS_UPDATE_QUERY)->execute([':id_statut' => $inactiveId, ':id_agent' => $idAgent]);
        }
        $agent['statut'] = 'Inactif';
    }
    
    // Construit les alertes de dossier à partir des données réellement en vigueur pour l’agent.
    private function buildDossierAlerts(array $agent, array $conges, ?array $contract): array
    {
        $alerts = [];
        if (empty($agent['telephone']) && empty($agent['email'])) {
            $alerts[] = ['ok' => false, 'text' => 'Coordonnées incomplètes (téléphone et email manquants)'];
        }
        if (in_array($agent['statut'], ['Congé', 'Conge', 'Permission'], true)) {
            $alerts[] = ['ok' => false, 'text' => 'Agent actuellement en ' . strtolower($agent['statut'])];
        }
        foreach ($conges as $leave) {
            if (empty($leave['date_fin']) || $leave['date_fin'] >= date('Y-m-d')) {
                $alerts[] = ['ok' => false, 'text' => $leave['type_conge'] . ' en cours'];
            }
        }
        if ($contract && $contract['date_fin'] <= date('Y-m-d', strtotime('+21 days'))) {
            $label = $contract['libelle_type_contrat'] ? ' (' . $contract['libelle_type_contrat'] . ')' : '';
            $alerts[] = ['ok' => false, 'text' => 'Contrat en cours' . $label . ' arrive à terme le ' . date('d/m/Y', strtotime($contract['date_fin']))];
        }
        return $alerts ?: [['ok' => true, 'text' => 'Aucune alerte pour cet agent']];
    }
    
    // Trouve la prochaine formation à venir pour afficher un rappel dans le dossier.
    private function findNextFormation(array $formations): ?array
    {
        foreach ($formations as $formation) {
            if ($formation['date_debut'] >= date('Y-m-d')) {
                return $formation;
            }
        }
        return null;
    }
    
    // Charge les données complètes du dossier d’un agent : identité, contrat courant, service, affectation et alertes associées.
    public function dossierData(int $idAgent, bool $canWrite): ?array
    {
    $pdo = $this->pdo;
    
    $stmt = $pdo->prepare('SELECT a.*,
        a.date_naissance AS date_naiss,
        a.lieu_naissance AS lieu_naiss,
        a.photo_chemin AS photo,
        (SELECT COUNT(*) FROM enfants_agent AS child WHERE child.id_agent = a.id_agent) AS nombre_enfant,
        (SELECT h.id_situation FROM historique_situation_familiale AS h
         WHERE h.id_agent = a.id_agent AND h.date_fin IS NULL
         ORDER BY h.date_debut DESC, h.id_historique DESC LIMIT 1) AS id_situation_familiale,
        (SELECT spouse.nom FROM conjoints_agent AS spouse
         WHERE spouse.id_agent = a.id_agent AND spouse.date_fin_union IS NULL
         ORDER BY spouse.id_conjoint DESC LIMIT 1) AS conjoint_nom,
        (SELECT spouse.prenom FROM conjoints_agent AS spouse
         WHERE spouse.id_agent = a.id_agent AND spouse.date_fin_union IS NULL
         ORDER BY spouse.id_conjoint DESC LIMIT 1) AS conjoint_prenom,
        (SELECT spouse.telephone FROM conjoints_agent AS spouse
         WHERE spouse.id_agent = a.id_agent AND spouse.date_fin_union IS NULL
         ORDER BY spouse.id_conjoint DESC LIMIT 1) AS conjoint_telephone,
        (SELECT spouse.profession FROM conjoints_agent AS spouse
         WHERE spouse.id_agent = a.id_agent AND spouse.date_fin_union IS NULL
         ORDER BY spouse.id_conjoint DESC LIMIT 1) AS conjoint_profession,
        periode_contrat_courant.id_poste AS id_poste_actuel,
        aa.id_structure AS id_service_actuel,
        periode_contrat_courant.id_type_contrat AS id_contrat_actuel,
        periode_contrat_courant.id_lieu AS id_affectation_actuel,
        poste_contrat_courant.intitule AS poste_actuel,
        lieu_contrat_courant.nom AS affectation_actuelle,
        type_contrat_courant.libelle AS contrat_actuel,
        aa.nom_service AS service_actuel,
        aa.id_statut AS id_statut_actuel,
        periode_contrat_courant.date_debut AS date_debut_contrat,
        periode_contrat_courant.date_fin AS date_fin_contrat,
        s_statut.libelle AS statut,
        (SELECT sf.libelle FROM historique_situation_familiale AS h
         INNER JOIN situations_familiales AS sf ON sf.id_situation = h.id_situation
         WHERE h.id_agent = a.id_agent AND h.date_fin IS NULL
         ORDER BY h.date_debut DESC, h.id_historique DESC LIMIT 1) AS situation_familiale
        FROM agents a
        LEFT JOIN agents_actuels aa ON aa.id_agent = a.id_agent
        LEFT JOIN periodes_agent AS periode_contrat_courant
          ON periode_contrat_courant.id_periode = (
              SELECT periode_active.id_periode
              FROM periodes_agent AS periode_active
              WHERE periode_active.id_agent = a.id_agent
                AND periode_active.id_type_contrat IS NOT NULL
                AND periode_active.date_debut <= CURDATE()
                AND (periode_active.date_fin IS NULL OR periode_active.date_fin >= CURDATE())
              ORDER BY periode_active.date_debut DESC, periode_active.id_periode DESC
              LIMIT 1
          )
        LEFT JOIN types_contrat AS type_contrat_courant
          ON type_contrat_courant.id_type_contrat = periode_contrat_courant.id_type_contrat
        LEFT JOIN postes AS poste_contrat_courant
          ON poste_contrat_courant.id_poste = periode_contrat_courant.id_poste
        LEFT JOIN lieux_affectation AS lieu_contrat_courant
          ON lieu_contrat_courant.id_lieu = periode_contrat_courant.id_lieu
        LEFT JOIN statuts_agent s_statut ON s_statut.id_statut = aa.id_statut
        WHERE a.id_agent = :id');
    $stmt->execute([':id' => $idAgent]);
    $agent = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$agent) {
        return null;
    }
    
    $agent['id_poste_actuel'] = (int)($agent['id_poste_actuel'] ?? 0);
    $agent['id_service_actuel'] = (int)($agent['id_service_actuel'] ?? 0);
    $agent['id_contrat_actuel'] = (int)($agent['id_contrat_actuel'] ?? 0);
    $agent['id_affectation_actuel'] = (int)($agent['id_affectation_actuel'] ?? 0);
    $agent['service_actuel'] = $agent['service_actuel'] ?? null;
    $agent['date_debut_contrat'] = $agent['date_debut_contrat'] ?? '';
    $agent['date_fin_contrat'] = $agent['date_fin_contrat'] ?? '';
    
    $this->resolveDossierStatus($pdo, $idAgent, $agent);
    
    $contractDueStmt = $pdo->prepare(
        'SELECT aa.date_debut, aa.date_fin, aa.libelle_type_contrat
         FROM agents_actuels aa
         WHERE aa.id_agent = :id
           AND aa.date_fin IS NOT NULL
           AND aa.date_fin >= CURDATE()
           AND aa.date_debut <= CURDATE()
         ORDER BY aa.date_fin ASC
         LIMIT 1'
    );
    $contractDueStmt->execute([':id' => $idAgent]);
    $contractQuiExpire = $contractDueStmt->fetch(PDO::FETCH_ASSOC);
    
    $matricule = 'ANPN' . str_pad($agent['id_agent'], 3, '0', STR_PAD_LEFT);
    $nomComplet = strtoupper($agent['nom']) . ' ' . $agent['prenom'];
    $canWriteDossier = $canWrite;
    
    // formations
    $formations = [];
    if (\databaseTableExists($pdo, 'formations')) {
        $stmtF = $pdo->prepare('SELECT id_formation, intitule, organisme, date_debut, date_fin FROM formations WHERE id_agent = :id ORDER BY date_debut DESC');
        $stmtF->execute([':id' => $idAgent]);
        $formations = $stmtF->fetchAll();
    }
    
    $services = $pdo->query("SELECT id_structure AS id_service, nom AS nom_service FROM structures WHERE type = 'service' ORDER BY nom")->fetchAll();
    $situations = $pdo->query('SELECT id_situation, libelle AS libelle_situation FROM situations_familiales ORDER BY libelle')->fetchAll();
    
    // Documents de l'agent
    $stmtDocs = $pdo->prepare('SELECT d.id_document AS id_doc, d.nom_doc, d.type_doc, d.ajoute_le AS date_ajout, d.adresse_url AS url, dt.libelle FROM documents_agent d LEFT JOIN types_document dt ON dt.id_type_document = d.id_type_document WHERE d.id_agent = :id ORDER BY d.ajoute_le DESC');
    $stmtDocs->execute([':id' => $idAgent]);
    $documents = $stmtDocs->fetchAll();
    
    // Les congés sont des périodes d'historique et peuvent avoir une date de fin.
    $stmtC = $pdo->prepare("SELECT s.libelle AS type_conge, p.date_debut, p.date_fin
        FROM periodes_agent p
        INNER JOIN statuts_agent s ON s.id_statut = p.id_statut
        WHERE p.id_agent = :id
          AND UPPER(REPLACE(REPLACE(s.libelle, 'É', 'E'), 'é', 'e')) IN ('CONGE', 'PERMISSION')
        ORDER BY p.date_debut DESC, p.id_periode DESC");
    $stmtC->execute([':id' => $idAgent]);
    $conges = $stmtC->fetchAll();
    
    // Alertes calculées dynamiquement à partir des données réellement en base
    $alertes = $this->buildDossierAlerts($agent, $conges, $contractQuiExpire ?: null);
    
    // Prochaine formation (rappel)
    $prochaine = $this->findNextFormation($formations);
        return compact('agent', 'matricule', 'nomComplet', 'canWriteDossier', 'formations', 'services', 'situations', 'documents', 'conges', 'alertes', 'prochaine');
    }
    
    
}
