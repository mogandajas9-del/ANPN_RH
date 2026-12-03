<?php

namespace ANPN\Controllers;

use ANPN\Core\View;
use ANPN\Models\AuditModel;
use Closure;

final class AuditController
{
    public function __construct(private ?Closure $modelFactory = null)
    {
    }

    public function index(): string
    {
        return View::render('audit', ['csrfToken' => \csrfToken()]);
    }

    public function sessionDetails(string $sessionKey): string
    {
        \requireRole('Administrateur');
        $sessionKey = strtolower(trim($sessionKey));
        if (preg_match('/^[a-f0-9]{64}$/', $sessionKey) !== 1) {
            return View::render('session_detail', ['session' => null, 'actions' => []]);
        }
        if ($this->modelFactory === null) {
            throw new \LogicException('Le modèle d’audit n’est pas configuré.');
        }
        $auditModel = ($this->modelFactory)();
        if (!$auditModel instanceof AuditModel) {
            throw new \LogicException('Le modèle d’audit fourni est invalide.');
        }
        return View::render('session_detail', $auditModel->sessionDetails($sessionKey));
    }
}
