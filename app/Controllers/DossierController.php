<?php

namespace ANPN\Controllers;

use ANPN\Core\View;
use ANPN\Models\DossierModel;

final class DossierController
{
    public function __construct(private DossierModel $dossierModel)
    {
    }

    public function show(int $agentId): string
    {
        $data = $this->dossierModel->dossierData($agentId, \canWriteData());
        if ($data === null) {
            header('Location: app?tab=agents');
            return '';
        }

        return View::render('dossier', $data);
    }
}
