/** Charge les sessions d’audit et ouvre leur détail dans le shell d’onglets. */
const activeSessionsBody = document.getElementById('activeSessionsBody');
const refreshButton = document.getElementById('btnRefreshAudit');
const selectEndedSessions = document.getElementById('selectEndedSessions');
const deleteEndedSessionsButton = document.getElementById('btnDeleteEndedSessions');
const selectedSessionKeys = new Set();

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>'"]/g, character => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;'
    }[character]));
}

function isSessionActive(session) {
    if (session.is_active !== undefined) {
        return Number(session.is_active) === 1;
    }
    const lastActivity = Date.parse(String(session.last_activity_at || '').replace(' ', 'T'));
    return !session.ended_at && Number.isFinite(lastActivity) && Date.now() - lastActivity < 600000;
}

function renderSessionStatus(session) {
    const isActive = isSessionActive(session);
    const label = isActive ? 'Connecté' : 'Déconnecté';
    return `<span class="session-status"><span class="session-status-dot ${isActive ? 'is-active' : 'is-ended'}" title="${label}" aria-hidden="true"></span><span class="session-status-label">${label}</span></span>`;
}

function updateSessionSelectionControls() {
    if (!activeSessionsBody || !selectEndedSessions || !deleteEndedSessionsButton) return;
    const checkboxes = [...activeSessionsBody.querySelectorAll('.ended-session-checkbox')];
    const selectedCount = checkboxes.filter(checkbox => checkbox.checked).length;
    selectEndedSessions.disabled = checkboxes.length === 0;
    selectEndedSessions.checked = checkboxes.length > 0 && selectedCount === checkboxes.length;
    selectEndedSessions.indeterminate = selectedCount > 0 && selectedCount < checkboxes.length;
    deleteEndedSessionsButton.disabled = selectedSessionKeys.size === 0;
    deleteEndedSessionsButton.classList.toggle('disabled', selectedSessionKeys.size === 0);
}

async function loadActiveSessions() {
    if (!activeSessionsBody) return;
    selectedSessionKeys.clear();
    try {
        const result = await ANPN.fetchJSON('api/audit_logs?view=sessions');
        if (!result.data.length) {
            activeSessionsBody.innerHTML = '<tr><td colspan="7" class="table-empty">Aucune session enregistrée.</td></tr>';
            updateSessionSelectionControls();
            return;
        }
        activeSessionsBody.innerHTML = result.data.map(session => {
            const name = session.user_name || `Utilisateur #${session.user_id}`;
            const isActive = isSessionActive(session);
            const selectionCell = isActive
                ? '<span aria-hidden="true">—</span>'
                : `<input type="checkbox" class="ended-session-checkbox" value="${escapeHtml(session.session_key)}" aria-label="Sélectionner la session terminée de ${escapeHtml(name)}">`;
            return `
                <tr class="active-session-row" data-session-key="${escapeHtml(session.session_key)}" tabindex="0">
                    <td class="row-checkbox">${selectionCell}</td>
                    <td>${escapeHtml(name)}</td>
                    <td>${escapeHtml(session.user_email || `Utilisateur #${session.user_id}`)}</td>
                    <td>${escapeHtml(session.started_at || '—')}</td>
                    <td>${escapeHtml(session.last_activity_at || '—')}</td>
                    <td>${escapeHtml(session.ip_address || '—')}</td>
                    <td>${renderSessionStatus(session)}</td>
                </tr>
            `;
        }).join('');
        updateSessionSelectionControls();
    } catch (error) {
        activeSessionsBody.innerHTML = `<tr><td colspan="7" class="table-error">${escapeHtml(`Impossible de charger les sessions : ${error.message}`)}</td></tr>`;
        updateSessionSelectionControls();
    }
}

function openSessionDetails(row) {
    if (typeof window.ANPN?.openSessionDetails === 'function') {
        window.ANPN.openSessionDetails(row.dataset.sessionKey);
    }
}

if (activeSessionsBody) {
    activeSessionsBody.addEventListener('click', event => {
        if (event.target.closest('.ended-session-checkbox')) return;
        const row = event.target.closest('.active-session-row');
        if (row) openSessionDetails(row);
    });
    activeSessionsBody.addEventListener('keydown', event => {
        if (event.target.closest('.ended-session-checkbox')) return;
        if (event.key !== 'Enter' && event.key !== ' ') return;
        event.preventDefault();
        const row = event.target.closest('.active-session-row');
        if (row) openSessionDetails(row);
    });
    activeSessionsBody.addEventListener('change', event => {
        const checkbox = event.target.closest('.ended-session-checkbox');
        if (!checkbox) return;
        if (checkbox.checked) selectedSessionKeys.add(checkbox.value);
        else selectedSessionKeys.delete(checkbox.value);
        updateSessionSelectionControls();
    });
}

if (selectEndedSessions) {
    selectEndedSessions.addEventListener('change', () => {
        activeSessionsBody.querySelectorAll('.ended-session-checkbox').forEach(checkbox => {
            checkbox.checked = selectEndedSessions.checked;
            if (checkbox.checked) selectedSessionKeys.add(checkbox.value);
            else selectedSessionKeys.delete(checkbox.value);
        });
        updateSessionSelectionControls();
    });
}

if (deleteEndedSessionsButton) {
    deleteEndedSessionsButton.addEventListener('click', async () => {
        const sessionKeys = [...selectedSessionKeys];
        if (!sessionKeys.length) return;

        const confirmed = await ANPN.confirm({
            title: 'Supprimer les sessions terminées',
            message: `Supprimer les ${sessionKeys.length} session(s) terminée(s) sélectionnée(s) ? Les sessions actives ne seront pas supprimées.`,
            confirmText: 'Supprimer'
        });
        if (!confirmed) return;

        deleteEndedSessionsButton.disabled = true;
        deleteEndedSessionsButton.classList.add('disabled');
        const body = new FormData();
        body.set('action', 'delete_ended_sessions');
        sessionKeys.forEach(sessionKey => body.append('session_keys[]', sessionKey));
        try {
            const result = await ANPN.fetchJSON('api/audit_logs', { method: 'POST', body });
            ANPN.toast(result.message || 'Sessions terminées supprimées.');
            await loadActiveSessions();
        } catch (error) {
            ANPN.toast(error.message, 'error');
            await loadActiveSessions();
        }
    });
}

if (refreshButton) {
    refreshButton.addEventListener('click', loadActiveSessions);
}

if (window.ANPN && typeof window.ANPN.registerTabRefresher === 'function') {
    window.ANPN.registerTabRefresher('audit', async function () {
        await loadActiveSessions();
        return true;
    });
}

await loadActiveSessions();
