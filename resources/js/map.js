// The extension map: Leaflet from npm, OpenStreetMap tiles, one pin per barangay with published services.
// The page already lists the same places as plain text, so this only adds the map.
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

// A location pin whose tip sits on the barangay, with the number of services in its head.
const PIN_PATH = 'M15 1.5C7.5 1.5 1.5 7.4 1.5 14.7c0 9.9 11.6 24.3 12.6 25.6a1.1 1.1 0 0 0 1.8 0c1-1.3 12.6-15.7 12.6-25.6C28.5 7.4 22.5 1.5 15 1.5Z';
const SVG = 'http://www.w3.org/2000/svg';

// At fractional zooms the browser can leave hairline gaps between scaled tiles. Drawing each tile 1px larger than its
// grid cell makes neighbours overlap slightly; the tiles are opaque, so the overlap is invisible as long as they are
// not blended additively (leaflet.css sets plus-lighter, which the page CSS turns back to normal for this map).
const SeamlessTileLayer = L.TileLayer.extend({
    _initTile(tile) {
        L.TileLayer.prototype._initTile.call(this, tile);
        const size = this.getTileSize();
        tile.style.width = `${size.x + 1}px`;
        tile.style.height = `${size.y + 1}px`;
    },
});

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
    // Only the newest few (data-listed); a link opens all of them in the repository.
    pin.services.slice(0, Number(el.dataset.listed) || pin.services.length).forEach((service) => {
        const item = document.createElement('li');
        const link = text('a', service.title || 'Untitled service');
        link.href = service.url;
        const meta = text('span', `${service.campus} Campus${service.department ? ` · ${service.department}` : ''}${service.code ? ` · ${service.code}` : ''}${service.end_date ? ` · ended ${service.end_date}` : ''}`, 'cell-secondary');
        item.append(link, meta);
        list.appendChild(item);
    });
    if (list.children.length < pin.services.length) {
        const item = document.createElement('li');
        const more = text('a', `See all ${pin.services.length} services in ${pin.name}`, 'map-more');
        more.href = pin.all_url;
        item.appendChild(more);
        list.appendChild(item);
    }
    panel.replaceChildren(heading, text('p', plural(pin.services.length), 'cell-secondary'), list);
};

if (el && panel) {
    // Bohol only: the bounds, outline and sea colour come from config/extrack.php through the page.
    const settings = JSON.parse(el.dataset.map);
    const bounds = L.latLngBounds(settings.bounds.sw, settings.bounds.ne);
    el.style.background = settings.sea;
    const map = L.map(el, { scrollWheelZoom: true, maxBounds: bounds, maxBoundsViscosity: 1.0, zoomSnap: 0.25 })
        .setView(settings.centre, settings.zoom, { animate: false });
    // Never zoom out wider than the province; recomputed when the map's size changes (phones, rotation).
    // getBoundsZoom() never returns less than the current minZoom, so lift the limit first or it could only ever rise.
    // If the view ends up below the new limit it is zoomed in without animation, so it cannot block a later fit.
    const fitMinZoom = () => {
        map.setMinZoom(0);
        const min = map.getBoundsZoom(bounds, false);
        if (map.getZoom() < min) map.setZoom(min, { animate: false });
        map.setMinZoom(min);
    };
    map.invalidateSize({ animate: false });
    fitMinZoom();
    map.on('resize', fitMinZoom);
    // The opening view is set without animation: Leaflet ignores view changes while a zoom animation runs, so an
    // animated start could be overtaken by the pins' fit below and leave the view and the mask out of step.
    map.fitBounds(bounds, { animate: false });
    new SeamlessTileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18,
        bounds,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map);

    // Everything outside the outline is covered by an opaque sea-coloured shape (a world-sized ring with the outline
    // as its hole), above the tiles and below the pins, so no neighbouring island or tile edge shows.
    // A canvas renderer is used because a world-sized SVG path is rasterised in pieces and leaves hairline seams. It draws far beyond the visible area so nothing flashes through while dragging.
    const world = [[-85, -180], [-85, 180], [85, 180], [85, -180]];
    L.polygon([world, settings.outline], {
        renderer: L.canvas({ padding: 1 }),
        stroke: false,
        fillColor: settings.sea,
        fillOpacity: 1,
        interactive: false,
    }).addTo(map);

    // Fit to the pins, but never while the user's own zoom is animating (the call would be ignored); wait for it to end.
    let zooming = false;
    map.on('zoomanim', () => { zooming = true; });
    map.on('zoomend', () => { zooming = false; });
    const fitPins = (points) => {
        if (zooming) {
            map.once('zoomend', () => fitPins(points));
            return;
        }
        map.fitBounds(L.latLngBounds(points), { paddingTopLeft: [40, 60], paddingBottomRight: [40, 40], maxZoom: 13, animate: false });
    };

    const layer = L.layerGroup().addTo(map);
    const markers = new Map();
    let selected = null;

    const select = (pin) => {
        if (selected !== null) markers.get(selected)?.marker.setIcon(pinIcon(markers.get(selected).pin, false)).setZIndexOffset(0);
        selected = pin.barangay_id;
        markers.get(selected).marker.setIcon(pinIcon(pin, true)).setZIndexOffset(1000);
        showPlace(pin);
    };

    // Loads the pins for the current filters. Called once on page load, and again by liveFilters (app.js) whenever
    // the filters change: the old pins go, the side panel resets, and the view fits the new pins (or all of Bohol).
    let request = null;
    const loadPins = (query) => {
        request?.abort();
        const current = new AbortController();
        request = current;
        const url = `${el.dataset.url}${query ? `?${query}` : ''}`;
        fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: current.signal })
            .then((response) => (response.ok ? response.json() : Promise.reject(new Error('The map data could not be loaded.'))))
            .then(({ data }) => {
                layer.clearLayers();
                markers.clear();
                selected = null;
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
                    fitPins(data.map((pin) => [pin.lat, pin.lng]));
                } else {
                    panel.replaceChildren(text('p', 'No places match these filters.', 'empty'));
                    if (query !== el.dataset.query) map.fitBounds(bounds, { animate: false });
                }
                el.dataset.query = query;
            })
            .catch((error) => {
                if (error.name === 'AbortError') return;
                panel.replaceChildren(text('p', `${error.message} The list of places below still works.`, 'empty'));
            });
    };

    loadPins(el.dataset.query);
    window.addEventListener('filters:changed', (event) => {
        panel.replaceChildren(text('p', 'Select a pin to see its services.', 'empty'));
        loadPins(event.detail.query);
    });
}
