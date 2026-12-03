/** Construit les données du formulaire de modification de l’agent. */
function buildEditAgentFormData(form) {
    return new FormData(form);
}

/** Initialise le dossier agent et coordonne ses sections et modales AJAX. */
window.initDossierAgent = function (agentId) {
    window.__anpnDossierEventController?.abort();
    const dossierEventController = new AbortController();
    window.__anpnDossierEventController = dossierEventController;
    window.AGENT_ID = agentId;
    const AGENT_ID = agentId;
    const canWrite = document.body.dataset.canWrite === '1';

    const familyContent = document.getElementById('familyInfoContent');
    const familyModal = document.getElementById('familyModal');
    const familyForm = document.getElementById('familyForm');
    const familyFormFields = document.getElementById('familyFormFields');
    const familyFormError = document.getElementById('familyFormError');
    let familyData = null;
    const escFamily = value => String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;');
    function familyInput(label, name, value = '', type = 'text') {
        return `<div class="form-field"><label>${label}</label><input type="${type}" name="${name}" value="${escFamily(value)}"></div>`;
    }

    function renderChildRow(child, index) {
        const birthDate = child.date_naissance ? 'Né(e) le ' + escFamily(child.date_naissance) : 'Date non renseignée';
        const birthPlace = child.lieu_naissance ? ' · À ' + escFamily(child.lieu_naissance) : '';
        const birthAct = child.acte_naissance_url ? ' · <a href="' + escFamily(child.acte_naissance_url) + '" target="_blank" rel="noopener">Voir l’acte</a>' : '';
        const actions = canWrite && child.id_enfant ? `<div class="family-person-actions"><button type="button" class="family-child-action" data-edit-child-index="${index}" aria-label="Modifier l’enfant ${index + 1}" title="Modifier"><i class="bi bi-pencil"></i></button><button type="button" class="family-child-action danger" data-delete-child-id="${escFamily(child.id_enfant)}" aria-label="Supprimer l’enfant ${index + 1}" title="Supprimer"><i class="bi bi-trash"></i></button></div>` : '';
        return `<div class="family-person-block"><div class="family-person-heading"><strong>Enfant ${index + 1}</strong>${actions}</div><span>${escFamily(child.nom || '—')} ${escFamily(child.prenom || '')}</span><small>${birthDate}${birthPlace}${birthAct}</small></div>`;
    }

    function renderParentRow(parent, type) {
        return '<div class="family-person-block"><strong>' + type + '</strong><span>' + escFamily(parent.nom || '—') + ' ' + escFamily(parent.prenom || '') + '</span><small>' + escFamily(parent.telephone || 'Téléphone non renseigné') + '</small></div>';
    }

    function renderFamily(data) {
        if (!familyContent) return;
        const children = Array.from({ length: data.nombre_enfant }, (_, index) => data.children[index] || {});
        const childRows = children.length ? children.map((child, index) => renderChildRow(child, index)).join('') : '<div class="text-muted">Aucun enfant déclaré pour cet agent.</div>';
        const parentRows = ['Père', 'Mère'].map(type => renderParentRow(data.parents.find(item => item.type_parent === type) || {}, type)).join('');
        familyContent.innerHTML = `<div data-family-panel="children">${childRows}</div><div data-family-panel="parents" hidden>${parentRows}</div>`;
        document.querySelectorAll('#familyInfoSection [data-family-tab]').forEach(tab => tab.onclick = () => {
            document.querySelectorAll('#familyInfoSection [data-family-tab]').forEach(item => item.classList.toggle('active', item === tab));
            document.querySelectorAll('#familyInfoContent [data-family-panel]').forEach(panel => { panel.hidden = panel.dataset.familyPanel !== tab.dataset.familyTab; });
        });
    }
    function renderFamilyForm(data, activePanel = 'children') {
        const children = Array.from({ length: Math.max(1, Number(data.nombre_enfant) || 0) }, (_, index) => data.children[index] || {});
        const childOptions = children.map((child, index) => {
            const name = child.nom || child.prenom ? ' - ' + escFamily(child.nom || '') + ' ' + escFamily(child.prenom || '') : '';
            const placeholder = index === Number(data.nombre_enfant) ? ' - Nouvel enfant' : '';
            return '<option value="' + index + '">Enfant ' + (index + 1) + (name || placeholder) + '</option>';
        }).join('');
        const addChildButton = Number(data.nombre_enfant) > 0 ? ' <button type="button" class="btn-secondary-app" id="addFamilyChild"><i class="bi bi-plus"></i> Ajouter un enfant</button>' : '';
        const childSection = '<h4 class="family-subtitle">Enfant à renseigner</h4><div class="form-field"><label for="familyChildSelector">Sélectionner un enfant</label><select id="familyChildSelector">' + childOptions + '</select></div><div id="selectedChildFields" class="family-person-block"></div><button type="button" class="btn-primary-app" id="saveSelectedChild"><i class="bi bi-check"></i> Enregistrer l’enfant</button>' + addChildButton;
        const parentSection = '<h4 class="family-subtitle family-modal-subtitle">Parent à renseigner</h4><div class="form-field"><label for="familyParentSelector">Sélectionner un parent</label><select id="familyParentSelector"><option value="Père">Père</option><option value="Mère">Mère</option></select></div><div id="selectedParentFields" class="family-person-block"></div><button type="button" class="btn-primary-app" id="saveSelectedParent"><i class="bi bi-check"></i> Enregistrer et passer au suivant</button>';
        familyFormFields.innerHTML = `
            <div class="family-form-tabs" role="tablist" aria-label="Informations familiales">
                <button type="button" class="family-form-tab${activePanel === 'children' ? ' active' : ''}" role="tab" aria-selected="${activePanel === 'children'}" data-family-form-tab="children">Enfants</button>
                <button type="button" class="family-form-tab${activePanel === 'parents' ? ' active' : ''}" role="tab" aria-selected="${activePanel === 'parents'}" data-family-form-tab="parents">Parents</button>
            </div>
            <section data-family-form-panel="children"${activePanel === 'children' ? '' : ' hidden'}>${childSection}</section>
            <section data-family-form-panel="parents"${activePanel === 'parents' ? '' : ' hidden'}>${parentSection}</section>`;
        familyFormFields.querySelectorAll('[data-family-form-tab]').forEach(tab => {
            tab.addEventListener('click', () => {
                familyFormFields.querySelectorAll('[data-family-form-tab]').forEach(item => {
                    const selected = item === tab;
                    item.classList.toggle('active', selected);
                    item.setAttribute('aria-selected', String(selected));
                });
                familyFormFields.querySelectorAll('[data-family-form-panel]').forEach(panel => {
                    panel.hidden = panel.dataset.familyFormPanel !== tab.dataset.familyFormTab;
                });
            });
        });
        const selector = document.getElementById('familyChildSelector');
        const selectedChildFields = document.getElementById('selectedChildFields');
        const renderSelectedChild = () => {
            const index = Number(selector.value);
            const child = children[index] || {};
            const childSex = String(child.sexe || '').toUpperCase();
            const actRequired = child.id_enfant ? '' : ' required';
            const currentAct = child.acte_naissance_url ? `<small class="family-child-act-existing"><a href="${escFamily(child.acte_naissance_url)}" target="_blank" rel="noopener">Voir l’acte déjà enregistré</a></small>` : '';
            selectedChildFields.innerHTML = `<div class="form-grid">${familyInput('Nom', 'child_nom', child.nom, 'text')}${familyInput('Prénom', 'child_prenom', child.prenom, 'text')}<div class="form-field"><label for="childSex">Sexe</label><select id="childSex" name="child_sexe"><option value="">-</option><option value="M"${childSex === 'M' ? ' selected' : ''}>M</option><option value="F"${childSex === 'F' ? ' selected' : ''}>F</option></select></div>${familyInput('Date de naissance', 'child_date_naissance', child.date_naissance, 'date')}${familyInput('Lieu de naissance', 'child_lieu_naissance', child.lieu_naissance, 'text')}<div class="form-field full"><label for="childBirthAct">Acte de naissance${child.id_enfant ? '' : ' *'}</label><input id="childBirthAct" type="file" name="acte_naissance" accept="application/pdf,image/jpeg,image/png"${actRequired}><small class="photo-upload-hint">PDF, JPG ou PNG — 10 Mo maximum.</small>${currentAct}</div></div>`;
        };
        if (selector) { selector.addEventListener('change', renderSelectedChild); renderSelectedChild(); }
        document.getElementById('addFamilyChild')?.addEventListener('click', () => {
            const index = Number(familyData.nombre_enfant);
            children[index] = {};
            selector.add(new Option('Enfant ' + (index + 1) + ' - Nouvel enfant', String(index)));
            selector.value = String(index);
            renderSelectedChild();
        });
        document.getElementById('saveSelectedChild')?.addEventListener('click', async () => {
            const index = Number(selector.value); const formData = new FormData(); formData.append('id_agent', AGENT_ID); formData.append('action', 'save_child'); formData.append('child_index', index);
            const actInput = selectedChildFields.querySelector('input[name="acte_naissance"]');
            if (!actInput || !actInput.checkValidity()) { actInput?.reportValidity(); return; }
            selectedChildFields.querySelectorAll('input').forEach(input => {
                const fieldName = input.name.replace(/^child_/, '');
                if (input.type === 'file') {
                    if (input.files?.[0]) formData.append(input.name, input.files[0]);
                    return;
                }
                formData.append(fieldName, input.value);
            });
            try { await ANPN.fetchJSON('api/agent_family', { method: 'POST', body: formData }); const nextIndex = index + 1 < familyData.nombre_enfant ? index + 1 : index; ANPN.toast(`Enfant ${index + 1} enregistré`); familyData = await ANPN.fetchJSON(`api/agent_family?id_agent=${AGENT_ID}`); renderFamily(familyData); renderFamilyForm(familyData, 'children'); document.getElementById('familyChildSelector').value = String(nextIndex); document.getElementById('familyChildSelector').dispatchEvent(new Event('change')); }
            catch (error) { familyFormError.innerHTML = `<div class="form-error">${escFamily(error.message)}</div>`; }
        });
        const parentSelector = document.getElementById('familyParentSelector');
        const selectedParentFields = document.getElementById('selectedParentFields');
        const renderSelectedParent = () => { const type = parentSelector.value; const parent = data.parents.find(item => item.type_parent === type) || {}; selectedParentFields.innerHTML = `<div class="form-grid">${familyInput('Nom', 'parent_nom', parent.nom, 'text')}${familyInput('Prénom', 'parent_prenom', parent.prenom, 'text')}${familyInput('Téléphone', 'parent_telephone', parent.telephone, 'tel')}</div>`; };
        if (parentSelector) { parentSelector.addEventListener('change', renderSelectedParent); renderSelectedParent(); }
        document.getElementById('saveSelectedParent')?.addEventListener('click', async () => {
            const type = parentSelector.value; const formData = new FormData(); formData.append('id_agent', AGENT_ID); formData.append('action', 'save_parent'); formData.append('type_parent', type);
            selectedParentFields.querySelectorAll('input').forEach(input => formData.append(input.name.replace('parent_', ''), input.value));
            try { await ANPN.fetchJSON('api/agent_family', { method: 'POST', body: formData }); const nextType = type === 'Père' ? 'Mère' : 'Père'; ANPN.toast(`${type} enregistré`); familyData = await ANPN.fetchJSON(`api/agent_family?id_agent=${AGENT_ID}`); renderFamily(familyData); renderFamilyForm(familyData, 'parents'); document.getElementById('familyParentSelector').value = nextType; document.getElementById('familyParentSelector').dispatchEvent(new Event('change')); }
            catch (error) { familyFormError.innerHTML = `<div class="form-error">${escFamily(error.message)}</div>`; }
        });
    }
    function openFamilyForm() {
        if (!familyModal || !familyData) return;
        familyFormError.innerHTML = '';
        renderFamilyForm(familyData);
        familyModal.classList.add('open');
    }
    familyContent?.addEventListener('click', async event => {
        const editButton = event.target.closest('[data-edit-child-index]');
        if (editButton && canWrite) {
            openFamilyForm();
            const selector = document.getElementById('familyChildSelector');
            selector.value = editButton.dataset.editChildIndex;
            selector.dispatchEvent(new Event('change'));
            return;
        }

        const deleteButton = event.target.closest('[data-delete-child-id]');
        if (!deleteButton || !canWrite) return;
        const confirmed = await ANPN.confirm({
            title: 'Supprimer un enfant',
            message: 'Supprimer définitivement cet enfant et son acte de naissance ?',
            confirmText: 'Supprimer'
        });
        if (!confirmed) return;

        const body = new FormData();
        body.set('id_agent', AGENT_ID);
        body.set('action', 'delete_child');
        body.set('child_id', deleteButton.dataset.deleteChildId);
        try {
            await ANPN.fetchJSON('api/agent_family', { method: 'POST', body });
            familyData = await ANPN.fetchJSON(`api/agent_family?id_agent=${AGENT_ID}`);
            renderFamily(familyData);
            ANPN.toast('Enfant supprimé');
        } catch (error) {
            ANPN.toast(error.message, 'error');
        }
    });
    document.getElementById('openFamilyForm')?.addEventListener('click', openFamilyForm);
    document.querySelectorAll('[data-close-modal="familyModal"]').forEach(button => button.addEventListener('click', () => familyModal.classList.remove('open')));
    familyModal?.addEventListener('click', event => { if (event.target === familyModal) familyModal.classList.remove('open'); });
    familyForm?.addEventListener('submit', event => event.preventDefault());
    async function loadFamilyInfo() {
        if (!familyContent) return;
        try {
            familyData = await ANPN.fetchJSON(`api/agent_family?id_agent=${AGENT_ID}`);
            renderFamily(familyData);
        } catch (error) {
            familyContent.innerHTML = `<div class="form-error">Erreur de chargement : ${escFamily(error.message)}</div>`;
        }
    }
    loadFamilyInfo();
    // ---- Onglets dynamiques (chargés en AJAX depuis api/agent_sections.php) ----
    document.querySelectorAll('.section-card[data-group]').forEach(card => {
        const group = card.dataset.group;
        const content = card.querySelector('.tab-content');
        const sectionHeader = card.querySelector('.section-header');
        const tabs = card.querySelectorAll('.tab-item');

        function placeAddButtonInHeader() {
            sectionHeader?.querySelector('.dynamic-section-add')?.remove();
            const addButton = content.querySelector(':scope > .btn-record-add');
            if (!addButton || !sectionHeader) return;
            addButton.classList.add('dynamic-section-add', 'section-add');
            sectionHeader.appendChild(addButton);
        }

        async function loadTab(tab) {
            if (!content.innerHTML.trim()) {
                content.innerHTML = '<div class="text-muted"><i class="bi bi-arrow-repeat bi-spin"></i> Chargement...</div>';
            }
            try {
                const data = await ANPN.fetchJSON(`api/agent_sections?id=${AGENT_ID}&group=${group}&tab=${tab}`);
                content.innerHTML = data.html;
                placeAddButtonInHeader();
            } catch (e) {
                content.innerHTML = `<div class="form-error">Erreur de chargement : ${e.message}</div>`;
            }
        }

        tabs.forEach(tabEl => {
            tabEl.addEventListener('click', () => {
                tabs.forEach(t => t.classList.remove('active'));
                tabEl.classList.add('active');
                loadTab(tabEl.dataset.tab);
            });
        });

        // Chargement initial du premier onglet de chaque section
        if (tabs.length) loadTab(tabs[0].dataset.tab);
        card._reload = () => loadTab(card.querySelector('.tab-item.active').dataset.tab);
    });

    // ---- Impression / PDF ----
    document.getElementById('btnPrintDossier').addEventListener('click', () => window.print());

    // ---- Recherche d'un autre agent (redirige vers la liste filtrée) ----
    document.getElementById('searchAgentForm').addEventListener('submit', function (e) {
        e.preventDefault();
        const q = document.getElementById('searchAgentInput').value.trim();
        if (q) window.location.href = 'app?tab=agents&q=' + encodeURIComponent(q);
    });

    window.openAgentDocumentModal = function () {
        if (!canWrite) {
            ANPN.toast('Accès refusé : lecture seule', 'error');
            return;
        }
        const recordModal = document.getElementById('recordModal');
        if (!recordModal) return;
        if (typeof window.__anpnOpenRecord === 'function') {
            window.__anpnOpenRecord('document', {});
            return;
        }
        recordModal.classList.add('open');
    };

    // ---- Modal : Modifier le Dossier ----
    const editModal = document.getElementById('editAgentModal');
    const editButton = document.getElementById('btnEditAgent');
    if (editButton) {
        editButton.addEventListener('click', () => {
            editModal.classList.add('open');
        });
    }
    const addDocumentButton = document.getElementById('btnAddDocument');
    if (addDocumentButton) {
        addDocumentButton.addEventListener('click', function (e) {
            e.preventDefault();
            window.openAgentDocumentModal();
        });
    }
    document.querySelectorAll('[data-close-modal="editAgentModal"]').forEach(btn => {
        btn.addEventListener('click', () => editModal.classList.remove('open'));
    });
    editModal.addEventListener('click', e => { if (e.target === editModal) editModal.classList.remove('open'); });

    const editAgentForm = document.getElementById('editAgentForm');
    if (editAgentForm) {
        editAgentForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            const errorBox = document.getElementById('editAgentError');
            errorBox.innerHTML = '';
            const formData = buildEditAgentFormData(this);
            try {
                await ANPN.fetchJSON('api/agent_update', { method: 'POST', body: formData });
                ANPN.toast('Dossier mis à jour avec succès');
                editModal.classList.remove('open');
                window.openAgentDossier(AGENT_ID);
            } catch (err) {
                errorBox.innerHTML = `<div class="form-error">${err.message}</div>`;
            }
        });
    }

    // Aperçu de la photo dans le formulaire de modification.
    const editPhoto = document.getElementById('editAgentPhotoInput');
    const editPreview = document.getElementById('editAgentPhotoPreview');
    editPhoto.addEventListener('change', () => {
        const file = editPhoto.files[0]; if (!file) return;
        if (file.size > 3 * 1024 * 1024) { ANPN.toast('La photo dépasse 3 Mo', 'error'); editPhoto.value = ''; return; }
        const reader = new FileReader();
        reader.onload = event => {
            const result = event.target?.result;
            if (typeof result === 'string') {
                editPreview.innerHTML = `<img src="${result}" alt="Aperçu">`;
            }
        };
        reader.readAsDataURL(file);
    });

    // CRUD des données du dossier. Les boutons sont aussi présents dans le HTML chargé en AJAX.
    const recordModal = document.getElementById('recordModal');
    const recordForm = document.getElementById('recordForm');
    if (!recordForm || recordForm.dataset.initialized === '1') return;
    recordForm.dataset.initialized = '1';
    const recordFields = document.getElementById('recordFields');
    const recordSaveAndClose = document.getElementById('recordSaveAndClose');
    const documentViewerModal = document.getElementById('documentViewerModal');
    const documentViewerContent = document.getElementById('documentViewerContent');
    const documentViewerTitle = document.getElementById('documentViewerTitle');
    let currentKind = '';
    let closeAfterDocumentSave = false;

    function openDocumentViewer(link) {
        if (!documentViewerModal || !documentViewerContent) return;
        const url = link.href;
        const name = link.dataset.documentName || 'Document';
        const extension = url.split('?')[0].split('.').pop().toLowerCase();
        documentViewerTitle.textContent = name;
        documentViewerContent.innerHTML = '<div class="document-viewer-loading"><span class="page-loading-spinner" aria-hidden="true"></span><span>Chargement du document...</span></div>';
        const loadingIndicator = documentViewerContent.querySelector('.document-viewer-loading');
        const finishLoading = () => loadingIndicator?.remove();
        if (extension === 'pdf') {
            const frame = document.createElement('iframe');
            frame.src = url;
            frame.title = name;
            frame.className = 'document-viewer-frame';
            frame.addEventListener('load', finishLoading, { once: true });
            documentViewerContent.appendChild(frame);
        } else if (['jpg', 'jpeg', 'png', 'webp', 'gif'].includes(extension)) {
            const image = document.createElement('img');
            image.src = url;
            image.alt = name;
            image.className = 'document-viewer-image';
            image.addEventListener('load', finishLoading, { once: true });
            documentViewerContent.appendChild(image);
        } else {
            const message = document.createElement('p');
            message.className = 'text-muted';
            message.textContent = 'Ce type de document ne peut pas être prévisualisé.';
            documentViewerContent.appendChild(message);
        }
        documentViewerModal.classList.add('open');
    }

    document.addEventListener('click', event => {
        const link = event.target.closest('.document-view-link');
        if (!link) return;
        event.preventDefault();
        openDocumentViewer(link);
    }, { signal: dossierEventController.signal });
    document.querySelectorAll('[data-close-modal="documentViewerModal"]').forEach(button => button.addEventListener('click', () => documentViewerModal.classList.remove('open')));
    documentViewerModal?.addEventListener('click', event => { if (event.target === documentViewerModal) documentViewerModal.classList.remove('open'); });
    const addedDocumentTypes = new Set();
    const input = (label, name, value = '', type = 'text', extra = '') => `<div class="form-field"><label>${label}</label><input type="${type}" name="${name}" value="${String(value || '').replaceAll('&','&amp;').replaceAll('"','&quot;')}" ${extra}></div>`;
    const renderOptions = (values, selected) => values.map(value => {
        const selectedAttribute = String(value.id) === String(selected) ? ' selected' : '';
        return '<option value="' + value.id + '"' + selectedAttribute + '>' + value.libelle + '</option>';
    }).join('');
    const select = (label, name, values, selected = '') => '<div class="form-field"><label>' + label + '</label><select name="' + name + '"><option value="">-</option>' + renderOptions(values, selected) + '</select></div>';
    async function lookup(allContracts = false) { return ANPN.fetchJSON(`api/lookups?id_agent=${AGENT_ID}${allContracts ? '&all_contracts=true' : ''}`); }
    function reloadAgentDossier() {
        if (typeof window.openAgentDossier === 'function') {
            window.openAgentDossier(AGENT_ID);
        }
    }
    async function refreshDocumentsWidget() {
        const currentWidget = document.getElementById('documentsWidget');
        if (!currentWidget) return;
        const response = await fetch(`app?fragment=dossier&id=${AGENT_ID}`, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (window.ANPN.handleUnauthorized(response)) return;
        if (!response.ok) throw new Error('Impossible de rafraîchir la liste des documents.');
        const html = await response.text();
        const documentFragment = new DOMParser().parseFromString(html, 'text/html');
        const refreshedWidget = documentFragment.querySelector('#documentsWidget');
        if (!refreshedWidget) throw new Error('Liste des documents introuvable.');
        currentWidget.replaceWith(refreshedWidget);
    }

    // Notifie les autres vues que la GED a changé. Chaque vue décide ensuite
    // de rafraîchir uniquement son propre contenu avec une requête AJAX.
    function notifyDocumentChanged() {
        document.dispatchEvent(new CustomEvent('anpn:document-changed', {
            detail: { agentId: AGENT_ID }
        }));
    }
    function recordHiddenFields(data) {
        const requiredDocument = data.require_justificatif === '1' ? '1' : '0';
        return `<input type="hidden" name="id_agent" value="${AGENT_ID}"><input type="hidden" name="id" value="${data.id || ''}"><input type="hidden" name="require_justificatif" value="${requiredDocument}">`;
    }

    function renderSimpleRecord(kind, data, hidden) {
        if (kind === 'coord') {
            const labels = { adresse: 'Adresse', telephone: 'Téléphone', email: 'Email' };
            const type = data.field === 'email' ? 'email' : 'text';
            return hidden + `<input type="hidden" name="action" value="coord_save"><input type="hidden" name="field" value="${data.field}">` + input(labels[data.field], 'value', data.value, type);
        }
        if (kind === 'formation') {
            return hidden + '<input type="hidden" name="action" value="formation_save">' + input('Intitulé', 'intitule', data.intitule, 'text', 'required') + input('Organisme', 'organisme', data.organisme) + input('Date de début', 'date_debut', data.debut, 'date', 'required') + input('Date de fin', 'date_fin', data.fin, 'date');
        }
        const categories = ['Véhicule', 'Armement', 'Uniforme', 'Outils de travail'];
        const categoryOptions = categories.map(category => `<option ${category === data.categorie ? 'selected' : ''}>${category}</option>`).join('');
        return hidden + '<input type="hidden" name="action" value="equipement_save">' + `<div class="form-field"><label>Catégorie</label><select name="categorie">${categoryOptions}</select></div>` + input('Désignation', 'designation', data.designation, 'text', 'required') + input("Date d'attribution", 'date_attribution', data.attribution, 'date') + input('Date de retrait', 'date_retrait', data.retrait, 'date');
    }

    function bindLeaveRequirement(requireJustificatif) {
        const statusSelect = recordFields.querySelector('select[name="statut"]');
        const fileInput = recordFields.querySelector('input[name="justificatif_file"]');
        if (!statusSelect || !fileInput) return;
        const update = () => { fileInput.required = requireJustificatif || ['Congé', 'Permission'].includes(statusSelect.value); };
        statusSelect.addEventListener('change', update);
        update();
    }

    async function renderPeriodRecord(kind, data, hidden) {
        const isLeave = kind === 'conge';
        const requireJustificatif = isLeave || data.require_justificatif === '1';
        const leaveStatus = isLeave ? '<div class="form-field full"><label for="leaveStatus">Type</label><select id="leaveStatus" name="statut" required><option value="Congé">Congé</option><option value="Permission">Permission</option></select></div>' : '';
        let contractFields = '';
        if (!isLeave) {
            const fields = await lookup(data.all_contracts === 'true');
            const selectedPoste = data.poste_id || fields.postes.find(poste => poste.libelle === data.poste)?.id || '';
            contractFields = select('Poste', 'id_poste', fields.postes, selectedPoste) + select('Contrat', 'id_contrat', fields.contrats, data.contrat) + select('Affectation', 'id_affectation', fields.affectations, data.affectation) + '<div class="form-field full"><label>Contrat physique</label><input type="file" name="contract_file" accept="application/pdf,image/jpeg,image/png"></div>';
        }
        let justification = '';
        if (isLeave) {
            const requiredAttribute = requireJustificatif ? ' required' : '';
            justification = `<div class="form-field full"><label>Justificatif${requireJustificatif ? ' *' : ''}</label><input type="file" name="justificatif_file" accept="application/pdf,image/jpeg,image/png"${requiredAttribute}></div>`;
        }
        recordFields.innerHTML = hidden + leaveStatus + '<input type="hidden" name="action" value="periode_save">' + contractFields + input('Date de début', 'date_debut', data.debut, 'date', 'required') + input('Date de fin', 'date_fin', data.fin, 'date') + justification;
        bindLeaveRequirement(requireJustificatif);
    }

    async function renderDocumentRecord(data, hidden) {
        const lookupData = await lookup();
        const documentTypes = Array.isArray(lookupData.document_types) ? lookupData.document_types : [];
        const selectedType = documentTypes.find(type => String(type.libelle) === String(data.docType) || String(type.id) === String(data.docType));
        const typeField = documentTypes.length ? select('Type du document', 'type_doc', documentTypes, selectedType?.id || '') : '<div class="form-field"><label>Type</label><select name="type_doc" required disabled><option value="">Erreur : aucun type disponible</option></select></div>';
        const contractFields = '<div class="form-grid contract-document-fields" style="display:none">' + select('Poste', 'id_poste', lookupData.postes, '') + select('Contrat', 'id_contrat', lookupData.contrats, '') + select('Affectation', 'id_affectation', lookupData.affectations, '') + input('Date de début', 'date_debut', '', 'date') + input('Date de fin', 'date_fin', '', 'date') + '</div>';
        const addedTypes = data.id ? '' : '<div class="added-document-types" id="addedDocumentTypes"><strong>Types déjà ajoutés</strong><span class="text-muted">Aucun pour le moment.</span></div>';
        const fileLabel = data.id ? ' (laisser vide pour conserver)' : 's';
        const multiple = data.id ? '' : 'multiple required';
        recordFields.innerHTML = addedTypes + hidden + '<input type="hidden" name="action" value="document_save">' + input('Nom du document', 'nom_doc', data.name || '') + typeField + `<div class="form-field full"><label>Fichier${fileLabel}</label><input type="file" name="file" accept="application/pdf,image/jpeg,image/png" ${multiple}></div>` + contractFields;
        const typeSelect = recordFields.querySelector('select[name="type_doc"]');
        const contractContainer = recordFields.querySelector('.contract-document-fields');
        const contractSelect = recordFields.querySelector('select[name="id_contrat"]');
        const startDate = recordFields.querySelector('input[name="date_debut"]');
        const updateContract = () => {
            const isContract = typeSelect?.selectedOptions[0]?.textContent.trim().toLowerCase() === 'contrat';
            contractContainer.style.display = isContract ? 'grid' : 'none';
            if (contractSelect) contractSelect.required = isContract;
            if (startDate) startDate.required = isContract;
        };
        typeSelect?.addEventListener('change', updateContract);
        updateContract();
    }

    async function openRecord(kind, data = {}) {
        if (!canWrite) { ANPN.toast('Accès refusé : lecture seule', 'error'); return; }
        if (kind === 'document' && !data.id) addedDocumentTypes.clear();
        currentKind = kind;
        recordForm.reset();
        showRecordError('');
        closeAfterDocumentSave = false;
        if (recordSaveAndClose) recordSaveAndClose.hidden = !(kind === 'document' && !data.id);
        let title = data.id ? 'Modifier' : 'Ajouter';
        if (kind === 'document') title = 'Ajouter un document';
        if (kind === 'conge') title = 'Ajouter un congé ou une permission';
        document.getElementById('recordModalTitle').textContent = title;
        const hidden = recordHiddenFields(data);
        if (['coord', 'formation', 'equipement'].includes(kind)) recordFields.innerHTML = renderSimpleRecord(kind, data, hidden);
        if (kind === 'periode' || kind === 'conge') await renderPeriodRecord(kind, data, hidden);
        if (kind === 'document') await renderDocumentRecord(data, hidden);
        recordModal.classList.add('open');
    }
    window.__anpnOpenRecord = openRecord;

    function showRecordError(message) {
        const errorBox = document.getElementById('recordError');
        if (!errorBox) return;
        errorBox.innerHTML = message ? `<div class="form-error">${message}</div>` : '';
    }

    function openConfirmDialog(options) {
        return new Promise(resolve => {
            const modal = document.getElementById('confirmModal');
            const title = document.getElementById('confirmModalTitle');
            const message = document.getElementById('confirmModalMessage');
            const inputContainer = document.getElementById('confirmModalInputContainer');
            const inputLabel = document.getElementById('confirmModalInputLabel');
            const inputField = document.getElementById('confirmModalInput');
            const confirmButton = document.getElementById('confirmModalConfirm');
            const cancelButton = document.getElementById('confirmModalCancel');

            title.textContent = options.title || 'Confirmation';
            message.textContent = options.message || '';
            confirmButton.textContent = options.confirmText || 'Confirmer';
            cancelButton.textContent = options.cancelText || 'Annuler';
            if (options.showInput) {
                inputContainer.style.display = 'block';
                inputLabel.textContent = options.inputLabel || 'Valeur';
                inputField.value = options.inputValue || '';
                inputField.placeholder = options.inputPlaceholder || '';
                inputField.focus();
            } else {
                inputContainer.style.display = 'none';
            }

            const onClose = result => {
                modal.classList.remove('open');
                confirmButton.removeEventListener('click', onConfirm);
                cancelButton.removeEventListener('click', onCancel);
                modal.removeEventListener('click', onBackdropClick);
                resolve(result);
            };
            const onConfirm = () => onClose({ confirmed: true, value: inputField.value.trim() });
            const onCancel = () => onClose({ confirmed: false });
            const onBackdropClick = e => { if (e.target === modal) onCancel(); };

            confirmButton.addEventListener('click', onConfirm);
            cancelButton.addEventListener('click', onCancel);
            modal.addEventListener('click', onBackdropClick);
            modal.classList.add('open');
        });
    }

    async function deleteRecord(del) {
        const response = await openConfirmDialog({
            title: 'Confirmer la suppression',
            message: 'Supprimer définitivement cet élément ?',
            confirmText: 'Supprimer'
        });
        if (!response.confirmed) return;
        const formData = new FormData();
        formData.append('action', 'delete');
        formData.append('id_agent', AGENT_ID);
        formData.append('type', del.dataset.kind);
        formData.append('id', del.dataset.id);
        try {
            await ANPN.fetchJSON('api/agent_records', { method: 'POST', body: formData });
            ANPN.toast('Élément supprimé');
            if (del.dataset.kind === 'document') notifyDocumentChanged();
            reloadAgentDossier();
        } catch (error) {
            ANPN.toast(error.message, 'error');
        }
    }

    async function handleRecordClick(event) {
        const alertToggle = event.target.closest('.alert-more-toggle');
        if (alertToggle) {
            alertToggle.nextElementSibling?.classList.toggle('show');
            return;
        }
        const addButton = event.target.closest('.btn-record-add');
        const editButton = event.target.closest('.record-edit');
        const deleteButton = event.target.closest('.record-delete');
        const actionButton = addButton || editButton;
        if (actionButton) {
            await openRecord(actionButton.dataset.kind, { ...actionButton.dataset });
            return;
        }
        if (deleteButton) await deleteRecord(deleteButton);
    }

    document.addEventListener('click', async event => {
        if (!canWrite) {
            event.target.closest('.alert-more-toggle')?.nextElementSibling?.classList.toggle('show');
            return;
        }
        await handleRecordClick(event);
    }, { signal: dossierEventController.signal });

    document.querySelectorAll('[data-close-modal="recordModal"]').forEach(b=>b.addEventListener('click',()=>{recordModal.classList.remove('open');}));
    recordModal.addEventListener('click',e=>{if(e.target===recordModal){recordModal.classList.remove('open');}});
    async function saveNewDocuments() {
                const fileInput = recordForm.querySelector('input[name="file"]');
                const files = [...(fileInput?.files || [])];
                if (!files.length) throw new Error('Sélectionnez au moins un fichier.');
                const typeSelect = recordForm.querySelector('select[name="type_doc"]');
                const nameInput = recordForm.querySelector('input[name="nom_doc"]');
                for (const file of files) {
                    const formData = new FormData(recordForm);
                    formData.delete('file');
                    formData.set('nom_doc', nameInput.value.trim() || file.name.replace(/\.[^.]+$/, ''));
                    formData.append('file', file, file.name);
                    await ANPN.fetchJSON('api/agent_records', { method: 'POST', body: formData });
                }
                ANPN.toast(`${files.length} document(s) enregistré(s)`);
                await refreshDocumentsWidget();
                notifyDocumentChanged();
                const selectedTypeLabel = typeSelect?.selectedOptions[0]?.textContent.trim();
                if (selectedTypeLabel) {
                    addedDocumentTypes.add(selectedTypeLabel);
                    const addedTypesPanel = document.getElementById('addedDocumentTypes');
                    if (addedTypesPanel) {
                        addedTypesPanel.innerHTML = '<strong>Types déjà ajoutés</strong>' + [...addedDocumentTypes].map(type => `<span class="added-document-type"><i class="bi bi-check"></i> ${type}</span>`).join('');
                    }
                }
                recordFields.querySelectorAll('.form-success').forEach(status => status.remove());
                const uploadStatus = document.createElement('div');
                uploadStatus.className = 'form-success';
                uploadStatus.textContent = `${files.length} document(s) enregistré(s). Sélectionnez le type suivant.`;
                recordFields.prepend(uploadStatus);
                nameInput.value = '';
                fileInput.value = '';
                if (typeSelect && typeSelect.options.length > 1) {
                    const nextIndex = (typeSelect.selectedIndex + 1) % typeSelect.options.length;
                    typeSelect.selectedIndex = nextIndex === 0 ? 1 : nextIndex;
                    typeSelect.dispatchEvent(new Event('change'));
                }
                if (closeAfterDocumentSave) {
                    closeAfterDocumentSave = false;
                    recordModal.classList.remove('open');
                }
    }

    async function submitRecord() {
        const isNewDocument = currentKind === 'document' && !recordForm.querySelector('input[name="id"]').value;
        if (isNewDocument) {
            await saveNewDocuments();
            return;
        }
        await ANPN.fetchJSON('api/agent_records', { method: 'POST', body: new FormData(recordForm) });
        ANPN.toast('Enregistré avec succès');
        if (currentKind === 'document') {
            await refreshDocumentsWidget();
            notifyDocumentChanged();
        }
        recordModal.classList.remove('open');
        reloadAgentDossier();
    }

    recordForm.addEventListener('submit', async event => {
        event.preventDefault();
        showRecordError('');
        try {
            await submitRecord();
        } catch (error) {
            showRecordError(error.message);
        }
    });
    recordSaveAndClose?.addEventListener('click', () => {
        closeAfterDocumentSave = true;
        recordForm.requestSubmit();
    });

};

if (window.AGENT_ID !== undefined) {
    window.initDossierAgent(window.AGENT_ID);
} else {
    const agentMetadata = document.querySelector('[data-agent-id]');
    if (agentMetadata?.dataset.agentId) {
        window.initDossierAgent(Number(agentMetadata.dataset.agentId));
    }
}
