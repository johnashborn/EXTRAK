// EXTRACK landing page: the campus map (Leaflet from npm). The hero's gate drawing is pure CSS.
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

/** The campus map: the real Bohol from OpenStreetMap, fixed in place, one pin per campus town. */
function campusMap(el) {
    const map = L.map(el, {
        zoomControl: false, attributionControl: false, dragging: false, scrollWheelZoom: false, doubleClickZoom: false,
        boxZoom: false, keyboard: false, touchZoom: false, tap: false, zoomSnap: 0.25,
    });
    map.fitBounds([[9.53, 123.8], [10.05, 124.56]]);
    L.control.attribution({ position: 'bottomleft', prefix: false })
        .addAttribution('&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>').addTo(map);
    const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18 }).addTo(map);
    // The drawing stays until the map has really loaded.
    tiles.once('load', () => {
        el.parentNode.classList.add('live');
        el.removeAttribute('aria-hidden');
        el.parentNode.querySelector('.campus-map')?.setAttribute('aria-hidden', 'true');
    });
    [['Main', 9.6476, 123.855, 'bottom'], ['Balilihan', 9.7553, 123.9703, 'top'], ['Bilar', 9.7095, 124.1083, 'top'],
        ['Calape', 9.8918, 123.8768, 'top'], ['Clarin', 9.9617, 124.0247, 'top'], ['Candijay', 9.8186, 124.4958, 'top']]
        .forEach(([name, lat, lng, side]) => {
            L.circleMarker([lat, lng], { radius: 7, weight: 2, className: 'campus-pin', fillOpacity: 1, interactive: false })
                .bindTooltip(name, { permanent: true, direction: side, offset: [0, side === 'top' ? -8 : 8], className: 'campus-label' })
                .addTo(map);
        });
}

const campus = document.getElementById('campus-live');
if (campus) campusMap(campus);
