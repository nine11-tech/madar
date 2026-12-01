const dialog = document.querySelector('#dashboard-dialog');

if (dialog) {
    const title = document.querySelector('#dialog-title');
    const content = document.querySelector('#dialog-content');
    const error = document.querySelector('#dialog-error');
    const confirm = document.querySelector('#dialog-confirm');
    const close = () => dialog.close();
    dialog.querySelector('.dialog-close').addEventListener('click', close);
    dialog.querySelector('#dialog-dismiss').addEventListener('click', close);

    const open = (heading) => {
        title.textContent = heading;
        content.replaceChildren();
        error.textContent = '';
        confirm.hidden = true;
        confirm.disabled = false;
        confirm.onclick = null;
        if (!dialog.open) dialog.showModal();
    };
    const paragraph = (text) => {
        const element = document.createElement('p');
        element.textContent = text;
        content.append(element);
    };
    const request = async (url, method = 'GET', payload = null) => {
        const headers = {};
        if (method !== 'GET') {
            const tokenResponse = await fetch('/api/csrf-token', {credentials: 'same-origin'});
            if (!tokenResponse.ok) throw new Error('Votre session a expiré. Reconnectez-vous.');
            headers['X-CSRF-Token'] = (await tokenResponse.json()).data.token;
            if (payload !== null) headers['Content-Type'] = 'application/json';
        }
        const response = await fetch(url, {method, credentials: 'same-origin', headers, body: payload === null ? null : JSON.stringify(payload)});
        const body = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(body.error || 'L’opération n’a pas abouti. Réessayez.');
        return body.data;
    };
    const action = (label, handler) => {
        confirm.textContent = label;
        confirm.hidden = false;
        confirm.onclick = async () => {
            confirm.disabled = true;
            error.textContent = '';
            try {
                await handler();
                window.location.reload();
            } catch (caught) {
                error.textContent = caught.message;
                confirm.disabled = false;
            }
        };
    };

    document.querySelectorAll('[data-cancel-booking]').forEach((button) => button.addEventListener('click', async () => {
        open('Annuler cette réservation');
        paragraph('Chargement de la politique d’annulation…');
        try {
            const preview = await request(`/api/bookings/${encodeURIComponent(button.dataset.cancelBooking)}/cancellation-preview`);
            content.replaceChildren();
            paragraph(preview.consequence);
            paragraph(`Remboursement simulé prévu : ${new Intl.NumberFormat('fr-MA', {minimumFractionDigits: 2}).format(preview.refund_minor_units / 100)} DH.`);
            action('Confirmer l’annulation', () => request(`/api/bookings/${encodeURIComponent(button.dataset.cancelBooking)}`, 'DELETE'));
        } catch (caught) {
            content.replaceChildren();
            error.textContent = caught.message;
        }
    }));

    document.querySelectorAll('[data-cancel-trip]').forEach((button) => button.addEventListener('click', () => {
        open('Annuler ce trajet');
        const count = Number(button.dataset.reservations);
        paragraph(`Ce trajet compte ${count} réservation${count === 1 ? '' : 's'} active${count === 1 ? '' : 's'}.`);
        paragraph('Toutes les réservations confirmées seront annulées. Les passagers recevront un remboursement simulé intégral et les places seront libérées. Cette action est définitive.');
        action('Annuler le trajet', () => request(`/api/driver/trips/${encodeURIComponent(button.dataset.cancelTrip)}`, 'DELETE'));
    }));

    document.querySelectorAll('[data-complete-trip]').forEach((button) => button.addEventListener('click', () => {
        open('Terminer ce trajet');
        paragraph('Les réservations confirmées seront marquées comme terminées. Les participants pourront ensuite déposer un avis.');
        action('Marquer terminé', () => request(`/api/driver/trips/${encodeURIComponent(button.dataset.completeTrip)}/complete`, 'POST'));
    }));

    document.querySelectorAll('[data-manifest-trip]').forEach((button) => button.addEventListener('click', async () => {
        open('Occupation par portion');
        paragraph('Chargement du manifeste…');
        try {
            const data = await request(`/api/driver/trips/${encodeURIComponent(button.dataset.manifestTrip)}/manifest`);
            content.replaceChildren();
            const heading = document.createElement('h3');
            heading.textContent = 'Places occupées';
            content.append(heading);
            data.segments.forEach((segment, index) => {
                const row = document.createElement('div');
                row.className = 'occupancy-row';
                const name = document.createElement('strong');
                name.textContent = `${data.stops[index].name} → ${data.stops[index + 1].name}`;
                const count = document.createElement('span');
                count.textContent = `${segment.reserved_quantity} / ${segment.capacity} places`;
                const bar = document.createElement('progress');
                bar.max = segment.capacity;
                bar.value = segment.reserved_quantity;
                bar.setAttribute('aria-label', `Occupation ${name.textContent}`);
                row.append(name, count, bar);
                content.append(row);
            });
            const stopsHeading = document.createElement('h3');
            stopsHeading.textContent = 'Montées et descentes';
            content.append(stopsHeading);
            data.stops.forEach((stop) => {
                const row = document.createElement('p');
                row.className = 'manifest-stop';
                row.textContent = `${stop.name} · ${stop.boarding_quantity} montée${stop.boarding_quantity === 1 ? '' : 's'} · ${stop.alighting_quantity} descente${stop.alighting_quantity === 1 ? '' : 's'}`;
                content.append(row);
            });
        } catch (caught) {
            content.replaceChildren();
            error.textContent = caught.message;
        }
    }));

    document.querySelectorAll('[data-review-trip]').forEach((button) => button.addEventListener('click', () => {
        const recipientName = button.dataset.reviewRecipientName;
        const reviewingPassenger = Boolean(recipientName);
        open(reviewingPassenger ? `Donner un avis à ${recipientName}` : 'Donner un avis au conducteur');
        paragraph(reviewingPassenger ? 'Votre avis sur ce passager est disponible après la fin du trajet.' : 'Votre avis est disponible après la fin du trajet. Il sera visible dans la réputation du conducteur.');
        const form = document.createElement('form');
        form.className = 'review-form';
        const ratingLabel = document.createElement('label');
        ratingLabel.textContent = 'Note';
        const rating = document.createElement('select');
        rating.required = true;
        for (let value = 5; value >= 1; value--) {
            const option = document.createElement('option');
            option.value = String(value);
            option.textContent = `${value} / 5`;
            rating.append(option);
        }
        ratingLabel.append(rating);
        const commentLabel = document.createElement('label');
        commentLabel.textContent = 'Commentaire';
        const comment = document.createElement('textarea');
        comment.maxLength = 1000;
        comment.rows = 4;
        commentLabel.append(comment);
        form.append(ratingLabel, commentLabel);
        content.append(form);
        action('Publier mon avis', () => request('/api/reviews', 'POST', {trip_id: button.dataset.reviewTrip, recipient_id: button.dataset.reviewRecipient, rating: Number(rating.value), comment: comment.value}));
    }));
}
