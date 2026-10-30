@props(['action', 'active' => false, 'withLabel' => false])

{{-- Кнопка «в избранное / из избранного». Меняет состояние POST-запросом. --}}
<form method="post" action="{{ $action }}">
    @csrf
    <button type="submit"
            @class(['btn', 'btn--small', 'btn--icon' => ! $withLabel, 'is-active-star' => $active])
            title="{{ $active ? 'Убрать из избранного' : 'Добавить в избранное' }}"
            aria-label="{{ $active ? 'Убрать из избранного' : 'Добавить в избранное' }}"
            aria-pressed="{{ $active ? 'true' : 'false' }}">
        <x-icon name="star" />
        @if ($withLabel)
            {{ $active ? 'В избранном' : 'В избранное' }}
        @endif
    </button>
</form>
