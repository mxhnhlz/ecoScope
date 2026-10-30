@props(['species', 'link' => false, 'size' => 'normal'])

{{--
    Название вида в едином порядке: сначала русское (или распространённое),
    ниже — научное латиницей. Если других названий нет, показывается только научное.
    Использование: <x-species-name :species="$species" link />
--}}
@php
    $tag = $link ? 'a' : 'span';
@endphp

<span {{ $attributes->merge(['class' => 'species-name species-name--'.$size]) }}>
    <{{ $tag }} @if ($link) href="{{ route('species.show', $species) }}" @endif
        @class(['species-name__primary', 'latin' => ! $species->has_common_name])>{{ $species->display_name }}</{{ $tag }}>
    @if ($species->has_common_name)
        <span class="species-name__latin latin">{{ $species->scientific_name }}</span>
    @endif
</span>
