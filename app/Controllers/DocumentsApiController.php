<?php

namespace ANPN\Controllers;

use Closure;
use Throwable;

final class DocumentsApiController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function list(array $query): string
    {
        $page = max(1, (int)($query['page'] ?? 1));
        $perPage = min(100, max(10, (int)($query['per_page'] ?? 25)));
        $filters = [
            'agent' => trim((string)($query['agent'] ?? '')),
            'type_id' => trim((string)($query['type_id'] ?? '')),
            'type' => trim((string)($query['type'] ?? '')),
            'q' => trim((string)($query['q'] ?? '')),
        ];

        try {
            $model = ($this->modelFactory)();
            return (string)json_encode(['success' => true] + $model->search($filters, $page, $perPage));
        } catch (Throwable $error) {
            http_response_code(500);
            return (string)json_encode(['success' => false, 'error' => $error->getMessage()]);
        }
    }
}
