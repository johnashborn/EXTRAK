// The extension map: Leaflet from npm, OpenStreetMap tiles, one pin per barangay with published services.
// The page already lists the same places as plain text, so this only adds the map.
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

// A location pin whose tip sits on the barangay, with the number of services in its head.
const PIN_PATH = 'M15 1.5C7.5 1.5 1.5 7.4 1.5 14.7c0 9.9 11.6 24.3 12.6 25.6a1.1 1.1 0 0 0 1.8 0c1-1.3 12.6-15.7 12.6-25.6C28.5 7.4 22.5 1.5 15 1.5Z';
const SVG = 'http://www.w3.org/2000/svg';

const el = document.getElementById('service-map');
const panel = document.getElementById('map-panel');

const text = (tag, value, className) => {
    const node = document.createElement(tag);
    node.textContent = value;
    if (className) node.className = className;
    return node;
};

const plural = (n) => `${n} ${n === 1 ? 'service' : 'services'}`;

const pinIcon = (pin, selected) => {
    const wrap = document.createElement('span');
    const svg = document.createElementNS(SVG, 'svg');
    svg.setAttribute('viewBox', '0 0 30 42');
    svg.setAttribute('aria-hidden', 'true');
    const path = document.createElementNS(SVG, 'path');
    path.setAttribute('d', PIN_PATH);
    path.setAttribute('fill', pin.colour);
    svg.appendChild(path);
    wrap.append(svg, text('b', String(pin.services.length)));

    return L.divIcon({
        className: selected ? 'pin on' : 'pin',
        iconSize: [30, 42],
        iconAnchor: [15, 41],
        html: wrap,
    });
};

const showPlace = (pin) => {
    const heading = text('p', `${pin.name}, ${pin.municipality}`, 'map-place-name');
    const list = document.createElement('ul');
    list.className = 'map-services';
    pin.services.forEach((service) => {
        const item = document.createElement('li');
        const link = text('a', service.title || 'Untitled service');
        link.href = service.url;
        const meta = text('span', `${service.campus} Campus${service.code ? ` · ${service.code}` : ''}${service.end_date ? ` · ended ${service.end_date}` : ''}`, 'cell-secondary');
        item.append(link, meta);
        list.appendChild(item);
    });
    panel.replaceChildren(heading, text('p', plural(pin.services.length), 'cell-secondary'), list);
};

if (el && panel) {
    // Bohol only: the centre, zoom and bounds come from config/extrack.php through the page.
    const settings = JSON.parse(el.dataset.map);
    const bounds = L.latLngBounds(settings.bounds.sw, settings.bounds.ne);
    const map = L.map(el, { scrollWheelZoom: true, maxBounds: bounds, maxBoundsViscosity: 1.0 }).setView(settings.centre, settings.zoom);
    // Never zoom out wider than the province; recomputed when the map's size changes (phones, rotation).
    // getBoundsZoom() never returns less than the current minZoom, so lift the limit first or it could only ever rise.
    // setMinZoom() zooms in only if the view is now below the new limit; it never zooms out, so it cannot fight fitBounds.
    const fitMinZoom = () => {
        map.setMinZoom(0);
        map.setMinZoom(map.getBoundsZoom(bounds, false));
    };
    map.invalidateSize();
    fitMinZoom();
    map.on('resize', fitMinZoom);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18,
        bounds,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map);

    const layer = L.layerGroup().addTo(map);
    const markers = new Map();
    let selected = null;

    const select = (pin) => {
        if (selected !== null) markers.get(selected)?.marker.setIcon(pinIcon(markers.get(selected).pin, false)).setZIndexOffset(0);
        selected = pin.barangay_id;
        markers.get(selected).marker.setIcon(pinIcon(pin, true)).setZIndexOffset(1000);
        showPlace(pin);
    };

    const url = `${el.dataset.url}${el.dataset.query ? `?${el.dataset.query}` : ''}`;
    fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then((response) => (response.ok ? response.json() : Promise.reject(new Error('The map data could not be loaded.'))))
        .then(({ data }) => {
            data.forEach((pin) => {
                const marker = L.marker([pin.lat, pin.lng], {
                    icon: pinIcon(pin, false),
                    title: `${pin.name}, ${pin.municipality}: ${plural(pin.services.length)}`,
                    keyboard: true,
                }).on('click', () => select(pin))
                    // Leaflet fires `keypress` on a focused marker for Enter and Space; it never turns that into a click.
                    .on('keypress', (event) => {
                        const key = event.originalEvent;
                        if (key.key !== 'Enter' && key.key !== ' ' && key.keyCode !== 13 && key.keyCode !== 32) return;
                        key.preventDefault();
                        select(pin);
                    })
                    .addTo(layer);
                markers.set(pin.barangay_id, { marker, pin });
            });
            if (data.length > 0) {
                map.fitBounds(L.latLngBounds(data.map((pin) => [pin.lat, pin.lng])), { padding: [40, 40], maxZoom: 13 });
            }
        })
        .catch((error) => {
            panel.replaceChildren(text('p', `${error.message} The list of places below still works.`, 'empty'));
        });
}
