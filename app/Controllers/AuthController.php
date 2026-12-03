<?php

namespace ANPN\Controllers;

use ANPN\Core\View;
use Closure;
use Throwable;

final class AuthController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function login(string $method, array $post, array $query): string
    {
        if (!empty($_SESSION['user_id'])) {
            header('Location: app?tab=dashboard');
            return '';
        }

        if (!empty($_SESSION['expired_session_key'])) {
            try {
                \logExpiredSessionEnd();
            } catch (Throwable $error) {
                error_log('ANPN expired-session audit unavailable: ' . $error->getMessage());
            }
        }

        $errorMessage = '';
        $sessionExpired = !empty($_SESSION['session_expired']) || (($query['session_expired'] ?? '') === '1');
        if (!empty($_SESSION['session_expired'])) {
            unset($_SESSION['session_expired']);
        }

        if ($method === 'POST') {
            $token = trim((string)($post['_csrf'] ?? ''));
            if (!\verifyCsrfToken($token)) {
                $errorMessage = 'Jeton de sécurité invalide. Veuillez réactualiser la page et réessayer.';
            } else {
                $email = trim((string)($post['email'] ?? ''));
                $password = (string)($post['password'] ?? '');
                $lockUntil = (int)($_SESSION['login_lock_until'] ?? 0);

                if ($lockUntil > time()) {
                    $errorMessage = 'Trop de tentatives de connexion. Veuillez réessayer plus tard.';
                } elseif ($email === '' || $password === '') {
                    $errorMessage = 'Veuillez saisir votre adresse e-mail et votre mot de passe.';
                } else {
                    try {
                        $model = ($this->modelFactory)();
                        $user = $model->findActiveUser($email);
                        if ($user && \isPasswordValid((string)$user['mot_de_passe'], $password)) {
                            $this->startSession($user, 'Connexion réussie');
                            header('Location: app?tab=dashboard');
                            return '';
                        }

                        if (function_exists('isLdapEnabled') && \isLdapEnabled()
                            && function_exists('authenticateLdapUser')
                            && \authenticateLdapUser($email, $password)) {
                            if (!$user) {
                                $user = $model->createLdapUser($email);
                                $this->startSession($user, 'Connexion LDAP réussie et utilisateur créé');
                            } else {
                                $this->startSession($user, 'Connexion LDAP réussie');
                            }
                            header('Location: app?tab=dashboard');
                            return '';
                        }

                        $failCount = (int)($_SESSION['login_fail_count'] ?? 0) + 1;
                        $_SESSION['login_fail_count'] = $failCount;
                        if ($failCount >= 5) {
                            $_SESSION['login_lock_until'] = time() + 300;
                            $errorMessage = 'Trop de tentatives de connexion. Veuillez patienter 5 minutes avant de réessayer.';
                        } else {
                            $errorMessage = 'Identifiants invalides.';
                        }
                    } catch (Throwable $error) {
                        $errorMessage = 'Impossible de se connecter pour le moment.';
                    }
                }
            }
        }

        return View::render('auth/login', [
            'error' => $errorMessage,
            'sessionExpired' => $sessionExpired,
            'emailValue' => (string)($post['email'] ?? ''),
            'csrfToken' => \csrfToken(),
        ]);
    }

    private function startSession(array $user, string $auditMessage): void
    {
        unset($_SESSION['login_fail_count'], $_SESSION['login_lock_until']);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['user_name'] = trim(($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? ''));
        $_SESSION['user_email'] = $user['email'];
        \registerUserSession();

        try {
            \logAction('auth.login', 'user', (int)$user['id'], $auditMessage);
        } catch (Throwable $error) {
            error_log('ANPN login audit unavailable: ' . $error->getMessage());
        }
    }
}
