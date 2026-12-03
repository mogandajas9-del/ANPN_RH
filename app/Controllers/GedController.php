<?php

namespace ANPN\Controllers;

use ANPN\Core\View;

final class GedController
{
    public function index(): string
    {
        return View::render('ged', ['csrfToken' => \csrfToken()]);
    }
}
