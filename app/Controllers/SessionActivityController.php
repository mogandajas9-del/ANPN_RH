<?php

namespace ANPN\Controllers;

use ANPN\Models\SessionActivityModel;
use Closure;
use Throwable;

final class SessionActivityController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function update(string $method, array $session): string
    {
        header('Content-Type: application/json; charset=utf-8');
        if ($method !== 'POST') {
            http_response_code(405);
            return (string)json_encode(['success' => false, 'error' => 'Méthode non autorisée.']);
        }

        \requireLogin();
        try {
            $model = ($this->modelFactory)();
            $model->record((int)$session['user_id']);
            return (string)json_encode(['success' => true]);
        } catch (Throwable $error) {
            error_log('ANPN session activity: ' . $error->getMessage());
            http_response_code(500);
            return (string)json_encode([
                'success' => false,
                'error' => 'Impossible d’actualiser la session.',
            ]);
        }
    }
}
