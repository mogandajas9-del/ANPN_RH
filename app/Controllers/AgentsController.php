<?php

namespace ANPN\Controllers;

use ANPN\Core\View;

final class AgentsController
{
    public function index(): string
    {
        return View::render('agents', [
            'canWriteAgents' => \canWriteData(),
            'csrfToken' => \csrfToken(),
        ]);
    }
}
