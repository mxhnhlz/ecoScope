{{--
    Разделы аналитики. Общие фильтры (вид, страна, годы) переносятся при переходе между разделами.
    Параметры: $active — ключ текущего раздела, $carry — параметры для переноса.
--}}
@php
    $sections = [
        'overview' => ['analytics.index', 'Обзор', 'chart'],
        'compare' => ['analytics.compare', 'Сравнение видов', 'compare'],
        'trends' => ['analytics.trends', 'Динамика и сезонность', 'calendar'],
        'geography' => ['analytics.geography', 'География', 'globe'],
        'quality' => ['analytics.quality', 'Качество данных', 'shield'],
    ];
    $carry = Arr::only($carry ?? [], ['species_id', 'country', 'year_from', 'year_to']);
@endphp

<nav class="tabs" aria-label="Разделы аналитики">
    @foreach ($sections as $key => [$route, $label, $icon])
        @php($params = $key === 'compare' ? (isset($carry['species_id']) ? ['species' => [$carry['species_id']]] + Arr::except($carry, 'species_id') : $carry) : $carry)
        <a href="{{ route($route, $params) }}" @class(['tabs__link', 'is-active' => $active === $key])
           @if ($active === $key) aria-current="page" @endif>
            <x-icon :name="$icon" /> {{ $label }}
        </a>
    @endforeach
</nav>
