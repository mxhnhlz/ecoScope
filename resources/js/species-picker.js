// Поле выбора вида с автодополнением (компонент <x-species-picker>).
//
// - запрос отправляется после ввода 2 символов и паузы 250 мс;
//   предыдущий незавершённый запрос отменяется (AbortController);
// - выбор мышью или клавиатурой (↑ ↓ Enter Esc), роли ARIA combobox/listbox;
// - в форму уходит идентификатор вида, а не текст;
// - весь текст из базы вставляется через textContent — HTML не интерпретируется.

const MIN_LENGTH = 2;
const DELAY = 250;
const numberFormat = new Intl.NumberFormat('ru-RU');

function plural(count, forms) {
    const mod10 = count % 10;
    const mod100 = count % 100;

    if (mod10 === 1 && mod100 !== 11) {
        return forms[0];
    }

    return mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14) ? forms[1] : forms[2];
}

function initPicker(root) {
    const input = root.querySelector('[data-picker-input]');
    const panel = root.querySelector('[data-picker-panel]');
    const list = root.querySelector('[data-picker-list]');
    const status = root.querySelector('[data-picker-status]');
    const gbifLink = root.querySelector('[data-picker-gbif]');
    const clearButton = root.querySelector('[data-picker-clear]');
    const valueInput = root.querySelector('[data-picker-value]');
    const chips = root.querySelector('[data-picker-chips]');

    const multiple = root.dataset.mode === 'multiple';
    const max = Number(root.dataset.max || 1);
    const textName = root.dataset.textName || '';

    let results = [];
    let activeIndex = -1;
    let timer = null;
    let controller = null;

    function setExpanded(open) {
        panel.hidden = !open;
        input.setAttribute('aria-expanded', String(open));

        if (!open) {
            input.removeAttribute('aria-activedescendant');
            activeIndex = -1;
        }
    }

    function selectedIds() {
        return chips ? [...chips.querySelectorAll('[data-id]')].map((chip) => Number(chip.dataset.id)) : [];
    }

    function updateClearButton() {
        clearButton.hidden = input.value === '' && (!valueInput || valueInput.disabled);
    }

    function setStatus(text, kind = '') {
        status.textContent = text;
        status.dataset.kind = kind;
    }

    function updateGbifLink(query) {
        const url = new URL(root.dataset.gbifUrl, window.location.origin);

        if (query.length >= MIN_LENGTH) {
            url.searchParams.set('q', query);
        }

        url.hash = 'search';
        gbifLink.href = url.toString();
        gbifLink.querySelector('span').textContent = query.length >= MIN_LENGTH
            ? `Найти «${query}» в GBIF и импортировать`
            : 'Найти новый вид в GBIF';
    }

    function renderResults(query) {
        const taken = selectedIds();

        list.replaceChildren(...results.map((item, index) => {
            const option = document.createElement('li');
            const name = document.createElement('span');
            const meta = document.createElement('span');

            option.id = `${list.id}-${index}`;
            option.className = 'picker__option';
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');

            name.className = 'picker__option-name';
            name.textContent = item.name;

            meta.className = 'picker__option-meta';
            const parts = [];

            if (item.hasCommonName) {
                parts.push(item.scientificName);
            }

            if (item.className) {
                parts.push(item.className);
            }

            parts.push(`${numberFormat.format(item.observations)} ${plural(item.observations, ['наблюдение', 'наблюдения', 'наблюдений'])}`);
            meta.textContent = parts.join(' · ');

            if (item.hasCommonName) {
                meta.classList.add('has-latin');
            }

            option.append(name, meta);

            if (taken.includes(item.id)) {
                option.setAttribute('aria-disabled', 'true');
                option.title = 'Вид уже выбран';
            }

            // mousedown, а не click: иначе поле теряет фокус и список закрывается раньше выбора
            option.addEventListener('mousedown', (event) => {
                event.preventDefault();
                choose(index);
            });

            return option;
        }));

        if (results.length === 0) {
            setStatus(`В базе нет видов с названием «${query}».`, 'empty');
        } else {
            setStatus(`Найдено: ${results.length}. Выберите вид стрелками или мышью.`);
        }

        updateGbifLink(query);
        setExpanded(true);
    }

    function highlight(index) {
        const options = [...list.children];

        options.forEach((option, position) => {
            option.classList.toggle('is-active', position === index);
            option.setAttribute('aria-selected', String(position === index));
        });

        activeIndex = index;

        if (options[index]) {
            input.setAttribute('aria-activedescendant', options[index].id);
            options[index].scrollIntoView({ block: 'nearest' });
        }
    }

    function addChip(item) {
        const chip = document.createElement('li');
        const label = document.createElement('span');
        const remove = document.createElement('button');
        const hidden = document.createElement('input');

        chip.className = 'picker__chip';
        chip.dataset.id = String(item.id);
        label.textContent = item.name;

        remove.type = 'button';
        remove.className = 'picker__chip-remove';
        remove.dataset.pickerRemove = '';
        remove.setAttribute('aria-label', `Убрать вид ${item.name}`);
        remove.innerHTML = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';

        hidden.type = 'hidden';
        hidden.name = `${root.dataset.name}[]`;
        hidden.value = String(item.id);

        chip.append(label, remove, hidden);
        chips.append(chip);
    }

    function choose(index) {
        const item = results[index];

        if (!item || selectedIds().includes(item.id)) {
            return;
        }

        if (multiple) {
            if (selectedIds().length >= max) {
                setStatus(`Можно выбрать не более ${max} видов.`, 'error');

                return;
            }

            addChip(item);
            input.value = '';
        } else {
            valueInput.value = String(item.id);
            valueInput.disabled = false;
            input.value = item.name;

            // Вид выбран — текстовый поиск по названию больше не нужен
            if (textName) {
                input.removeAttribute('name');
            }
        }

        results = [];
        setExpanded(false);
        updateClearButton();
        input.dispatchEvent(new CustomEvent('species-picker:change', { bubbles: true }));
    }

    async function search(query) {
        controller?.abort();
        controller = new AbortController();

        setStatus('Ищем…', 'loading');
        list.replaceChildren();
        setExpanded(true);
        root.classList.add('is-loading');

        try {
            const url = new URL(root.dataset.endpoint, window.location.origin);
            url.searchParams.set('q', query);

            const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const data = await response.json();
            results = Array.isArray(data.results) ? data.results : [];
            renderResults(query);
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            results = [];
            list.replaceChildren();
            setStatus('Не удалось получить подсказки. Проверьте соединение и попробуйте ещё раз.', 'error');
            updateGbifLink(query);
        } finally {
            root.classList.remove('is-loading');
        }
    }

    input.addEventListener('input', () => {
        const query = input.value.trim().replace(/\s+/g, ' ');

        // Пользователь меняет текст — прежний выбор больше не действует
        if (!multiple && valueInput && !valueInput.disabled) {
            valueInput.value = '';
            valueInput.disabled = true;

            if (textName) {
                input.name = textName;
            }
        }

        updateClearButton();
        clearTimeout(timer);

        if (query.length < MIN_LENGTH) {
            controller?.abort();
            results = [];
            setExpanded(query.length > 0);
            list.replaceChildren();
            setStatus(query.length > 0 ? `Введите ещё ${MIN_LENGTH - query.length} символ(а).` : '');
            updateGbifLink(query);

            return;
        }

        timer = setTimeout(() => search(query), DELAY);
    });

    input.addEventListener('keydown', (event) => {
        const open = !panel.hidden && results.length > 0;

        if (event.key === 'ArrowDown' && open) {
            event.preventDefault();
            highlight((activeIndex + 1) % results.length);
        } else if (event.key === 'ArrowUp' && open) {
            event.preventDefault();
            highlight(activeIndex <= 0 ? results.length - 1 : activeIndex - 1);
        } else if (event.key === 'Enter' && open && activeIndex >= 0) {
            event.preventDefault();
            choose(activeIndex);
        } else if (event.key === 'Enter' && multiple) {
            // В поле выбора нескольких видов Enter без выбора не отправляет форму
            event.preventDefault();
        } else if (event.key === 'Escape' && !panel.hidden) {
            event.preventDefault();
            event.stopPropagation();
            setExpanded(false);
        }
    });

    input.addEventListener('blur', () => {
        // Задержка позволяет перейти по ссылке «Найти в GBIF» внутри списка
        setTimeout(() => {
            if (!root.contains(document.activeElement)) {
                setExpanded(false);
            }
        }, 150);
    });

    input.addEventListener('focus', () => {
        if (results.length > 0) {
            setExpanded(true);
        }
    });

    clearButton.addEventListener('click', () => {
        input.value = '';

        if (valueInput) {
            valueInput.value = '';
            valueInput.disabled = true;
        }

        if (textName) {
            input.name = textName;
        }

        results = [];
        setExpanded(false);
        updateClearButton();
        input.focus();
    });

    chips?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-picker-remove]');

        if (button) {
            button.closest('.picker__chip').remove();
            input.focus();
        }
    });
}

document.querySelectorAll('[data-species-picker]').forEach(initPicker);
