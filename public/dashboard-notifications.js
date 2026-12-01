(() => {
    const root = document.querySelector('[data-notifications]');
    if (!root) return;
    const list = root.querySelector('[data-notification-list]');
    const count = root.querySelector('[data-notification-count]');
    const feedback = root.querySelector('[data-notification-feedback]');
    const showFeedback = (message, error = false) => { feedback.textContent = message; feedback.classList.toggle('is-error', error); };
    const request = async (url, options = {}) => {
        const response = await fetch(url, {credentials: 'same-origin', ...options});
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(payload.error || 'Les notifications sont momentanément indisponibles.');
        return payload.data;
    };
    const markRead = async (button) => {
        const item = button.closest('[data-notification-id]');
        if (!item || button.disabled) return;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        showFeedback('Mise à jour de la notification…');
        try {
            const csrf = await request('/api/csrf-token');
            await request(`/api/notifications/${encodeURIComponent(item.dataset.notificationId)}/read`, {method: 'POST', headers: {'X-CSRF-Token': csrf.token}});
            item.classList.replace('is-unread', 'is-read');
            item.querySelector('.notification-label').textContent = 'Lue';
            button.remove();
            count.textContent = String(list.querySelectorAll('.is-unread').length);
            showFeedback('Notification marquée comme lue.');
        } catch (error) {
            button.disabled = false;
            button.removeAttribute('aria-busy');
            showFeedback(error.message, true);
        }
    };
    list.addEventListener('click', (event) => {
        const button = event.target.closest('[data-mark-read]');
        if (button) markRead(button);
    });
    request('/api/notifications').then((notifications) => {
        if (Array.isArray(notifications)) count.textContent = String(notifications.filter((notification) => !notification.read_at).length);
    }).catch(() => {});
})();
