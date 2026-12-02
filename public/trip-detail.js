const form = document.querySelector('#booking-form');

if (form) {
    const lines = [...document.querySelectorAll('.fare-line')];
    const total = document.querySelector('#booking-total');
    const availability = document.querySelector('#booking-availability');
    const message = document.querySelector('#booking-message');
    const submit = form.querySelector('[type="submit"]');
    const formatter = new Intl.NumberFormat('fr-MA', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    let idempotencyKey = crypto.randomUUID();

    const updatePreview = () => {
        idempotencyKey = crypto.randomUUID();
        const origin = Number(form.elements.origin_position.value);
        const destination = Number(form.elements.destination_position.value);
        const quantity = Number(form.elements.quantity.value);
        lines.forEach((line) => line.classList.toggle('is-selected', Number(line.dataset.sequence) >= origin && Number(line.dataset.sequence) < destination));
        const selected = lines.filter((line) => line.classList.contains('is-selected'));
        const valid = Number.isInteger(quantity) && quantity > 0 && origin < destination && selected.length === destination - origin;
        const seats = valid ? Math.min(...selected.map((line) => Number(line.dataset.available))) : 0;
        const price = selected.reduce((sum, line) => sum + Number(line.dataset.price), 0) * quantity;
        total.textContent = valid ? `${formatter.format(price / 100)} DH` : '—';
        availability.textContent = !valid ? 'Choisissez une arrivée après votre départ.' : seats < quantity ? `Plus que ${seats} place${seats === 1 ? '' : 's'} disponible${seats === 1 ? '' : 's'} sur cette portion.` : `${seats} place${seats === 1 ? '' : 's'} disponible${seats === 1 ? '' : 's'} sur cette portion.`;
        submit.disabled = !valid || seats < quantity || form.dataset.status !== 'scheduled';
        if (form.dataset.status !== 'scheduled') availability.textContent = 'Ce trajet ne prend plus de réservations.';
        message.textContent = '';
        message.className = 'booking-message';
    };

    form.addEventListener('change', updatePreview);
    form.elements.quantity.addEventListener('input', updatePreview);
    updatePreview();

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        submit.disabled = true;
        message.className = 'booking-message';
        message.textContent = 'Vérification des places…';
        try {
            const csrfResponse = await fetch('/api/csrf-token', {credentials: 'same-origin'});
            if (!csrfResponse.ok) throw new Error('Connectez-vous pour réserver.');
            const csrf = (await csrfResponse.json()).data.token;
            const payload = Object.fromEntries(new FormData(form));
            payload.trip_id = form.dataset.tripId;
            payload.origin_position = Number(payload.origin_position);
            payload.destination_position = Number(payload.destination_position);
            payload.quantity = Number(payload.quantity);
            const response = await fetch('/api/bookings', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', 'Idempotency-Key': idempotencyKey, 'X-CSRF-Token': csrf},
                body: JSON.stringify(payload),
            });
            const body = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(body.error || 'Réservation impossible. Réessayez.');
            const state = body.data?.status;
            message.innerHTML = state === 'cancelled' ? 'Cette réservation a été annulée. <a href="/dashboard">Voir mon espace ↗</a>' : state === 'completed' ? 'Ce trajet est terminé. <a href="/dashboard">Voir mon espace ↗</a>' : 'Réservation confirmée. <a href="/dashboard">Voir mon espace ↗</a>';
            submit.textContent = state === 'cancelled' ? 'Réservation annulée' : state === 'completed' ? 'Trajet terminé' : 'Réservation confirmée';
        } catch (error) {
            message.className = 'booking-message error';
            message.textContent = error.message;
            submit.disabled = false;
        }
    });
}
