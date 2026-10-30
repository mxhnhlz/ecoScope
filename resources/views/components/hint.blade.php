@props(['text'])

{{-- Подсказка к сложному показателю: открывается при наведении и при фокусе с клавиатуры --}}
@php($id = 'hint-'.Str::random(8))
<span class="hint">
    <button type="button" class="hint__button" aria-describedby="{{ $id }}" aria-label="Пояснение">
        <x-icon name="help" />
    </button>
    <span class="hint__bubble" role="tooltip" id="{{ $id }}">{{ $text }}</span>
</span>
