<?php

namespace ANPN\Controllers;

use ANPN\Core\View;
use ANPN\Models\SystemModel;
use LogicException;

final class AppController
{
    private const TABS = [
        'dashboard' => ['label' => 'Tableau de bord', 'icon' => 'bi-speedometer2', 'space' => 'dashboard'],
        'agents' => ['label' => 'Agents', 'icon' => 'bi-people-fill', 'space' => 'agents'],
        'affectations' => ['label' => 'Affectations', 'icon' => 'bi-geo-alt', 'space' => 'affectations'],
        'structures' => ['label' => 'Structures organisationnelles', 'icon' => 'bi-diagram-3', 'space' => 'structures'],
        'ged' => ['label' => 'Documents', 'icon' => 'bi-folder2-open', 'space' => 'documents'],
        'parametres' => ['label' => 'Paramètres', 'icon' => 'bi-sliders', 'space' => 'parametres'],
        'audit' => ['label' => 'Journal d\'audit', 'icon' => 'bi-person-badge', 'admin' => true],
        'profil' => ['label' => 'Mon profil', 'icon' => 'bi-person-circle'],
    ];

    public function __construct(private SystemModel $systemModel)
    {
    }

    public function handle(): string
    {
        if (!empty($_GET['session']) && ($_GET['tab'] ?? '') !== 'session') {
            $_GET['tab'] = 'session';
        }

        if (($_GET['fragment'] ?? '') === 'tab') {
            return $this->renderTabFragment();
        }
        if (($_GET['fragment'] ?? '') === 'dossier') {
            return $this->renderDossierFragment();
        }

        $agentId = (int)($_GET['id'] ?? 0);
        $tabs = $this->tabsForRequest($agentId);
        $visibleTabs = $this->visibleTabs($tabs);
        $requestedTab = (string)($_GET['tab'] ?? 'dashboard');
        $activeTab = array_key_exists($requestedTab, $visibleTabs)
            ? $requestedTab
            : (string)array_key_first($visibleTabs);
        $modules = [];
        foreach ($visibleTabs as $key => $tab) {
            $modules[$key] = $this->renderPage($key, $agentId);
        }

        return View::render('app_shell', [
            'activeTab' => $activeTab,
            'visibleTabs' => $visibleTabs,
            'modules' => $modules,
            'syncRevision' => $this->systemModel->syncRevision(),
            'appCssPath' => 'assets/css/app.css',
        ]);
    }

    private function renderTabFragment(): string
    {
        $tabName = (string)($_GET['tab'] ?? '');
        $agentId = (int)($_GET['id'] ?? 0);
        $tabs = $this->tabsForRequest($agentId);
        $visibleTabs = $this->visibleTabs($tabs);

        if ($tabName !== '' && array_key_exists($tabName, $visibleTabs)) {
            return $this->renderPage($tabName, $agentId);
        }

        http_response_code(400);
        return 'Onglet invalide.';
    }

    private function renderDossierFragment(): string
    {
        $agentId = (int)($_GET['id'] ?? 0);
        if ($agentId > 0 && \canAccessSpace('agents')) {
            return $this->renderPage('dossier', $agentId);
        }
        if ($agentId > 0) {
            http_response_code(403);
            return 'Accès refusé.';
        }

        http_response_code(400);
        return 'Agent invalide.';
    }

    private function tabsForRequest(int $agentId): array
    {
        $tabs = self::TABS;
        if (!empty($_GET['session'])) {
            $tabs['session'] = ['label' => 'Détails de la session', 'icon' => 'bi-clock-history', 'admin' => true];
        }
        if ($agentId > 0) {
            $tabs['dossier'] = ['label' => 'Dossier agent', 'icon' => 'bi-person-vcard', 'space' => 'agents'];
        }
        return $tabs;
    }

    private function visibleTabs(array $tabs): array
    {
        return array_filter($tabs, static function (array $tab): bool {
            if (!empty($tab['admin']) && !\isAdmin()) {
                return false;
            }
            if (!empty($tab['space']) && !\canAccessSpace($tab['space'])) {
                return false;
            }
            return true;
        });
    }

    private function renderPage(string $name, int $agentId = 0): string
    {
        switch ($name) {
            case 'dashboard':
                return (new DashboardController(
                    new \ANPN\Models\DashboardModel(\getPDO())
                ))->index($_GET);
            case 'agents':
                return (new AgentsController())->index();
            case 'affectations':
                return (new AffectationsController())->index();
            case 'structures':
                return (new StructuresController(
                    new \ANPN\Models\StructureModel(\getPDO())
                ))->index();
            case 'ged':
                return (new GedController())->index();
            case 'parametres':
                return (new SettingsController(
                    new \ANPN\Models\SettingsModel(\getPDO())
                ))->index();
            case 'audit':
                return (new AuditController())->index();
            case 'profil':
                return (new ProfileController())->index();
            case 'session':
                return (new AuditController(
                    static function (): \ANPN\Models\AuditModel {
                        return new \ANPN\Models\AuditModel(\getPDO());
                    }
                ))->sessionDetails((string)($_GET['session'] ?? ''));
            case 'dossier':
                return (new DossierController(
                    new \ANPN\Models\DossierModel(\getPDO())
                ))->show($agentId);
            default:
                throw new LogicException('Onglet MVC inconnu : ' . $name);
        }
    }
}
