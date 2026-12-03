<div class="main-content session-tab-content">
    <div class="toolbar">
        <div class="toolbar-title">DÉTAILS DE LA SESSION</div>
    </div>
    <?php if (!$session): ?>
        <div class="section-card"><div class="section-body"><div class="alert-item danger"><i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars($error ?? 'Session introuvable.') ?></div></div></div>
    <?php else: ?>
        <div class="section-card session-summary-card">
            <div class="section-header"><i class="bi bi-person-check"></i> Session de <?= htmlspecialchars($session['user_email'] ?: 'Utilisateur #' . $session['user_id']) ?></div>
            <div class="section-body session-summary-grid">
                <div><strong>Connexion</strong><span><?= htmlspecialchars($session['started_at']) ?></span></div>
                <div><strong>Dernière activité</strong><span><?= htmlspecialchars($session['last_activity_at']) ?></span></div>
                <div><strong>Déconnexion</strong><span><?= htmlspecialchars($session['ended_at'] ?: 'Session active') ?></span></div>
                <div><strong>Adresse IP</strong><span><?= htmlspecialchars($session['ip_address'] ?: '—') ?></span></div>
            </div>
        </div>
        <div class="section-card">
            <div class="section-header"><i class="bi bi-list-check"></i> Actions effectuées durant cette session</div>
            <div class="table-wrapper">
                <table class="excel-table audit-session-actions-table">
                    <thead><tr><th>Date</th><th>Action</th><th>Cible</th><th>Détails</th><th>Adresse IP</th></tr></thead>
                    <tbody>
                        <?php if (!$actions): ?>
                            <tr><td colspan="5" class="table-empty">Aucune action enregistrée pour cette session.</td></tr>
                        <?php else: ?>
                            <?php
                            $actionLabels = [
                                'auth.login' => 'Connexion',
                                'auth.logout' => 'Déconnexion',
                                'agent.create' => 'Ajout d’un agent',
                                'agent.update' => 'Mise à jour d’un agent',
                                'agent.delete' => 'Suppression d’un agent',
                                'agents.import' => 'Importation d’agents',
                                'contract.create' => 'Ajout d’un contrat',
                                'contract.update' => 'Mise à jour d’un contrat',
                                'contract.delete' => 'Suppression d’un contrat',
                                'document.create' => 'Ajout d’un document',
                                'document.update' => 'Mise à jour d’un document',
                                'document.delete' => 'Suppression d’un document',
                                'backup.download' => 'Téléchargement d’une sauvegarde',
                                'audit.clear' => 'Effacement du journal d’audit',
                                'audit.delete' => 'Suppression d’une entrée du journal',
                            ];
                            ?>
                            <?php foreach ($actions as $action): ?>
                                <?php
                                $actionCode = (string)($action['action'] ?? '');
                                $actionLabel = $actionLabels[$actionCode] ?? ucwords(str_replace(['.', '_', '-'], ' ', $actionCode));
                                $target = htmlspecialchars($action['target_type'] ?: '—')
                                    . ($action['target_id'] ? ' #' . (int)$action['target_id'] : '');
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars($action['created_at']) ?></td>
                                    <td><?= htmlspecialchars($actionLabel) ?></td>
                                    <td><?= $target ?></td>
                                    <td><?= htmlspecialchars($action['details'] ?: '—') ?></td>
                                    <td><?= htmlspecialchars($action['ip_address'] ?: '—') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
