<?php
/** Centralise la configuration et l’envoi des courriels applicatifs. */

require_once __DIR__ . '/../config/database.php';

/**
 * Retourne la configuration SMTP et des adresses de notification de l’application.
 */
function getMailConfig(): array
{
    return [
        'from_email' => getenv('MAIL_FROM_ADDRESS') ?: 'noreply@localhost',
        'from_name' => getenv('MAIL_FROM_NAME') ?: 'ANPN RH',
        'smtp_host' => getenv('SMTP_HOST') ?: '',
        'smtp_port' => getenv('SMTP_PORT') ?: '25',
        'smtp_user' => getenv('SMTP_USER') ?: '',
        'smtp_pass' => getenv('SMTP_PASS') ?: '',
        'smtp_secure' => getenv('SMTP_SECURE') ?: '',
    ];
}

/**
 * Envoie un courriel à l’aide de la configuration PHP locale ou SMTP.
 *
 * Cette fonction centralise l’envoi des notifications de sauvegarde ou des
 * messages génériques relatifs au système RH.
 */
function sendEmail(string $to, string $subject, string $body, array $headers = []): bool
{
    $config = getMailConfig();
    $from = sprintf('%s <%s>', $config['from_name'], $config['from_email']);
    $defaultHeaders = [
        'From' => $from,
        'Reply-To' => $config['from_email'],
        'MIME-Version' => '1.0',
        'Content-Type' => 'text/html; charset=UTF-8',
    ];

    $headers = array_merge($defaultHeaders, $headers);
    $headerLines = [];
    foreach ($headers as $name => $value) {
        $headerLines[] = $name . ': ' . $value;
    }

    return mail($to, $subject, $body, implode("\r\n", $headerLines));
}

/**
 * Envoie une notification de fin de sauvegarde avec le nombre d’enregistrements.
 */
function sendBackupNotification(string $filename, int $rows = 0): bool
{
    $recipient = getenv('BACKUP_NOTIFICATION_EMAIL');
    if (!$recipient) {
        return false;
    }

    $subject = 'Sauvegarde ANPN terminée: ' . basename($filename);
    $body = '<p>La sauvegarde automatisée a été générée avec succès.</p>' .
        '<p>Fichier: ' . htmlspecialchars(basename($filename), ENT_QUOTES, 'UTF-8') . '</p>' .
        '<p>Nombre d’enregistrements: ' . $rows . '</p>' .
        '<p>Date: ' . date('Y-m-d H:i:s') . '</p>';

    return sendEmail($recipient, $subject, $body);
}
