// Admin › Prospectare B2B › Hartă: one circle per county / country, sized by count, coloured by share of high relevance.
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

function init() {
    const el = document.getElementById('fp-prospect-map');
    if (!el || el.dataset.ready) return;
    el.dataset.ready = '1';
    const map = L.map(el, { scrollWheelZoom: false }).setView([45.9, 24.9], 6);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 12,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    }).addTo(map);
    const layer = L.layerGroup().addTo(map);

    const draw = (points) => {
        layer.clearLayers();
        points.forEach((p) => {
            const share = p.count ? p.high / p.count : 0;
            const color = share >= 0.5 ? '#15803d' : share > 0 ? '#b45309' : '#6b7280';
            const m = L.circleMarker([p.lat, p.lng], {
                radius: 8 + Math.sqrt(p.count) * 5, color, weight: 2, fillColor: color, fillOpacity: 0.35,
            }).addTo(layer);
            const tip = document.createElement('div');
            const strong = document.createElement('strong');
            strong.textContent = p.label;
            tip.append(strong, document.createElement('br'),
                `${p.count} ${p.count === 1 ? 'firmă' : 'firme'}, ${p.high} cu relevanță ridicată`, document.createElement('br'), `scor mediu ${p.avg}`);
            m.bindTooltip(tip);
            m.on('click', () => { window.location.href = p.url; });
        });
    };
    draw(JSON.parse(el.dataset.points || '[]'));
    window.addEventListener('prospect-map', (e) => draw(e.detail.points || []));
}

document.addEventListener('DOMContentLoaded', init);
document.addEventListener('livewire:navigated', init);
init();
