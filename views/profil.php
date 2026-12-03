<div class="main-content profile-page-shell">
    <div class="page-toolbar">
        <div class="page-title">MON PROFIL</div>
    </div>
    <div class="content-container profile-content">
        <section class="section-card">
            <div class="section-header">Mes informations</div>
            <div class="section-body">
                <dl class="profile-details">
                    <div>
                        <dt>Prénom</dt>
                        <dd><?= htmlspecialchars((string)($profileUser['prenom'] ?? ''), ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div>
                        <dt>Nom</dt>
                        <dd><?= htmlspecialchars((string)($profileUser['nom'] ?? ''), ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div>
                        <dt>Adresse e-mail</dt>
                        <dd><?= htmlspecialchars((string)($profileUser['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div>
                        <dt>Rôle</dt>
                        <dd><?= htmlspecialchars((string)($profileUser['role_name'] ?? 'Non défini'), ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                </dl>
            </div>
        </section>

        <section class="section-card">
            <div class="section-header">Modifier mon mot de passe</div>
            <div class="section-body">
                <form id="profilePasswordForm" class="profile-password-form">
                    <div id="profilePasswordError" class="form-error" role="alert" aria-live="polite" hidden></div>
                    <div class="form-field">
                        <label for="profileCurrentPassword">Mot de passe actuel</label>
                        <input type="password" id="profileCurrentPassword" name="current_password" autocomplete="current-password" required>
                    </div>
                    <div class="form-field">
                        <label for="profileNewPassword">Nouveau mot de passe</label>
                        <input type="password" id="profileNewPassword" name="new_password" autocomplete="new-password" minlength="8" maxlength="72" required>
                    </div>
                    <div class="form-field">
                        <label for="profileConfirmPassword">Confirmer le nouveau mot de passe</label>
                        <input type="password" id="profileConfirmPassword" name="new_password_confirmation" autocomplete="new-password" minlength="8" maxlength="72" required>
                    </div>
                    <button type="submit" class="btn-primary-app">Enregistrer le nouveau mot de passe</button>
                </form>
            </div>
        </section>
    </div>
</div>
