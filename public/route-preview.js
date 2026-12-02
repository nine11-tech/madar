const routeSvg = document.querySelector('#road-route-svg');

if (routeSvg) {
    const namespace = 'http://www.w3.org/2000/svg';
    const stops = [...document.querySelectorAll('.timeline-stop')].map((element) => ({
        slug: element.dataset.citySlug,
        name: element.querySelector('strong').textContent,
        longitude: Number(element.dataset.longitude),
        latitude: Number(element.dataset.latitude),
    }));
    const button = document.querySelector('#load-road-route');
    const message = document.querySelector('#route-map-message');
    const attribution = document.querySelector('#route-map-attribution');
    const add = (tag, attributes, parent = routeSvg) => {
        const element = document.createElementNS(namespace, tag);
        for (const [name, value] of Object.entries(attributes)) element.setAttribute(name, String(value));
        parent.append(element);
        return element;
    };
    const draw = (coordinates, schematic) => {
        routeSvg.replaceChildren();
        const points = coordinates.filter((point) => Array.isArray(point) && point.length >= 2 && point.every(Number.isFinite));
        const step = Math.max(1, Math.ceil(points.length / 400));
        const sampled = points.filter((_, index) => index % step === 0);
        if (points.length > 0 && sampled.at(-1) !== points.at(-1)) sampled.push(points.at(-1));
        const all = [...sampled, ...stops.map((stop) => [stop.longitude, stop.latitude])];
        const longitudes = all.map((point) => point[0]);
        const latitudes = all.map((point) => point[1]);
        const minLongitude = Math.min(...longitudes);
        const maxLongitude = Math.max(...longitudes);
        const minLatitude = Math.min(...latitudes);
        const maxLatitude = Math.max(...latitudes);
        const project = ([longitude, latitude]) => [
            28 + (longitude - minLongitude) / Math.max(0.01, maxLongitude - minLongitude) * 424,
            232 - (latitude - minLatitude) / Math.max(0.01, maxLatitude - minLatitude) * 204,
        ];
        const d = sampled.map((point, index) => {
            const [x, y] = project(point);
            return `${index === 0 ? 'M' : 'L'}${x.toFixed(1)} ${y.toFixed(1)}`;
        }).join(' ');
        add('path', {d, fill: 'none', stroke: schematic ? '#7aa58a' : '#1c7c5d', 'stroke-width': schematic ? 3 : 4, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'stroke-dasharray': schematic ? '5 8' : 'none'});
        stops.forEach((stop, index) => {
            const [x, y] = project([stop.longitude, stop.latitude]);
            add('circle', {cx: x, cy: y, r: 7, fill: index === 0 || index === stops.length - 1 ? '#e9aa55' : '#1c7c5d', stroke: '#fff', 'stroke-width': 3});
            const rightSide = x > 350;
            const label = add('text', {x: rightSide ? x - 12 : x + 11, y: Math.max(18, y - 10), 'text-anchor': rightSide ? 'end' : 'start', fill: '#143d32', 'font-size': 12, 'font-weight': 700});
            label.textContent = stop.name;
        });
        routeSvg.setAttribute('aria-label', schematic ? 'Schéma des villes du trajet, sans données routières' : 'Tracé routier fourni par OSRM avec données OpenStreetMap');
    };
    if (stops.length >= 2) draw(stops.map((stop) => [stop.longitude, stop.latitude]), true);

    if (!document.querySelector('#leaflet-route-map')) {
    button.addEventListener('click', async () => {
        button.disabled = true;
        message.textContent = 'Calcul du tracé routier…';
        const abort = new AbortController();
        const timeout = setTimeout(() => abort.abort(), 8500);
        try {
            const csrfResponse = await fetch('/api/csrf-token', {credentials: 'same-origin', signal: abort.signal});
            if (!csrfResponse.ok) throw new Error('Impossible de préparer la prévisualisation.');
            const csrf = (await csrfResponse.json()).data.token;
            const response = await fetch('/api/route/preview', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf},
                body: JSON.stringify({trip_id: document.querySelector('.route-map').dataset.tripId}),
                signal: abort.signal,
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(payload.error || 'Tracé routier indisponible.');
            const route = payload.data;
            if (!Array.isArray(route.geometry) || route.geometry.length < 2) throw new Error('Tracé routier indisponible.');
            draw(route.geometry, false);
            const kilometers = new Intl.NumberFormat('fr-MA', {maximumFractionDigits: 0}).format(route.distance_meters / 1000);
            const hours = new Intl.NumberFormat('fr-MA', {maximumFractionDigits: 1}).format(route.duration_seconds / 3600);
            message.textContent = `${kilometers} km de route · environ ${hours} h de conduite, hors arrêts.`;
            attribution.textContent = payload.attribution || 'Données routières © contributeurs OpenStreetMap ; calcul OSRM.';
            button.textContent = 'Route affichée';
        } catch (error) {
            message.textContent = error.name === 'AbortError' ? 'Le fournisseur de routage ne répond pas. Le schéma reste disponible.' : `${error.message} Le schéma reste disponible.`;
            button.disabled = false;
        } finally {
            clearTimeout(timeout);
        }
    });
    }
}
