/** Gère la liste complète des agents, ses filtres et le formulaire d’ajout. */
(function () {
    const state = { q: '', poste: '', affectation: '', contrat: '', statut: '' };
    let lastRows = [];

    const tbody = document.getElementById('agentsTableBody');
    const footerStatus = document.getElementById('footerStatus');
    const selectAllCheckbox = document.getElementById('selectAllAgentsCheckbox');
    const deleteSelectedButton = document.getElementById('btnDeleteSelected');
    const selectedAgentIds = new Set();

    function statutBadge(statut) {
        const safe = statut.replace(/[^a-zA-ZÀ-ÿ]/g, '');
        return `<span class="badge-statut badge-${safe}">${statut}</span>`;
    }

    async function loadAgents() {
        tbody.innerHTML = '<tr><td colspan="9" class="table-loading"><i class="bi bi-arrow-repeat bi-spin"></i> Chargement des agents...</td></tr>';
        const params = new URLSearchParams({
            q: state.q, per_page: 'all',
            poste: state.poste, affectation: state.affectation, contrat: state.contrat, statut: state.statut
        });
        try {
            const data = await ANPN.fetchJSON('api/agents_list?' + params.toString());
            lastRows = data.data;

            if (!lastRows.length) {
                tbody.innerHTML = '<tr><td colspan="9" class="table-empty"><i class="bi bi-info-circle"></i> Aucun agent ne correspond à ces critères.</td></tr>';
            } else {
                selectedAgentIds.clear();
                if (selectAllCheckbox) {
                    selectAllCheckbox.checked = false;
                    selectAllCheckbox.indeterminate = false;
                }
                updateDeleteButton();

                tbody.innerHTML = lastRows.map((a, i) => `
                    <tr data-id="${a.id}">
                        <td class="row-checkbox"><input type="checkbox" class="agent-checkbox" data-id="${a.id}"></td>
                        <td>${a.matricule}</td>
                        <td>${a.nom_complet}</td>
                        <td>${a.poste}</td>
                        <td>${a.affectation}</td>
                        <td>${a.date_naiss}</td>
                        <td>${a.sexe}</td>
                        <td>${a.contact}</td>
                        <td>${statutBadge(a.statut)}</td>
                    </tr>
                `).join('');

                tbody.querySelectorAll('tr[data-id]').forEach(tr => {
                    const checkbox = tr.querySelector('.agent-checkbox');

                    checkbox.addEventListener('click', e => {
                        e.stopPropagation();
                        const id = checkbox.dataset.id;
                        if (checkbox.checked) {
                            selectedAgentIds.add(id);
                        } else {
                            selectedAgentIds.delete(id);
                        }
                        updateDeleteButton();
                        updateSelectAllState();
                    });

                    tr.addEventListener('click', e => {
                        if (e.target.closest('.agent-checkbox')) {
                            return;
                        }
                        if (typeof window.openAgentDossier === 'function') {
                            window.openAgentDossier(tr.dataset.id);
                        } else {
                            window.location.href = 'app?tab=dossier&id=' + encodeURIComponent(tr.dataset.id);
                        }
                    });
                });
            }

            footerStatus.textContent = `${lastRows.length} Agent(s) Affiché(s) / ${data.total} Total`;
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="9" class="table-empty">Erreur : ${e.message}</td></tr>`;
        }
    }

    function updateSelectAllState() {
        if (!selectAllCheckbox) return;
        const checkboxes = [...tbody.querySelectorAll('input.agent-checkbox')];
        const checkedCount = checkboxes.filter(cb => cb.checked).length;
        selectAllCheckbox.checked = checkedCount > 0 && checkedCount === checkboxes.length;
        selectAllCheckbox.indeterminate = checkedCount > 0 && checkedCount < checkboxes.length;
    }

    function updateDeleteButton() {
        if (!deleteSelectedButton) return;
        const hasSelection = selectedAgentIds.size > 0;
        deleteSelectedButton.classList.toggle('disabled', !hasSelection);
        deleteSelectedButton.title = hasSelection
            ? `Supprimer ${selectedAgentIds.size} agent(s) sélectionné(s)`
            : 'Sélectionnez un ou plusieurs agents';
    }

    async function deleteSelectedAgents() {
        if (!deleteSelectedButton || !selectedAgentIds.size || deleteSelectedButton.classList.contains('disabled')) {
            return;
        }

        const count = selectedAgentIds.size;
        const confirmed = await ANPN.confirm({
            title: 'Suppression d\'agents',
            message: `Supprimer ${count} agent(s) sélectionné(s) ?`,
            confirmText: 'Supprimer',
            onConfirm: () => {}
        });
        if (!confirmed) {
            return;
        }

        try {
            const formData = new FormData();
            selectedAgentIds.forEach(id => formData.append('ids[]', id));
            await ANPN.fetchJSON('api/agents_delete', { method: 'POST', body: formData });
            ANPN.toast(`${count} agent(s) supprimé(s) avec succès`);
            selectedAgentIds.clear();
            updateDeleteButton();
            loadAgents();
        } catch (e) {
            ANPN.toast(e.message, 'error');
        }
    }

    // ---- Recherche (live, avec debounce) ----
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        searchInput.addEventListener('input', ANPN.debounce(function (e) {
            state.q = e.target.value;
            loadAgents();
        }, 350));
    }

    // ---- Filtres ----
    const filterPanel = document.getElementById('filterPanel');
    const btnFilter = document.getElementById('btnFilter');
    if (btnFilter && filterPanel) {
        btnFilter.addEventListener('click', () => filterPanel.classList.toggle('open'));
    }

    const filterPoste = document.getElementById('filterPoste');
    const filterAffectation = document.getElementById('filterAffectation');
    const filterContrat = document.getElementById('filterContrat');
    const filterStatut = document.getElementById('filterStatut');
    const btnResetFilters = document.getElementById('btnResetFilters');
    if (filterPoste) {
        filterPoste.addEventListener('change', e => { state.poste = e.target.value; loadAgents(); });
    }
    if (filterAffectation) {
        filterAffectation.addEventListener('change', e => { state.affectation = e.target.value; loadAgents(); });
    }
    if (filterContrat) {
        filterContrat.addEventListener('change', e => { state.contrat = e.target.value; loadAgents(); });
    }
    if (filterStatut) {
        filterStatut.addEventListener('change', e => { state.statut = e.target.value; loadAgents(); });
    }
    if (btnResetFilters) {
        btnResetFilters.addEventListener('click', () => {
            state.poste = state.affectation = state.contrat = state.statut = '';
            if (filterPoste) filterPoste.value = '';
            if (filterAffectation) filterAffectation.value = '';
            if (filterContrat) filterContrat.value = '';
            if (filterStatut) filterStatut.value = '';
            loadAgents();
        });
    }

    // ---- Impression ----
    const btnPrint = document.getElementById('btnPrint');
    if (btnPrint) {
        btnPrint.addEventListener('click', () => window.print());
    }
    if (deleteSelectedButton) {
        deleteSelectedButton.addEventListener('click', deleteSelectedAgents);
    }
    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', () => {
            const checkboxes = tbody.querySelectorAll('input.agent-checkbox');
            const checked = selectAllCheckbox.checked;
            checkboxes.forEach(cb => {
                cb.checked = checked;
                if (checked) {
                    selectedAgentIds.add(cb.dataset.id);
                } else {
                    selectedAgentIds.delete(cb.dataset.id);
                }
            });
            updateDeleteButton();
        });
    }

    // ---- Export CSV (toutes les lignes correspondant aux filtres actifs) ----
    const btnExport = document.getElementById('btnExport');
    if (btnExport) {
        btnExport.addEventListener('click', async () => {
            const exportRows = [];
            let exportPage = 1;
            let totalPages = 1;
            const exportPerPage = 100;

            btnExport.classList.add('disabled');
            try {
                do {
                    const params = new URLSearchParams({
                        q: state.q,
                        page: exportPage,
                        per_page: exportPerPage,
                        poste: state.poste,
                        affectation: state.affectation,
                        contrat: state.contrat,
                        statut: state.statut,
                    });
                    const data = await ANPN.fetchJSON('api/agents_list?' + params.toString());
                    exportRows.push(...data.data);
                    totalPages = data.total_pages;
                    exportPage++;
                } while (exportPage <= totalPages);

                if (!exportRows.length) { ANPN.toast('Aucune donnée à exporter', 'error'); return; }

                const csvCell = value => `"${String(value ?? '').replace(/"/g, '""')}"`;
            const headers = ['ID', 'Nom & Prénoms', 'Poste', 'Affectation', 'Date de Naissance', 'Sexe', 'Contact', 'Statut'];
            const lines = [headers.join(';')].concat(
                    exportRows.map(a => [a.matricule, a.nom_complet, a.poste, a.affectation, a.date_naiss, a.sexe, a.contact, a.statut].map(csvCell).join(';'))
            );
            const blob = new Blob(['\ufeff' + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = 'agents_anpn.csv';
            link.click();
                URL.revokeObjectURL(link.href);
                ANPN.toast(`${exportRows.length} agent(s) exporté(s)`);
            } catch (error) {
                ANPN.toast(error.message, 'error');
            } finally {
                btnExport.classList.remove('disabled');
            }
        });
    }

    // ---- Listes de référence (filtres + formulaire d'ajout) ----
    async function loadLookups() {
        try {
            const data = await ANPN.fetchJSON('api/lookups');

            const fillSelect = (el, items, valueKey, labelKey) => {
                if (!el || !Array.isArray(items)) return;
                const placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = '-';
                el.innerHTML = '';
                el.appendChild(placeholder);
                items.forEach(it => {
                    const opt = document.createElement('option');
                    opt.value = it[valueKey] ?? '';
                    opt.textContent = it[labelKey] ?? '';
                    el.appendChild(opt);
                });
            };

            const applyLookupValues = () => {
                const filterPoste = document.getElementById('filterPoste');
                const filterAffectation = document.getElementById('filterAffectation');
                const filterContrat = document.getElementById('filterContrat');
                const selectPoste = document.getElementById('selectPoste');
                const selectService = document.getElementById('selectService');
                const selectContrat = document.getElementById('selectContrat');
                const selectAffectation = document.getElementById('selectAffectation');
                const selectSituationFamiliale = document.getElementById('selectSituationFamiliale');
                const addAgentDirection = document.getElementById('addAgentDirection');
                const addAgentService = document.getElementById('addAgentService');
                const createContractPoste = document.getElementById('createContractPoste');
                const createContractService = document.getElementById('createContractService');
                const filterStatut = document.getElementById('filterStatut');

                if (filterPoste && data.postes) fillSelect(filterPoste, data.postes, 'libelle', 'libelle');
                if (filterAffectation && data.affectations) fillSelect(filterAffectation, data.affectations, 'libelle', 'libelle');
                if (filterContrat && data.contrats) fillSelect(filterContrat, data.contrats, 'libelle', 'libelle');
                if (selectPoste && data.postes) fillSelect(selectPoste, data.postes, 'id', 'libelle');
                if (selectService && data.services) fillSelect(selectService, data.services, 'id', 'libelle');
                if (selectContrat && data.contrats) fillSelect(selectContrat, data.contrats, 'id', 'libelle');
                if (selectAffectation && data.affectations) fillSelect(selectAffectation, data.affectations, 'id', 'libelle');
                if (createContractPoste && data.postes) fillSelect(createContractPoste, data.postes, 'id', 'libelle');
                if (createContractService && data.services) fillSelect(createContractService, data.services, 'id', 'libelle');
                if (selectSituationFamiliale && data.situations) fillSelect(selectSituationFamiliale, data.situations, 'id', 'libelle');

                if (filterStatut) {
                    filterStatut.innerHTML = '<option value="">Tous</option>';
                    if (Array.isArray(data.statuts)) {
                        data.statuts.forEach(s => filterStatut.add(new Option(s, s)));
                    }
                }
            };

            applyLookupValues();
            setTimeout(applyLookupValues, 150);

            const addAgentDirection = document.getElementById('addAgentDirection');
            const addAgentStructureType = document.getElementById('addAgentStructureType');
            const addAgentService = document.getElementById('addAgentService');
            const addAgentDirectionField = addAgentDirection?.closest('.form-field');
            const addAgentDirectionLabel = addAgentDirectionField?.querySelector('label');
            const addAgentServiceField = document.getElementById('addAgentServiceField');
            if (addAgentDirection && addAgentService) {
                const updateStructureOptions = () => {
                    const structureType = String(addAgentStructureType?.value || 'direction').trim().toLowerCase();
                    const structures = (data.directions || []).filter(structure => String(structure.type_structure || 'direction').trim().toLowerCase() === structureType);
                    const hasServices = structureType === 'direction';
                    if (addAgentDirectionLabel) {
                        const structureLabels = { direction: 'Direction', cellule: 'Cellule', parc: 'Parc', agence: 'Secrétariat Exécutif' };
                        addAgentDirectionLabel.textContent = structureLabels[structureType] || 'Structure';
                    }
                    addAgentDirection.innerHTML = '<option value="">-</option>';
                    structures.forEach(structure => {
                        const option = document.createElement('option');
                        option.value = structure.id;
                        option.textContent = structure.libelle;
                        addAgentDirection.appendChild(option);
                    });
                    addAgentService.value = '';
                    addAgentService.innerHTML = '<option value="">Sélectionnez d’abord une structure</option>';
                    addAgentService.disabled = true;
                    if (addAgentDirectionField) addAgentDirectionField.hidden = false;
                    if (addAgentServiceField) addAgentServiceField.hidden = !hasServices;
                };
                addAgentDirection.onchange = () => {
                    if ((addAgentStructureType?.value || 'direction') !== 'direction') {
                        addAgentService.value = '';
                        addAgentService.disabled = true;
                        return;
                    }
                    const directionId = addAgentDirection.value;
                    const services = (data.services || []).filter(service => String(service.id_direction || '') === directionId);
                    fillSelect(addAgentService, services, 'id', 'libelle');
                    addAgentService.disabled = !directionId;
                    if (!directionId) addAgentService.options[0].textContent = 'Sélectionnez d’abord une structure';
                    else if (!services.length) addAgentService.options[0].textContent = 'Aucun service lié';
                };
                if (addAgentStructureType) addAgentStructureType.onchange = updateStructureOptions;
                updateStructureOptions();
            }
        } catch (e) {
            console.error('Erreur loadLookups:', e);
            ANPN.toast('Impossible de charger les listes de référence', 'error');
        }
    }

    // ---- Modal Ajouter un Agent ----
    const addModal = document.getElementById('addAgentModal');
    const photoInput = document.getElementById('addAgentPhotoInput');
    const photoPreview = document.getElementById('addAgentPhotoPreview');
    const defaultPhotoPreviewHTML = photoPreview.innerHTML;
    const situationFamilialeSelect = document.getElementById('selectSituationFamiliale');
    const spouseFields = document.getElementById('spouseFields');

    function toggleSpouseFields() {
        if (!situationFamilialeSelect || !spouseFields) return;
        const selectedLabel = situationFamilialeSelect.options[situationFamilialeSelect.selectedIndex]?.textContent || '';
        const normalizedLabel = selectedLabel.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[()]/g, '').trim();
        const isMarried = normalizedLabel === 'marie' || normalizedLabel === 'mariee';
        spouseFields.hidden = !isMarried;
        spouseFields.querySelectorAll('input').forEach(input => {
            input.disabled = !isMarried;
            if (!isMarried) input.value = '';
        });
    }

    if (situationFamilialeSelect) situationFamilialeSelect.addEventListener('change', toggleSpouseFields);
    toggleSpouseFields();

    function buildAddAgentFormData(form) {
        const formData = new FormData(form);
        const posteSelect = form.querySelector('#selectPoste');
        const serviceSelect = form.querySelector('#addAgentService');
        const contratSelect = form.querySelector('#selectContrat');
        const affectationSelect = form.querySelector('#selectAffectation');

        const selectedText = (select) => {
            if (!select) return '';
            const option = select.options[select.selectedIndex];
            return option ? option.textContent.trim() : '';
        };

        if (posteSelect) {
            formData.set('id_poste', posteSelect.value || '');
            formData.set('poste_libelle', selectedText(posteSelect));
        }
        if (serviceSelect) {
            formData.set('id_service', serviceSelect.value || '');
            formData.set('service_libelle', selectedText(serviceSelect));
        }
        if (contratSelect) {
            formData.set('id_contrat', contratSelect.value || '');
        }
        if (affectationSelect) {
            formData.set('id_affectation', affectationSelect.value || '');
        }
        return formData;
    }

    const addAgentButton = document.getElementById('btnAddAgent');
    if (addAgentButton) {
        addAgentButton.addEventListener('click', async () => {
            addModal.classList.add('open');
            try {
                const data = await ANPN.fetchJSON('api/lookups');
                const setOptions = (selector, items, valueKey, labelKey) => {
                    const el = document.querySelector(selector);
                    if (!el) return;
                    el.innerHTML = '<option value="">-</option>';
                    items.forEach(it => {
                        const opt = document.createElement('option');
                        opt.value = it[valueKey] ?? '';
                        opt.textContent = it[labelKey] ?? '';
                        el.appendChild(opt);
                    });
                };
                setOptions('#selectContrat', data.contrats || [], 'id', 'libelle');
                setOptions('#selectAffectation', data.affectations || [], 'id', 'libelle');
                setOptions('#selectPoste', data.postes || [], 'id', 'libelle');
            } catch (e) {
                console.error('Erreur chargement formulaire ajout agent:', e);
            }
            await loadLookups();
            toggleSpouseFields();
            const dateEntree = document.getElementById('addAgentDateEntree');
            if (dateEntree && !dateEntree.value) {
                dateEntree.value = new Date().toISOString().slice(0, 10);
            }
        });
    }
    document.querySelectorAll('[data-close-modal="addAgentModal"]').forEach(btn => {
        btn.addEventListener('click', () => addModal.classList.remove('open'));
    });
    addModal.addEventListener('click', e => { if (e.target === addModal) addModal.classList.remove('open'); });

    const createContractButton = document.getElementById('btnCreateContract');
    const createContractModal = document.getElementById('createContractModal');
    const createContractForm = document.getElementById('createContractForm');
    const createContractError = document.getElementById('createContractError');
    if (createContractButton && createContractModal && createContractForm) {
        createContractButton.addEventListener('click', () => {
            createContractForm.reset();
            if (createContractError) createContractError.innerHTML = '';
            createContractModal.classList.add('open');
        });
        createContractModal.querySelectorAll('[data-close-modal="createContractModal"]').forEach(btn => {
            btn.addEventListener('click', () => createContractModal.classList.remove('open'));
        });
        createContractModal.addEventListener('click', e => {
            if (e.target === createContractModal) createContractModal.classList.remove('open');
        });
    }

    photoInput.addEventListener('change', () => {
        const file = photoInput.files && photoInput.files[0];
        if (!file) { photoPreview.innerHTML = defaultPhotoPreviewHTML; return; }
        if (file.size > 3 * 1024 * 1024) {
            ANPN.toast('La photo dépasse 3 Mo', 'error');
            photoInput.value = '';
            photoPreview.innerHTML = defaultPhotoPreviewHTML;
            return;
        }
        const reader = new FileReader();
        reader.onload = () => { photoPreview.innerHTML = `<img src="${reader.result}" alt="Aperçu">`; };
        reader.readAsDataURL(file);
    });

    const addAgentForm = document.getElementById('addAgentForm');
    if (addAgentForm) {
        addAgentForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            const errorBox = document.getElementById('addAgentError');
            errorBox.innerHTML = '';
            const formData = buildAddAgentFormData(this);
            try {
                    const data = await ANPN.fetchJSON('api/agent_create', { method: 'POST', body: formData });
                ANPN.toast('Agent ' + data.matricule + ' ajouté avec succès');
                addModal.classList.remove('open');
                this.reset();
                photoPreview.innerHTML = defaultPhotoPreviewHTML;
                toggleSpouseFields();
                if (typeof window.openAgentDossier === 'function') {
                    window.openAgentDossier(data.id);
                } else {
                    window.location.href = 'app?tab=dossier&id=' + encodeURIComponent(data.id);
                }
            } catch (err) {
                errorBox.innerHTML = `<div class="form-error">${err.message}</div>`;
            }
        });
    }

    const importAgentsButton = document.getElementById('btnImport');
    const importAgentsModal = document.getElementById('importAgentsModal');
    const importAgentsForm = document.getElementById('importAgentsForm');
    const importAgentsError = document.getElementById('importAgentsError');
    if (importAgentsButton && importAgentsModal && importAgentsForm) {
        importAgentsButton.addEventListener('click', () => {
            importAgentsModal.classList.add('open');
            importAgentsError.innerHTML = '';
            importAgentsForm.reset();
        });
        importAgentsModal.querySelectorAll('[data-close-modal="importAgentsModal"]').forEach(btn => {
            btn.addEventListener('click', () => importAgentsModal.classList.remove('open'));
        });
        importAgentsModal.addEventListener('click', e => {
            if (e.target === importAgentsModal) importAgentsModal.classList.remove('open');
        });

        importAgentsForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            importAgentsError.innerHTML = '';
            const formData = new FormData(this);
            try {
                const result = await ANPN.fetchJSON('api/agents_import', { method: 'POST', body: formData });
                ANPN.toast(`${result.created} agent(s) importé(s)`);
                if (result.errors && result.errors.length) {
                    importAgentsError.innerHTML = `<div class="form-error">${result.errors.length} erreur(s) :<br>${result.errors.join('<br>')}</div>`;
                } else {
                    importAgentsModal.classList.remove('open');
                }
                loadAgents();
            } catch (err) {
                importAgentsError.innerHTML = `<div class="form-error">${err.message}</div>`;
            }
        });
    }

    // Pré-remplissage de la recherche si on arrive depuis un lien "?q=..."
    const urlParams = new URLSearchParams(window.location.search);
    const initialQ = urlParams.get('q');
    if (initialQ) {
        document.getElementById('searchInput').value = initialQ;
        state.q = initialQ;
    }

    if (window.ANPN && typeof window.ANPN.registerTabRefresher === 'function') {
        window.ANPN.registerTabRefresher('agents', async function () {
            await loadLookups();
            await loadAgents();
            return true;
        });
    }

    loadLookups();
    loadAgents();
})();

if (window.ANPN && typeof window.ANPN.registerTabInitializer === 'function') {
    window.ANPN.registerTabInitializer('agents', function () {
        if (document.getElementById('agentsTableBody')) {
            if (typeof window.__anpnAgentsInitializer === 'function') {
                window.__anpnAgentsInitializer();
            }
        }
    });
}

window.__anpnAgentsInitializer = function () {
    const currentState = document.getElementById('searchInput') ? 'agents' : null;
    if (!currentState) return;
    const script = document.currentScript || null;
    if (script && script.dataset.initialized === 'true') return;
    if (script) script.dataset.initialized = 'true';
    if (typeof window.__anpnAgentsAlreadyInitialized !== 'undefined') return;
    window.__anpnAgentsAlreadyInitialized = true;
    if (document.getElementById('agentsTableBody')) {
        setTimeout(() => {
            const event = new Event('DOMContentLoaded');
            document.dispatchEvent(event);
        }, 0);
    }
};
