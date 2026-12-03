/** Administre les rôles et les permissions depuis le panneau RBAC. */
    const rolesList = document.getElementById('rolesList');
    const rolePermsArea = document.getElementById('rolePermsArea');
    const newRoleInput = document.getElementById('newRoleInput');
    if (rolesList && rolePermsArea) {
    let state = {roles:[],permissions:[],role_permissions:{},selectedRole:null};

    async function load() {
        try {
            const data = await ANPN.fetchJSON('api/rbac_manage');
            state.roles = data.roles || [];
            state.permissions = data.permissions || [];
            state.role_permissions = data.role_permissions || {};
            if (!state.selectedRole && state.roles.length) {
                state.selectedRole = String(state.roles[0].id);
            }
            renderRoles();
            renderRolePerms();
        } catch (error) {
            rolePermsArea.innerHTML = `<div class="text-danger">Impossible de charger les rôles : ${error.message}</div>`;
        }
    }

    function renderRoles(){
        if(!state.roles.length){
            rolesList.innerHTML = '<div class="text-muted">Aucun rôle.</div>';
            return;
        }

        rolesList.innerHTML = state.roles.map(r => {
            const isActive = String(state.selectedRole) === String(r.id);
            return `
                <button type="button" class="btn btn-outline-primary w-100 text-start mb-2 role-btn ${isActive ? 'active' : ''}" data-id="${r.id}">
                    <strong>${r.libelle}</strong>
                    <div class="small text-muted">${r.description || 'Aucune description'}</div>
                </button>`;
        }).join('');

        rolesList.querySelectorAll('.role-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                state.selectedRole = btn.dataset.id;
                renderRoles();
                renderRolePerms();
            });
        });
    }

    function renderRolePerms(){
        if(!state.selectedRole){
            rolePermsArea.innerHTML = '<div class="text-muted">Sélectionnez un rôle pour gérer ses permissions.</div>';
            return;
        }

        const rid = state.selectedRole;
        const role = state.roles.find(r => String(r.id) === String(rid));
        if (!role) {
            rolePermsArea.innerHTML = '<div class="text-muted">Rôle introuvable.</div>';
            return;
        }

        const assigned = state.role_permissions[rid] || [];
        const permissionsHtml = state.permissions.length
            ? state.permissions.map(p => `
                <label class="list-group-item d-flex justify-content-between align-items-center">
                    <span>
                        <input class="form-check-input me-2 perm-checkbox" type="checkbox" value="${p.id}" ${assigned.includes(Number(p.id)) ? 'checked' : ''}>
                        <strong>${p.libelle}</strong>
                        <div class="small text-muted">${p.description || ''}</div>
                    </span>
                </label>`).join('')
            : '<div class="text-muted">Aucune permission disponible.</div>';

        rolePermsArea.innerHTML = `
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="mb-1">${role.libelle}</h5>
                    <div class="text-muted">Cochez les permissions à attribuer à ce rôle.</div>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-sm btn-outline-danger" id="deleteRoleBtn">Supprimer</button>
                    <button class="btn btn-sm btn-primary" id="saveRolePerms">Enregistrer</button>
                </div>
            </div>
            <div class="list-group">
                ${permissionsHtml}
            </div>
            <div id="rolePermsStatus" class="mt-3 text-muted"></div>`;

        const saveButton = document.getElementById('saveRolePerms');
        if (saveButton) {
            saveButton.addEventListener('click', async () => {
                const checks = Array.from(document.querySelectorAll('.perm-checkbox')).filter(c => c.checked).map(c => c.value);
                await ANPN.fetchJSON('api/rbac_manage', {method:'POST', body:new URLSearchParams({action:'set_role_permissions', role_id: rid, permissions: checks})});
                const statusEl = document.getElementById('rolePermsStatus');
                if (statusEl) {
                    statusEl.textContent = 'Permissions enregistrées avec succès.';
                    statusEl.className = 'mt-3 text-success';
                }
                await load();
            });
        }

        const deleteButton = document.getElementById('deleteRoleBtn');
        if (deleteButton) {
            deleteButton.addEventListener('click', async () => {
                if (!confirm(`Supprimer le rôle "${role.libelle}" ?`)) {
                    return;
                }
                await ANPN.fetchJSON('api/rbac_manage', {method:'POST', body:new URLSearchParams({action:'delete_role', id: rid})});
                state.selectedRole = null;
                await load();
            });
        }
    }

    const addRoleButton = document.getElementById('btnAddRole');
    if (addRoleButton) {
        addRoleButton.addEventListener('click', async () => {
            const nom = newRoleInput ? newRoleInput.value.trim() : '';
            if (!nom) {
                if (newRoleInput) newRoleInput.focus();
                return;
            }
            await ANPN.fetchJSON('api/rbac_manage', {method:'POST', body:new URLSearchParams({action:'create_role', nom: nom, description: ''})});
            if (newRoleInput) newRoleInput.value = '';
            await load();
        });
    }

    const refreshButton = document.getElementById('btnRefresh');
    if (refreshButton) {
        refreshButton.addEventListener('click', load);
    }
        await load();
    }
