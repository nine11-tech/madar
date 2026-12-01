const profileForm = document.querySelector('#profile-form');

if (profileForm) {
    profileForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const message = document.querySelector('#profile-message');
        const submit = profileForm.querySelector('[type="submit"]');
        message.className = '';
        message.textContent = 'Enregistrement…';
        submit.disabled = true;
        try {
            const tokenResponse = await fetch('/api/csrf-token', {credentials: 'same-origin'});
            if (!tokenResponse.ok) throw new Error('Votre session a expiré. Reconnectez-vous.');
            const csrf = (await tokenResponse.json()).data.token;
            const response = await fetch('/api/me', {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf},
                body: JSON.stringify({display_name: profileForm.elements.display_name.value}),
            });
            const body = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(body.error || 'Profil non enregistré.');
            profileForm.elements.display_name.value = body.data.display_name;
            message.className = 'success';
            message.textContent = 'Profil mis à jour.';
        } catch (caught) {
            message.className = 'error';
            message.textContent = caught.message;
        } finally {
            submit.disabled = false;
        }
    });
}
