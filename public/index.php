<?php
/**
 * Point d’entrée d’authentification : affiche la connexion et redirige les utilisateurs connectés.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/audit.php';

const DASHBOARD_REDIRECT = 'Location: app?tab=dashboard';

/**
 * Journalise l’événement de connexion pour l’audit applicatif.
 */
function logLoginEvent(int $userId, string $message): void
{
    try {
        logAction('auth.login', 'user', $userId, $message);
    } catch (Throwable $e) {
        error_log('ANPN login audit unavailable: ' . $e->getMessage());
    }
}

if (!empty($_SESSION['user_id'])) {
    header(DASHBOARD_REDIRECT);
    exit;
}

if (!empty($_SESSION['expired_session_key'])) {
    try {
        logExpiredSessionEnd();
    } catch (Throwable $e) {
        error_log('ANPN expired-session audit unavailable: ' . $e->getMessage());
    }
}

$error = '';
$sessionExpired = !empty($_SESSION['session_expired']) || (($_GET['session_expired'] ?? '') === '1');
if (!empty($_SESSION['session_expired'])) {
    unset($_SESSION['session_expired']);
}

// Bloc principal de validation du formulaire de connexion.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = trim((string)($_POST['_csrf'] ?? ''));
    if (!verifyCsrfToken($token)) {
        $error = 'Jeton de sécurité invalide. Veuillez réactualiser la page et réessayer.';
    } else {
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $lockUntil = (int)($_SESSION['login_lock_until'] ?? 0);

        if ($lockUntil > time()) {
            $error = 'Trop de tentatives de connexion. Veuillez réessayer plus tard.';
        } elseif ($email === '' || $password === '') {
            $error = 'Veuillez saisir votre adresse e-mail et votre mot de passe.';
        } else {
            try {
                $pdo = getPDO();
                $stmt = $pdo->prepare('SELECT id_utilisateur AS id, nom, prenom, email, mot_de_passe_hash AS mot_de_passe FROM utilisateurs WHERE email = :email AND actif = 1 LIMIT 1');
                $stmt->execute([':email' => $email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($user && isPasswordValid((string)$user['mot_de_passe'], $password)) {
                    // Connexion locale réussie : on crée la session utilisateur et on
                    // enregistre l’événement pour le journal d’audit.
                    unset($_SESSION['login_fail_count'], $_SESSION['login_lock_until']);
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int)$user['id'];
                    $_SESSION['user_name'] = trim(($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? ''));
                    $_SESSION['user_email'] = $user['email'];
                    registerUserSession();
                    logLoginEvent((int)$user['id'], 'Connexion réussie');
                    header(DASHBOARD_REDIRECT);
                    exit;
                }

                if (function_exists('isLdapEnabled') && isLdapEnabled()
                    && function_exists('authenticateLdapUser')
                    && authenticateLdapUser($email, $password)) {
                    if (!$user) {
                        // Première connexion LDAP : l’utilisateur est créé localement
                        // avec un rôle par défaut afin d’intégrer le compte dans le système.
                        $roleStmt = $pdo->prepare('SELECT id_role FROM roles WHERE LOWER(nom) = :role LIMIT 1');
                        $roleStmt->execute([':role' => 'utilisateur']);
                        $roleId = (int)$roleStmt->fetchColumn() ?: null;
                        $parts = preg_split('/[._-]/', explode('@', $email)[0]);
                        $prenom = ucfirst(strtolower($parts[0] ?? 'Utilisateur'));
                        $nom = ucfirst(strtolower($parts[count($parts) - 1] ?? 'ANPN'));
                        if (!$roleId) {
                            throw new RuntimeException('Aucun rôle Utilisateur n’est configuré pour les nouveaux comptes.');
                        }
                        $insert = $pdo->prepare('INSERT INTO utilisateurs (nom, prenom, email, mot_de_passe_hash, id_role) VALUES (:nom, :prenom, :email, :pass, :role_id)');
                        $insert->execute([
                            ':nom' => $nom,
                            ':prenom' => $prenom,
                            ':email' => $email,
                            ':pass' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                            ':role_id' => $roleId,
                        ]);
                        $userId = (int)$pdo->lastInsertId();
                        unset($_SESSION['login_fail_count'], $_SESSION['login_lock_until']);
                        session_regenerate_id(true);
                        $_SESSION['user_id'] = $userId;
                        $_SESSION['user_name'] = trim($prenom . ' ' . $nom);
                        $_SESSION['user_email'] = $email;
                        registerUserSession();
                        logLoginEvent($userId, 'Connexion LDAP réussie et utilisateur créé');
                        header(DASHBOARD_REDIRECT);
                        exit;
                    }

                    unset($_SESSION['login_fail_count'], $_SESSION['login_lock_until']);
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int)$user['id'];
                    $_SESSION['user_name'] = trim(($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? ''));
                    $_SESSION['user_email'] = $user['email'];
                    registerUserSession();
                    logLoginEvent((int)$user['id'], 'Connexion LDAP réussie');
                    header(DASHBOARD_REDIRECT);
                    exit;
                }

                // En cas d’échec, on applique un mécanisme simple de verrouillage.
                $failCount = (int)($_SESSION['login_fail_count'] ?? 0) + 1;
                $_SESSION['login_fail_count'] = $failCount;
                if ($failCount >= 5) {
                    $_SESSION['login_lock_until'] = time() + 300;
                    $error = 'Trop de tentatives de connexion. Veuillez patienter 5 minutes avant de réessayer.';
                } else {
                    $error = 'Identifiants invalides.';
                }
            } catch (Throwable $e) {
                $error = 'Impossible de se connecter pour le moment.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion - ANPN</title>
    <link rel="icon" type="image/png" href="images/anpn.png">
    <link href="bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendor/bootstrap-icons/bootstrap-icons.css">
    <style>
        body { background: linear-gradient(135deg, #174d2b 0%, #3d7f45 100%); min-height: 100vh; display: flex; align-items: center; justify-content: center; font-family: 'Segoe UI', sans-serif; margin: 0; }
        .login-shell { width: min(100%, 1000px); margin: 0 20px; }
        .login-panel { display: flex; align-items: stretch; gap: 30px; }
        .hero-box { flex: 1 1 460px; min-width: 320px; background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.12); border-radius: 32px; padding: 44px 42px; color: #fff; display: flex; flex-direction: column; justify-content: center; }
        .hero-top { display: flex; align-items: center; gap: 14px; margin-bottom: 28px; }
        .hero-logo { width: 52px; height: 52px; border-radius: 50%; background: #fff; padding: 10px; display: inline-flex; align-items: center; justify-content: center; }
        .hero-logo img { width: 100%; height: auto; display: block; }
        .hero-title { font-size: 16px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #fff; }
        .hero-heading { font-size: clamp(2.8rem, 4vw, 4.2rem); line-height: 1.02; font-weight: 800; margin: 0 0 24px; max-width: 12ch; }
        .hero-slogan { font-size: 1.05rem; color: rgba(255,255,255,0.88); line-height: 1.8; max-width: 32rem; }
        .login-card { width: 360px; min-width: 320px; background: #ffffff; border-radius: 32px; box-shadow: 0 24px 60px rgba(0,0,0,0.18); padding: 38px 32px; }
        .login-card h2 { margin: 0 0 28px; font-size: 1.8rem; font-weight: 700; color: #174d2b; text-align: center; }
        .login-logo-field { display: flex; justify-content: center; margin-bottom: 20px; }
        .login-logo-img { width: 80px; height: 80px; object-fit: contain; border-radius: 50%; background: #fff; padding: 10px; box-shadow: 0 14px 36px rgba(0,0,0,0.12); }
        .form-label { font-size: 0.78rem; letter-spacing: 0.08em; text-transform: uppercase; color: #4d5b7a; font-weight: 700; }
        .form-control { background: #f4f8ff; border: 1px solid #dce5f2; border-radius: 16px; padding: 16px 18px; font-size: 0.95rem; }
        .form-control:focus { box-shadow: none; border-color: #78b84a; }
        .btn-primary { background: #28663b; border-color: #28663b; border-radius: 16px; padding: 14px 0; font-weight: 700; letter-spacing: 0.05em; }
        .btn-primary:hover { background: #174d2b; border-color: #174d2b; }
        .alert { border-radius: 14px; }
        .session-expired-backdrop { position: fixed; inset: 0; z-index: 2000; display: flex; align-items: center; justify-content: center; padding: 20px; background: rgba(0,0,0,0.45); }
        .session-expired-modal { width: min(100%, 440px); overflow: hidden; border-radius: 6px; background: #fff; box-shadow: 0 10px 40px rgba(0,0,0,0.2); text-align: left; }
        .session-expired-header { padding: 14px 18px; background: #174d2b; color: #fff; font-size: 15px; font-weight: 600; }
        .session-expired-body { padding: 22px 18px; color: #333; font-size: 14px; line-height: 1.5; }
        .session-expired-footer { display: flex; justify-content: flex-end; padding: 12px 18px; border-top: 1px solid #eee; }
        .session-expired-confirm { min-width: 76px; padding: 8px 16px; border: 0; border-radius: 3px; background: #28663b; color: #fff; cursor: pointer; font-size: 13px; }
        .session-expired-confirm:hover { background: #174d2b; }
        @media (max-width: 900px) {
            .login-panel { flex-direction: column; }
            .hero-box, .login-card { width: 100%; min-width: auto; }
            .login-card { padding: 30px 24px; }
        }
    </style>
</head>
<body>
    <div class="login-shell">
        <div class="login-panel">
            <div class="hero-box">
                <h1 class="hero-heading">ESPACE RH</h1>
            </div>
            <div class="login-card">
                <div class="login-logo-field">
                    <img src="images/anpn.png" alt="Logo ANPN" class="login-logo-img">
                </div>
                <h2>Connexion</h2>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <form method="post" novalidate>
                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <div class="mb-3">
                        <label for="email" class="form-label">Identifiant (email)</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label">Mot de passe</label>
                        <input type="password" class="form-control" id="password" name="password" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Se connecter</button>
                </form>
            </div>
        </div>
    </div>
<?php if ($sessionExpired): ?>
    <div class="session-expired-backdrop">
        <section class="session-expired-modal" role="dialog" aria-modal="true" aria-labelledby="sessionExpiredTitle" aria-describedby="sessionExpiredMessage">
            <div class="session-expired-header" id="sessionExpiredTitle">Session terminée</div>
            <div class="session-expired-body" id="sessionExpiredMessage">Votre session a été fermée après 10 minutes d’inactivité.</div>
            <div class="session-expired-footer">
                <button type="button" class="session-expired-confirm" id="sessionExpiredConfirm" autofocus>OK</button>
            </div>
        </section>
    </div>
    <script>
        document.getElementById('sessionExpiredConfirm').addEventListener('click', () => {
            window.location.replace('index');
        });
    </script>
<?php endif; ?>
</body>
</html>
