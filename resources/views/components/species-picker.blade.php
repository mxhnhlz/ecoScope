@props([
    'label' => 'Вид',
    'name' => 'species_id',
    'selected' => null,
    'multiple' => false,
    'textName' => null,
    'textValue' => null,
    'max' => 1,
    'placeholder' => 'Начните вводить русское или научное название',
])

{{--
    Поле выбора вида с автодополнением по видам из базы EcoScope.
    В форму уходит идентификатор вида (скрытое поле), а не текст названия.
    $selected — вид (одиночный выбор) или коллекция видов (multiple).
    $textName — имя параметра для поиска по тексту, если вид не выбран из списка (например, q).
    Логика — resources/js/species-picker.js; весь текст вставляется через textContent.
--}}
@php
    $id = 'picker-'.Str::random(6);
    $items = $multiple ? collect($selected ?? []) : collect($selected ? [$selected] : []);
@endphp

<div {{ $attributes->merge(['class' => 'field picker']) }}
     data-species-picker
     data-endpoint="{{ route('species.suggest') }}"
     data-gbif-url="{{ route('import.index') }}"
     data-mode="{{ $multiple ? 'multiple' : 'single' }}"
     data-name="{{ $name }}"
     data-max="{{ $max }}"
     @if ($textName) data-text-name="{{ $textName }}" @endif>
    <label class="field__label" for="{{ $id }}">{{ $label }}</label>

    <div class="picker__control">
        @if ($multiple)
            <ul class="picker__chips" data-picker-chips>
                @foreach ($items as $item)
                    <li class="picker__chip" data-id="{{ $item->id }}">
                        <span>{{ $item->display_name }}</span>
                        <button type="button" class="picker__chip-remove" data-picker-remove aria-label="Убрать вид {{ $item->display_name }}"><x-icon name="x" /></button>
                        <input type="hidden" name="{{ $name }}[]" value="{{ $item->id }}">
                    </li>
                @endforeach
            </ul>
        @endif

        <input type="text" id="{{ $id }}" class="input picker__input"
               role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="{{ $id }}-list"
               autocomplete="off" spellcheck="false" maxlength="100"
               placeholder="{{ $placeholder }}"
               @if (! $multiple && $items->isNotEmpty()) value="{{ $items->first()->display_name }}"
               @elseif ($textName && $textValue) value="{{ $textValue }}" name="{{ $textName }}"
               @elseif ($textName) name="{{ $textName }}" @endif
               data-picker-input>

        <button type="button" class="picker__clear" data-picker-clear aria-label="Очистить поле" @if ($items->isEmpty() && ! $textValue) hidden @endif>
            <x-icon name="x" />
        </button>
    </div>

    @unless ($multiple)
        <input type="hidden" name="{{ $name }}" value="{{ $items->first()?->id }}" data-picker-value @if ($items->isEmpty()) disabled @endif>
    @endunless

    <div class="picker__panel" data-picker-panel hidden>
        <ul class="picker__list" role="listbox" id="{{ $id }}-list" aria-label="Подходящие виды" data-picker-list></ul>
        <p class="picker__status" role="status" aria-live="polite" data-picker-status></p>
        <a class="picker__gbif" data-picker-gbif href="{{ route('import.index') }}">
            <x-icon name="search" /> <span>Найти новый вид в GBIF</span>
        </a>
    </div>

    @if ($multiple)
        <span class="field__hint">Можно выбрать до {{ $max }} видов. Предлагаются только виды, наблюдения которых есть в базе.</span>
    @endif
</div>
