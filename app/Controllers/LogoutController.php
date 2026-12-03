<?php

namespace ANPN\Controllers;

use Closure;
use Throwable;

final class LogoutController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function logout(array $query, array $session): string
    {
        $sessionExpired = !empty($session['session_expired']) || (($query['reason'] ?? '') === 'timeout');
        try {
            $model = ($this->modelFactory)();
            $model->recordLogout($session);
        } catch (Throwable $error) {
            error_log('ANPN logout audit unavailable: ' . $error->getMessage());
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
        header($sessionExpired ? 'Location: index?session_expired=1' : 'Location: index');
        return '';
    }
}
