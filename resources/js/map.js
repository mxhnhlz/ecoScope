// Интерактивная карта наблюдений на Leaflet и плитках OpenStreetMap.
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const numberFormat = new Intl.NumberFormat('ru-RU');

const MARKER_STYLE = {
    radius: 6,
    color: '#ffffff',
    weight: 1.5,
    fillColor: '#0f8f88',
    fillOpacity: 0.85,
};

function createMap(element) {
    // Точки рисуются на одном холсте (canvas) — так карта не тормозит при тысячах точек
    const map = L.map(element, { preferCanvas: true, worldCopyJump: true }).setView([55, 60], 3);

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18,
        attribution: '&copy; участники <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
    }).addTo(map);

    return map;
}

// Содержимое подсказки собирается через textContent, чтобы текст из базы
// не мог быть выполнен как HTML.
function popupContent(point) {
    const box = document.createElement('div');
    const name = document.createElement('div');
    const meta = document.createElement('div');
    const link = document.createElement('a');

    name.className = 'map-popup__name';
    name.textContent = point.name;
    box.append(name);

    // Научное название второй строкой, если основное — русское
    if (point.scientificName && point.scientificName !== point.name) {
        const latin = document.createElement('div');
        latin.className = 'map-popup__latin';
        latin.textContent = point.scientificName;
        box.append(latin);
    }

    meta.className = 'map-popup__meta';
    meta.textContent = [point.date, point.country].filter(Boolean).join(' · ') || 'Дата и страна не указаны';
    link.href = point.url;
    link.textContent = 'Открыть наблюдение';

    box.append(meta, link);

    return box;
}

// Маленькая карта одной точки на странице наблюдения
function initSingleMap(element) {
    const position = [Number(element.dataset.lat), Number(element.dataset.lng)];
    const map = createMap(element).setView(position, 8);

    L.circleMarker(position, { ...MARKER_STYLE, radius: 9 }).addTo(map);
}

// Основная карта с фильтрами
function initExplorerMap(element) {
    const map = createMap(element);
    const layer = L.layerGroup().addTo(map);
    const form = document.getElementById('map-filters');
    const status = document.getElementById('map-status');
    const overlay = document.getElementById('map-overlay');
    const overlayText = document.getElementById('map-overlay-text');

    function showOverlay(text) {
        overlayText.textContent = text;
        overlay.classList.toggle('is-visible', text !== '');
    }

    async function loadPoints() {
        const params = new URLSearchParams();

        new FormData(form).forEach((value, key) => {
            if (value !== '') {
                params.append(key, value);
            }
        });

        showOverlay('Загружаем точки…');
        status.textContent = '';

        try {
            const response = await fetch(`${element.dataset.endpoint}?${params}`, {
                headers: { Accept: 'application/json' },
            });

            const data = await response.json();

            if (response.status === 422) {
                showOverlay(Object.values(data.errors ?? {}).flat().join(' '));

                return;
            }

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            layer.clearLayers();

            data.points.forEach((point) => {
                L.circleMarker([point.lat, point.lng], MARKER_STYLE)
                    .bindPopup(() => popupContent(point))
                    .addTo(layer);
            });

            history.replaceState(null, '', params.toString() ? `?${params}` : location.pathname);

            if (data.points.length === 0) {
                showOverlay('По выбранным условиям нет наблюдений с координатами.');

                return;
            }

            showOverlay('');
            map.fitBounds(L.latLngBounds(data.points.map((point) => [point.lat, point.lng])), { padding: [30, 30], maxZoom: 10 });

            status.textContent = data.total > data.points.length
                ? `Показано ${numberFormat.format(data.points.length)} последних точек из ${numberFormat.format(data.total)}. Уточните фильтры, чтобы увидеть остальные.`
                : `Показано точек: ${numberFormat.format(data.points.length)}.`;
        } catch (error) {
            showOverlay('Не удалось загрузить точки. Проверьте соединение и попробуйте ещё раз.');
        }
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        loadPoints();
    });

    form.querySelectorAll('select').forEach((select) => select.addEventListener('change', loadPoints));
    form.addEventListener('species-picker:change', loadPoints);

    loadPoints();
}

const SERIES_COLORS = ['#17503d', '#0f8f88', '#d9a441', '#5b8fb0', '#b4443a', '#7fc48f', '#b98a6a'];

// Карта-сетка: записи, сгруппированные на сервере в ячейки. Данные — в <script type="application/json">.
// Формат: [{ name, cells: [{ lat, lng, count }] }] — несколько серий окрашиваются разными цветами.
function initGridMap(element) {
    const source = document.getElementById(element.dataset.cells);
    const series = source ? JSON.parse(source.textContent) : [];
    const map = createMap(element);
    const bounds = [];
    const max = Math.max(1, ...series.flatMap((item) => item.cells.map((cell) => cell.count)));

    series.forEach((item, index) => {
        const color = SERIES_COLORS[index % SERIES_COLORS.length];

        item.cells.forEach((cell) => {
            // Площадь круга пропорциональна числу записей
            const radius = 4 + 16 * Math.sqrt(cell.count / max);

            L.circleMarker([cell.lat, cell.lng], {
                radius,
                color: '#ffffff',
                weight: 1,
                fillColor: color,
                fillOpacity: series.length > 1 ? 0.6 : 0.75,
            })
                .bindTooltip(() => {
                    const box = document.createElement('div');
                    box.textContent = `${item.name}: ${numberFormat.format(cell.count)} записей`;

                    return box;
                })
                .addTo(map);

            bounds.push([cell.lat, cell.lng]);
        });
    });

    if (series.length > 1) {
        const legend = L.control({ position: 'bottomleft' });

        legend.onAdd = () => {
            const box = L.DomUtil.create('div', 'map-legend');

            series.forEach((item, index) => {
                const row = document.createElement('div');
                const dot = document.createElement('span');
                dot.className = 'map-legend__dot';
                dot.style.background = SERIES_COLORS[index % SERIES_COLORS.length];
                row.append(dot, document.createTextNode(item.name));
                box.append(row);
            });

            return box;
        };

        legend.addTo(map);
    }

    if (bounds.length > 0) {
        map.fitBounds(L.latLngBounds(bounds), { padding: [30, 30], maxZoom: 6 });
    }
}

document.querySelectorAll('[data-map]').forEach((element) => {
    if (element.dataset.map === 'single') {
        initSingleMap(element);
    } else if (element.dataset.map === 'grid') {
        initGridMap(element);
    } else {
        initExplorerMap(element);
    }
});
