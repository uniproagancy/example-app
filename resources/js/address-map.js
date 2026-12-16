import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const TBILISI = [41.7151, 44.8271];

const pin = () => L.divIcon({
    className: '',
    iconSize: [34, 44],
    iconAnchor: [17, 42],
    html: '<svg width="34" height="44" viewBox="0 0 34 44" style="filter:drop-shadow(0 6px 8px rgba(10,22,51,.35))"><path d="M17 1C8.2 1 1 8 1 16.7 1 28.4 17 43 17 43s16-14.6 16-26.3C33 8 25.8 1 17 1z" fill="#0B63F6" stroke="#fff" stroke-width="2"/><circle cx="17" cy="16.5" r="6" fill="#fff"/></svg>',
});

export function mountAddressMap(element, { latitude, longitude, onPick }) {
    const hasPoint = latitude !== null && longitude !== null;
    const map = L.map(element, { scrollWheelZoom: false, zoomControl: true }).setView(hasPoint ? [latitude, longitude] : TBILISI, hasPoint ? 17 : 12);

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
    }).addTo(map);

    let marker = null;

    const place = (lat, lng, zoom = null) => {
        const point = [Number(lat.toFixed(7)), Number(lng.toFixed(7))];

        if (marker) {
            marker.setLatLng(point);
        } else {
            marker = L.marker(point, { icon: pin(), draggable: true, autoPan: true }).addTo(map);
            marker.on('dragend', () => {
                const moved = marker.getLatLng();
                onPick(Number(moved.lat.toFixed(7)), Number(moved.lng.toFixed(7)));
            });
        }

        if (zoom) {
            map.setView(point, zoom);
        }

        onPick(point[0], point[1]);
    };

    if (hasPoint) {
        marker = L.marker([latitude, longitude], { icon: pin(), draggable: true, autoPan: true }).addTo(map);
        marker.on('dragend', () => {
            const moved = marker.getLatLng();
            onPick(Number(moved.lat.toFixed(7)), Number(moved.lng.toFixed(7)));
        });
    }

    map.on('click', (event) => place(event.latlng.lat, event.latlng.lng));
    element.addEventListener('mouseenter', () => map.scrollWheelZoom.enable());
    element.addEventListener('mouseleave', () => map.scrollWheelZoom.disable());

    return {
        place,
        clear() {
            if (marker) {
                marker.remove();
                marker = null;
            }
        },
        resize() {
            map.invalidateSize();
        },
    };
}
