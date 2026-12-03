<?php
/** Permet à l’utilisateur connecté de modifier son propre mot de passe. */
require_once __DIR__ . '/../../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée.']);
    exit;
}

$userId = (int)($_SESSION['user_id'] ?? 0);
$currentPassword = (string)($_POST['current_password'] ?? '');
$newPassword = (string)($_POST['new_password'] ?? '');
$passwordConfirmation = (string)($_POST['new_password_confirmation'] ?? '');

if ($userId < 1 || $currentPassword === '' || $newPassword === '' || $passwordConfirmation === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Tous les champs du formulaire sont requis.']);
    exit;
}

if (!hash_equals($newPassword, $passwordConfirmation)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'La confirmation du nouveau mot de passe ne correspond pas.']);
    exit;
}

$passwordLength = function_exists('mb_strlen') ? mb_strlen($newPassword, 'UTF-8') : strlen($newPassword);
if ($passwordLength < 8 || strlen($newPassword) > 72) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Le nouveau mot de passe doit comporter au moins 8 caractères']);
    exit;
}

if (hash_equals($currentPassword, $newPassword)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Le nouveau mot de passe doit être différent du mot de passe actuel.']);
    exit;
}

try {
    $pdo = getPDO();
    $statement = $pdo->prepare(
        'SELECT mot_de_passe_hash
         FROM utilisateurs
         WHERE id_utilisateur = :id AND actif = 1
         LIMIT 1'
    );
    $statement->execute([':id' => $userId]);
    $storedPassword = $statement->fetchColumn();

    if (!is_string($storedPassword) || $storedPassword === '') {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Compte utilisateur introuvable ou inactif.']);
        exit;
    }

    if (!isPasswordValid($storedPassword, $currentPassword)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Le mot de passe actuel est incorrect.']);
        exit;
    }

    $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
    if ($passwordHash === false) {
        error_log('ANPN: échec du hachage du nouveau mot de passe.');
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Impossible de modifier le mot de passe pour le moment.']);
        exit;
    }

    $update = $pdo->prepare(
        'UPDATE utilisateurs
         SET mot_de_passe_hash = :mot_de_passe
         WHERE id_utilisateur = :id AND actif = 1'
    );
    $update->execute([':mot_de_passe' => $passwordHash, ':id' => $userId]);
    if ($update->rowCount() !== 1) {
        http_response_code(409);
        echo json_encode(['success' => false, 'error' => 'Le compte a changé. Rechargez la page et réessayez.']);
        exit;
    }

    session_regenerate_id(true);
    echo json_encode(['success' => true]);
} catch (PDOException $exception) {
    error_log('ANPN profile password update failed: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Une erreur est survenue pendant la modification du mot de passe.']);
}
