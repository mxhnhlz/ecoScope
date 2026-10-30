@props(['column', 'sort', 'direction'])

{{-- Заголовок столбца с сортировкой. Повторный щелчок меняет направление. --}}
@php
    $isActive = $sort === $column;
    $nextDirection = $isActive && $direction === 'asc' ? 'desc' : 'asc';
    $url = request()->fullUrlWithQuery(['sort' => $column, 'direction' => $nextDirection, 'page' => null]);
@endphp

<a href="{{ $url }}" @class(['sort-link', 'is-active' => $isActive])>
    {{ $slot }}
    @if ($isActive)
        <x-icon :name="$direction === 'asc' ? 'arrow-up' : 'arrow-down'" style="width:13px;height:13px" />
    @endif
</a>
