/** Gère les référentiels, les directions/services et les utilisateurs des Paramètres. */
function reloadParametersPage() {
    if (window.ANPN && typeof window.ANPN.refreshPanelFragment === 'function') {
        return window.ANPN.refreshPanelFragment('parametres');
    }
    return false;
}

function initParametres() {
    const paramModal = document.getElementById('paramModal');
    const paramForm = document.getElementById('paramForm');
    const paramTitle = document.getElementById('paramModalTitle');
    const paramAction = document.getElementById('paramAction');
    const paramId = document.getElementById('paramId');
    const paramLibelle = document.getElementById('paramLibelle');
    const paramLabel = document.getElementById('paramLabel');
    const paramFormBody = paramForm?.querySelector('.app-modal-body');
    const posteStructureField = document.getElementById('paramPosteStructureField');
    const posteStructure = document.getElementById('paramPosteStructure');
    const paramDirectionField = document.getElementById('paramDirectionField');
    const paramDirection = document.getElementById('paramDirection');
    const paramError = document.getElementById('paramError');
    const userModal = document.getElementById('userModal');
    const userForm = document.getElementById('userForm');
    const userModalTitle = document.getElementById('userModalTitle');
    const userError = document.getElementById('userError');
    const userId = document.getElementById('userId');
    const userAction = document.getElementById('userAction');
    const userSelectField = document.getElementById('userSelectField');
    const userSelect = document.getElementById('userSelect');
    const userPrenom = document.getElementById('userPrenom');
    const userNom = document.getElementById('userNom');
    const userEmail = document.getElementById('userEmail');
    const userRole = document.getElementById('userRole');
    const userPassword = document.getElementById('userPassword');
    const userPasswordConfirmation = document.getElementById('userPasswordConfirmation');
    const btnAddUser = document.getElementById('btnAddUser');
    const btnEditUser = document.getElementById('btnEditUser');
    const confirmModal = document.getElementById('confirmModal');
    const roleAccessModal = document.getElementById('roleAccessModal');
    const confirmTitle = document.getElementById('confirmModalTitle');
    const confirmMessage = document.getElementById('confirmModalMessage');
    const confirmConfirm = document.getElementById('confirmModalConfirm');
    const confirmCancel = document.getElementById('confirmModalCancel');
    let currentDeleteItem = null;
    let currentType = 'contrat';
    function ensureStructureTypeField() {
        let field = document.getElementById('paramStructureTypeField');
        if (field || !paramFormBody) return field;
        field = document.createElement('div');
        field.id = 'paramStructureTypeField';
        field.className = 'form-field';
        field.innerHTML = '<label for="paramStructureType">Type de structure</label><select name="type_structure" id="paramStructureType"><option value="direction">Direction</option><option value="cellule">Cellule</option><option value="parc">Parc</option><option value="agence">Agence</option></select>';
        paramFormBody.insertBefore(field, paramLibelle.closest('.form-field'));
        return field;
    }

    document.querySelectorAll('[data-close-modal]').forEach(btn => {
        btn.addEventListener('click', function () {
            const modalId = this.dataset.closeModal;
            const modal = document.getElementById(modalId);
            if (modal) modal.classList.remove('open');
        });
    });

    [paramModal, userModal, confirmModal, roleAccessModal].forEach(modal => {
        if (modal) {
            modal.addEventListener('click', e => {
                if (e.target === modal) modal.classList.remove('open');
            });
        }
    });

    function openUserModal(mode, data = {}) {
        userModalTitle.textContent = mode === 'edit' ? 'Modifier un utilisateur' : 'Ajouter un utilisateur';
        userError.innerHTML = '';
        userSelectField.style.display = mode === 'select' ? 'block' : 'none';
        userPassword.required = mode === 'add';
        userPasswordConfirmation.required = mode === 'add';

        if (mode === 'select') {
            userId.value = '';
            userAction.value = 'select';
            userPrenom.value = '';
            userNom.value = '';
            userEmail.value = '';
            if (userRole) userRole.value = '';
            userPassword.value = '';
            userPasswordConfirmation.value = '';
            if (userSelect) userSelect.value = '';
        } else {
            userId.value = data.id || '';
            userAction.value = mode;
            userPrenom.value = data.prenom || '';
            userNom.value = data.nom || '';
            userEmail.value = data.email || '';
            if (userRole) userRole.value = data.role || '';
            userPassword.value = '';
            userPasswordConfirmation.value = '';
        }

        userModal.classList.add('open');
        if (mode === 'select' && userSelect) {
            userSelect.focus();
        } else {
            userPrenom.focus();
        }
    }

    if (btnAddUser) {
        btnAddUser.addEventListener('click', function () {
            openUserModal('add');
        });
    }

    if (btnEditUser) {
        btnEditUser.addEventListener('click', function () {
            openUserModal('select');
        });
    }

    if (userModal) {
        userModal.addEventListener('click', e => {
            if (e.target === userModal) userModal.classList.remove('open');
        });
    }

    document.querySelectorAll('[data-kind$="-add"]').forEach(btn => {
        btn.addEventListener('click', function () {
            const kind = this.dataset.kind;
            currentType = kind.split('-')[0];
            paramTitle.textContent = 'Ajouter';
            paramAction.value = 'add';
            paramId.value = '';
            paramLibelle.value = '';
            paramError.innerHTML = '';

            if (currentType === 'contrat') {
                paramLabel.textContent = 'Libellé du contrat';
            } else if (currentType === 'poste') {
                paramLabel.textContent = 'Libellé du poste';
            } else if (currentType === 'document') {
                paramLabel.textContent = 'Libellé du type de document';
            } else if (currentType === 'direction') {
                paramLabel.textContent = 'Nom de la structure';
            } else {
                paramLabel.textContent = 'Libellé du service';
            }
            const structureTypeField = currentType === 'direction' ? ensureStructureTypeField() : document.getElementById('paramStructureTypeField');
            if (structureTypeField) structureTypeField.hidden = currentType !== 'direction';
            if (currentType === 'direction') document.getElementById('paramStructureType').value = 'direction';
            if (posteStructureField) posteStructureField.hidden = currentType !== 'poste';
            if (posteStructure) posteStructure.value = '';
            paramDirectionField.hidden = currentType !== 'service';
            if (paramDirection) paramDirection.value = this.dataset.direction || '';
            if (paramDirection) paramDirection.required = currentType === 'service';

            paramModal.classList.add('open');
            paramLibelle.focus();
        });
    });

    document.querySelectorAll('[data-kind$="-edit"]:not([data-kind="utilisateur-edit"])').forEach(btn => {
        btn.addEventListener('click', function () {
            const kind = this.dataset.kind;
            currentType = kind.split('-')[0];
            paramTitle.textContent = 'Modifier';
            paramAction.value = 'edit';
            paramId.value = this.dataset.id;
            paramLibelle.value = this.dataset.libelle;
            paramError.innerHTML = '';

            if (currentType === 'contrat') {
                paramLabel.textContent = 'Libellé du contrat';
            } else if (currentType === 'poste') {
                paramLabel.textContent = 'Libellé du poste';
            } else if (currentType === 'document') {
                paramLabel.textContent = 'Libellé du type de document';
            } else if (currentType === 'direction') {
                paramLabel.textContent = 'Nom de la structure';
            } else {
                paramLabel.textContent = 'Libellé du service';
            }
            const structureTypeField = currentType === 'direction' ? ensureStructureTypeField() : document.getElementById('paramStructureTypeField');
            if (structureTypeField) structureTypeField.hidden = currentType !== 'direction';
            if (currentType === 'direction') document.getElementById('paramStructureType').value = this.dataset.structureType || 'direction';
            if (posteStructureField) posteStructureField.hidden = currentType !== 'poste';
            if (posteStructure) posteStructure.value = this.dataset.structure || '';
            paramDirectionField.hidden = currentType !== 'service';
            if (paramDirection) paramDirection.value = this.dataset.direction || '';
            if (paramDirection) paramDirection.required = currentType === 'service';

            paramModal.classList.add('open');
            paramLibelle.focus();
        });
    });

    document.querySelectorAll('[data-kind$="-delete"]').forEach(btn => {
        btn.addEventListener('click', function () {
            const kind = this.dataset.kind;
            const id = this.dataset.id;
            const libelle = this.dataset.libelle;

            currentDeleteItem = { kind, id, libelle };

            let typeText = 'service';
            if (kind.includes('utilisateur')) typeText = 'utilisateur';
            else if (kind.includes('contrat')) typeText = 'contrat';
            else if (kind.includes('poste')) typeText = 'poste';
            else if (kind.includes('direction')) typeText = 'direction';
            else if (kind.includes('document')) typeText = 'type de document';
            confirmTitle.textContent = 'Supprimer ' + typeText;
            confirmMessage.textContent = `Êtes-vous sûr de vouloir supprimer "${libelle}" ?`;
            confirmModal.classList.add('open');
        });
    });

    document.querySelectorAll('.utilisateur-edit').forEach(btn => {
        btn.addEventListener('click', function () {
            openUserModal('edit', {
                id: this.dataset.id,
                prenom: this.dataset.prenom,
                nom: this.dataset.nom,
                email: this.dataset.email,
                role: this.dataset.role,
            });
        });
    });

    if (confirmConfirm) {
        confirmConfirm.addEventListener('click', async () => {
            if (!currentDeleteItem) return;

            const { kind, id } = currentDeleteItem;
            // Le type métier est séparé du suffixe visuel -delete.
            const type = kind.replace(/-(?:add|edit|delete)$/, '').toLowerCase();

            try {
                const fd = new FormData();
                fd.append('action', 'delete');
                fd.append('type', type);
                fd.append('id', id);

                await ANPN.fetchJSON('api/parametres_manage', {
                    method: 'POST',
                    body: fd
                });

                ANPN.toast('Élément supprimé avec succès');
                confirmModal.classList.remove('open');
                currentDeleteItem = null;
                reloadParametersPage();
            } catch (err) {
                ANPN.toast(err.message, 'error');
            }
        });
    }

    if (confirmCancel) {
        confirmCancel.addEventListener('click', () => {
            confirmModal.classList.remove('open');
            currentDeleteItem = null;
        });
    }

    if (paramForm) {
        paramForm.addEventListener('submit', async e => {
            e.preventDefault();
            paramError.innerHTML = '';

            const action = paramAction.value;
            const id = paramId.value;
            const libelle = paramLibelle.value.trim();

            if (!libelle) {
                paramError.innerHTML = '<div class="form-error">Le libellé ne peut pas être vide</div>';
                return;
            }

            try {
                const fd = new FormData();
                fd.append('action', action);
                fd.append('type', currentType);
                if (id) fd.append('id', id);
                fd.append('libelle', libelle);
                if (currentType === 'direction') {
                    fd.append('type_structure', document.getElementById('paramStructureType')?.value || 'direction');
                }
                if (currentType === 'poste' && posteStructure) fd.append('id_structure', posteStructure.value);
                if (currentType === 'service' && paramDirection) fd.append('id_direction', paramDirection.value);
                await ANPN.fetchJSON('api/parametres_manage', {
                    method: 'POST',
                    body: fd
                });
            } catch (err) {
                paramError.innerHTML = `<div class="form-error">${err.message}</div>`;
                return;
            }

            ANPN.toast(action === 'add' ? 'Élément ajouté' : 'Élément modifié');
            paramModal.classList.remove('open');
            try {
                const refreshed = await reloadParametersPage();
                if (!refreshed) throw new Error('Impossible d’actualiser les paramètres.');
            } catch (error) {
                ANPN.toast(`Enregistré, mais l’affichage n’a pas pu être actualisé : ${error.message}`, 'error');
            }
        });
    }

    if (userForm) {
        userForm.addEventListener('submit', async e => {
            e.preventDefault();
            userError.innerHTML = '';

            const action = userAction.value || 'add';
            const id = userId.value;
            const selectedUserId = userSelect ? userSelect.value : '';
            const prenom = userPrenom.value.trim();
            const nom = userNom.value.trim();
            const email = userEmail.value.trim();
            const role = userRole ? userRole.value : '';
            const motDePasse = userPassword.value;
            const confirmationMotDePasse = userPasswordConfirmation.value;

            if (action === 'select') {
                if (!selectedUserId) {
                    userError.innerHTML = '<div class="form-error">Veuillez sélectionner un utilisateur.</div>';
                    return;
                }

                const option = userSelect.querySelector(`option[value="${selectedUserId}"]`);
                if (!option) {
                    userError.innerHTML = '<div class="form-error">Utilisateur sélectionné invalide.</div>';
                    return;
                }

                openUserModal('edit', {
                    id: selectedUserId,
                    prenom: option.dataset.prenom || '',
                    nom: option.dataset.nom || '',
                    email: option.dataset.email || '',
                    role: option.dataset.role || '',
                });
                return;
            }

            if (!prenom || !nom || !email || !role || (action === 'add' && !motDePasse)) {
                userError.innerHTML = '<div class="form-error">Tous les champs requis doivent être remplis</div>';
                return;
            }

            if ((action === 'add' || motDePasse || confirmationMotDePasse) && motDePasse !== confirmationMotDePasse) {
                userError.innerHTML = '<div class="form-error">Les mots de passe ne correspondent pas.</div>';
                userPasswordConfirmation.focus();
                return;
            }

            if (action === 'edit' && !id) {
                userError.innerHTML = '<div class="form-error">Impossible de déterminer l’utilisateur à modifier</div>';
                return;
            }

            try {
                const fd = new FormData();
                fd.append('action', action);
                fd.append('type', 'utilisateur');
                if (id) fd.append('id', id);
                fd.append('prenom', prenom);
                fd.append('nom', nom);
                fd.append('email', email);
                fd.append('role_id', role);
                if (action === 'add' || motDePasse) {
                    fd.append('mot_de_passe', motDePasse);
                    fd.append('confirmation_mot_de_passe', confirmationMotDePasse);
                }

                await ANPN.fetchJSON('api/parametres_manage', {
                    method: 'POST',
                    body: fd
                });

                ANPN.toast(action === 'add' ? 'Utilisateur ajouté' : 'Utilisateur modifié');
                userModal.classList.remove('open');
                userPasswordConfirmation.value = '';
                reloadParametersPage();
            } catch (err) {
                userError.innerHTML = `<div class="form-error">${err.message}</div>`;
            }
        });
    }

    const btnRefresh = document.getElementById('btnRefresh');
    if (btnRefresh) {
        btnRefresh.addEventListener('click', () => {
            reloadParametersPage();
        });
    }

    const rolesList = document.getElementById('rolesList');
    const rolePermsArea = document.getElementById('rolePermsArea');
    const addRoleButton = document.getElementById('btnAddRole');
    const roleModal = document.getElementById('roleModal');
    const roleForm = document.getElementById('roleForm');
    const roleName = document.getElementById('roleName');
    const roleDescription = document.getElementById('roleDescription');
    const roleError = document.getElementById('roleError');
    const roleSpacePermissionList = document.getElementById('roleSpacePermissionList');
    const rolePermissionList = document.getElementById('rolePermissionList');
    const roleActionPermissionSection = document.getElementById('roleActionPermissionSection');
    const roleAccessTitle = document.getElementById('roleAccessTitle');

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, character => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        })[character]);
    }

    function rolePermissionLabel(permission) {
        const description = String(permission.description || '').trim();
        if (description) return description;

        return String(permission.libelle || '')
            .replace(/[._-]+/g, ' ')
            .replace(/\b[a-z]/g, character => character.toUpperCase());
    }

    async function loadRolePermissionOptions() {
        if (!rolePermissionList || !roleSpacePermissionList) return;

        try {
            const data = await ANPN.fetchJSON('api/rbac_manage');
            const permissions = data.permissions || [];
            const spacePermissions = permissions.filter(permission => /^spaces\.[a-z_]+\.view$/.test(permission.libelle));
            const actionPermissions = permissions.filter(permission => !spacePermissions.includes(permission));

            if (!spacePermissions.length) {
                roleSpacePermissionList.innerHTML = '<div class="text-muted">Aucun espace disponible.</div>';
            } else {
                roleSpacePermissionList.innerHTML = spacePermissions.map(permission => `
                    <label class="role-permission-option">
                        <input type="checkbox" name="permissions[]" value="${escapeHtml(permission.id)}">
                        <span class="role-permission-copy"><strong>${escapeHtml(rolePermissionLabel(permission))}</strong></span>
                    </label>
                `).join('');
            }

            if (!actionPermissions.length) {
                rolePermissionList.innerHTML = '<div class="text-muted">Aucune permission disponible.</div>';
            } else {
                rolePermissionList.innerHTML = actionPermissions.map(permission => `
                    <label class="role-permission-option">
                        <input type="checkbox" name="permissions[]" value="${escapeHtml(permission.id)}">
                        <span class="role-permission-copy"><strong>${escapeHtml(rolePermissionLabel(permission))}</strong></span>
                    </label>
                `).join('');
            }
            syncRolePermissionMode();
        } catch (error) {
            roleSpacePermissionList.innerHTML = `<div class="text-danger">Impossible de charger les espaces : ${escapeHtml(error.message)}</div>`;
            rolePermissionList.innerHTML = `<div class="text-danger">Impossible de charger les permissions : ${escapeHtml(error.message)}</div>`;
        }
    }

    function syncRolePermissionMode() {
        const isReadOnly = Boolean(roleSpacePermissionList?.querySelector('input:checked'));
        if (roleActionPermissionSection) roleActionPermissionSection.hidden = isReadOnly;
        if (isReadOnly) {
            rolePermissionList?.querySelectorAll('input[type="checkbox"]').forEach(input => {
                input.checked = false;
            });
        }
    }

    if (roleModal && roleForm && addRoleButton) {
        roleSpacePermissionList?.addEventListener('change', syncRolePermissionMode);
        addRoleButton.addEventListener('click', async () => {
            roleError.innerHTML = '';
            roleForm.reset();
            syncRolePermissionMode();
            if (rolePermissionList) {
                rolePermissionList.innerHTML = '<div class="role-permission-loading"><i class="bi bi-arrow-repeat bi-spin"></i> Chargement des accès…</div>';
            }
            if (roleSpacePermissionList) {
                roleSpacePermissionList.innerHTML = '<div class="role-permission-loading"><i class="bi bi-arrow-repeat bi-spin"></i> Chargement des espaces…</div>';
            }
            roleModal.classList.add('open');
            if (roleName) roleName.focus();
            await loadRolePermissionOptions();
        });

        roleForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const nom = (roleName?.value || '').trim();
            const description = (roleDescription?.value || '').trim();
            const permissions = Array.from(roleForm.querySelectorAll('input[name="permissions[]"]:checked')).map(item => item.value);

            if (!nom) {
                roleError.innerHTML = '<div class="form-error">Le nom du rôle est requis.</div>';
                if (roleName) roleName.focus();
                return;
            }

            try {
                await ANPN.fetchJSON('api/rbac_manage', {
                    method: 'POST',
                    body: new URLSearchParams({ action: 'create_role', nom, description, permissions })
                });

                roleForm.reset();
                roleModal.classList.remove('open');
                await reloadParametersPage();
            } catch (error) {
                roleError.innerHTML = `<div class="form-error">${error.message}</div>`;
            }
        });
    }

    if (rolesList && rolePermsArea) {
        let state = { roles: [], permissions: [], role_permissions: {}, selectedRole: null };

        async function loadRoleState() {
            try {
                const data = await ANPN.fetchJSON('api/rbac_manage');
                state.roles = data.roles || [];
                state.permissions = data.permissions || [];
                state.role_permissions = data.role_permissions || {};
                renderRoleList();
                if (state.selectedRole) {
                    renderRolePermissions();
                }
            } catch (error) {
                rolesList.innerHTML = `<tr><td colspan="4" class="text-danger">${escapeHtml(`Impossible de charger les rôles : ${error.message}`)}</td></tr>`;
            }
        }

        function renderRoleList() {
            if (!state.roles.length) {
                rolesList.innerHTML = '<tr><td colspan="4" class="text-muted">Aucun rôle.</td></tr>';
                return;
            }

            rolesList.innerHTML = state.roles.map(role => {
                const isActive = String(state.selectedRole) === String(role.id);
                const permissionCount = (state.role_permissions[String(role.id)] || []).length;
                return `
                    <tr class="${isActive ? 'table-active' : ''}">
                        <td><strong>${escapeHtml(role.libelle)}</strong></td>
                        <td>${escapeHtml(role.description || 'Aucune description')}</td>
                        <td>${permissionCount}</td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-primary" data-role-id="${escapeHtml(role.id)}" title="Gérer les accès" aria-label="Gérer les accès du rôle ${escapeHtml(role.libelle)}" aria-haspopup="dialog" aria-controls="roleAccessModal">
                                <i class="bi bi-shield-lock" aria-hidden="true"></i>
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function renderRolePermissions() {
            if (!state.selectedRole) {
                return;
            }

            const rid = String(state.selectedRole);
            const role = state.roles.find(item => String(item.id) === rid);
            if (!role) {
                rolePermsArea.textContent = 'Rôle introuvable.';
                return;
            }

            if (roleAccessTitle) {
                roleAccessTitle.textContent = `Accès — ${role.libelle}`;
            }

            const assigned = state.role_permissions[rid] || [];
            const spacePermissions = state.permissions.filter(permission => /^spaces\.[a-z_]+\.view$/.test(permission.libelle));
            const actionPermissions = state.permissions.filter(permission => !spacePermissions.includes(permission));
            const renderPermissionCards = (permissions, isSpacePermission) => permissions.length
                ? permissions.map(permission => `
                    <label class="role-permission-option">
                        <input class="role-permission-check ${isSpacePermission ? 'role-space-permission-check' : 'role-action-permission-check'}" type="checkbox" value="${permission.id}" ${assigned.includes(Number(permission.id)) ? 'checked' : ''}>
                        <span class="role-permission-copy"><strong>${escapeHtml(rolePermissionLabel(permission))}</strong></span>
                    </label>
                `).join('')
                : '<div class="text-muted">Aucun droit disponible.</div>';

            rolePermsArea.innerHTML = `
                <p class="role-permission-help">Les espaces en lecture seule ne peuvent pas être combinés avec des droits de modification.</p>
                <fieldset class="role-permission-section">
                    <legend>Espaces consultables</legend>
                    <div class="role-permission-grid">${renderPermissionCards(spacePermissions, true)}</div>
                </fieldset>
                <fieldset id="roleAccessActionSection" class="role-permission-section mt-3">
                    <legend>Actions autorisées</legend>
                    <div class="role-permission-grid">${renderPermissionCards(actionPermissions, false)}</div>
                </fieldset>
                <div id="rolePermsStatus" class="mt-3 text-muted"></div>
            `;
            syncRoleAccessPermissionMode();
        }

        function syncRoleAccessPermissionMode() {
            const hasReadOnlyScopes = Boolean(rolePermsArea.querySelector('.role-space-permission-check:checked'));
            const actionSection = rolePermsArea.querySelector('#roleAccessActionSection');
            if (actionSection) actionSection.hidden = hasReadOnlyScopes;
            if (hasReadOnlyScopes) {
                rolePermsArea.querySelectorAll('.role-action-permission-check').forEach(input => {
                    input.checked = false;
                });
            }
        }

        rolePermsArea.addEventListener('change', event => {
            if (event.target.matches('.role-space-permission-check')) {
                syncRoleAccessPermissionMode();
            }
        });

        rolesList.addEventListener('click', event => {
            const button = event.target.closest('[data-role-id]');
            if (!button) return;

            state.selectedRole = String(button.dataset.roleId);
            renderRoleList();
            renderRolePermissions();
            roleAccessModal?.classList.add('open');
        });

        const saveRolePermissionsButton = document.getElementById('saveRolePermsBtn');
        saveRolePermissionsButton?.addEventListener('click', async () => {
            if (!state.selectedRole) return;

            const roleId = String(state.selectedRole);
            const checks = Array.from(rolePermsArea.querySelectorAll('.role-permission-check:checked')).map(item => item.value);
            const statusEl = document.getElementById('rolePermsStatus');
            try {
                const body = new URLSearchParams();
                body.set('action', 'set_role_permissions');
                body.set('role_id', roleId);
                checks.forEach(permissionId => body.append('permissions[]', permissionId));
                await ANPN.fetchJSON('api/rbac_manage', {
                    method: 'POST',
                    body
                });
                state.role_permissions[roleId] = checks.map(Number);
                renderRoleList();
                ANPN.toast('Accès enregistrés avec succès');
                roleAccessModal?.classList.remove('open');
            } catch (error) {
                if (statusEl) {
                    statusEl.textContent = `Impossible d’enregistrer les accès : ${error.message}`;
                    statusEl.className = 'mt-3 text-danger';
                }
            }
        });

        const deleteRoleButton = document.getElementById('deleteRoleBtn');
        deleteRoleButton?.addEventListener('click', async () => {
            if (!state.selectedRole) return;
            const role = state.roles.find(item => String(item.id) === String(state.selectedRole));
            if (!role || !confirm(`Supprimer le rôle « ${role.libelle} » ?`)) return;

            try {
                await ANPN.fetchJSON('api/rbac_manage', {
                    method: 'POST',
                    body: new URLSearchParams({ action: 'delete_role', id: String(state.selectedRole) })
                });
                state.selectedRole = null;
                roleAccessModal?.classList.remove('open');
                await loadRoleState();
            } catch (error) {
                const statusEl = document.getElementById('rolePermsStatus');
                if (statusEl) {
                    statusEl.textContent = `Impossible de supprimer le rôle : ${error.message}`;
                    statusEl.className = 'mt-3 text-danger';
                }
            }
        });

        loadRoleState();
    }
}

if (window.ANPN && typeof window.ANPN.registerTabInitializer === 'function') {
    window.ANPN.registerTabInitializer('parametres', initParametres);
}

if (document.getElementById('paramForm') || document.getElementById('userForm')) {
    initParametres();
}
