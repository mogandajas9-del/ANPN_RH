<?php

namespace ANPN\Controllers;

use Closure;
use PDOException;
use RuntimeException;

final class SyncRevisionController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function show(): string
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        try {
            $model = ($this->modelFactory)();
            return (string)json_encode([
                'success' => true,
                'revision' => $model->syncRevisionOrFail(),
            ]);
        } catch (PDOException | RuntimeException $error) {
            error_log('ANPN sync_revision: ' . $error->getMessage());
            http_response_code(503);
            return (string)json_encode([
                'success' => false,
                'error' => 'État de synchronisation indisponible.',
            ]);
        }
    }
}
