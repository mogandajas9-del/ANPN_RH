<?php

namespace ANPN\Controllers;

use Closure;
use PDOException;
use Throwable;

final class AgentCreationApiController
{
    private const DATE_PATTERN = '/^\d{4}-\d{2}-\d{2}$/';
    private const DOCUMENT_LABELS = [
        'CV', 'Couverture sociale', 'Dossier médical', 'Demande', "Pièce d'identité", 'Acte de naissance',
    ];

    public function __construct(private Closure $modelFactory)
    {
    }

    public function create(array $post, array $files, string $method): string
    {
        if ($method !== 'POST') {
            return $this->respond(['success' => false, 'error' => 'Méthode non autorisée'], 405);
        }

        $model = ($this->modelFactory)();
        $data = [
            'nom' => trim($post['nom'] ?? ''),
            'prenom' => trim($post['prenom'] ?? ''),
            'date_naiss' => trim($post['date_naiss'] ?? ''),
            'lieu_naiss' => trim($post['lieu_naiss'] ?? ''),
            'sexe' => trim($post['sexe'] ?? ''),
            'nationalite' => trim($post['nationalite'] ?? ''),
            'numero_carte_professionnelle' => trim($post['numero_carte_professionnelle'] ?? ''),
            'nombre_enfant' => trim($post['nombre_enfant'] ?? ''),
            'id_situation_familiale' => (int)($post['id_situation_familiale'] ?? 0) ?: null,
            'conjoint_nom' => trim($post['conjoint_nom'] ?? ''),
            'conjoint_prenom' => trim($post['conjoint_prenom'] ?? ''),
            'conjoint_telephone' => trim($post['conjoint_telephone'] ?? ''),
            'conjoint_profession' => trim($post['conjoint_profession'] ?? ''),
            'telephone' => trim($post['telephone'] ?? ''),
            'email' => trim($post['email'] ?? ''),
            'adresse' => trim($post['adresse'] ?? ''),
            'date_entree' => trim($post['date_entree'] ?? ''),
            'date_debut_contrat' => trim($post['date_debut_contrat'] ?? ''),
            'date_fin_contrat' => trim($post['date_fin_contrat'] ?? ''),
            'id_direction' => (int)($post['id_direction'] ?? 0) ?: null,
            'type_structure' => strtolower(trim((string)($post['type_structure'] ?? 'direction'))),
        ];
        $posteLabel = trim($post['poste_libelle'] ?? '');
        $serviceLabel = trim($post['service_libelle'] ?? '');
        $posteId = $posteLabel !== '' ? $model->resolvePosteId($posteLabel) : null;
        $data['id_poste'] = $posteId ?? ((int)($post['id_poste'] ?? 0) ?: null);
        $data['id_service'] = array_key_exists('id_service', $post)
            ? ((int)$post['id_service'] ?: null)
            : ($serviceLabel !== '' ? $model->resolveServiceId($serviceLabel) : null);
        $data['id_contrat'] = (int)($post['id_contrat'] ?? 0) ?: null;
        $data['id_affectation'] = (int)($post['id_affectation'] ?? 0) ?: null;

        $errors = [];
        if ($data['nom'] === '') {
            $errors[] = 'Le nom est obligatoire.';
        }
        if ($data['prenom'] === '') {
            $errors[] = 'Le prénom est obligatoire.';
        }
        if (!in_array($data['type_structure'], ['direction', 'cellule', 'parc', 'agence'], true)) {
            $errors[] = 'Type de structure invalide.';
        }
        if ($data['sexe'] !== '' && !in_array($data['sexe'], ['M', 'F'], true)) {
            $errors[] = 'Sexe invalide.';
        }
        if ($data['nombre_enfant'] !== '' && !preg_match('/^\d+$/', $data['nombre_enfant'])) {
            $errors[] = 'Le nombre d\'enfants doit être un entier positif ou nul.';
        }
        if ($data['id_situation_familiale'] !== null) {
            $situation = $model->situationLabel($data['id_situation_familiale']);
            $normalized = strtolower(trim(iconv('UTF-8', 'ASCII//TRANSLIT', $situation) ?: $situation));
            if ($normalized !== 'marie' && $normalized !== 'marie(e)') {
                $data['conjoint_nom'] = $data['conjoint_prenom'] = $data['conjoint_telephone'] = $data['conjoint_profession'] = '';
            }
        }
        if ($data['id_direction'] !== null && $data['id_service'] !== null) {
            if ($model->structureType($data['id_direction']) !== $data['type_structure']) {
                $errors[] = 'La structure sélectionnée ne correspond pas au type choisi.';
            }
            if ($model->serviceParentId($data['id_service']) !== $data['id_direction']) {
                $errors[] = 'Le service sélectionné ne correspond pas à la direction choisie.';
            }
        }
        if ($data['id_direction'] !== null && $data['id_service'] === null
            && $model->structureType($data['id_direction']) !== $data['type_structure']) {
            $errors[] = 'La structure sélectionnée ne correspond pas au type choisi.';
        }
        if ($data['id_service'] !== null && $data['id_direction'] === null) {
            $errors[] = 'Sélectionnez une direction avant de choisir un service.';
        }
        if ($data['type_structure'] !== 'direction' && $data['id_service'] !== null) {
            $errors[] = 'Seule une direction peut être rattachée à un service.';
        }
        foreach ([
            'date_entree' => 'Date d\'entrée invalide.',
            'date_debut_contrat' => 'Date de début de contrat invalide.',
            'date_fin_contrat' => 'Date de fin de contrat invalide.',
        ] as $key => $message) {
            if ($data[$key] !== '' && !preg_match(self::DATE_PATTERN, $data[$key])) {
                $errors[] = $message;
            }
        }
        if ($data['date_debut_contrat'] !== '' && $data['date_fin_contrat'] !== ''
            && $data['date_fin_contrat'] < $data['date_debut_contrat']) {
            $errors[] = 'La date de fin de contrat doit être postérieure ou égale à la date de début.';
        }

        $today = date('Y-m-d');
        $contractStart = $data['date_debut_contrat'] ?: ($data['date_entree'] ?: $today);
        $status = ($data['id_contrat'] !== null
            && $contractStart <= $today
            && ($data['date_fin_contrat'] === '' || $data['date_fin_contrat'] >= $today))
            ? 'Actif' : 'Inactif';
        try {
            $data['id_statut'] = $model->resolveStatusId($status);
            if (!$data['id_statut']) {
                $errors[] = 'Le statut automatique est introuvable.';
            }
        } catch (PDOException $error) {
            $errors[] = 'La table de référence statuts est introuvable.';
        }

        [$photoUpload, $documentsUpload] = $this->validateUploads($post, $files, $errors);
        if ($errors) {
            return $this->respond(['success' => false, 'error' => implode(' ', $errors)], 422);
        }

        $data['id_structure'] = $data['id_service'] ?? $data['id_direction'];
        try {
            $agentId = $model->create(
                $data,
                $photoUpload,
                $documentsUpload,
                (int)(\currentUser()['id'] ?? 0) ?: null
            );
            return $this->respond([
                'success' => true,
                'id' => $agentId,
                'matricule' => 'ANPN' . str_pad($agentId, 3, '0', STR_PAD_LEFT),
            ]);
        } catch (Throwable $error) {
            return $this->respond(['success' => false, 'error' => $error->getMessage()], 500);
        }
    }

    private function validateUploads(array $post, array $files, array &$errors): array
    {
        $allowedDocuments = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
        $photoUpload = null;
        if (!empty($files['photo']) && $files['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $files['photo'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errors[] = 'Erreur lors du téléversement de la photo.';
            } elseif ($file['size'] > 3 * 1024 * 1024) {
                $errors[] = 'La photo dépasse la taille maximale autorisée (3 Mo).';
            } else {
                $allowedPhotos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                $mime = mime_content_type($file['tmp_name']);
                if (!isset($allowedPhotos[$mime])) {
                    $errors[] = 'Format de photo non supporté (JPG, PNG ou WEBP uniquement).';
                } else {
                    $photoUpload = ['tmp_name' => $file['tmp_name'], 'ext' => $allowedPhotos[$mime]];
                }
            }
        }

        $documents = [];
        $types = is_array($post['recruitment_types'] ?? null) ? $post['recruitment_types'] : [];
        $recruitmentFiles = $files['recruitment_files'] ?? null;
        foreach ($types as $index => $label) {
            $label = trim((string)$label);
            if (!in_array($label, self::DOCUMENT_LABELS, true) || isset($documents[$label])) {
                $errors[] = 'Type de document de recrutement invalide ou dupliqué.';
                continue;
            }
            $file = [
                'error' => $recruitmentFiles['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                'size' => $recruitmentFiles['size'][$index] ?? 0,
                'tmp_name' => $recruitmentFiles['tmp_name'][$index] ?? '',
            ];
            if ($file['error'] === UPLOAD_ERR_NO_FILE) {
                $errors[] = "Le fichier du document « $label » est manquant.";
                continue;
            }
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errors[] = "Erreur lors du téléversement du document « $label ».";
                continue;
            }
            if ($file['size'] > 5 * 1024 * 1024) {
                $errors[] = "Le document « $label » dépasse la taille maximale autorisée (5 Mo).";
                continue;
            }
            $mime = mime_content_type($file['tmp_name']);
            if (!isset($allowedDocuments[$mime])) {
                $errors[] = "Format non supporté pour « $label » (PDF, JPG ou PNG uniquement).";
                continue;
            }
            $documents[$label] = [
                'tmp_name' => $file['tmp_name'],
                'size' => $file['size'],
                'mime' => $mime,
                'ext' => $allowedDocuments[$mime],
                'type_doc' => $label,
            ];
        }
        return [$photoUpload, $documents];
    }

    private function respond(array $payload, int $status = 200): string
    {
        http_response_code($status);
        return (string)json_encode($payload);
    }
}
