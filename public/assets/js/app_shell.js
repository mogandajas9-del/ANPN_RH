/** Shell des onglets : navigation sans rechargement et synchronisation des données. */
(function () {
    const tabNav = document.querySelector('.app-tabs');
    const sidebarItems = [...document.querySelectorAll('.sidebar-menu [data-tab]')];
    const panels = [...document.querySelectorAll('.app-panel')];
    const initialTab = document.body.dataset.initialTab;
    let sessionKey = new URLSearchParams(window.location.search).get('session') || '';
    let latestRevision = Number(document.body.dataset.syncRevision || 0);
    let syncStarted = false;
    let syncInFlight = false;
    let nextSyncAttempt = 0;
    let syncFailureLogged = false;
    const tabButtons = () => [...document.querySelectorAll('.app-tab')];

    function currentTab() {
        return document.querySelector('.app-tab.active')?.dataset.tab || initialTab || 'dashboard';
    }

    function panelFor(tab) {
        return document.querySelector('.app-panel[data-panel="' + CSS.escape(tab) + '"]');
    }

    function panelIsBusy(panel) {
        if (document.querySelector('.app-modal-backdrop.open')) return true;
        const focusedElement = document.activeElement;
        return Boolean(focusedElement && panel.contains(focusedElement)
            && focusedElement.matches('input, textarea, select, [contenteditable="true"]'));
    }

    const scrollStorageKey = 'anpn_panel_scroll_positions';
    let savedScrollPositions = {};
    let scrollSaveTimer = null;
    let isRestoringScroll = false;
    try {
        const storedPositions = JSON.parse(sessionStorage.getItem(scrollStorageKey) || '{}');
        if (storedPositions && typeof storedPositions === 'object' && !Array.isArray(storedPositions)) {
            savedScrollPositions = storedPositions;
        }
    } catch (error) {
        console.warn('ANPN: positions de défilement indisponibles', error);
    }

    function pageScrollElement(panel) {
        const nestedScroller = panel.querySelector('.parametres-page-shell, .dashboard-page');
        if (nestedScroller && ['auto', 'scroll'].includes(getComputedStyle(nestedScroller).overflowY)) {
            return nestedScroller;
        }
        return panel;
    }

    function savePanelScroll(panel) {
        if (!panel) return;
        const tab = panel.dataset.panel;
        savedScrollPositions[tab] = pageScrollElement(panel).scrollTop;
        try {
            sessionStorage.setItem(scrollStorageKey, JSON.stringify(savedScrollPositions));
        } catch (error) {
            console.warn('ANPN: impossible de mémoriser la position de défilement', error);
        }
    }

    document.addEventListener('scroll', event => {
        if (isRestoringScroll || !(event.target instanceof Element)) return;
        const panel = event.target.closest('.app-panel');
        if (!panel || panel.dataset.panel !== currentTab()) return;
        clearTimeout(scrollSaveTimer);
        scrollSaveTimer = window.setTimeout(() => savePanelScroll(panel), 100);
    }, true);

    window.addEventListener('pagehide', () => {
        clearTimeout(scrollSaveTimer);
        savePanelScroll(panelFor(currentTab()));
    });

    function restoreScrollPosition(panel, scrollTop, expectedTab = null) {
        if (!panel || !Number.isFinite(scrollTop) || scrollTop <= 0) return;

        let attempts = 0;
        isRestoringScroll = true;
        const restore = () => {
            if (!panel.isConnected || (expectedTab && currentTab() !== expectedTab)) {
                isRestoringScroll = false;
                return;
            }
            const scrollElement = pageScrollElement(panel);
            scrollElement.scrollTop = scrollTop;
            if (scrollElement.scrollTop >= scrollTop || attempts >= 60) {
                isRestoringScroll = false;
                return;
            }
            attempts++;
            requestAnimationFrame(restore);
        };
        requestAnimationFrame(restore);
    }

    function restorePanelScroll() {
        const tab = currentTab();
        restoreScrollPosition(panelFor(tab), Number(savedScrollPositions[tab]), tab);
    }

    function showTab(key, updateUrl = true) {
        const panel = panelFor(key);
        if (!panel) return;
        tabButtons().forEach(button => button.classList.toggle('active', button.dataset.tab === key));
        sidebarItems.forEach(item => item.classList.toggle('active', item.dataset.tab === key));
        panels.forEach(item => {
            const active = item === panel;
            item.classList.toggle('active', active);
            item.setAttribute('aria-hidden', active ? 'false' : 'true');
        });
        if (key === 'affectations' && window.L) window.dispatchEvent(new Event('resize'));
        if (updateUrl) {
            const sessionQuery = key === 'session' && sessionKey ? '&session=' + encodeURIComponent(sessionKey) : '';
            const dossierQuery = key === 'dossier' ? '&id=' + encodeURIComponent(new URLSearchParams(window.location.search).get('id') || '') : '';
            history.replaceState(null, '', 'app?tab=' + encodeURIComponent(key) + sessionQuery + dossierQuery);
            if (Number(panel.dataset.syncRevision || 0) < latestRevision && !panelIsBusy(panel)) {
                void refreshTabData(key);
            }
        }
    }

    tabButtons().forEach(button => button.addEventListener('click', () => showTab(button.dataset.tab)));
    sidebarItems.forEach(item => item.addEventListener('click', () => showTab(item.dataset.tab)));

    window.ANPN = window.ANPN || {};

    async function refreshPanelFragment(tab, queryParams = null) {
        const panel = panelFor(tab);
        if (!panel) return false;
        const scrollTop = pageScrollElement(panel).scrollTop;
        savePanelScroll(panel);

        const requestParams = new URLSearchParams({ fragment: 'tab', tab });
        if (tab === 'session' && sessionKey) {
            requestParams.set('session', sessionKey);
        }
        if (queryParams instanceof URLSearchParams) {
            queryParams.forEach((value, key) => requestParams.set(key, value));
        }
        const url = 'app?' + requestParams.toString();
        const response = await fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (window.ANPN.handleUnauthorized(response)) return false;
        if (!response.ok) throw new Error('Impossible de rafraîchir l’onglet.');
        const fragment = new DOMParser().parseFromString(await response.text(), 'text/html');
        const bodyHtml = fragment.body.innerHTML;
        if (!bodyHtml.trim()) return false;
        panel.innerHTML = bodyHtml;
        window.ANPN.runTabInitializer(tab);
        restoreScrollPosition(panel, scrollTop);
        if (queryParams instanceof URLSearchParams) {
            const pageParams = new URLSearchParams(window.location.search);
            pageParams.set('tab', tab);
            queryParams.forEach((value, key) => pageParams.set(key, value));
            history.replaceState(null, '', 'app?' + pageParams.toString());
        }
        return true;
    }

    async function refreshTabData(tab) {
        const panel = panelFor(tab);
        if (!panel || panelIsBusy(panel)) return false;

        try {
            let refreshed;
            if (tab === 'dossier') {
                const agentId = panel.querySelector('[data-agent-id]')?.dataset.agentId
                    || new URLSearchParams(window.location.search).get('id');
                if (!agentId || typeof window.openAgentDossier !== 'function') return false;
                refreshed = (await window.openAgentDossier(agentId)) !== false;
            } else if (tab === 'session') {
                if (!sessionKey || typeof window.ANPN.openSessionDetails !== 'function') return false;
                refreshed = (await window.ANPN.openSessionDetails(sessionKey)) !== false;
            } else {
                const refresher = window.ANPN._tabRefreshers && window.ANPN._tabRefreshers[tab];
                refreshed = typeof refresher === 'function'
                    ? await refresher()
                    : await refreshPanelFragment(tab);
            }

            if (refreshed !== false) {
                panel.dataset.syncRevision = String(latestRevision);
                return true;
            }
            return false;
        } catch (error) {
            console.error('ANPN: synchronisation de l’onglet impossible', tab, error);
            return false;
        }
    }

    window.ANPN.refreshPanelFragment = refreshPanelFragment;
    window.ANPN.refreshCurrentTab = function () {
        return refreshTabData(currentTab());
    };

    window.ANPN.openSessionDetails = async function (nextSessionKey) {
        sessionKey = String(nextSessionKey || '');
        if (!sessionKey || !tabNav) return false;

        let button = document.querySelector('.app-tab[data-tab="session"]');
        let panel = panelFor('session');
        if (!button) {
            button = document.createElement('button');
            button.type = 'button';
            button.className = 'app-tab';
            button.dataset.tab = 'session';
            button.innerHTML = '<i class="bi bi-clock-history"></i>Détails de la session';
            button.addEventListener('click', () => showTab('session'));
            tabNav.appendChild(button);

            panel = document.createElement('section');
            panel.className = 'app-panel';
            panel.dataset.panel = 'session';
            panel.setAttribute('aria-hidden', 'true');
            document.querySelector('.app-tabs-shell').appendChild(panel);
            panels.push(panel);
        }

        panel.innerHTML = '<div class="table-loading"><i class="bi bi-arrow-repeat bi-spin"></i> Chargement des détails...</div>';
        history.replaceState(null, '', 'app?tab=session&session=' + encodeURIComponent(sessionKey));
        showTab('session', false);

        try {
            const response = await fetch('app?fragment=tab&tab=session&session=' + encodeURIComponent(sessionKey), {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (window.ANPN.handleUnauthorized(response)) return false;
            if (!response.ok) throw new Error('Impossible de charger les détails de la session.');
            panel.innerHTML = await response.text();
            panel.dataset.syncRevision = String(latestRevision);
            return true;
        } catch (error) {
            panel.innerHTML = '<div class="form-error">Erreur de chargement : ' + error.message + '</div>';
            return false;
        }
    };

    window.openAgentDossier = async function (agentId) {
        let button = document.querySelector('.app-tab[data-tab="dossier"]');
        let panel = panelFor('dossier');

        if (!button) {
            button = document.createElement('button');
            button.type = 'button';
            button.className = 'app-tab';
            button.dataset.tab = 'dossier';
            button.innerHTML = '<i class="bi bi-person-vcard"></i>Dossier agent';
            button.addEventListener('click', () => showTab('dossier'));
            tabNav.appendChild(button);

            panel = document.createElement('section');
            panel.className = 'app-panel';
            panel.dataset.panel = 'dossier';
            panel.setAttribute('aria-hidden', 'true');
            document.querySelector('.app-tabs-shell').appendChild(panel);
            panels.push(panel);
        }

        if (!panel.innerHTML.trim()) {
            panel.innerHTML = '<div class="table-loading"><i class="bi bi-arrow-repeat bi-spin"></i> Chargement du dossier...</div>';
        }
        history.replaceState(null, '', 'app?tab=dossier&id=' + encodeURIComponent(agentId));
        showTab('dossier', false);

        try {
            const response = await fetch('app?fragment=dossier&id=' + encodeURIComponent(agentId), {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (window.ANPN.handleUnauthorized(response)) return false;
            if (!response.ok) throw new Error('Impossible de charger le dossier.');
            const fragment = new DOMParser().parseFromString(await response.text(), 'text/html');
            panel.innerHTML = fragment.body.innerHTML;
            if (fragment.body.dataset.canWrite) {
                document.body.dataset.canWrite = fragment.body.dataset.canWrite;
            }
            const agentMetadata = fragment.querySelector('[data-agent-id]');
            const loadedAgentId = agentMetadata?.dataset.agentId;
            const shouldLoadDossierModule = loadedAgentId && typeof window.initDossierAgent !== 'function';
            if (shouldLoadDossierModule) {
                await import('./dossier_agent.js?v=' + Date.now());
            }
            if (loadedAgentId && !shouldLoadDossierModule && typeof window.initDossierAgent === 'function') {
                window.initDossierAgent(Number(loadedAgentId));
            }
            panel.dataset.syncRevision = String(latestRevision);
            return true;
        } catch (error) {
            panel.innerHTML = '<div class="form-error">Erreur de chargement : ' + error.message + '</div>';
            return false;
        }
    };

    window.ANPN.startLiveSync = function () {
        if (syncStarted) return;
        syncStarted = true;

        async function checkForUpdates() {
            if (syncInFlight || document.visibilityState === 'hidden' || Date.now() < nextSyncAttempt) return;
            syncInFlight = true;
            try {
                const result = await window.ANPN.fetchJSON('api/sync_revision', {
                    cache: 'no-store',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-ANPN-Background': '1'
                    }
                });
                syncFailureLogged = false;
                nextSyncAttempt = 0;
                const revision = Number(result.revision);
                if (Number.isFinite(revision) && revision > latestRevision) {
                    latestRevision = revision;
                }

                const activePanel = panelFor(currentTab());
                if (activePanel
                    && Number(activePanel.dataset.syncRevision || 0) < latestRevision
                    && !panelIsBusy(activePanel)) {
                    await refreshTabData(currentTab());
                }
            } catch (error) {
                nextSyncAttempt = Date.now() + 30000;
                if (!syncFailureLogged) {
                    console.error('ANPN: vérification des mises à jour impossible', error);
                    syncFailureLogged = true;
                }
            } finally {
                syncInFlight = false;
            }
        }

        window.setInterval(checkForUpdates, 5000);
        window.addEventListener('focus', checkForUpdates);
        document.addEventListener('visibilitychange', checkForUpdates);
        void checkForUpdates();
    };

    showTab(initialTab, false);
    restorePanelScroll();
})();
