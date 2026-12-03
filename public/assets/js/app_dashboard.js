function initializeDashboard() {
    const toggle = document.querySelector('[data-chart-toggle="effectifs"]');
    const histogram = document.getElementById('effectifs-histogram');
    const expiringButton = document.getElementById('btnExpiringContracts');
    const expiringModal = document.getElementById('expiringContractsModal');
    const agentsListLink = document.querySelector('.dashboard-link[href*="tab=agents"]');
    const activeAgentsForm = document.getElementById('activeAgentsPeriodForm');
    const activeAgentsStart = document.getElementById('activeAgentsDateStart');
    const activeAgentsEnd = document.getElementById('activeAgentsDateEnd');
    const activeAgentsContract = document.getElementById('activeAgentsContract');
    const activeAgentsCount = document.getElementById('activeAgentsPeriodCount');
    const activeAgentsMessage = document.getElementById('activeAgentsPeriodMessage');
    const activeAgentsSubmit = document.getElementById('activeAgentsPeriodSubmit');
    const activeAgentsFilterToggle = document.getElementById('activeAgentsFilterToggle');
    const activeAgentsFilter = document.getElementById('activeAgentsPeriodFilter');

    if (activeAgentsFilterToggle && activeAgentsFilter) {
        activeAgentsFilterToggle.addEventListener('click', function () {
            const isOpen = activeAgentsFilter.hasAttribute('hidden');
            activeAgentsFilter.toggleAttribute('hidden', !isOpen);
            activeAgentsFilterToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }

    if (agentsListLink) {
        agentsListLink.addEventListener('click', function (event) {
            const agentsTab = document.querySelector('.app-tab[data-tab="agents"]');
            if (!agentsTab) return;
            event.preventDefault();
            agentsTab.click();
        });
    }

    if (expiringButton && expiringModal) {
        expiringButton.addEventListener('click', function () {
            expiringModal.classList.add('open');
        });
        expiringModal.addEventListener('click', function (event) {
            if (event.target === expiringModal) expiringModal.classList.remove('open');
        });
        expiringModal.querySelectorAll('[data-close-modal="expiringContractsModal"]').forEach(function (button) {
            button.addEventListener('click', function () { expiringModal.classList.remove('open'); });
        });
        expiringModal.querySelectorAll('.expiring-contract-item').forEach(function (item) {
            item.addEventListener('click', function (event) {
                if (typeof window.openAgentDossier !== 'function') return;
                event.preventDefault();
                expiringModal.classList.remove('open');
                window.openAgentDossier(new URL(item.href, window.location.href).searchParams.get('id'));
            });
        });
    }

    if (activeAgentsForm && activeAgentsStart && activeAgentsEnd && activeAgentsCount && activeAgentsMessage) {
        activeAgentsForm.addEventListener('submit', async function (event) {
            event.preventDefault();

            const dateDebut = activeAgentsStart.value;
            const dateFin = activeAgentsEnd.value;
            const idContrat = activeAgentsContract ? activeAgentsContract.value : '';
            if (!dateDebut || !dateFin) {
                activeAgentsMessage.textContent = 'Veuillez renseigner les deux dates.';
                return;
            }
            if (dateDebut > dateFin) {
                activeAgentsMessage.textContent = 'La date de début doit être antérieure ou égale à la date de fin.';
                return;
            }

            activeAgentsSubmit.disabled = true;
            activeAgentsCount.textContent = '…';
            activeAgentsMessage.textContent = 'Calcul en cours…';
            try {
                const params = new URLSearchParams({ date_debut: dateDebut, date_fin: dateFin, id_contrat: idContrat });
                const refreshed = await window.ANPN.refreshPanelFragment('dashboard', params);
                if (!refreshed) throw new Error('Les indicateurs n’ont pas pu être actualisés.');
            } catch (error) {
                activeAgentsCount.textContent = '—';
                activeAgentsMessage.textContent = error.message || 'Une erreur est survenue lors du calcul.';
            } finally {
                activeAgentsSubmit.disabled = false;
            }
        });
    }

    if (!toggle || !histogram) {
        return;
    }

    toggle.addEventListener('click', function () {
        const isVisible = histogram.classList.toggle('is-visible');
        toggle.setAttribute('aria-expanded', isVisible ? 'true' : 'false');
        histogram.setAttribute('aria-hidden', isVisible ? 'false' : 'true');
        const label = toggle.querySelector('.toggle-label');
        if (label) {
            label.textContent = isVisible ? 'Masquer l\'histogramme' : 'Afficher l\'histogramme';
        }
    });

}

if (window.ANPN && typeof window.ANPN.registerTabInitializer === 'function') {
    window.ANPN.registerTabInitializer('dashboard', initializeDashboard);
}

if (window.ANPN && typeof window.ANPN.registerTabRefresher === 'function') {
    window.ANPN.registerTabRefresher('dashboard', async function () {
        const pageParams = new URLSearchParams(window.location.search);
        const periodParams = new URLSearchParams();
        ['date_debut', 'date_fin', 'id_contrat'].forEach(function (key) {
            if (pageParams.has(key)) periodParams.set(key, pageParams.get(key));
        });
        return window.ANPN.refreshPanelFragment(
            'dashboard',
            periodParams.toString() ? periodParams : null
        );
    });
}

initializeDashboard();
