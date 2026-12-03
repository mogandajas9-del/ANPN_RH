<?php

namespace ANPN\Controllers;

use ANPN\Core\View;

final class ProfileController
{
    public function index(): string
    {
        return View::render('profil', [
            'profileUser' => \currentUser(),
        ]);
    }
}
