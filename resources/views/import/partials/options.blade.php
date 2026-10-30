{{-- Общие параметры импорта: страна, даты, число записей, координаты. Параметры: $countries, $maxRecords --}}
<label class="field">
    <span class="field__label">Страна</span>
    <select @class(['input', 'is-invalid' => $errors->has('country')]) name="country">
        <option value="">Любая страна</option>
        @foreach ($countries as $code => $name)
            <option value="{{ $code }}" @selected(old('country') === $code)>{{ $name }}</option>
        @endforeach
    </select>
    @error('country')
        <span class="field__error">{{ $message }}</span>
    @enderror
</label>

<label class="field">
    <span class="field__label">Сколько записей загрузить</span>
    <input @class(['input', 'is-invalid' => $errors->has('limit')]) type="number"
           name="limit" value="{{ old('limit', 300) }}" min="1" max="{{ $maxRecords }}" step="1" required>
    @error('limit')
        <span class="field__error">{{ $message }}</span>
    @else
        <span class="field__hint">Не более {{ Number::format($maxRecords) }} за один импорт. GBIF отдаёт записи порциями по 300.</span>
    @enderror
</label>

<label class="field">
    <span class="field__label">Дата наблюдения от</span>
    <input @class(['input', 'is-invalid' => $errors->has('date_from')]) type="date"
           name="date_from" value="{{ old('date_from') }}" max="{{ now()->toDateString() }}">
    @error('date_from')
        <span class="field__error">{{ $message }}</span>
    @enderror
</label>

<label class="field">
    <span class="field__label">Дата наблюдения до</span>
    <input @class(['input', 'is-invalid' => $errors->has('date_to')]) type="date"
           name="date_to" value="{{ old('date_to') }}" max="{{ now()->toDateString() }}">
    @error('date_to')
        <span class="field__error">{{ $message }}</span>
    @enderror
</label>

<div class="field span-2">
    <label class="checkbox">
        <input type="checkbox" name="only_with_coordinates" value="1" @checked(old('only_with_coordinates'))>
        Только записи с координатами
    </label>
</div>
