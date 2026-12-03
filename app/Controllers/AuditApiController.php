<?php

namespace ANPN\Controllers;

use ANPN\Models\AuditModel;
use Closure;
use PDOException;
use Throwable;

final class AuditApiController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function handle(string $method, array $query, array $post): string
    {
        \requireRole('Administrateur');
        header('Content-Type: application/json; charset=utf-8');
        $model = ($this->modelFactory)();
        $model->ensureInstalled();

        if ($method === 'GET' && ($query['view'] ?? '') === 'sessions') {
            try {
                $sessionKey = trim((string)($query['session'] ?? ''));
                if ($sessionKey !== '') {
                    return $this->respond([
                        'success' => true,
                        'session' => $sessionKey,
                        'data' => $model->sessionActions($sessionKey),
                    ]);
                }
                return $this->respond(['success' => true, 'data' => $model->sessionSummaries()]);
            } catch (Throwable $error) {
                return $this->respond(['success' => false, 'error' => $error->getMessage()], 500);
            }
        }

        if ($method === 'POST') {
            $action = trim((string)($post['action'] ?? ''));
            if ($action === 'delete_ended_sessions') {
                return $this->deleteEndedSessions($model, $post['session_keys'] ?? []);
            }
            if ($action === 'clear') {
                try {
                    $model->clearEvents();
                    return $this->respond(['success' => true, 'message' => 'Journal d’audit vidé.']);
                } catch (PDOException $error) {
                    return $this->respond(['success' => false, 'error' => $error->getMessage()], 500);
                }
            }
            if ($action === 'delete') {
                $id = (int)($post['id'] ?? 0);
                if ($id <= 0) {
                    return $this->respond(['success' => false, 'error' => 'Identifiant invalide.'], 400);
                }
                try {
                    return $this->respond(['success' => true, 'deleted' => $model->deleteEvent($id)]);
                } catch (PDOException $error) {
                    return $this->respond(['success' => false, 'error' => $error->getMessage()], 500);
                }
            }
            if ($action === 'delete_selected') {
                $ids = $post['ids'] ?? [];
                if (!is_array($ids)) {
                    $ids = [$ids];
                }
                $ids = array_values(array_filter(
                    array_map('intval', $ids),
                    static fn (int $value): bool => $value > 0
                ));
                if ($ids === []) {
                    return $this->respond(['success' => false, 'error' => 'Aucune ligne sélectionnée.'], 400);
                }
                try {
                    return $this->respond(['success' => true, 'deleted' => $model->deleteEvents($ids)]);
                } catch (PDOException $error) {
                    return $this->respond(['success' => false, 'error' => $error->getMessage()], 500);
                }
            }
            return $this->respond(['success' => false, 'error' => 'Action invalide.'], 400);
        }

        $page = max(1, (int)($query['page'] ?? 1));
        $perPage = min(100, max(10, (int)($query['per_page'] ?? 25)));
        $filters = [
            'action' => trim((string)($query['action'] ?? '')),
            'target_type' => trim((string)($query['target_type'] ?? '')),
            'user_email' => trim((string)($query['user_email'] ?? '')),
            'q' => trim((string)($query['q'] ?? '')),
        ];
        try {
            return $this->respond(['success' => true] + $model->search($filters, $page, $perPage));
        } catch (PDOException $error) {
            return $this->respond(['success' => false, 'error' => $error->getMessage()], 500);
        }
    }

    private function deleteEndedSessions(AuditModel $model, $submittedKeys): string
    {
        if (!is_array($submittedKeys)) {
            return $this->respond(['success' => false, 'error' => 'La sélection des sessions est invalide.'], 400);
        }
        $sessionKeys = [];
        foreach ($submittedKeys as $sessionKey) {
            if (!is_string($sessionKey) && !is_int($sessionKey)) {
                return $this->respond(['success' => false, 'error' => 'Une clé de session est invalide.'], 400);
            }
            $sessionKey = strtolower(trim((string)$sessionKey));
            if (preg_match('/^[a-f0-9]{64}$/', $sessionKey) !== 1) {
                return $this->respond(['success' => false, 'error' => 'Une clé de session est invalide.'], 400);
            }
            $sessionKeys[$sessionKey] = $sessionKey;
        }
        $sessionKeys = array_values($sessionKeys);
        if ($sessionKeys === []) {
            return $this->respond(['success' => false, 'error' => 'Sélectionnez au moins une session terminée.'], 400);
        }
        if (count($sessionKeys) > 1000) {
            return $this->respond(['success' => false, 'error' => 'La sélection est trop importante.'], 400);
        }

        try {
            $deleted = $model->deleteEndedSessions($sessionKeys);
            if ($deleted === 0) {
                return $this->respond([
                    'success' => false,
                    'error' => 'Aucune session terminée n’a été supprimée. Les sessions actives sont conservées.',
                ], 409);
            }
            return $this->respond([
                'success' => true,
                'deleted_events' => $deleted,
                'message' => 'Les sessions terminées sélectionnées ont été supprimées. Les sessions actives sont conservées.',
            ]);
        } catch (PDOException $error) {
            error_log('ANPN audit session deletion failed: ' . $error->getMessage());
            return $this->respond([
                'success' => false,
                'error' => 'Impossible de supprimer les sessions sélectionnées.',
            ], 500);
        }
    }

    private function respond(array $payload, int $status = 200): string
    {
        http_response_code($status);
        return (string)json_encode($payload);
    }
}
