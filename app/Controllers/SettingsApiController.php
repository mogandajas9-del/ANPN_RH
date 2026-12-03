<?php

namespace ANPN\Controllers;

use ANPN\Models\SettingsApiException;
use Closure;
use PDOException;
use Throwable;

final class SettingsApiController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function handle(array $request): string
    {
        header('Content-Type: application/json; charset=utf-8');
        if (\hasSpaceViewScope()) {
            return $this->respond([
                'success' => false,
                'error' => 'Accès refusé : lecture seule pour ce profil.',
            ], 403);
        }

        $typeInput = $request['type'] ?? '';
        $type = is_scalar($typeInput) ? strtolower(trim((string)$typeInput)) : '';
        $type = str_replace(['_', '-'], ' ', $type);
        $type = preg_replace('/\s+/', ' ', $type);
        $type = match ($type) {
            'contrat', 'contrats' => 'contrat',
            'poste', 'postes' => 'poste',
            'service', 'services' => 'service',
            'direction', 'directions' => 'direction',
            'document', 'documents', 'type de document', 'types de documents' => 'document',
            'utilisateur', 'utilisateurs', 'user', 'users' => 'utilisateur',
            default => $type,
        };
        $dataTypes = ['contrat', 'poste', 'service', 'direction', 'document'];
        if (in_array($type, $dataTypes, true) && \isReader()) {
            return $this->respond([
                'success' => false,
                'error' => 'Le lecteur ne peut que consulter les données.',
            ], 403);
        }
        if (in_array($type, $dataTypes, true) && !(\isAdmin() || \isRegularUser())) {
            return $this->respond([
                'success' => false,
                'error' => 'Accès refusé pour ce type de données.',
            ], 403);
        }
        if ($type === 'utilisateur' && !\isAdmin()) {
            return $this->respond([
                'success' => false,
                'error' => 'Accès réservé aux administrateurs',
            ], 403);
        }

        $action = $request['action'] ?? '';
        if (!is_scalar($action)) {
            return $this->respond(['success' => false, 'error' => 'Action non valide'], 400);
        }

        try {
            $payload = ($this->modelFactory)()->manage(
                $type,
                (string)$action,
                $request,
                \currentUser()
            );
            return $this->respond($payload);
        } catch (SettingsApiException $error) {
            return $this->respond(['success' => false, 'error' => $error->getMessage()], $error->status);
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) === 1062) {
                return $this->respond(['success' => false, 'error' => 'Ce libellé existe déjà'], 409);
            }
            error_log('ANPN settings API failed: ' . $error->getMessage());
            return $this->respond(['success' => false, 'error' => 'Erreur serveur : ' . $error->getMessage()], 500);
        } catch (Throwable $error) {
            error_log('ANPN settings API failed: ' . $error->getMessage());
            return $this->respond(['success' => false, 'error' => 'Erreur serveur : ' . $error->getMessage()], 500);
        }
    }

    private function respond(array $payload, int $status = 200): string
    {
        http_response_code($status);
        return (string)json_encode($payload);
    }
}
