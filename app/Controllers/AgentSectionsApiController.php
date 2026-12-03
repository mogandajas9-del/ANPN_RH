<?php

namespace ANPN\Controllers;

use ANPN\Models\AgentSectionsModel;
use Throwable;

final class AgentSectionsApiController
{
    public function __construct(private AgentSectionsModel $model)
    {
    }

    public function handle(array $query): string
    {
        $agentId = (int)($query['id'] ?? 0);
        $group = (string)($query['group'] ?? '');
        $tab = (string)($query['tab'] ?? '');
        if (!$agentId) {
            return $this->respond(['success' => false, 'error' => 'Agent non spécifié'], 400);
        }

        try {
            $data = $this->model->load($agentId, $group, $tab);
            if (($data['equipments_installed'] ?? null) === false) {
                return $this->respond(['success' => true, 'html' => '<div class="text-muted">Le module d’équipement n’est pas installé dans la base de données.</div>']);
            }
            return $this->respond(['success' => true, 'html' => $this->render($group, $tab, $data)]);
        } catch (Throwable $error) {
            return $this->respond(['success' => false, 'error' => $error->getMessage()], 500);
        }
    }

    private function render(string $group, string $tab, array $data): string
    {
        $html = '<div class="text-muted">Aucune donnée disponible pour le moment.</div>';
        $rows = $data['rows'] ?? [];

        if ($group === 'admin' && $tab === 'contrats') {
            if ($rows) {
                $html = '<ul class="history-list">';
                foreach ($rows as $row) {
                    $current = empty($row['date_fin']) || $row['date_fin'] >= date('Y-m-d');
                    $periodLabel = $current
                        ? (empty($row['date_fin']) ? '(en cours)' : '(en cours jusqu’au ' . $this->formatDate($row['date_fin']) . ')')
                        : 'au ' . $this->formatDate($row['date_fin']);
                    $html .= '<li' . ($current ? ' class="history-current"' : '') . '><i class="bi bi-file-earmark-text me-2"></i>'
                        . $this->escape($row['libelle_type_contrat'] ?: 'Contrat non renseigné') . ' — du ' . $this->escape($this->formatDate($row['date_debut']))
                        . ' ' . $this->escape($periodLabel) . $this->actions('periode', $row['id_periode'], ['poste' => $row['libelle_poste'], 'poste_id' => $row['id_poste'], 'contrat' => $row['id_contrat'], 'affectation' => $row['id_affectation'], 'debut' => $row['date_debut'], 'fin' => $row['date_fin']]) . '</li>';
                }
                $html .= '</ul>';
            }
            $html .= $this->addButton('periode', ['all_contracts' => 'true']);
        } elseif ($group === 'admin' && $tab === 'historique') {
            if ($rows) {
                $html = '<ul class="history-list">';
                foreach ($rows as $row) {
                    $current = empty($row['date_fin']) || $row['date_fin'] >= date('Y-m-d');
                    $html .= '<li' . ($current ? ' class="history-current"' : '') . '><i class="bi bi-signpost-split me-2"></i>'
                        . $this->escape($row['libelle_poste']) . ' — ' . $this->escape($row['lieu_affectation'])
                        . ' <br><small>du ' . $this->escape($this->formatDate($row['date_debut'])) . ' ' . ($current ? '(en cours)' : 'au ' . $this->escape($this->formatDate($row['date_fin']))) . '</small>'
                        . $this->actions('periode', $row['id_periode'], ['poste' => $row['libelle_poste'], 'poste_id' => $row['id_poste'], 'contrat' => $row['id_contrat'], 'affectation' => $row['id_affectation'], 'debut' => $row['date_debut'], 'fin' => $row['date_fin']]) . '</li>';
                }
                $html .= '</ul>';
            }
        } elseif ($group === 'structure' && $tab === 'postes') {
            if ($rows) {
                $html = '<ul class="history-list">';
                foreach ($rows as $row) {
                    $current = empty($row['date_fin']) || $row['date_fin'] >= date('Y-m-d');
                    $html .= '<li' . ($current ? ' class="history-current"' : '') . '><i class="bi bi-briefcase me-2"></i>'
                        . $this->escape($row['libelle_poste'])
                        . ' <small>du ' . $this->escape($this->formatDate($row['date_debut'])) . ' ' . ($current ? '(en cours)' : 'au ' . $this->escape($this->formatDate($row['date_fin']))) . '</small>'
                        . $this->actions('periode', $row['id_periode'], ['poste' => $row['libelle_poste'], 'poste_id' => $row['id_poste'], 'contrat' => $row['id_contrat'], 'affectation' => $row['id_affectation'], 'debut' => $row['date_debut'], 'fin' => $row['date_fin']]) . '</li>';
                }
                $html .= '</ul>';
            }
            $html .= $this->addButton('periode');
        } elseif ($group === 'structure' && $tab === 'affectations') {
            if ($rows) {
                $html = '<ul class="history-list">';
                foreach ($rows as $row) {
                    $current = empty($row['date_fin']) || $row['date_fin'] >= date('Y-m-d');
                    $html .= '<li' . ($current ? ' class="history-current"' : '') . '><i class="bi bi-geo-alt me-2"></i>'
                        . $this->escape($row['lieu_affectation'])
                        . ' <small>du ' . $this->escape($this->formatDate($row['date_debut'])) . ' ' . ($current ? '(en cours)' : 'au ' . $this->escape($this->formatDate($row['date_fin']))) . '</small>'
                        . $this->actions('periode', $row['id_periode'], ['poste' => $row['libelle_poste'], 'poste_id' => $row['id_poste'], 'contrat' => $row['id_contrat'], 'affectation' => $row['id_affectation'], 'debut' => $row['date_debut'], 'fin' => $row['date_fin'], 'require_justificatif' => '1']) . '</li>';
                }
                $html .= '</ul>';
            }
            $html .= $this->addButton('periode', ['require_justificatif' => '1']);
        } elseif ($group === 'admin' && $tab === 'diplomes') {
            if ($rows) {
                $html = '<ul class="history-list">';
                foreach ($rows as $row) {
                    $html .= '<li><i class="bi bi-mortarboard me-2"></i>' . $this->escape($row['nom_doc']) . ' <small>(ajouté le ' . $this->escape($this->formatDate($row['date_ajout'])) . ')</small>' . $this->actions('document', $row['id_doc'], ['name' => $row['nom_doc'], 'doc_type' => $row['type_doc']]) . '</li>';
                }
                $html .= '</ul>';
            }
        } elseif ($group === 'admin' && $tab === 'evaluations') {
            if ($rows) {
                $html = '<ul class="history-list">';
                foreach ($rows as $row) {
                    $documentLinks = '';
                    if (!empty($row['url'])) {
                        $documentLinks = '<span class="record-actions">'
                            . '<a class="record-action-button document-view-link" href="' . $this->escape($row['url']) . '" data-document-name="' . $this->escape($row['nom_doc']) . '" title="Visualiser le document" aria-label="Visualiser le document"><i class="bi bi-eye"></i></a>'
                            . '<a class="record-action-button" href="' . $this->escape($row['url']) . '" download="' . $this->escape(basename($row['url'])) . '" title="Télécharger le document" aria-label="Télécharger le document"><i class="bi bi-download"></i></a>'
                            . '</span>';
                    }
                    $html .= '<li><i class="bi bi-clipboard-check me-2"></i>' . $this->escape($row['nom_doc'])
                        . ' <small>(ajouté le ' . $this->escape($this->formatDate($row['date_ajout'])) . ')</small>'
                        . $documentLinks . $this->actions('document', $row['id_doc'], ['name' => $row['nom_doc'], 'doc_type' => $row['type_doc']]) . '</li>';
                }
                $html .= '</ul>';
            } else {
                $html = '<div class="text-muted">Aucun document d’évaluation enregistré pour cet agent.</div>';
            }
        } elseif ($group === 'coord') {
            $agent = $data['agent'] ?? [];
            $map = [
                'adresse' => ['icon' => 'bi-geo-alt', 'label' => 'Adresse', 'val' => $agent['adresse'] ?? null],
                'telephone' => ['icon' => 'bi-telephone', 'label' => 'Téléphone', 'val' => $agent['telephone'] ?? null],
                'email' => ['icon' => 'bi-envelope', 'label' => 'Email', 'val' => $agent['email'] ?? null],
            ];
            if (isset($map[$tab])) {
                $info = $map[$tab];
                $html = ($info['val'] ? '<div class="alert-item ok"><i class="bi ' . $info['icon'] . '"></i> ' . $this->escape($info['val']) : '<div class="text-muted">' . $this->escape($info['label']) . ' non renseigné(e)')
                    . $this->actions('coord', 0, ['field' => $tab, 'value' => $info['val'] ?: '']) . '</div>';
            }
        } elseif ($group === 'equip' && isset($data['category'])) {
            $category = $data['category'];
            if ($rows) {
                $html = '<ul class="history-list">';
                foreach ($rows as $row) {
                    $current = empty($row['date_retrait']);
                    $html .= '<li' . ($current ? ' class="history-current"' : '') . '><i class="bi bi-box me-2"></i>' . $this->escape($row['designation'])
                        . ' <small>(depuis le ' . $this->escape($this->formatDate($row['date_attribution'])) . ($current ? ', en dotation' : ', retiré le ' . $this->escape($this->formatDate($row['date_retrait']))) . ')</small>'
                        . $this->actions('equipement', $row['id_equipement'], ['categorie' => $category, 'designation' => $row['designation'], 'attribution' => $row['date_attribution'], 'retrait' => $row['date_retrait']]) . '</li>';
                }
                $html .= '</ul>';
            }
            $html .= $this->addButton('equipement', ['categorie' => $category]);
        }

        return $html;
    }

    private function escape(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }

    private function formatDate(mixed $value): ?string
    {
        return $value ? date('d/m/Y', strtotime((string)$value)) : null;
    }

    private function actions(string $kind, mixed $id, array $data = []): string
    {
        if (!\canWriteData()) {
            return '';
        }
        $attributes = ' data-kind="' . $this->escape($kind) . '" data-id="' . (int)$id . '"';
        foreach ($data as $key => $value) {
            $attributes .= ' data-' . $this->escape($key) . '="' . $this->escape($value) . '"';
        }
        return '<span class="record-actions"><button type="button" class="record-edit"' . $attributes . ' title="Modifier"><i class="bi bi-pencil"></i></button><button type="button" class="record-delete"' . $attributes . ' title="Supprimer"><i class="bi bi-trash"></i></button></span>';
    }

    private function addButton(string $kind, array $data = []): string
    {
        if (!\canWriteData()) {
            return '';
        }
        $attributes = '';
        foreach ($data as $key => $value) {
            $attributes .= ' data-' . $key . '="' . $this->escape($value) . '"';
        }
        return '<button type="button" class="btn-record-add" data-kind="' . $this->escape($kind) . '"' . $attributes . '><i class="bi bi-plus"></i> Ajouter</button>';
    }

    private function respond(array $payload, int $status = 200): string
    {
        http_response_code($status);
        return (string)json_encode($payload);
    }
}
