const driverForm = document.querySelector('#driver-form');

if (driverForm) {
    const stopList = document.querySelector('#stop-list');
    const fareFields = document.querySelector('#fare-fields');
    const message = document.querySelector('#driver-message');
    const previewButton = document.querySelector('#preview-route');
    const previewStatus = document.querySelector('#route-preview-status');
    const attribution = document.querySelector('#route-attribution');
    const submit = driverForm.querySelector('[type="submit"]');
    const vehicleChoice = driverForm.elements.vehicle_id;
    const newVehicleFields = document.querySelector('#new-vehicle-fields');
    const newVehicleInputs = [...newVehicleFields.querySelectorAll('input')];
    const rows = () => [...stopList.querySelectorAll('.stop-row')];
    const invalidateRoute = () => { previewStatus.textContent = 'Parcours modifié : recalculez les prix suggérés ou saisissez-les manuellement.'; attribution.hidden = true; };
    const waypoint = (row) => ({city_slug: row.querySelector('[name="city_slug"]').value, meeting_point_id: row.querySelector('[name="meeting_point_id"]').value, geocoded_location: row.dataset.geoLatitude ? {latitude: Number(row.dataset.geoLatitude), longitude: Number(row.dataset.geoLongitude), label: row.dataset.geoLabel} : null});
    const originRow = () => rows()[0];
    const destinationRow = () => rows().at(-1);

    const syncVehicleFields = () => {
        const creating = !vehicleChoice.value;
        newVehicleFields.hidden = !creating;
        newVehicleInputs.forEach((input) => {
            input.required = creating;
            input.disabled = !creating;
        });
    };

    const toUtc = (value) => new Date(value).toISOString();

    // The endpoints have one meaningful time each. The API still receives the
    // two timestamps it needs: an endpoint arrives and leaves at the same time.
    const syncEndpointTimes = () => {
        const origin = originRow();
        const destination = destinationRow();
        origin.querySelector('[name="arrival_at"]').value = origin.querySelector('[name="departure_at"]').value;
        destination.querySelector('[name="departure_at"]').value = destination.querySelector('[name="arrival_at"]').value;
    };

    const refreshMarkers = () => {
        rows().forEach((row, index) => {
            const marker = row.querySelector('.stop-marker span');
            if (marker) marker.textContent = index === 0 ? '1' : index === rows().length - 1 ? String(rows().length) : String(index + 1);
        });
    };

    const clearGeoSelection = (row) => {
        delete row.dataset.geoLatitude;
        delete row.dataset.geoLongitude;
        delete row.dataset.geoLabel;
        const result = row.querySelector('.geocode-result');
        if (result) result.textContent = '';
    };

    const loadPoints = async (row) => {
        const city = row.querySelector('[name="city_slug"]');
        const select = row.querySelector('[name="meeting_point_id"]');
        const slug = city.value;
        clearGeoSelection(row);
        select.replaceChildren(new Option('Chargement des points…', ''));
        try {
            const response = await fetch(`/api/cities/${encodeURIComponent(slug)}/meeting-points`, {credentials: 'same-origin'});
            if (!response.ok) throw new Error('Points indisponibles');
            const points = (await response.json()).data;
            if (city.value !== slug) return;
            select.replaceChildren(new Option('Choisir un point proposé (facultatif)', ''));
            points.forEach((point) => select.add(new Option(`${point.label} · ${point.address}`, point.id)));
        } catch {
            if (city.value === slug) select.replaceChildren(new Option('Point libre · liste indisponible', ''));
        }
    };

    const syncFares = () => {
        const needed = rows().length - 1;
        while (fareFields.children.length < needed) {
            const number = fareFields.children.length + 1;
            const label = document.createElement('label');
            label.textContent = `Prix de la portion ${number} (DH)`;
            const input = document.createElement('input');
            Object.assign(input, {name: `price_${number}`, type: 'number', min: '0', max: '10000', step: '0.01', required: true});
            label.append(input);
            fareFields.append(label);
        }
        while (fareFields.children.length > needed) fareFields.lastElementChild.remove();
        document.querySelector('#add-stop').disabled = rows().length >= 10;
        refreshMarkers();
    };

    const formatDistance = (meters) => `${(Number(meters) / 1000).toLocaleString('fr-FR', {maximumFractionDigits: 1})} km`;
    const formatDuration = (seconds) => {
        const minutes = Math.max(0, Math.round(Number(seconds) / 60));
        const hours = Math.floor(minutes / 60);
        return hours ? `${hours} h ${minutes % 60} min` : `${minutes} min`;
    };

    const previewRoute = async () => {
        previewButton.disabled = true;
        previewButton.setAttribute('aria-busy', 'true');
        previewStatus.className = 'route-preview-status';
        previewStatus.textContent = 'Calcul de la route…';
        attribution.hidden = true;
        try {
            const waypoints = rows().map(waypoint);
            const csrfResponse = await fetch('/api/csrf-token', {credentials: 'same-origin'});
            if (!csrfResponse.ok) throw new Error('Votre session a expiré. Reconnectez-vous.');
            const csrf = (await csrfResponse.json()).data.token;
            const response = await fetch('/api/route/preview', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf},
                body: JSON.stringify({waypoints}),
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.error || 'Impossible de calculer cette route pour le moment.');
            const legs = Array.isArray(result.data?.legs) ? result.data.legs : [];
            if (legs.length !== rows().length - 1) throw new Error('La route renvoyée est incomplète.');
            [...fareFields.querySelectorAll('input')].forEach((input, index) => {
                const fare = Number(legs[index]?.suggested_fare_minor_units);
                if (Number.isFinite(fare) && fare >= 0) input.value = (fare / 100).toFixed(2);
            });
            previewStatus.className = 'route-preview-status success';
            previewStatus.textContent = `Suggestions appliquées : ${legs.map((leg) => `${formatDistance(leg.distance_meters)} · ${formatDuration(leg.duration_seconds)}`).join('  |  ')}`;
            attribution.hidden = false;
        } catch (error) {
            previewStatus.className = 'route-preview-status error';
            previewStatus.textContent = `${error.message} Vous pouvez saisir les prix manuellement.`;
        } finally {
            previewButton.disabled = false;
            previewButton.removeAttribute('aria-busy');
        }
    };

    document.querySelector('#add-stop').addEventListener('click', () => {
        if (rows().length >= 10) return;
        const fragment = document.querySelector('#stop-template').content.cloneNode(true);
        const destination = destinationRow();
        stopList.insertBefore(fragment, destination);
        const added = rows().at(-2);
        const used = new Set(rows().map((row) => row.querySelector('[name="city_slug"]').value));
        const city = added.querySelector('[name="city_slug"]');
        const next = [...city.options].find((option) => !used.has(option.value));
        if (next) city.value = next.value;
        loadPoints(added);
        syncFares();
        invalidateRoute();
    });

    stopList.addEventListener('click', async (event) => {
        const remove = event.target.closest('.stop-remove');
        if (remove) {
            const row = remove.closest('.stop-row');
            if (row?.dataset.stopKind === 'intermediate') {
                row.remove();
                syncFares();
                invalidateRoute();
            }
            return;
        }
        const button = event.target.closest('.geocode-location');
        if (!button) return;
        const row = button.closest('.stop-row');
        const query = row.querySelector('[name="geocode_query"]').value.trim();
        const result = row.querySelector('.geocode-result');
        if (!query) { result.textContent = 'Saisissez un lieu à rechercher.'; return; }
        button.disabled = true;
        result.textContent = 'Recherche explicite…';
        try {
            const csrf = await fetch('/api/csrf-token', {credentials: 'same-origin'}).then((response) => response.json()).then((body) => body.data.token);
            const response = await fetch('/api/geo/geocode', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf}, body: JSON.stringify({query})});
            const body = await response.json();
            if (!response.ok) throw new Error(body.error || 'Lieu introuvable.');
            row.dataset.geoLatitude = body.data.latitude;
            row.dataset.geoLongitude = body.data.longitude;
            row.dataset.geoLabel = body.data.label;
            row.querySelector('[name="meeting_point_id"]').value = '';
            result.textContent = `Lieu sélectionné : ${body.data.label}`;
            invalidateRoute();
        } catch (error) { result.textContent = error.message; }
        button.disabled = false;
    });

    stopList.addEventListener('change', (event) => {
        if (event.target.matches('[name="city_slug"]')) { loadPoints(event.target.closest('.stop-row')); invalidateRoute(); }
        if (event.target.matches('[name="meeting_point_id"]')) { clearGeoSelection(event.target.closest('.stop-row')); invalidateRoute(); }
    });

    rows().forEach(loadPoints);
    syncFares();
    previewButton.addEventListener('click', previewRoute);
    vehicleChoice.addEventListener('change', syncVehicleFields);
    syncVehicleFields();

    driverForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        message.className = 'driver-message';
        message.textContent = '';
        syncEndpointTimes();
        const stopRows = rows();
        const citySlugs = stopRows.map((row) => row.querySelector('[name="city_slug"]').value);
        if (new Set(citySlugs).size !== citySlugs.length) {
            message.textContent = 'Choisissez une ville différente pour chaque arrêt.';
            return;
        }
        const times = stopRows.map((row) => [new Date(row.querySelector('[name="arrival_at"]').value), new Date(row.querySelector('[name="departure_at"]').value)]);
        const tripStart = times[0][1];
        const invalidTime = Number.isNaN(tripStart.getTime()) || tripStart <= new Date() || times.some(([arrival, departure], index) => Number.isNaN(arrival.getTime()) || Number.isNaN(departure.getTime()) || departure < arrival || (index > 0 && arrival < times[index - 1][1]));
        if (invalidTime) {
            message.textContent = 'Vérifiez les horaires : le départ doit être futur et chaque étape doit suivre la précédente.';
            return;
        }
        const prices = [...fareFields.querySelectorAll('input')].map((input) => Math.round(Number(input.value) * 100));
        if (prices.some((price) => !Number.isInteger(price) || price < 0 || price > 1000000)) {
            message.textContent = 'Vérifiez le tarif de chaque portion.';
            return;
        }
        submit.disabled = true;
        message.textContent = 'Publication en cours…';
        try {
            const csrfResponse = await fetch('/api/csrf-token', {credentials: 'same-origin'});
            if (!csrfResponse.ok) throw new Error('Votre session a expiré. Reconnectez-vous.');
            const csrf = (await csrfResponse.json()).data.token;
            const data = new FormData(driverForm);
            const stops = stopRows.map((row, index) => ({
                city_slug: citySlugs[index],
                meeting_point_id: row.querySelector('[name="meeting_point_id"]').value,
                geocoded_location: row.dataset.geoLatitude ? {latitude: Number(row.dataset.geoLatitude), longitude: Number(row.dataset.geoLongitude), label: row.dataset.geoLabel} : null,
                arrival_at: toUtc(row.querySelector('[name="arrival_at"]').value),
                departure_at: toUtc(row.querySelector('[name="departure_at"]').value),
            }));
            let vehicleId = data.get('vehicle_id');
            if (!vehicleId) {
                const vehicleResponse = await fetch('/api/vehicles', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf}, body: JSON.stringify({make: data.get('make'), model: data.get('model'), color: data.get('color'), seat_count: Number(data.get('seat_count'))})});
                const vehicle = await vehicleResponse.json();
                if (!vehicleResponse.ok) throw new Error(vehicle.error || 'Véhicule invalide.');
                vehicleId = vehicle.data.vehicle_id;
            }
            const tripResponse = await fetch('/api/driver/trips', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf}, body: JSON.stringify({vehicle_id: vehicleId, departure_at: toUtc(originRow().querySelector('[name="departure_at"]').value), stops, segment_prices: prices})});
            const trip = await tripResponse.json();
            if (!tripResponse.ok) throw new Error(trip.error || 'Trajet invalide.');
            message.className = 'driver-message success';
            message.innerHTML = `Trajet publié. <a href="/trips/${encodeURIComponent(trip.data.id)}">Voir le trajet ↗</a>`;
        } catch (error) {
            message.textContent = error.message;
            submit.disabled = false;
        }
    });
}
