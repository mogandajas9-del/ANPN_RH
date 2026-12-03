/** Charge à la demande les modules JavaScript nécessaires à la page courante. */
(function () {
    const appVersion = Date.now();
    const moduleMap = [
        {
            name: 'app_shell',
            test: () => document.querySelector('.app-tabs') || document.querySelector('.sidebar-menu'),
            path: './app_shell.js?v=' + appVersion
        },
        {
            name: 'app_dashboard',
            test: () => document.querySelector('[data-panel="dashboard"]'),
            path: './app_dashboard.js?v=' + appVersion
        },
        {
            name: 'gestion_agents',
            test: () => document.getElementById('agentsTableBody') || document.getElementById('searchInput') || document.getElementById('btnAddAgent'),
            path: './gestion_agents.js?v=' + appVersion
        },
        {
            name: 'affectations',
            test: () => document.getElementById('affectMap') || document.getElementById('btnRefreshAffectations') || document.getElementById('affectRecapList'),
            path: './affectations.js?v=' + appVersion
        },
        {
            name: 'structures',
            test: () => document.querySelector('[data-structures-page]'),
            path: './structures.js?v=' + appVersion
        },
        {
            name: 'ged',
            test: () => document.getElementById('documentsTableBody') || document.getElementById('gedPageInput') || document.getElementById('btnRefreshDocs'),
            path: './ged.js?v=' + appVersion
        },
        {
            name: 'parametres',
            test: () => document.getElementById('paramForm') || document.getElementById('userForm') || document.getElementById('btnAddUser'),
            path: './parametres.js?v=' + appVersion
        },
        {
            name: 'profil',
            test: () => document.getElementById('profilePasswordForm'),
            path: './profil.js?v=' + appVersion
        },
        {
            name: 'audit_logs',
            test: () => document.getElementById('activeSessionsBody') || document.getElementById('btnRefreshAudit'),
            path: './audit_logs.js?v=' + appVersion
        },
        {
            name: 'dossier_agent',
            test: () => !document.querySelector('script[src*="dossier_agent.js"]')
                && (document.querySelector('[data-agent-id]') || document.getElementById('editAgentForm') || document.getElementById('recordModal')),
            path: './dossier_agent.js?v=' + appVersion
        }
    ];

    async function bootModules() {
        const modulesToLoad = moduleMap.filter(module => module.test());
        const shellModule = modulesToLoad.find(module => module.name === 'app_shell');

        if (shellModule) {
            try {
                await import(shellModule.path);
            } catch (error) {
                console.error(`ANPN bootstrap: impossible de charger ${shellModule.name}`, error);
            }
        }

        await Promise.all(modulesToLoad
            .filter(module => module !== shellModule)
            .map(async module => {
                try {
                    await import(module.path);
                } catch (error) {
                    console.error(`ANPN bootstrap: impossible de charger ${module.name}`, error);
                }
            }));
        if (window.ANPN && typeof window.ANPN.startLiveSync === 'function') {
            window.ANPN.startLiveSync();
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootModules, { once: true });
    } else {
        bootModules();
    }
})();
