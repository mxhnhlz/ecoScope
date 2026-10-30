{{-- Общие поля «страна» и «годы» для страниц аналитики. Параметры: $filters, $countries --}}
<label class="field">
    <span class="field__label">Страна</span>
    <select class="input" name="country">
        <option value="">Все страны</option>
        @foreach ($countries as $code => $name)
            <option value="{{ $code }}" @selected(($filters['country'] ?? '') === $code)>{{ $name }}</option>
        @endforeach
    </select>
</label>

<label class="field field--narrow">
    <span class="field__label">Год от</span>
    <input class="input" type="number" name="year_from" value="{{ $filters['year_from'] ?? '' }}" min="1500" max="2100" step="1" inputmode="numeric" placeholder="1990">
</label>

<label class="field field--narrow">
    <span class="field__label">Год до</span>
    <input class="input" type="number" name="year_to" value="{{ $filters['year_to'] ?? '' }}" min="1500" max="2100" step="1" inputmode="numeric" placeholder="{{ now()->year }}">
</label>
