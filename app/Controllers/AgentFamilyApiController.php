<?php

namespace ANPN\Controllers;

use ANPN\Models\AgentFamilyModel;
use Throwable;

final class AgentFamilyApiController
{
    public function __construct(private AgentFamilyModel $model)
    {
    }

    public function handle(array $request, array $post, array $files, string $method): string
    {
        $agentId = (int)($request['id_agent'] ?? 0);
        if (!$agentId) {
            return $this->respond(['success' => false, 'error' => 'Agent non spécifié.'], 400);
        }

        if ($method === 'GET') {
            try {
                return $this->respond(['success' => true] + $this->model->family($agentId));
            } catch (Throwable $error) {
                return $this->respond(['success' => false, 'error' => $error->getMessage()], 500);
            }
        }

        \requireWriteAccess();
        \requirePermission('agents.edit');
        $action = $post['action'] ?? '';
        if ($method !== 'POST' || !in_array($action, ['save_child', 'delete_child', 'save_parent'], true)) {
            return $this->respond(['success' => false, 'error' => 'Requête non autorisée.'], 405);
        }

        try {
            if ($action === 'save_child') {
                return $this->saveChild($agentId, $post, $files);
            }
            if ($action === 'delete_child') {
                $childId = filter_var($post['child_id'] ?? null, FILTER_VALIDATE_INT);
                if ($childId === false || $childId < 1) {
                    throw new \RuntimeException('Enfant invalide.');
                }
                $this->model->deleteChild($agentId, $childId);
                return $this->respond(['success' => true]);
            }
            return $this->saveParent($agentId, $post);
        } catch (Throwable $error) {
            return $this->respond(['success' => false, 'error' => $error->getMessage()], 422);
        }
    }

    private function saveChild(int $agentId, array $post, array $files): string
    {
        $index = filter_var($post['child_index'] ?? null, FILTER_VALIDATE_INT);
        if ($index === false || $index < 0 || $index > $this->model->childCount($agentId)) {
            throw new \RuntimeException('Enfant invalide.');
        }
        $data = [
            'nom' => trim((string)($post['nom'] ?? '')),
            'prenom' => trim((string)($post['prenom'] ?? '')),
            'date' => trim((string)($post['date_naissance'] ?? '')),
            'sexe' => strtoupper(trim((string)($post['sexe'] ?? ''))),
            'lieu' => trim((string)($post['lieu_naissance'] ?? '')),
        ];
        if ($data['nom'] === '' || $data['prenom'] === '' || $data['date'] === '' || $data['lieu'] === '') {
            throw new \RuntimeException('Les quatre informations de l’enfant sont obligatoires.');
        }
        if ($data['sexe'] !== '' && !in_array($data['sexe'], ['M', 'F'], true)) {
            throw new \RuntimeException('Sexe d’enfant invalide.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['date'])) {
            throw new \RuntimeException('Date de naissance d’enfant invalide.');
        }
        $upload = $files['acte_naissance'] ?? null;
        $hasUpload = is_array($upload) && (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$this->model->childExistsAt($agentId, $index) && !$hasUpload) {
            throw new \RuntimeException('L’acte de naissance est obligatoire pour ajouter un enfant.');
        }
        $normalizedUpload = $hasUpload ? $this->model->validateChildUpload($upload) : null;
        return $this->respond(['success' => true] + $this->model->saveChild($agentId, $index, $data, $normalizedUpload));
    }

    private function saveParent(int $agentId, array $post): string
    {
        $type = trim((string)($post['type_parent'] ?? ''));
        $name = trim((string)($post['nom'] ?? ''));
        $firstName = trim((string)($post['prenom'] ?? ''));
        $telephone = trim((string)($post['telephone'] ?? ''));
        if (!in_array($type, ['Père', 'Mère'], true)) {
            throw new \RuntimeException('Parent invalide.');
        }
        if ($name === '' || $firstName === '' || $telephone === '') {
            throw new \RuntimeException('Le nom, le prénom et le téléphone sont obligatoires.');
        }
        $this->model->saveParent($agentId, $type, $name, $firstName, $telephone);
        return $this->respond(['success' => true, 'type_parent' => $type]);
    }

    private function respond(array $payload, int $status = 200): string
    {
        http_response_code($status);
        return (string)json_encode($payload);
    }
}
