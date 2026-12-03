<?php
/** Retourne le contenu HTML des onglets secondaires du dossier agent. */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSpaceAccess('agents');

$pdo = getPDO();

$idAgent = (int)($_GET['id'] ?? 0);
$group   = $_GET['group'] ?? '';
$tab     = $_GET['tab'] ?? '';

if (!$idAgent) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Agent non spécifié']);
    exit;
}

function esc($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function fdate($v) { return $v ? date('d/m/Y', strtotime($v)) : null; }
function actions($kind, $id, array $data = []) {
    if (!canWriteData()) {
        return '';
    }
    $attrs = ' data-kind="' . esc($kind) . '" data-id="' . (int)$id . '"';
    foreach ($data as $key => $value) $attrs .= ' data-' . esc($key) . '="' . esc($value) . '"';
    return '<span class="record-actions"><button type="button" class="record-edit"' . $attrs . ' title="Modifier"><i class="bi bi-pencil"></i></button><button type="button" class="record-delete"' . $attrs . ' title="Supprimer"><i class="bi bi-trash"></i></button></span>';
}
function addButton($kind, array $data = []) {
    if (!canWriteData()) {
        return '';
    }
    return '<button type="button" class="btn-record-add" data-kind="' . esc($kind) . '"' . implode('', array_map(fn($k,$v) => ' data-'.$k.'="'.esc($v).'"', array_keys($data), $data)) . '><i class="bi bi-plus"></i> Ajouter</button>';
}

try {
    $html = '<div class="text-muted">Aucune donnée disponible pour le moment.</div>';

    if ($group === 'admin' && $tab === 'contrats') {
        $stmt = $pdo->prepare('SELECT per.id_periode, per.id_poste, per.id_type_contrat AS id_contrat, per.id_lieu AS id_affectation, per.date_debut, per.date_fin, c.libelle AS libelle_type_contrat, p.intitule AS libelle_poste
            FROM periodes_agent per
            INNER JOIN types_contrat c ON per.id_type_contrat = c.id_type_contrat
            LEFT JOIN postes p ON per.id_poste = p.id_poste
            WHERE per.id_agent = :id ORDER BY (per.date_fin IS NULL OR per.date_fin >= CURDATE()) DESC, per.date_fin DESC, per.date_debut DESC');
        $stmt->execute([':id' => $idAgent]);
        $rows = $stmt->fetchAll();
        if ($rows) {
            $html = '<ul class="history-list">';
            foreach ($rows as $r) {
                $current = empty($r['date_fin']) || $r['date_fin'] >= date('Y-m-d');
                $periodLabel = $current
                    ? (empty($r['date_fin']) ? '(en cours)' : '(en cours jusqu’au ' . fdate($r['date_fin']) . ')')
                    : 'au ' . fdate($r['date_fin']);
                $html .= '<li' . ($current ? ' class="history-current"' : '') . '><i class="bi bi-file-earmark-text me-2"></i>'
                    . esc($r['libelle_type_contrat'] ?: 'Contrat non renseigné') . ' — du ' . esc(fdate($r['date_debut']))
                    . ' ' . esc($periodLabel) . actions('periode', $r['id_periode'], ['poste'=>$r['libelle_poste'],'poste_id'=>$r['id_poste'],'contrat'=>$r['id_contrat'],'affectation'=>$r['id_affectation'],'debut'=>$r['date_debut'],'fin'=>$r['date_fin']]) . '</li>';
            }
            $html .= '</ul>';
        }
        $html .= addButton('periode', ['all_contracts' => 'true']);
    } elseif ($group === 'admin' && $tab === 'historique') {
        $stmt = $pdo->prepare('SELECT per.id_periode, per.id_poste, per.id_type_contrat AS id_contrat, per.id_lieu AS id_affectation, per.date_debut, per.date_fin, p.intitule AS libelle_poste, aff.nom AS lieu_affectation
            FROM periodes_agent per
            INNER JOIN postes p ON per.id_poste = p.id_poste
            INNER JOIN lieux_affectation aff ON per.id_lieu = aff.id_lieu
            WHERE per.id_agent = :id ORDER BY (per.date_fin IS NULL OR per.date_fin >= CURDATE()) DESC, per.date_fin DESC, per.date_debut DESC');
        $stmt->execute([':id' => $idAgent]);
        $rows = $stmt->fetchAll();
        if ($rows) {
            $html = '<ul class="history-list">';
            foreach ($rows as $r) {
                $current = empty($r['date_fin']) || $r['date_fin'] >= date('Y-m-d');
                $html .= '<li' . ($current ? ' class="history-current"' : '') . '><i class="bi bi-signpost-split me-2"></i>'
                    . esc($r['libelle_poste']) . ' — ' . esc($r['lieu_affectation'])
                    . ' <br><small>du ' . esc(fdate($r['date_debut'])) . ' ' . ($current ? '(en cours)' : 'au ' . esc(fdate($r['date_fin']))) . '</small>' . actions('periode', $r['id_periode'], ['poste'=>$r['libelle_poste'],'poste_id'=>$r['id_poste'],'contrat'=>$r['id_contrat'],'affectation'=>$r['id_affectation'],'debut'=>$r['date_debut'],'fin'=>$r['date_fin']]) . '</li>';
            }
            $html .= '</ul>';
        }
    } elseif ($group === 'structure' && $tab === 'postes') {
        $stmt = $pdo->prepare('SELECT per.id_periode, per.id_poste, per.id_type_contrat AS id_contrat, per.id_lieu AS id_affectation, per.date_debut, per.date_fin, p.intitule AS libelle_poste
            FROM periodes_agent per
            INNER JOIN postes p ON per.id_poste = p.id_poste
            WHERE per.id_agent = :id ORDER BY (per.date_fin IS NULL OR per.date_fin >= CURDATE()) DESC, per.date_fin DESC, per.date_debut DESC');
        $stmt->execute([':id' => $idAgent]);
        $rows = $stmt->fetchAll();
        if ($rows) {
            $html = '<ul class="history-list">';
            foreach ($rows as $r) {
                $current = empty($r['date_fin']) || $r['date_fin'] >= date('Y-m-d');
                $html .= '<li' . ($current ? ' class="history-current"' : '') . '><i class="bi bi-briefcase me-2"></i>'
                    . esc($r['libelle_poste'])
                    . ' <small>du ' . esc(fdate($r['date_debut'])) . ' ' . ($current ? '(en cours)' : 'au ' . esc(fdate($r['date_fin']))) . '</small>'
                    . actions('periode', $r['id_periode'], ['poste'=>$r['libelle_poste'],'poste_id'=>$r['id_poste'],'contrat'=>$r['id_contrat'],'affectation'=>$r['id_affectation'],'debut'=>$r['date_debut'],'fin'=>$r['date_fin']]) . '</li>';
            }
            $html .= '</ul>';
        }
        $html .= addButton('periode');
    } elseif ($group === 'structure' && $tab === 'affectations') {
        $stmt = $pdo->prepare('SELECT per.id_periode, per.id_poste, per.id_type_contrat AS id_contrat, per.id_lieu AS id_affectation, per.date_debut, per.date_fin, aff.nom AS lieu_affectation, p.intitule AS libelle_poste
            FROM periodes_agent per
            INNER JOIN lieux_affectation aff ON per.id_lieu = aff.id_lieu
            LEFT JOIN postes p ON per.id_poste = p.id_poste
            WHERE per.id_agent = :id ORDER BY (per.date_fin IS NULL OR per.date_fin >= CURDATE()) DESC, per.date_fin DESC, per.date_debut DESC');
        $stmt->execute([':id' => $idAgent]);
        $rows = $stmt->fetchAll();
        if ($rows) {
            $html = '<ul class="history-list">';
            foreach ($rows as $r) {
                $current = empty($r['date_fin']) || $r['date_fin'] >= date('Y-m-d');
                $html .= '<li' . ($current ? ' class="history-current"' : '') . '><i class="bi bi-geo-alt me-2"></i>'
                    . esc($r['lieu_affectation'])
                    . ' <small>du ' . esc(fdate($r['date_debut'])) . ' ' . ($current ? '(en cours)' : 'au ' . esc(fdate($r['date_fin']))) . '</small>'
                    . actions('periode', $r['id_periode'], ['poste'=>$r['libelle_poste'],'poste_id'=>$r['id_poste'],'contrat'=>$r['id_contrat'],'affectation'=>$r['id_affectation'],'debut'=>$r['date_debut'],'fin'=>$r['date_fin'],'require_justificatif'=>'1']) . '</li>';
            }
            $html .= '</ul>';
        }
        $html .= addButton('periode', ['require_justificatif' => '1']);
    } elseif ($group === 'admin' && $tab === 'diplomes') {
        $stmt = $pdo->prepare("SELECT id_document AS id_doc, nom_doc, type_doc, ajoute_le AS date_ajout, adresse_url AS url FROM documents_agent WHERE id_agent = :id AND type_doc = 'Diplôme' ORDER BY ajoute_le DESC");
        $stmt->execute([':id' => $idAgent]);
        $rows = $stmt->fetchAll();
        if ($rows) {
            $html = '<ul class="history-list">';
            foreach ($rows as $r) {
                $html .= '<li><i class="bi bi-mortarboard me-2"></i>' . esc($r['nom_doc']) . ' <small>(ajouté le ' . esc(fdate($r['date_ajout'])) . ')</small>' . actions('document',$r['id_doc'],['name'=>$r['nom_doc'],'doc_type'=>$r['type_doc']]) . '</li>';
            }
            $html .= '</ul>';
        }
    } elseif ($group === 'admin' && $tab === 'evaluations') {
        $stmt = $pdo->prepare("SELECT d.id_document AS id_doc, d.nom_doc, d.type_doc, d.ajoute_le AS date_ajout, d.adresse_url AS url
            FROM documents_agent d
            LEFT JOIN types_document dt ON dt.id_type_document = d.id_type_document
            WHERE d.id_agent = :id
              AND LOWER(TRIM(COALESCE(dt.libelle, d.type_doc))) = 'evaluation'
            ORDER BY d.ajoute_le DESC, d.id_document DESC");
        $stmt->execute([':id' => $idAgent]);
        $rows = $stmt->fetchAll();
        if ($rows) {
            $html = '<ul class="history-list">';
            foreach ($rows as $r) {
                $documentLinks = '';
                if (!empty($r['url'])) {
                    $documentLinks = '<span class="record-actions">'
                        . '<a class="record-action-button document-view-link" href="' . esc($r['url']) . '" data-document-name="' . esc($r['nom_doc']) . '" title="Visualiser le document" aria-label="Visualiser le document"><i class="bi bi-eye"></i></a>'
                        . '<a class="record-action-button" href="' . esc($r['url']) . '" download="' . esc(basename($r['url'])) . '" title="Télécharger le document" aria-label="Télécharger le document"><i class="bi bi-download"></i></a>'
                        . '</span>';
                }
                $html .= '<li><i class="bi bi-clipboard-check me-2"></i>' . esc($r['nom_doc'])
                    . ' <small>(ajouté le ' . esc(fdate($r['date_ajout'])) . ')</small>'
                    . $documentLinks . actions('document', $r['id_doc'], ['name' => $r['nom_doc'], 'doc_type' => $r['type_doc']]) . '</li>';
            }
            $html .= '</ul>';
        } else {
            $html = '<div class="text-muted">Aucun document d’évaluation enregistré pour cet agent.</div>';
        }
    } elseif ($group === 'coord') {
        $stmt = $pdo->prepare('SELECT adresse, telephone, email FROM agents WHERE id_agent = :id');
        $stmt->execute([':id' => $idAgent]);
        $a = $stmt->fetch();
        $map = [
            'adresse'  => ['icon' => 'bi-geo-alt', 'label' => 'Adresse', 'val' => $a['adresse'] ?? null],
            'telephone' => ['icon' => 'bi-telephone', 'label' => 'Téléphone', 'val' => $a['telephone'] ?? null],
            'email'    => ['icon' => 'bi-envelope', 'label' => 'Email', 'val' => $a['email'] ?? null],
        ];
        if (isset($map[$tab])) {
            $info = $map[$tab];
            $html = ($info['val'] ? '<div class="alert-item ok"><i class="bi ' . $info['icon'] . '"></i> ' . esc($info['val']) : '<div class="text-muted">' . esc($info['label']) . ' non renseigné(e)') . actions('coord',0,['field'=>$tab,'value'=>$info['val'] ?: '']) . '</div>';
        }
    } elseif ($group === 'equip') {
        $categories = [
            'vehicule' => 'Véhicule',
            'armement' => 'Armement',
            'uniforme' => 'Uniforme',
            'outils'   => 'Outils de travail',
        ];
        if (isset($categories[$tab])) {
            if (!databaseTableExists($pdo, 'equipements')) {
                $html = '<div class="text-muted">Le module d’équipement n’est pas installé dans la base de données.</div>';
                echo json_encode(['success' => true, 'html' => $html]);
                exit;
            }
            $stmt = $pdo->prepare('SELECT id_equipement, designation, date_attribution, date_retrait FROM equipements WHERE id_agent = :id AND categorie = :cat ORDER BY date_attribution DESC');
            $stmt->execute([':id' => $idAgent, ':cat' => $categories[$tab]]);
            $rows = $stmt->fetchAll();
            if ($rows) {
                $html = '<ul class="history-list">';
                foreach ($rows as $r) {
                    $current = empty($r['date_retrait']);
                    $html .= '<li' . ($current ? ' class="history-current"' : '') . '><i class="bi bi-box me-2"></i>' . esc($r['designation'])
                        . ' <small>(depuis le ' . esc(fdate($r['date_attribution'])) . ($current ? ', en dotation' : ', retiré le ' . esc(fdate($r['date_retrait']))) . ')</small>' . actions('equipement',$r['id_equipement'],['categorie'=>$categories[$tab],'designation'=>$r['designation'],'attribution'=>$r['date_attribution'],'retrait'=>$r['date_retrait']]) . '</li>';
                }
                $html .= '</ul>';
            }
            $html .= addButton('equipement',['categorie'=>$categories[$tab]]);
        }
    }

    echo json_encode(['success' => true, 'html' => $html]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
