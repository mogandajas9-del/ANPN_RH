<?php
/**
 * Ferme la session applicative, journalise la déconnexion puis revient à la connexion.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit.php';

$sessionExpired = !empty($_SESSION['session_expired']) || (($_GET['reason'] ?? '') === 'timeout');

try {
    if (!empty($_SESSION['expired_session_key'])) {
        logExpiredSessionEnd();
    } else {
        logAction('auth.logout', 'user', !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null, 'Déconnexion');
    }
} catch (Throwable $e) {
    // La déconnexion doit continuer même si l’écriture d’audit échoue.
    error_log('ANPN logout audit unavailable: ' . $e->getMessage());
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();
header($sessionExpired ? 'Location: index?session_expired=1' : 'Location: index');
exit;
