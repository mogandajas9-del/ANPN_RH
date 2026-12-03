/** Gère l’espace dédié aux structures organisationnelles. */
(function () {
    function initializeStructures() {
        const page = document.querySelector('[data-structures-page]');
        const modal = document.getElementById('orgStructureModal');
        const servicesModal = document.getElementById('orgServicesModal');
        const form = document.getElementById('orgStructureForm');
        if (!page || !modal || !servicesModal || !form) return;

        const title = document.getElementById('orgStructureModalTitle');
        const servicesTitle = document.getElementById('orgServicesModalTitle');
        const servicesList = document.getElementById('orgServicesModalList');
        const actionInput = document.getElementById('orgStructureAction');
        const idInput = document.getElementById('orgStructureId');
        const apiTypeInput = document.getElementById('orgStructureApiType');
        const structureTypeInput = document.getElementById('orgStructureType');
        const nameInput = document.getElementById('orgStructureName');
        const parentField = document.getElementById('orgStructureParentField');
        const parentSelect = document.getElementById('orgStructureParent');
        const errorContainer = document.getElementById('orgStructureError');
        const submitButton = form.querySelector('[type="submit"]');
        if (!title || !servicesTitle || !servicesList || !submitButton) return;
        let servicesModalTrigger = null;
        const structureLabels = {
            direction: 'une direction',
            cellule: 'une cellule',
            parc: 'un parc national',
            agence: 'une agence'
        };

        function closeModal() {
            modal.classList.remove('open');
        }

        function closeServicesModal() {
            servicesModal.classList.remove('open');
            if (servicesModalTrigger) servicesModalTrigger.focus();
            servicesModalTrigger = null;
        }

        function openServicesModal(trigger, templateId, modalTitle) {
            const template = document.getElementById(templateId);
            if (!template) {
                ANPN.toast('Impossible de charger les services de cette direction.', 'error');
                return;
            }

            servicesModalTrigger = trigger;
            servicesTitle.textContent = modalTitle;
            servicesList.replaceChildren(template.content.cloneNode(true));
            servicesModal.classList.add('open');
            servicesModal.querySelector('[data-close-services-modal]').focus();
        }

        function openModal(button) {
            closeServicesModal();
            const action = button.dataset.structureAction;
            const apiType = button.dataset.apiType;
            const structureType = button.dataset.structureType || apiType;
            const label = apiType === 'service' ? 'un service' : structureLabels[structureType] || 'une structure';

            actionInput.value = action;
            idInput.value = button.dataset.id || '';
            apiTypeInput.value = apiType;
            structureTypeInput.value = structureType;
            nameInput.value = button.dataset.libelle || '';
            parentField.hidden = apiType !== 'service';
            parentSelect.required = apiType === 'service';
            parentSelect.value = button.dataset.parentId || '';
            errorContainer.innerHTML = '';
            title.textContent = (action === 'add' ? 'Ajouter ' : 'Modifier ') + label;
            modal.classList.add('open');
            nameInput.focus();
        }

        page.addEventListener('click', async event => {
            const closeButton = event.target.closest('[data-close-structure-modal]');
            if (closeButton) {
                closeModal();
                return;
            }
            if (event.target === modal) {
                closeModal();
                return;
            }

            const closeServicesButton = event.target.closest('[data-close-services-modal]');
            if (closeServicesButton) {
                closeServicesModal();
                return;
            }
            if (event.target === servicesModal) {
                closeServicesModal();
                return;
            }

            const directionButton = event.target.closest('[data-open-direction]');
            if (directionButton && page.contains(directionButton)) {
                const directionId = directionButton.dataset.directionId;
                openServicesModal(
                    directionButton,
                    `orgDirectionServices-${directionId}`,
                    `Services — ${directionButton.dataset.directionName}`
                );
                return;
            }

            const unassignedServicesButton = event.target.closest('[data-open-unassigned-services]');
            if (unassignedServicesButton && page.contains(unassignedServicesButton)) {
                openServicesModal(unassignedServicesButton, 'orgUnassignedServices', 'Services non rattachés');
                return;
            }

            const button = event.target.closest('[data-structure-action]');
            if (!button || !page.contains(button)) return;

            if (button.dataset.structureAction !== 'delete') {
                openModal(button);
                return;
            }

            const apiType = button.dataset.apiType;
            const label = apiType === 'service' ? 'le service' : 'la structure';
            const name = button.dataset.libelle || 'sélectionnée';
            if (!window.confirm(`Supprimer ${label} « ${name} » ?`)) return;

            closeServicesModal();
            const body = new FormData();
            body.set('action', 'delete');
            body.set('type', apiType);
            body.set('id', button.dataset.id || '');
            try {
                await ANPN.fetchJSON('api/parametres_manage', { method: 'POST', body });
                ANPN.toast('Élément supprimé avec succès');
                await ANPN.refreshCurrentTab();
            } catch (error) {
                ANPN.toast(error.message, 'error');
            }
        });

        form.addEventListener('submit', async event => {
            event.preventDefault();
            errorContainer.innerHTML = '';
            submitButton.disabled = true;
            try {
                await ANPN.fetchJSON('api/parametres_manage', {
                    method: 'POST',
                    body: new FormData(form)
                });
                closeModal();
                ANPN.toast(actionInput.value === 'add' ? 'Structure ajoutée' : 'Structure modifiée');
                const refreshed = await ANPN.refreshCurrentTab();
                if (!refreshed) ANPN.toast('Enregistrée, mais impossible de rafraîchir la liste.', 'error');
            } catch (error) {
                const message = document.createElement('div');
                message.className = 'form-error';
                message.textContent = error.message;
                errorContainer.replaceChildren(message);
            } finally {
                submitButton.disabled = false;
            }
        });
    }

    window.ANPN.registerTabInitializer('structures', initializeStructures);
    initializeStructures();
})();
