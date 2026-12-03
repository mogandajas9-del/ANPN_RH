<?php
/**
 * Configuration centrale de la connexion à la base de données.
 *
 * Ce module centralise les paramètres MySQL utilisés par l’ensemble de
 * l’application. Les valeurs proviennent du fichier .env; les variables
 * d’environnement du serveur restent prioritaires.
 */

/**
 * Point d’entrée unique pour la connexion PDO à la base de données.
 *
 * La connexion est mise en cache par requête pour éviter de multiplier les
 * ouvertures de socket alors que le même schéma est utilisé partout.
 */

function loadDatabaseEnvironment(): void
{
    $envPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
    if (!is_file($envPath)) {
        return;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        throw new RuntimeException('Impossible de lire le fichier .env.');
    }

    foreach ($lines as $lineNumber => $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }

        if (!preg_match('/^(ANPN_DB_HOST|ANPN_DB_NAME|ANPN_DB_USER|ANPN_DB_PASS)\s*=\s*(.*)$/', $line, $matches)) {
            if (preg_match('/^ANPN_DB_(?:HOST|NAME|USER|PASS)\b/', $line)) {
                throw new RuntimeException('Déclaration de base de données invalide dans .env à la ligne ' . ($lineNumber + 1) . '.');
            }
            continue;
        }

        $key = $matches[1];
        if (getenv($key) !== false) {
            continue;
        }

        $parsed = @parse_ini_string($key . '=' . $matches[2], false, INI_SCANNER_RAW);
        if ($parsed === false || !array_key_exists($key, $parsed)) {
            throw new RuntimeException('Valeur invalide pour ' . $key . ' dans .env à la ligne ' . ($lineNumber + 1) . '.');
        }

        $value = (string)$parsed[$key];
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

loadDatabaseEnvironment();

define('DB_HOST', getenv('ANPN_DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('ANPN_DB_NAME') ?: 'gestion_agents');
define('DB_USER', getenv('ANPN_DB_USER') ?: 'root');
define('DB_PASS', getenv('ANPN_DB_PASS') ?: '');

function getPDO(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            // Crée la connexion MySQL avec un encodage UTF-8 adapté au stockage
            // des noms, prénoms, libellés et documents métier dans l’application.
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
            registerSystemRevisionOnApiPost($pdo);
        } catch (PDOException $e) {
            // En cas d’échec, on affiche un message de diagnostic claire pour les
            // appels AJAX ou pour la vue HTML selon le contexte d’exécution.
            http_response_code(500);
            $isAjax = (
                (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
                || strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false
            );
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'Connexion à la base de données impossible : ' . $e->getMessage()]);
            } else {
                echo '<div style="font-family:sans-serif;padding:40px;color:#a94442;background:#f2dede;border:1px solid #ebccd1;margin:20px;border-radius:4px;">
                        <h2>Erreur de connexion à la base de données</h2>
                        <p>' . htmlspecialchars($e->getMessage()) . '</p>
                        <p>Vérifiez les variables de connexion dans <code>.env</code> et importez d’abord <code>database/schema.sql</code> dans <strong>' . DB_NAME . '</strong>.</p>
                      </div>';
            }
            exit;
        }
    }
    return $pdo;
}

function registerSystemRevisionOnApiPost(PDO $pdo): void
{
    static $registered = false;
    $scriptName = strtolower(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''));

    if ($registered || strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || strpos($scriptName, '/api/') === false) {
        return;
    }

    $registered = true;
    register_shutdown_function(static function () use ($pdo): void {
        if (http_response_code() >= 400) {
            return;
        }

        try {
            $statement = $pdo->prepare(
                'UPDATE revision_systeme
                 SET revision = revision + 1
                 WHERE id_revision = 1'
            );
            $statement->execute();
            if ($statement->rowCount() !== 1) {
                error_log('ANPN: la révision de synchronisation n’a pas été mise à jour.');
            }
        } catch (PDOException $e) {
            error_log('ANPN: impossible de mettre à jour la révision de synchronisation : ' . $e->getMessage());
        }
    });
}

function databaseTableExists(PDO $pdo, string $tableName): bool
{
    static $existingTables = [];
    if (!array_key_exists($tableName, $existingTables)) {
        $stmt = $pdo->prepare(
            'SELECT 1 FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = :table_name
               AND table_type = \'BASE TABLE\' LIMIT 1'
        );
        $stmt->execute([':table_name' => $tableName]);
        $existingTables[$tableName] = (bool)$stmt->fetchColumn();
    }
    return $existingTables[$tableName];
}
