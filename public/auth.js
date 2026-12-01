const authJson = async (url, form) => {
    const response = await fetch(url, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        credentials: 'same-origin',
        body: JSON.stringify(Object.fromEntries(new FormData(form))),
    });
    const body = await response.json().catch(() => ({error: 'Réponse invalide.'}));
    if (!response.ok) throw new Error(body.error || 'Une erreur est survenue.');
    return body;
};

const switchMode = (mode) => {
    document.querySelectorAll('[data-auth-mode]').forEach((button) => {
        button.setAttribute('aria-pressed', String(button.dataset.authMode === mode));
    });
    document.querySelectorAll('[data-auth-panel]').forEach((panel) => {
        panel.hidden = panel.dataset.authPanel !== mode;
    });
};

document.querySelectorAll('[data-auth-mode]').forEach((button) => {
    button.addEventListener('click', () => switchMode(button.dataset.authMode));
});

if (new URLSearchParams(window.location.search).get('mode') === 'register') switchMode('register');

document.querySelector('#register-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    const error = document.querySelector('#register-error');
    const submit = form.querySelector('[type="submit"]');
    error.textContent = '';
    submit.disabled = true;
    try {
        await authJson('/api/register', form);
        await authJson('/api/login', form);
        window.location.assign('/dashboard');
    } catch (caught) {
        error.textContent = caught.message;
        submit.disabled = false;
    }
});

document.querySelector('#login-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    const error = document.querySelector('#login-error');
    const submit = form.querySelector('[type="submit"]');
    error.textContent = '';
    submit.disabled = true;
    try {
        await authJson('/api/login', form);
        window.location.assign('/dashboard');
    } catch (caught) {
        error.textContent = caught.message;
        submit.disabled = false;
    }
});
