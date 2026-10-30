{{--
    Общие поля фильтра наблюдений для каталога, аналитики и карты.
    Параметры: $filters, $countries, необязательные $selectedSpecies, $basisTypes и $showCoordinates.
    Вид выбирается из подсказок (уходит его идентификатор); если подсказку не выбрать,
    введённый текст ищется по всем названиям (параметр q).
--}}
<x-species-picker label="Вид" :selected="$selectedSpecies ?? null" text-name="q" :text-value="$filters['q'] ?? null"
                  placeholder="Например, рысь или Lynx lynx" />

<label class="field">
    <span class="field__label">Страна</span>
    <select class="input" name="country">
        <option value="">Все страны</option>
        @foreach ($countries as $code => $name)
            <option value="{{ $code }}" @selected(($filters['country'] ?? '') === $code)>{{ $name }}</option>
        @endforeach
    </select>
</label>

@isset($basisTypes)
    <label class="field">
        <span class="field__label">Основание записи</span>
        <select class="input" name="basis">
            <option value="">Любое</option>
            @foreach ($basisTypes as $code => $label)
                <option value="{{ $code }}" @selected(($filters['basis'] ?? '') === $code)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
@endisset

<label class="field">
    <span class="field__label">Дата от</span>
    <input class="input" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}">
</label>

<label class="field">
    <span class="field__label">Дата до</span>
    <input class="input" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}">
</label>

@if ($showCoordinates ?? true)
    <label class="checkbox">
        <input type="checkbox" name="has_coordinates" value="1" @checked($filters['has_coordinates'] ?? false)>
        Только с координатами
    </label>
@endif
