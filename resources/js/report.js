// Отчёт на дашборде и странице аналитики: графики, показатели, полнота данных.
// На странице аналитики дополнительно обновляет отчёт при изменении фильтров.
import { numberFormat, renderCharts } from './charts.js';

const report = document.getElementById('report');
const form = document.getElementById('analytics-filters');
const errorBox = document.getElementById('report-error');
const loadingNote = document.getElementById('report-loading');

function renderSummary(summary) {
    Object.entries(summary).forEach(([key, value]) => {
        document.querySelectorAll(`[data-stat="${key}"]`).forEach((element) => {
            element.textContent = numberFormat.format(value);
        });
    });
}

function renderQuality(quality) {
    const list = document.getElementById('quality-list');

    if (!list) {
        return;
    }

    list.replaceChildren(...quality.map((item) => {
        const row = document.createElement('li');
        const head = document.createElement('div');
        const label = document.createElement('span');
        const percent = document.createElement('span');
        const bar = document.createElement('div');
        const fill = document.createElement('div');

        head.className = 'quality__row';
        label.textContent = item.label;
        percent.className = 'quality__percent';
        percent.textContent = `${item.percent.toLocaleString('ru-RU')} %`;
        percent.title = `${numberFormat.format(item.count)} записей`;
        bar.className = 'quality__bar';
        fill.className = 'quality__fill';
        fill.classList.toggle('is-low', item.percent < 50);
        fill.style.width = `${item.percent}%`;

        head.append(label, percent);
        bar.append(fill);
        row.append(head, bar);

        return row;
    }));
}

function renderCountriesTable(countries) {
    const body = document.getElementById('countries-table');

    if (!body) {
        return;
    }

    document.getElementById('countries-empty')?.toggleAttribute('hidden', countries.length > 0);
    body.closest('.table-wrap')?.toggleAttribute('hidden', countries.length === 0);

    body.replaceChildren(...countries.map((country) => {
        const row = document.createElement('tr');
        const cells = [
            country.name,
            numberFormat.format(country.total),
            numberFormat.format(country.species),
            `${country.coordinatesPercent.toLocaleString('ru-RU')} %`,
        ];

        cells.forEach((text, index) => {
            const cell = document.createElement('td');
            cell.textContent = text;
            cell.className = index === 0 ? 'table__primary' : 'numeric';
            row.append(cell);
        });

        return row;
    }));
}

function render(data) {
    renderSummary(data.summary);
    renderCharts(data);
    renderQuality(data.quality);
    renderCountriesTable(data.countries);
    document.getElementById('report-empty')?.toggleAttribute('hidden', data.summary.total > 0);
}

function showError(message) {
    if (errorBox) {
        errorBox.textContent = message;
        errorBox.hidden = !message;
    }
}

// Заполненные поля формы в виде параметров адресной строки
function currentQuery() {
    const params = new URLSearchParams();

    new FormData(form).forEach((value, key) => {
        if (value !== '') {
            params.append(key, value);
        }
    });

    return params;
}

// Ссылки и форма сохранения должны соответствовать показанному отчёту
function syncLinks(params) {
    const query = params.toString();

    history.replaceState(null, '', query ? `?${query}` : location.pathname);

    document.querySelectorAll('[data-filter-link]').forEach((link) => {
        const base = link.dataset.filterLink;
        link.href = query ? `${base}${base.includes('?') ? '&' : '?'}${query}` : base;
    });

    const savedFilters = document.getElementById('save-filters');

    // Параметр q сохраняется, только если вид не выбран из подсказок
    savedFilters?.replaceChildren(...[...params].map(([key, value]) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = key;
        input.value = value;

        return input;
    }));
}

async function reload() {
    const params = currentQuery();

    showError('');
    report.classList.add('is-loading');
    loadingNote?.classList.add('is-visible');

    try {
        const response = await fetch(`${report.dataset.endpoint}?${params}`, {
            headers: { Accept: 'application/json' },
        });

        const data = await response.json();

        if (response.status === 422) {
            showError(Object.values(data.errors ?? {}).flat().join(' '));

            return;
        }

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        render(data);
        syncLinks(params);
    } catch (error) {
        showError('Не удалось обновить отчёт. Проверьте соединение и попробуйте ещё раз.');
    } finally {
        report.classList.remove('is-loading');
        loadingNote?.classList.remove('is-visible');
    }
}

// Первые данные уже находятся на странице — дополнительный запрос не нужен
render(JSON.parse(document.getElementById('report-data').textContent));

if (form) {
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        reload();
    });

    // Списки и флажки применяются сразу, текст и даты — по кнопке или Enter
    form.querySelectorAll('select, input[type="checkbox"]').forEach((control) => {
        control.addEventListener('change', reload);
    });

    // Вид выбран из подсказок автодополнения — отчёт пересчитывается сразу
    form.addEventListener('species-picker:change', reload);
}
