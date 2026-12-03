<?php

namespace ANPN\Controllers;

use Closure;
use ANPN\Models\AffectationModel;
use Throwable;

final class AffectationApiController
{
    private const SITE_TRANSLATIONS = [
        'libreville hq' => 'Siège de l’ANPN - Libreville',
        'akanda np' => 'Parc National d’Akanda',
        'pongara np' => 'Parc National de Pongara',
        'monts de cristal np' => 'Parc National des Monts de Cristal',
        'ivindo np' => 'Parc National de l’Ivindo',
        'minkébé np' => 'Parc National de Minkébé',
        'mwagna np' => 'Parc National de Mwagna',
        'lopé np' => 'Parc National de la Lopé',
        'waka np' => 'Parc National de Waka',
        'birougou np' => 'Parc National de Birougou',
        'moukalaba-doudou np' => 'Parc National de Moukalaba-Doudou',
        'loango np' => 'Parc National de Loango',
        'mayumba np' => 'Parc National de Mayumba',
        'plateaux batéké np' => 'Parc National des Plateaux Batéké',
    ];

    public function __construct(private Closure $modelFactory)
    {
    }

    public function create(array $post, string $method): string
    {
        if ($method !== 'POST') {
            return $this->respond(['success' => false, 'error' => 'Méthode non autorisée'], 405);
        }

        $model = ($this->modelFactory)();
        $name = trim((string)($post['nom'] ?? ''));
        $name = self::SITE_TRANSLATIONS[mb_strtolower($name, 'UTF-8')] ?? $name;
        $latitude = $post['latitude'] ?? '';
        $longitude = $post['longitude'] ?? '';
        $errors = [];
        if ($name === '') {
            $errors[] = 'Le nom du site est obligatoire.';
        }
        if ($latitude === '' || !is_numeric($latitude) || (float)$latitude < -90 || (float)$latitude > 90) {
            $errors[] = 'Latitude invalide.';
        }
        if ($longitude === '' || !is_numeric($longitude) || (float)$longitude < -180 || (float)$longitude > 180) {
            $errors[] = 'Longitude invalide.';
        }
        if ($errors) {
            return $this->respond(['success' => false, 'error' => implode(' ', $errors)], 422);
        }

        try {
            return $this->respond([
                'success' => true,
                'site' => $model->createSite($name, (float)$latitude, (float)$longitude),
            ]);
        } catch (Throwable $error) {
            if ((int)$error->getCode() === 23000) {
                return $this->respond(['success' => false, 'error' => 'Un site portant ce nom existe déjà.'], 422);
            }
            return $this->respond(['success' => false, 'error' => $error->getMessage()], 500);
        }
    }

    public function delete(array $post, string $method): string
    {
        if ($method !== 'POST') {
            return $this->respond(['success' => false, 'error' => 'Méthode non autorisée'], 405);
        }

        $id = (int)($post['id'] ?? 0);
        if ($id <= 0) {
            return $this->respond(['success' => false, 'error' => 'Site non spécifié.'], 422);
        }

        try {
            $model = ($this->modelFactory)();
            $siteName = $model->siteName($id);
            if ($siteName === null) {
                return $this->respond(['success' => false, 'error' => 'Site introuvable.'], 404);
            }
            if ($model->siteUsageCount($id) > 0) {
                return $this->respond([
                    'success' => false,
                    'error' => 'Ce site est utilisé par une ou plusieurs périodes et ne peut pas être supprimé.',
                ], 409);
            }

            $model->deleteSite($id);
            \logAction('affectation.delete', 'affectation', $id, 'Suppression du site : ' . $siteName);
            return $this->respond(['success' => true, 'id' => $id]);
        } catch (Throwable $error) {
            return $this->respond([
                'success' => false,
                'error' => 'Impossible de supprimer le site : ' . $error->getMessage(),
            ], 500);
        }
    }

    public function map(): string
    {
        try {
            $model = ($this->modelFactory)();
            return $this->respond(['success' => true] + $model->mapData());
        } catch (Throwable $error) {
            return $this->respond(['success' => false, 'error' => $error->getMessage()], 500);
        }
    }

    private function respond(array $payload, int $status = 200): string
    {
        http_response_code($status);
        return (string)json_encode($payload);
    }
}
