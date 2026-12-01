const reviewDialog = document.querySelector('#review-dialog');

if (reviewDialog) {
    const error = document.querySelector('#review-dialog-error');
    const confirm = document.querySelector('#review-dialog-confirm');
    const close = () => reviewDialog.close();
    reviewDialog.querySelector('.dialog-close').addEventListener('click', close);
    reviewDialog.querySelector('#review-dialog-dismiss').addEventListener('click', close);
    document.querySelectorAll('.moderate-review').forEach((button) => button.addEventListener('click', () => {
        error.textContent = '';
        confirm.disabled = false;
        reviewDialog.showModal();
        confirm.onclick = async () => {
            confirm.disabled = true;
            try {
                const tokenResponse = await fetch('/api/csrf-token', {credentials: 'same-origin'});
                if (!tokenResponse.ok) throw new Error('Session expirée. Reconnectez-vous.');
                const csrf = (await tokenResponse.json()).data.token;
                const response = await fetch(`/api/admin/reviews/${encodeURIComponent(button.dataset.reviewId)}`, {method: 'DELETE', credentials: 'same-origin', headers: {'X-CSRF-Token': csrf}});
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(payload.error || 'Modération impossible.');
                button.closest('.ops-row').remove();
                close();
            } catch (caught) {
                error.textContent = caught.message;
                confirm.disabled = false;
            }
        };
    }));
}

const tripDialog = document.querySelector('#trip-dialog');

if (tripDialog) {
    const error = document.querySelector('#trip-dialog-error');
    const confirm = document.querySelector('#trip-dialog-confirm');
    const close = () => tripDialog.close();
    tripDialog.querySelector('.dialog-close').addEventListener('click', close);
    tripDialog.querySelector('#trip-dialog-dismiss').addEventListener('click', close);
    document.querySelectorAll('.cancel-admin-trip').forEach((button) => button.addEventListener('click', () => {
        error.textContent = '';
        confirm.disabled = false;
        tripDialog.showModal();
        confirm.onclick = async () => {
            confirm.disabled = true;
            try {
                const tokenResponse = await fetch('/api/csrf-token', {credentials: 'same-origin'});
                if (!tokenResponse.ok) throw new Error('Session expirée. Reconnectez-vous.');
                const csrf = (await tokenResponse.json()).data.token;
                const response = await fetch(`/api/admin/trips/${encodeURIComponent(button.dataset.tripId)}/cancel`, {method: 'DELETE', credentials: 'same-origin', headers: {'X-CSRF-Token': csrf}});
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(payload.error || 'Annulation impossible.');
                button.closest('.ops-row').querySelector('.status').textContent = 'Annulé';
                button.closest('.ops-row').querySelector('.status').className = 'status status-cancelled';
                button.remove();
                close();
            } catch (caught) {
                error.textContent = caught.message;
                confirm.disabled = false;
            }
        };
    }));
}
