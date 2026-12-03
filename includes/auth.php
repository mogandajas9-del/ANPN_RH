<?php
/**
 * Couche d’authentification et de sécurité commune à toutes les pages et API.
 * Elle initialise la session, applique le contrôle d’inactivité, le CSRF et les rôles.
 */
require_once __DIR__ . '/../config/database.php';

const INACTIVITY_TIMEOUT_SECONDS = 600;
const JSON_CONTENT_TYPE = 'Content-Type: application/json; charset=utf-8';

class UploadValidationException extends RuntimeException
{
}

/**
 * Renforce les paramètres de session PHP pour limiter les risques
 * de session fixation, de vol de session et de réutilisation abusive.
 */
function applySessionHardening(): void
{
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $lifetime = 3600;

    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_secure', $secure ? '1' : '0');
        ini_set('session.cookie_samesite', 'Lax');
        ini_set('session.cache_limiter', 'nocache');

        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    enforceInactivityTimeout();

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    if (!empty($_SESSION['user_id']) && (($_SERVER['HTTP_X_ANPN_BACKGROUND'] ?? '') !== '1')) {
        $_SESSION['last_activity_at'] = time();
    }
}

/**
 * Ferme automatiquement la session après une période d’inactivité.
 *
 * Cette logique protège les écrans RH et les API contre les sessions laissées
 * ouvertes sans activité utilisateur sur une longue période.
 */
function enforceInactivityTimeout(): void
{
    if (empty($_SESSION['user_id'])) {
        return;
    }

    $lastActivity = (int)($_SESSION['last_activity_at'] ?? 0);
    if ($lastActivity > 0 && (time() - $lastActivity) >= INACTIVITY_TIMEOUT_SECONDS) {
        $expiredSession = [
            'session_expired' => true,
            'expired_session_key' => currentSessionKey(),
            'expired_user_id' => (int)$_SESSION['user_id'],
            'expired_user_email' => (string)($_SESSION['user_email'] ?? ''),
        ];
        $_SESSION = $expiredSession;
        session_regenerate_id(true);
    }
}

/**
 * Calcule la clé de session hachée à utiliser pour le suivi de sécurité.
 */
function currentSessionKey(): string
{
    return hash('sha256', session_id());
}

/**
 * Initialise le repère d’activité de la session PHP après authentification.
 */
function registerUserSession(): void
{
    $_SESSION['last_activity_at'] = time();
}

applySessionHardening();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && preg_match('#/api/#', $_SERVER['REQUEST_URI'] ?? '') === 1) {
    ensureSecureCsrf();
}

/**
 * Retourne le jeton CSRF actif de la session courante.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf_token'];
}

/**
 * Vérifie un jeton CSRF fourni par formulaire ou header HTTP.
 */
function verifyCsrfToken(?string $token = null): bool
{
    if (empty($_SESSION['csrf_token'])) {
        return false;
    }

    $provided = $token ?? trim((string)($_POST['_csrf'] ?? ''));
    if ($provided === '') {
        $provided = trim((string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    }
    if ($provided === '') {
        return false;
    }

    return hash_equals((string)$_SESSION['csrf_token'], $provided);
}

/**
 * Force la validation du jeton CSRF sur une requête POST.
 *
 * En cas d’échec, la requête est arrêtée immédiatement pour empêcher les
 * falsifications de requêtes intersite.
 */
function requireCsrfToken(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    $token = trim((string)($_POST['_csrf'] ?? ''));
    if ($token === '') {
        $token = trim((string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    }

    if (!verifyCsrfToken($token)) {
        http_response_code(419);
        header(JSON_CONTENT_TYPE);
        echo json_encode(['success' => false, 'error' => 'Jeton CSRF invalide ou manquant.']);
        exit;
    }
}

/**
 * Vérifie la présence et la validité du CSRF de manière sécurisée avant
 * tout traitement de requête POST API.
 */
function ensureSecureCsrf(): void
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        requireCsrfToken();
    }
}

/**
 * Valide un fichier uploadé avant stockage ou traitement dans le système.
 *
 * Les types acceptés, la taille maximale et le nom final sont contrôlés avant
 * que le fichier ne soit déplacé dans le dossier de l’agent.
 */
function validateUploadedFile(array $file, array $allowedTypes, int $maxBytes = 0): array
{
    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new UploadValidationException('Fichier invalide ou non téléversé.');
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new UploadValidationException('Erreur lors du téléversement du fichier.');
    }

    if ($maxBytes > 0 && (int)($file['size'] ?? 0) > $maxBytes) {
        throw new UploadValidationException('Le fichier dépasse la taille maximale autorisée.');
    }

    $mime = mime_content_type($file['tmp_name']);
    if (!isset($allowedTypes[$mime])) {
        throw new UploadValidationException('Type de fichier non autorisé.');
    }

    $ext = $allowedTypes[$mime];
    $safeName = bin2hex(random_bytes(12)) . '.' . $ext;

    return ['mime' => $mime, 'ext' => $ext, 'safe_name' => $safeName, 'tmp_name' => $file['tmp_name']];
}

/**
 * Détermine si la requête est une API ou un appel AJAX classique.
 */
function isApiRequest(): bool
{
    $requestedWith = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    return $requestedWith === 'xmlhttprequest' || strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false;
}

/**
 * Redirige vers la page d’authentification quand la session est absente.
 */
function redirectToLogin(): void
{
    header('Location: index');
    exit;
}

/**
 * Interdit l’accès à une page ou une API si l’utilisateur n’est pas connecté.
 */
function requireLogin(): void
{
    if (!empty($_SESSION['user_id'])) {
        return;
    }

    if (isApiRequest()) {
        http_response_code(401);
        header(JSON_CONTENT_TYPE);
        echo json_encode(['success' => false, 'error' => 'Authentification requise.']);
        exit;
    }

    redirectToLogin();
}

/**
 * Garantit l’existence des tables RBAC avant lecture des permissions.
 */
function ensureRbacTables(PDO $pdo): void
{
    $pdo->query('SELECT id_permission FROM permissions LIMIT 0');
    $pdo->query('SELECT id_role, id_permission FROM roles_permissions LIMIT 0');

    $defaultPermissions = [
        'spaces.dashboard.view' => 'Consulter le tableau de bord (lecture seule)',
        'spaces.agents.view' => 'Consulter les agents et leurs dossiers (lecture seule)',
        'spaces.affectations.view' => 'Consulter les affectations (lecture seule)',
        'spaces.structures.view' => 'Consulter les structures organisationnelles (lecture seule)',
        'spaces.documents.view' => 'Consulter les documents (lecture seule)',
        'agents.create' => 'Créer des agents',
        'agents.edit' => 'Modifier les agents',
        'agents.delete' => 'Supprimer des agents',
        'contracts.create' => 'Créer des contrats',
        'documents.upload' => 'Téléverser des documents',
        'users.manage' => 'Gérer les utilisateurs',
        'settings.manage' => 'Gérer les paramètres',
        'audit.view' => 'Consulter le journal d’audit',
    ];

    foreach ($defaultPermissions as $nom => $description) {
        $pdo->prepare(
            'INSERT INTO permissions (nom_permission, description)
             VALUES (:nom, :description)
             ON DUPLICATE KEY UPDATE description = VALUES(description)'
        )->execute([
            ':nom' => $nom,
            ':description' => $description,
        ]);
    }
}

/**
 * Charge l’utilisateur connecté à partir de la base de données et ses
 * permissions associées.
 */
function currentUser(): array
{
    static $user = null;

    if ($user !== null) {
        return $user;
    }

    if (empty($_SESSION['user_id'])) {
        return [];
    }

    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT u.id_utilisateur AS id, u.nom, u.prenom, u.email, u.id_role AS role_id, r.nom AS role_name FROM utilisateurs u LEFT JOIN roles r ON u.id_role = r.id_role WHERE u.id_utilisateur = :id LIMIT 1');
        $stmt->execute([':id' => (int)$_SESSION['user_id']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $user['permissions'] = [];
        if ($user && !empty($user['role_id'])) {
            try {
                ensureRbacTables($pdo);
                $p = $pdo->prepare('SELECT p.nom_permission FROM permissions p INNER JOIN roles_permissions rp ON p.id_permission = rp.id_permission WHERE rp.id_role = :rid');
                $p->execute([':rid' => (int)$user['role_id']]);
                $user['permissions'] = $p->fetchAll(PDO::FETCH_COLUMN) ?: [];
            } catch (PDOException $e) {
                error_log('ANPN role permissions unavailable: ' . $e->getMessage());
            }
        }
    } catch (Throwable $e) {
        error_log('ANPN current user lookup failed: ' . $e->getMessage());
        $user = [];
    }

    return $user;
}

/**
 * Vérifie si l’utilisateur courant possède une permission spécifique.
 */
function hasPermission(string $perm): bool
{
    $user = currentUser();
    if (empty($user)) {
        return false;
    }
    if (isAdmin()) {
        return true;
    }
    if (hasSpaceViewScope() && !str_starts_with($perm, 'spaces.')) {
        return false;
    }
    $perms = $user['permissions'] ?? [];
    return in_array($perm, $perms, true);
}

/**
 * Indique si le rôle courant est limité à des espaces consultables.
 */
function hasSpaceViewScope(): bool
{
    $permissions = currentUser()['permissions'] ?? [];
    foreach ($permissions as $permission) {
        if (preg_match('/^spaces\.[a-z_]+\.view$/D', (string)$permission) === 1) {
            return true;
        }
    }
    return false;
}

/**
 * Vérifie si l’utilisateur peut ouvrir un espace de l’application.
 */
function canAccessSpace(string $space): bool
{
    if (isAdmin()) {
        return true;
    }
    if (hasSpaceViewScope()) {
        return hasPermission('spaces.' . $space . '.view');
    }
    if (isReader()) {
        return in_array($space, ['dashboard', 'agents', 'affectations'], true)
            || ($space === 'documents' && hasPermission('documents.upload'));
    }
    if ($space === 'documents') {
        return hasPermission('documents.upload');
    }
    return true;
}

/**
 * Refuse l’accès aux données d’un espace non attribué au rôle.
 */
function requireSpaceAccess(string $space): void
{
    if (canAccessSpace($space)) {
        return;
    }
    http_response_code(403);
    header(JSON_CONTENT_TYPE);
    echo json_encode(['success' => false, 'error' => 'Accès refusé à cet espace.']);
    exit;
}

/**
 * Refuse une API si aucun des espaces requis n’est attribué au rôle.
 */
function requireAnySpaceAccess(array $spaces): void
{
    foreach ($spaces as $space) {
        if (canAccessSpace((string)$space)) {
            return;
        }
    }
    http_response_code(403);
    header(JSON_CONTENT_TYPE);
    echo json_encode(['success' => false, 'error' => 'Accès refusé à ces données.']);
    exit;
}

/**
 * Bloque une action lorsque l’utilisateur n’a pas la permission demandée.
 */
function requirePermission(string $perm): void
{
    if (isApiRequest()) {
        if (!hasPermission($perm)) {
            http_response_code(403);
            header(JSON_CONTENT_TYPE);
            echo json_encode(['success' => false, 'error' => 'Permission refusée : ' . $perm]);
            exit;
        }
        return;
    }
    if (!hasPermission($perm)) {
        // For pages, redirect to index or show 403
        http_response_code(403);
        echo '<h1>403 - Accès refusé</h1><p>Vous n\'avez pas les permissions requises pour accéder à cette page.</p>';
        exit;
    }
}

/**
 * Vérifie si l’utilisateur a un rôle attendu parmi une liste de rôles.
 */
function requireRole(array|string $roles): void
{
    $user = currentUser();
    if (empty($user)) {
        requireLogin();
    }
    $roleName = strtolower((string)($user['role_name'] ?? ''));
    $need = is_array($roles) ? $roles : [$roles];
    $need = array_map('strtolower', $need);
    if (!in_array($roleName, $need, true) && !isAdmin()) {
        if (isApiRequest()) {
            http_response_code(403);
            header(JSON_CONTENT_TYPE);
            echo json_encode(['success' => false, 'error' => 'Accès refusé (rôle requis)']);
            exit;
        }
        http_response_code(403);
        echo '<h1>403 - Accès refusé</h1><p>Rôle requis pour accéder à cette page.</p>';
        exit;
    }
}

/**
 * Normalise un libellé de rôle en vue de comparaison standardisée.
 */
function normalizeRoleName(string $roleName): string
{
    return strtolower(trim(str_replace(['-', '_'], ' ', preg_replace('/\s+/', ' ', $roleName))));
}

/**
 * Vérifie si l’utilisateur courant a au moins un des rôles fournis.
 */
function hasRole(string ...$roles): bool
{
    $user = currentUser();
    if (empty($user)) {
        return false;
    }

    $currentRole = normalizeRoleName((string)($user['role_name'] ?? ''));
    foreach ($roles as $role) {
        if ($currentRole === normalizeRoleName($role)) {
            return true;
        }
    }

    return false;
}

/**
 * Détermine si le compte est administrateur ou s’il correspond à un rôle
 * d’administration.
 */
function isAdmin(): bool
{
    $user = currentUser();
    if (empty($user)) {
        return false;
    }

    if (!empty($user['role_id']) && (int)$user['role_id'] === 1) {
        return true;
    }

    $roleName = normalizeRoleName((string)($user['role_name'] ?? ''));
    return $roleName === 'administrateur' || $roleName === 'admin';
}

/**
 * Vérifie si l’utilisateur est un compte dédié aux opérations standard.
 */
function isRegularUser(): bool
{
    return hasRole('Utilisateur', 'User', 'utilisateur', 'user');
}

/**
 * Vérifie si le profil est considéré comme lecteur seul.
 */
function isReader(): bool
{
    return hasRole('lecteur', 'reader', 'viewer', 'lecteur');
}

/**
 * Détermine si un profil a le droit de modifier des données métiers.
 */
function canWriteData(): bool
{
    return isAdmin() || (isRegularUser() && !hasSpaceViewScope());
}

/**
 * Détermine si un profil peut gérer les comptes utilisateurs.
 */
function canManageUsers(): bool
{
    return isAdmin();
}

/**
 * Vérifie que l’utilisateur a accès en lecture à une ressource.
 */
function requireReadAccess(): void
{
    if (empty(currentUser())) {
        requireLogin();
    }
}

/**
 * Vérifie que l’utilisateur a le droit d’écrire des données métier.
 */
function requireWriteAccess(): void
{
    if (!canWriteData()) {
        if (isApiRequest()) {
            http_response_code(403);
            header(JSON_CONTENT_TYPE);
            echo json_encode(['success' => false, 'error' => 'Accès refusé : lecture seule pour ce profil.']);
            exit;
        }
        http_response_code(403);
        echo '<h1>403 - Accès refusé</h1><p>Ce profil ne peut pas modifier les données.</p>';
        exit;
    }
}

/**
 * Vérifie que l’utilisateur a la capacité administrative de gérer les comptes.
 */
function requireUserManagementAccess(): void
{
    if (!canManageUsers()) {
        if (isApiRequest()) {
            http_response_code(403);
            header(JSON_CONTENT_TYPE);
            echo json_encode(['success' => false, 'error' => 'Seuls les administrateurs peuvent gérer les utilisateurs.']);
            exit;
        }
        http_response_code(403);
        echo '<h1>403 - Accès refusé</h1><p>Seuls les administrateurs peuvent gérer les utilisateurs.</p>';
        exit;
    }
}

/**
 * Valide un mot de passe stocké par rapport à une saisie soumise.
 */
function isPasswordValid(string $storedPassword, string $submittedPassword): bool
{
    if ($storedPassword === '') {
        return false;
    }

    if (password_verify($submittedPassword, $storedPassword)) {
        return true;
    }

    return hash_equals($storedPassword, $submittedPassword);
}

if (basename($_SERVER['PHP_SELF'] ?? '') !== 'index.php' && basename($_SERVER['PHP_SELF'] ?? '') !== 'logout.php') {
    requireLogin();
}
