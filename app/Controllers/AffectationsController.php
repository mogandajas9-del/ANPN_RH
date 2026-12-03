<?php

namespace ANPN\Controllers;

use ANPN\Core\View;

final class AffectationsController
{
    public function index(): string
    {
        return View::render('affectations', [
            'canWriteData' => \canWriteData(),
            'csrfToken' => \csrfToken(),
        ]);
    }
}
