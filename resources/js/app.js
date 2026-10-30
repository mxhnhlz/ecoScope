// Общий сценарий для всех страниц EcoScope.
// Графики и карта подключаются только на тех страницах, где они есть.

// Боковое меню на узких экранах
const menuButton = document.querySelector('[data-menu-button]');
const backdrop = document.querySelector('[data-sidebar-backdrop]');

function toggleSidebar(open) {
    document.body.classList.toggle('sidebar-open', open);
    menuButton?.setAttribute('aria-expanded', String(open));
}

menuButton?.addEventListener('click', () => {
    toggleSidebar(!document.body.classList.contains('sidebar-open'));
});

backdrop?.addEventListener('click', () => toggleSidebar(false));

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        toggleSidebar(false);
    }
});

// Формы с подтверждением (например, удаление сохранённого отчёта)
document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
});

// Долгие операции: кнопка блокируется и показывает, что идёт работа
document.querySelectorAll('form[data-loading-text]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (event.defaultPrevented) {
            return;
        }

        const button = form.querySelector('button[type="submit"]');

        if (button) {
            button.disabled = true;
            button.innerHTML = '<span class="spinner"></span>';
            button.append(` ${form.dataset.loadingText}`);
        }
    });
});

// Сообщение об успехе скрывается само через несколько секунд
document.querySelectorAll('[data-auto-dismiss]').forEach((alert) => {
    setTimeout(() => alert.remove(), 6000);
});

// Фото вида не загрузилось (удалено у источника, нет сети) — показываем заглушку.
// Обработчик на document в фазе перехвата: событие error у img не всплывает.
document.addEventListener('error', (event) => {
    const image = event.target;

    if (image instanceof HTMLImageElement && image.hasAttribute('data-photo-fallback')) {
        const figure = image.closest('.species-photo');
        image.remove();
        figure?.querySelector('.species-photo__placeholder')?.removeAttribute('hidden');
        figure?.querySelector('.species-photo__credit, .species-photo__caption')?.remove();
    }
}, true);

// Модули страниц загружаются по требованию
if (document.getElementById('report')) {
    import('./report.js');
}

if (document.querySelector('[data-species-picker]')) {
    import('./species-picker.js');
}

const chartSpecs = document.querySelector('script[data-charts]');

if (chartSpecs) {
    import('./charts.js').then(({ renderSpecs }) => renderSpecs(JSON.parse(chartSpecs.textContent)));
}

if (document.querySelector('[data-map]')) {
    import('./map.js');
}
