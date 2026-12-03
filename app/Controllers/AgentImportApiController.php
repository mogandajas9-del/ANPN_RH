<?php

namespace ANPN\Controllers;

use Closure;
use Throwable;

final class AgentImportApiController
{
    private const EXPECTED_COLUMNS = [
        'nom', 'prenom', 'email', 'telephone', 'date_naiss', 'sexe', 'date_entree',
        'date_debut_contrat', 'date_fin_contrat', 'poste', 'service', 'contrat',
        'affectation', 'statut',
    ];

    public function __construct(private Closure $modelFactory)
    {
    }

    public function import(array $files, string $method): string
    {
        if ($method !== 'POST') {
            return $this->respond(['success' => false, 'error' => 'Méthode non autorisée'], 405);
        }
        if (empty($files['file']) || $files['file']['error'] !== UPLOAD_ERR_OK) {
            return $this->respond(['success' => false, 'error' => 'Aucun fichier CSV reçu'], 400);
        }

        $csv = file_get_contents($files['file']['tmp_name']);
        if ($csv === false) {
            return $this->respond(['success' => false, 'error' => 'Impossible de lire le fichier CSV'], 500);
        }
        $rows = preg_split('/\r\n|\n|\r/', trim($csv));
        if (!$rows || count($rows) < 2) {
            return $this->respond([
                'success' => false,
                'error' => 'Le fichier CSV doit contenir au moins une ligne d’en-tête et une ligne de données',
            ], 400);
        }

        $headers = array_map('trim', str_getcsv(array_shift($rows), ';'));
        $headerMap = array_change_key_case(array_flip($headers), CASE_LOWER);
        foreach (self::EXPECTED_COLUMNS as $column) {
            if (!isset($headerMap[$column])) {
                return $this->respond([
                    'success' => false,
                    'error' => 'Colonne manquante dans l’en-tête : ' . $column,
                ], 400);
            }
        }

        try {
            $result = ($this->modelFactory)()->import($rows, $headers, $headerMap, self::EXPECTED_COLUMNS);
            return $this->respond(['success' => true, 'created' => $result['created'], 'errors' => $result['errors']]);
        } catch (Throwable $error) {
            return $this->respond(['success' => false, 'error' => 'Import impossible : ' . $error->getMessage()], 500);
        }
    }

    private function respond(array $payload, int $status = 200): string
    {
        http_response_code($status);
        return (string)json_encode($payload);
    }
}
