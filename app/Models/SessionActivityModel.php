<?php

namespace ANPN\Models;

final class SessionActivityModel
{
    public function record(int $userId): void
    {
        \logAction('auth.activity', 'user', $userId, 'Activité de session');
    }

    public function recordLogout(array $session): void
    {
        if (!empty($session['expired_session_key'])) {
            \logExpiredSessionEnd();
            return;
        }

        \logAction(
            'auth.logout',
            'user',
            !empty($session['user_id']) ? (int)$session['user_id'] : null,
            'Déconnexion'
        );
    }
}
