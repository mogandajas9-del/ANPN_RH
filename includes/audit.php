<?php
/**
 * Journalisation transverse des actions utilisateur et préparation des tables d’audit.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/auth.php';

/**
 * Vérifie l’existence de la table d’audit et la crée si nécessaire.
 *
 * La table centralise les événements métier importants (connexion, création,
 * suppression, export, import, tentative d’accès) pour l’exploitation et le
 * suivi administratif.
 */
function ensureAuditTableExists(PDO $pdo): void
{
    $pdo->query('SELECT id_evenement FROM journal_audit LIMIT 0');
}

function getAuditSessionSummaries(PDO $pdo, ?string $sessionKey = null): array
{
    $sql = "SELECT a.cle_session AS session_key, a.id_utilisateur AS user_id, a.email_utilisateur AS user_email,
                   NULLIF(TRIM(CONCAT_WS(' ', u.prenom, u.nom)), '') AS user_name,
                   COALESCE(MIN(CASE WHEN a.action = 'auth.login' THEN a.cree_le END), MIN(a.cree_le)) AS started_at,
                   MAX(a.cree_le) AS last_activity_at,
                   MAX(CASE WHEN a.action = 'auth.logout' THEN a.cree_le END) AS ended_at,
                   CASE WHEN MAX(CASE WHEN a.action = 'auth.logout' THEN a.cree_le END) IS NULL
                             AND MAX(a.cree_le) >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
                        THEN 1 ELSE 0 END AS is_active,
                   MAX(a.adresse_ip) AS ip_address
            FROM journal_audit a
            LEFT JOIN utilisateurs u ON u.id_utilisateur = a.id_utilisateur
            WHERE a.cle_session IS NOT NULL AND a.cle_session <> ''";
    $params = [];
    if ($sessionKey !== null) {
        $sql .= ' AND a.cle_session = :session_key';
        $params[':session_key'] = $sessionKey;
    }
    $sql .= ' GROUP BY a.cle_session, a.id_utilisateur, a.email_utilisateur, u.prenom, u.nom
              ORDER BY last_activity_at DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getAuditSessionActions(PDO $pdo, string $sessionKey): array
{
    $stmt = $pdo->prepare(
        'SELECT id_evenement AS id, cree_le AS created_at, email_utilisateur AS user_email,
                action, type_cible AS target_type, id_cible AS target_id,
                details, adresse_ip AS ip_address
         FROM journal_audit
         WHERE cle_session = :session_key
           AND action <> :activity_action
         ORDER BY cree_le ASC, id_evenement ASC'
    );
    $stmt->execute([':session_key' => $sessionKey, ':activity_action' => 'auth.activity']);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Enregistre une action utilisateur dans le journal d’audit.
 *
 * Cette méthode est utilisée par les écrans de gestion, les imports, les
 * validations et les changements d’état applicatifs pour produire un historique
 * exploitable en support et en sécurité.
 */
function logAction(string $action, ?string $targetType = null, ?int $targetId = null, ?string $details = null): void
{
    $pdo = getPDO();
    ensureAuditTableExists($pdo);

    $user = currentUser();
    $userId = !empty($user['id']) ? (int)$user['id'] : null;
    $userEmail = !empty($user['email']) ? $user['email'] : null;
    $sessionKey = !empty($_SESSION['user_id']) ? currentSessionKey() : null;
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
    $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

    $stmt = $pdo->prepare(
        'INSERT INTO journal_audit (id_utilisateur, email_utilisateur, cle_session, action, type_cible, id_cible, details, adresse_ip, agent_utilisateur)
         VALUES (:user_id, :user_email, :session_key, :action, :target_type, :target_id, :details, :ip_address, :user_agent)'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':user_email' => $userEmail,
        ':session_key' => $sessionKey,
        ':action' => $action,
        ':target_type' => $targetType,
        ':target_id' => $targetId,
        ':details' => $details === null ? null : json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ':ip_address' => $ipAddress,
        ':user_agent' => $userAgent,
    ]);
}

function logExpiredSessionEnd(): void
{
    $sessionKey = (string)($_SESSION['expired_session_key'] ?? '');
    $userId = (int)($_SESSION['expired_user_id'] ?? 0);
    if (preg_match('/^[a-f0-9]{64}$/', $sessionKey) !== 1 || $userId <= 0) {
        return;
    }

    $pdo = getPDO();
    ensureAuditTableExists($pdo);
    $existing = $pdo->prepare(
        "SELECT 1 FROM journal_audit WHERE cle_session = :session_key AND action = 'auth.logout' LIMIT 1"
    );
    $existing->execute([':session_key' => $sessionKey]);
    if (!$existing->fetchColumn()) {
        $stmt = $pdo->prepare(
            'INSERT INTO journal_audit (id_utilisateur, email_utilisateur, cle_session, action, type_cible, id_cible, details, adresse_ip, agent_utilisateur)
             VALUES (:user_id, :user_email, :session_key, \'auth.logout\', \'user\', :target_id, :details, :ip_address, :user_agent)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':user_email' => (string)($_SESSION['expired_user_email'] ?? ''),
            ':session_key' => $sessionKey,
            ':target_id' => $userId,
            ':details' => json_encode('Déconnexion après expiration par inactivité', JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            ':user_agent' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
        ]);
    }

    unset($_SESSION['expired_session_key'], $_SESSION['expired_user_id'], $_SESSION['expired_user_email']);
}
