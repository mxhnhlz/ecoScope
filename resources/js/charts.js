// Построение графиков Chart.js по данным отчёта.
import { Chart, registerables } from 'chart.js';

Chart.register(...registerables);

const COLORS = {
    forest: '#17503d',
    teal: '#0f8f88',
    sage: '#8fae98',
    grid: '#e4ede4',
    text: '#6b7d73',
    palette: ['#17503d', '#0f8f88', '#7fc48f', '#d9a441', '#5b8fb0', '#b98a6a', '#b7c4bb'],
};

Chart.defaults.font.family = "'Manrope', system-ui, sans-serif";
Chart.defaults.font.size = 12;
Chart.defaults.color = COLORS.text;
Chart.defaults.maintainAspectRatio = false;
Chart.defaults.plugins.legend.display = false;
Chart.defaults.plugins.tooltip.backgroundColor = '#14261f';
Chart.defaults.plugins.tooltip.padding = 10;
Chart.defaults.plugins.tooltip.cornerRadius = 8;

const numberFormat = new Intl.NumberFormat('ru-RU');

// Уже созданные графики: при обновлении данных они не пересоздаются, а перерисовываются.
const charts = {};

function countAxis() {
    return {
        beginAtZero: true,
        grid: { color: COLORS.grid },
        border: { display: false },
        ticks: { precision: 0, callback: (value) => numberFormat.format(value) },
    };
}

function categoryAxis() {
    return { grid: { display: false }, border: { color: COLORS.grid } };
}

/**
 * Создаёт или обновляет график на холсте с указанным id.
 * Если холста на странице нет — ничего не делает; если данных нет — показывает заглушку.
 */
function draw(id, type, labels, values, options = {}, datasetOptions = {}) {
    const canvas = document.getElementById(id);

    if (!canvas) {
        return;
    }

    const hasData = values.some((value) => value > 0);
    canvas.closest('.chart-box')?.classList.toggle('is-empty', !hasData);

    if (charts[id]) {
        charts[id].data.labels = labels;
        charts[id].data.datasets[0].data = values;
        charts[id].update();

        return;
    }

    charts[id] = new Chart(canvas, {
        type,
        data: { labels, datasets: [{ data: values, label: 'Наблюдений', ...datasetOptions }] },
        options,
    });
}

export function renderCharts(report) {
    draw('chart-years', 'bar', report.byYear.labels, report.byYear.values, {
        scales: { x: categoryAxis(), y: countAxis() },
    }, { backgroundColor: COLORS.forest, borderRadius: 5, maxBarThickness: 42 });

    draw('chart-months', 'line', report.byMonth.labels, report.byMonth.values, {
        scales: { x: categoryAxis(), y: countAxis() },
    }, {
        borderColor: COLORS.teal,
        backgroundColor: 'rgba(15, 143, 136, 0.12)',
        fill: true,
        tension: 0.35,
        pointRadius: 3,
        pointBackgroundColor: COLORS.teal,
    });

    draw('chart-species', 'bar', report.topSpecies.map((row) => row.name), report.topSpecies.map((row) => row.total), {
        indexAxis: 'y',
        scales: { x: countAxis(), y: categoryAxis() },
        plugins: {
            tooltip: {
                callbacks: {
                    // Во всплывающей подсказке под русским названием — научное
                    afterTitle: (items) => {
                        const row = report.topSpecies[items[0]?.dataIndex];

                        return row && row.scientificName !== row.name ? row.scientificName : '';
                    },
                },
            },
        },
    }, { backgroundColor: COLORS.teal, borderRadius: 5, maxBarThickness: 22 });

    draw('chart-countries', 'bar', report.countries.map((row) => row.name), report.countries.map((row) => row.total), {
        scales: { x: categoryAxis(), y: countAxis() },
    }, { backgroundColor: COLORS.sage, hoverBackgroundColor: COLORS.forest, borderRadius: 5, maxBarThickness: 42 });

    draw('chart-classes', 'doughnut', report.classes.labels, report.classes.values, {
        cutout: '62%',
        plugins: { legend: { display: true, position: 'right', labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true } } },
    }, { backgroundColor: COLORS.palette, borderWidth: 2, borderColor: '#fff' });
}

// Цвета серий на графиках сравнения; те же цвета у кружков на карте и в таблицах.
export const SERIES_COLORS = ['#17503d', '#0f8f88', '#d9a441', '#5b8fb0', '#b4443a', '#7fc48f', '#b98a6a'];

/**
 * Универсальный график по описанию с сервера:
 * { id, type: 'bar' | 'barH' | 'line' | 'doughnut', labels, series: [{ label, values }],
 *   legend, percent, highlight: { подпись: 'high' | 'low' } }.
 * Подписи и значения приходят как данные, а не как HTML.
 */
function drawSpec(spec) {
    const canvas = document.getElementById(spec.id);

    if (!canvas) {
        return;
    }

    const series = Array.isArray(spec.series) ? spec.series : [];
    const hasData = series.some((item) => item.values.some((value) => value > 0));
    canvas.closest('.chart-box')?.classList.toggle('is-empty', !hasData);

    if (charts[spec.id]) {
        charts[spec.id].destroy();
    }

    const horizontal = spec.type === 'barH';
    const type = horizontal ? 'bar' : spec.type;
    const single = series.length === 1;
    const highlight = spec.highlight && !Array.isArray(spec.highlight) ? spec.highlight : {};
    const format = (value) => (spec.percent ? `${value.toLocaleString('ru-RU')} %` : numberFormat.format(value));

    const datasets = series.map((item, index) => {
        const color = SERIES_COLORS[index % SERIES_COLORS.length];

        if (type === 'doughnut') {
            return { label: item.label, data: item.values, backgroundColor: COLORS.palette, borderWidth: 2, borderColor: '#fff' };
        }

        if (type === 'line') {
            return {
                label: item.label,
                data: item.values,
                borderColor: color,
                backgroundColor: single ? 'rgba(15, 143, 136, 0.12)' : color,
                fill: single,
                tension: 0.3,
                pointRadius: item.values.length > 60 ? 0 : 3,
                pointBackgroundColor: color,
                borderWidth: 2,
            };
        }

        return {
            label: item.label,
            data: item.values,
            // Выделение необычных значений (например, годов-выбросов по IQR)
            backgroundColor: single
                ? spec.labels.map((label) => ({ high: '#b4443a', low: '#d9a441' })[highlight[label]] ?? COLORS.forest)
                : color,
            borderRadius: 5,
            maxBarThickness: horizontal ? 22 : 42,
        };
    });

    const valueAxis = { ...countAxis(), ticks: { precision: 0, callback: (value) => format(value) } };

    if (spec.percent) {
        valueAxis.max = 100;
    }

    charts[spec.id] = new Chart(canvas, {
        type,
        data: { labels: spec.labels, datasets },
        options: {
            indexAxis: horizontal ? 'y' : 'x',
            interaction: { mode: type === 'doughnut' ? 'nearest' : 'index', intersect: false },
            scales: type === 'doughnut' ? {} : (horizontal ? { x: valueAxis, y: categoryAxis() } : { x: categoryAxis(), y: valueAxis }),
            cutout: type === 'doughnut' ? '62%' : undefined,
            plugins: {
                legend: {
                    display: Boolean(spec.legend),
                    position: type === 'doughnut' ? 'right' : 'bottom',
                    labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true },
                },
                tooltip: {
                    callbacks: {
                        // У горизонтальной диаграммы значение по оси X, у круговой — само число
                        label: (context) => {
                            const value = type === 'doughnut' ? context.parsed : (horizontal ? context.parsed.x : context.parsed.y);

                            return `${type === 'doughnut' ? context.label : context.dataset.label}: ${format(value)}`;
                        },
                    },
                },
            },
        },
    });
}

export function renderSpecs(specs) {
    specs.forEach(drawSpec);
}

export { numberFormat };
