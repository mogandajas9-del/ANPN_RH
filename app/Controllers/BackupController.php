<?php

namespace ANPN\Controllers;

use Closure;

final class BackupController
{
    public function __construct(private Closure $modelFactory)
    {
    }

    public function download(): void
    {
        $model = ($this->modelFactory)();
        $data = $model->snapshot();
        \logAction('backup.download', 'backup', null, 'Export de la sauvegarde JSON');

        $filename = 'anpn-backup-' . date('Ymd-His') . '.json';
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
}
