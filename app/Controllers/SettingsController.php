<?php

namespace ANPN\Controllers;

use ANPN\Core\View;
use ANPN\Models\SettingsModel;

final class SettingsController
{
    public function __construct(private SettingsModel $settingsModel)
    {
    }

    public function index(): string
    {
        if (!\canAccessSpace('parametres')) {
            http_response_code(403);
            return View::render('errors/access_denied', [
                'pageTitle' => 'PARAMÈTRES',
            ]);
        }

        $canManageUsers = \canManageUsers();
        $isReader = \isReader();
        return View::render('parametres', $this->settingsModel->referenceData($canManageUsers) + [
            'canManageUsers' => $canManageUsers,
            'canWriteData' => \canWriteData(),
            'isReader' => $isReader,
            'isAdmin' => \isAdmin(),
        ]);
    }
}
