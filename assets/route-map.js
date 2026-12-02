import L from 'leaflet';

const container = document.querySelector('#leaflet-route-map');
const button = document.querySelector('#load-road-route');
const message = document.querySelector('#route-map-message');
const attribution = document.querySelector('#route-map-attribution');

if (container && button) {
    const stops = [...document.querySelectorAll('.timeline-stop')].map((element) => ({
        name: element.querySelector('strong')?.textContent?.trim() || 'Étape',
        slug: element.dataset.citySlug || '',
        latitude: Number(element.dataset.latitude),
        longitude: Number(element.dataset.longitude),
    })).filter((stop) => Number.isFinite(stop.latitude) && Number.isFinite(stop.longitude));
    let map;

    const showFallback = (reason) => {
        container.hidden = true;
        document.querySelector('#road-route-svg')?.removeAttribute('hidden');
        if (map) { map.remove(); map = undefined; }
        message.textContent = `${reason} Le schéma reste disponible.`;
        button.disabled = false;
        button.textContent = 'Réessayer la carte ↗';
    };

    const renderMap = (geometry) => {
        if (!map) {
            map = L.map(container, {scrollWheelZoom: false, zoomControl: true});
            const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '<a href="https://www.openstreetmap.org/copyright">© contributeurs OpenStreetMap</a>',
            });
            tiles.on('tileerror', () => showFallback('Les tuiles de la carte sont indisponibles.'));
            tiles.addTo(map);
        }
        const line = geometry.map(([longitude, latitude]) => [latitude, longitude]);
        const route = L.polyline(line, {color: '#1c7c5d', weight: 5, opacity: 0.9}).addTo(map);
        const bounds = L.latLngBounds(line);
        stops.forEach((stop, index) => {
            const marker = L.circleMarker([stop.latitude, stop.longitude], {
                radius: index === 0 || index === stops.length - 1 ? 9 : 7,
                color: '#fff', weight: 3, fillColor: index === 0 || index === stops.length - 1 ? '#e0a145' : '#1c7c5d', fillOpacity: 1,
            }).addTo(map);
            marker.bindTooltip(stop.name, {direction: 'top', offset: [0, -7]});
            bounds.extend([stop.latitude, stop.longitude]);
        });
        map.fitBounds(bounds.pad(0.18));
        window.setTimeout(() => map.invalidateSize(), 50);
        route.bringToBack();
    };

    button.addEventListener('click', async () => {
        button.disabled = true;
        message.textContent = 'Calcul de la route réelle…';
        try {
            const csrf = await fetch('/api/csrf-token', {credentials: 'same-origin'}).then((response) => response.json()).then((body) => body.data.token);
            const response = await fetch('/api/route/preview', {
                method: 'POST', credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf},
                body: JSON.stringify({trip_id: document.querySelector('.route-map').dataset.tripId}),
            });
            const payload = await response.json();
            if (!response.ok || !Array.isArray(payload.data?.geometry)) throw new Error(payload.error || 'Tracé routier indisponible.');
            container.hidden = false;
            renderMap(payload.data.geometry);
            document.querySelector('#road-route-svg')?.setAttribute('hidden', 'hidden');
            message.textContent = 'Route routière interactive. Vous pouvez zoomer et déplacer la carte.';
            attribution.textContent = payload.attribution || 'Données routières © contributeurs OpenStreetMap ; calcul OSRM.';
            button.textContent = 'Route affichée';
        } catch (error) {
            showFallback(error.message || 'Le fournisseur est indisponible.');
        }
    });
}
