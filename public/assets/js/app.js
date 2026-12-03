/**
 * Comportements communs à toutes les pages :
 *  - Sidebar rétractable (persistée en localStorage)
 *  - Petit toast de notification
 *  - Helper fetch JSON avec gestion d'erreurs uniforme
 */
(function () {
    const pageLoading = document.getElementById('pageLoading');
    if (pageLoading) {
        requestAnimationFrame(() => pageLoading.classList.add('is-hidden'));
        pageLoading.addEventListener('transitionend', () => pageLoading.remove(), { once: true });
    }

    const themeToggle = document.getElementById('themeToggle');

    function applyTheme(darkMode) {
        document.body.classList.toggle('dark-mode', darkMode);
        if (!themeToggle) return;
        themeToggle.setAttribute('aria-pressed', darkMode ? 'true' : 'false');
        themeToggle.title = darkMode ? 'Activer le mode clair' : 'Activer le mode sombre';
        const label = themeToggle.querySelector('.theme-toggle-label');
        const icon = themeToggle.querySelector('i');
        if (label) label.textContent = darkMode ? 'Mode clair' : 'Mode sombre';
        if (icon) icon.className = darkMode ? 'bi bi-sun' : 'bi bi-moon';
    }

    applyTheme(localStorage.getItem('anpn_theme') === 'dark');
    if (themeToggle) {
        themeToggle.addEventListener('click', () => {
            const darkMode = !document.body.classList.contains('dark-mode');
            applyTheme(darkMode);
            localStorage.setItem('anpn_theme', darkMode ? 'dark' : 'light');
        });
    }

    const sidebar = document.getElementById('sidebar');
    const btnToggleMenu = document.getElementById('btnToggleMenu');
    const sidebarBackdrop = document.getElementById('sidebarBackdrop');

    function applyState(collapsed) {
        if (!sidebar) return;
        sidebar.classList.toggle('collapsed', collapsed);
        const mobileMenuOpen = window.innerWidth < 768 && !collapsed;
        if (sidebarBackdrop) sidebarBackdrop.classList.toggle('is-visible', mobileMenuOpen);
        if (btnToggleMenu) {
            const label = btnToggleMenu.querySelector('.toggle-label');
            if (label) label.textContent = collapsed ? 'Agrandir le Menu' : 'Réduire le Menu';
            btnToggleMenu.setAttribute('aria-expanded', !collapsed ? 'true' : 'false');
        }
    }

    function toggleSidebar() {
        if (!sidebar) return;
        const collapsed = !sidebar.classList.contains('collapsed');
        applyState(collapsed);
        if (window.innerWidth >= 768) {
            localStorage.setItem('anpn_sidebar_collapsed', collapsed ? '1' : '0');
        }
    }

    const savedCollapsed = localStorage.getItem('anpn_sidebar_collapsed');
    const initialCollapsed = window.innerWidth < 768 ? true : (savedCollapsed === '1' && savedCollapsed !== null);
    applyState(initialCollapsed);

    if (btnToggleMenu) btnToggleMenu.addEventListener('click', toggleSidebar);
    if (sidebarBackdrop) sidebarBackdrop.addEventListener('click', () => applyState(true));
    if (sidebar) {
        sidebar.querySelectorAll('.sidebar-menu [data-tab]').forEach(item => {
            item.addEventListener('click', () => {
                if (window.innerWidth < 768) applyState(true);
            });
        });
    }
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && window.innerWidth < 768 && sidebar && !sidebar.classList.contains('collapsed')) {
            applyState(true);
        }
    });

    let wasMobile = window.innerWidth < 768;
    window.addEventListener('resize', () => {
        const isMobile = window.innerWidth < 768;
        if (isMobile === wasMobile) return;
        wasMobile = isMobile;
        applyState(isMobile ? true : localStorage.getItem('anpn_sidebar_collapsed') === '1');
    });

    window.ANPN = window.ANPN || {};
    window.ANPN._tabInitializers = window.ANPN._tabInitializers || {};
    window.ANPN._tabRefreshers = window.ANPN._tabRefreshers || {};

    window.ANPN.registerTabInitializer = function (tabName, initializer) {
        if (!tabName || typeof initializer !== 'function') return;
        window.ANPN._tabInitializers[tabName] = initializer;
    };

    window.ANPN.registerTabRefresher = function (tabName, refresher) {
        if (!tabName || typeof refresher !== 'function') return;
        window.ANPN._tabRefreshers[tabName] = refresher;
    };

    window.ANPN.runTabInitializer = function (tabName) {
        const initializer = window.ANPN._tabInitializers[tabName];
        if (typeof initializer !== 'function') return;
        try {
            initializer();
        } catch (error) {
            console.error(`ANPN: initialisation de l'onglet ${tabName} impossible`, error);
        }
    };

    window.ANPN.toast = function (message, type) {
        let el = document.getElementById('anpnToast');
        if (!el) {
            el = document.createElement('div');
            el.id = 'anpnToast';
            el.className = 'toast';
            document.body.appendChild(el);
        }
        el.textContent = message;
        el.className = 'toast show' + (type === 'error' ? ' error' : '');
        clearTimeout(el._timer);
        el._timer = setTimeout(() => el.classList.remove('show'), 3200);
    };

    const csrfToken = document.body.dataset.csrf || '';

    window.ANPN.handleUnauthorized = function (response) {
        if (response.status !== 401) return false;
        window.location.replace('index?session_expired=1');
        return true;
    };

    window.ANPN.fetchJSON = async function (url, options) {
        const init = Object.assign({
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }, options || {});
        if (csrfToken && typeof init.body !== 'string') {
            const formData = init.body instanceof FormData ? init.body : null;
            if (formData && !(formData instanceof URLSearchParams)) {
                formData.set('_csrf', csrfToken);
            }
        }
        if (csrfToken && init.headers && typeof init.headers === 'object' && !(init.body instanceof FormData)) {
            init.headers['X-CSRF-Token'] = csrfToken;
        }
        const res = await fetch(url, init);
        if (window.ANPN.handleUnauthorized(res)) {
            throw new Error('Votre session a expiré. Veuillez vous reconnecter.');
        }
        let data;
        try {
            data = await res.json();
        } catch (e) {
            throw new Error('Réponse invalide du serveur');
        }
        if (!res.ok || data.success === false) {
            throw new Error(data.error || 'Une erreur est survenue');
        }
        return data;
    };

    const inactivityTimeout = 10 * 60 * 1000;
    const activityHeartbeatInterval = 60 * 1000;
    const activityEndpoint = window.location.pathname.includes('/public/')
        ? 'api/session_activity.php'
        : 'api/session_activity';
    let inactivityTimer;
    let lastActivityHeartbeat = 0;
    let activityHeartbeatInFlight = false;

    function resetInactivityTimer(event) {
        clearTimeout(inactivityTimer);
        inactivityTimer = setTimeout(() => {
            window.location.replace('logout?reason=timeout');
        }, inactivityTimeout);

        if (event?.target instanceof Element && event.target.closest('#logoutLink, #confirmModal')) return;
        if (activityHeartbeatInFlight || Date.now() - lastActivityHeartbeat < activityHeartbeatInterval) return;
        lastActivityHeartbeat = Date.now();
        activityHeartbeatInFlight = true;
        window.ANPN.fetchJSON(activityEndpoint, { method: 'POST' })
            .catch(error => {
                lastActivityHeartbeat = Date.now() - activityHeartbeatInterval + 15000;
                console.warn('ANPN: actualisation de la session impossible', error);
            })
            .finally(() => { activityHeartbeatInFlight = false; });
    }

    ['click', 'keydown', 'mousemove', 'scroll', 'touchstart'].forEach(eventName => {
        document.addEventListener(eventName, resetInactivityTimer, { passive: true });
    });
    window.addEventListener('focus', resetInactivityTimer);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') resetInactivityTimer();
    });
    resetInactivityTimer();

    function closeModal(modal) {
        if (!modal) return;
        modal.classList.remove('open');
    }

    function openModal(modal) {
        if (!modal) return;
        modal.classList.add('open');
    }

    function clearModalError(modal) {
        if (!modal) return;
        const err = modal.querySelector('.form-error');
        if (err) err.remove();
    }

    function showModalError(modal, message) {
        if (!modal) return;
        clearModalError(modal);
        const body = modal.querySelector('.app-modal-body');
        if (!body) return;
        const error = document.createElement('div');
        error.className = 'form-error';
        error.textContent = message;
        body.prepend(error);
    }

    const logoutLink = document.getElementById('logoutLink');
    const confirmModal = document.getElementById('confirmModal');
    const confirmModalTitle = document.getElementById('confirmModalTitle');
    const confirmModalMessage = document.getElementById('confirmModalMessage');
    const confirmModalConfirm = document.getElementById('confirmModalConfirm');
    const confirmModalCancel = document.getElementById('confirmModalCancel');

    if (logoutLink && confirmModal && confirmModalTitle && confirmModalMessage && confirmModalConfirm && confirmModalCancel) {
        logoutLink.addEventListener('click', e => {
            e.preventDefault();
            confirmModalTitle.textContent = 'Déconnexion';
            confirmModalMessage.textContent = 'Êtes-vous sûr de vouloir vous déconnecter ?';
            confirmModalConfirm.textContent = 'Se déconnecter';
            confirmModalCancel.textContent = 'Annuler';
            confirmModal.classList.add('open');

            const closeModal = () => confirmModal.classList.remove('open');
            const confirmLogout = () => {
                closeModal();
                window.location.href = logoutLink.getAttribute('href');
            };

            confirmModalConfirm.onclick = confirmLogout;
            confirmModalCancel.onclick = closeModal;
            confirmModal.querySelectorAll('[data-close-confirm-modal="true"]').forEach(btn => {
                btn.onclick = closeModal;
            });
            confirmModal.onclick = e => {
                if (e.target === confirmModal) {
                    closeModal();
                }
            };
        });
    }

    const sidebarContractButton = document.getElementById('btnCreateContract');
    const createContractModal = document.getElementById('createContractModal');
    const createContractForm = document.getElementById('createContractForm');

    if (sidebarContractButton && createContractModal && createContractForm) {
        sidebarContractButton.addEventListener('click', () => {
            createContractForm.reset();
            clearModalError(createContractModal);
            openModal(createContractModal);
        });
        createContractModal.addEventListener('click', e => {
            if (e.target === createContractModal) closeModal(createContractModal);
        });
        createContractModal.querySelectorAll('[data-close-modal="createContractModal"]').forEach(btn => {
            btn.addEventListener('click', () => closeModal(createContractModal));
        });
        createContractForm.addEventListener('submit', async e => {
            e.preventDefault();
            clearModalError(createContractModal);
            try {
                const data = await ANPN.fetchJSON('api/contract_create', { method: 'POST', body: new FormData(createContractForm) });
                ANPN.toast(`Contrat « ${data.libelle} » enregistré`);
                closeModal(createContractModal);
                createContractForm.reset();
            } catch (err) {
                showModalError(createContractModal, err.message);
            }
        });
    }

    window.ANPN.debounce = function (fn, delay) {
        let t;
        return function (...args) {
            clearTimeout(t);
            t = setTimeout(() => fn.apply(this, args), delay || 300);
        };
    };

    window.ANPN.confirm = function ({ title = 'Confirmation', message, confirmText = 'Confirmer', cancelText = 'Annuler', onConfirm }) {
        return new Promise(resolve => {
            const modal = document.getElementById('confirmModal');
            const titleEl = document.getElementById('confirmModalTitle');
            const messageEl = document.getElementById('confirmModalMessage');
            const actionBtn = document.getElementById('confirmModalConfirm');
            const cancelBtn = document.getElementById('confirmModalCancel');
            if (!modal || !titleEl || !messageEl || !actionBtn || !cancelBtn) {
                resolve(false);
                return;
            }

            const cleanup = () => {
                modal.classList.remove('open');
                actionBtn.onclick = null;
                cancelBtn.onclick = null;
                modal.onclick = null;
            };

            titleEl.textContent = title;
            messageEl.textContent = message || 'Êtes-vous sûr de vouloir poursuivre ?';
            actionBtn.textContent = confirmText;
            cancelBtn.textContent = cancelText;

            const close = (confirmed = false) => {
                cleanup();
                resolve(confirmed);
            };

            actionBtn.onclick = () => {
                cleanup();
                resolve(true);
                if (typeof onConfirm === 'function') {
                    onConfirm();
                }
            };

            cancelBtn.onclick = () => close(false);
            modal.querySelectorAll('[data-close-confirm-modal="true"]').forEach(btn => {
                btn.onclick = () => close(false);
            });

            modal.onclick = e => {
                if (e.target === modal) {
                    close(false);
                }
            };

            openModal(modal);
        });
    };
})();
