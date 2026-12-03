/** Gère l’affichage du profil et le changement de mot de passe. */
(function () {
    function initializeProfile() {
        const form = document.getElementById('profilePasswordForm');
        if (!form || form.dataset.initialized === 'true') return;
        form.dataset.initialized = 'true';

        const errorElement = document.getElementById('profilePasswordError');
        const submitButton = form.querySelector('[type="submit"]');

        form.addEventListener('submit', async event => {
            event.preventDefault();
            errorElement.textContent = '';
            errorElement.hidden = true;
            submitButton.disabled = true;

            try {
                await window.ANPN.fetchJSON('api/profile_password', {
                    method: 'POST',
                    body: new FormData(form)
                });
                form.reset();
                window.ANPN.toast('Mot de passe modifié avec succès');
            } catch (error) {
                errorElement.textContent = error.message;
                errorElement.hidden = false;
            } finally {
                submitButton.disabled = false;
            }
        });
    }

    if (window.ANPN && typeof window.ANPN.registerTabInitializer === 'function') {
        window.ANPN.registerTabInitializer('profil', initializeProfile);
    }
    initializeProfile();
})();
