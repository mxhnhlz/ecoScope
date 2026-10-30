@props(['species', 'size' => 'card', 'caption' => false])

{{--
    Фотография вида. Если фото нет или оно не загрузилось, показывается заглушка
    (подмену выполняет resources/js/app.js по атрибуту data-photo-fallback).
    Фото другого вида вместо отсутствующего никогда не подставляется.
--}}
<figure {{ $attributes->merge(['class' => 'species-photo species-photo--'.$size]) }}>
    @if ($species->has_image)
        {{-- Уменьшенная копия из кэша изображений GBIF; исходный файл — только по ссылке «источник» --}}
        <img src="{{ $species->image_thumbnail_url ?: $species->image_url }}"
             alt="Фотография: {{ $species->display_name }} ({{ $species->scientific_name }})"
             loading="lazy" decoding="async" referrerpolicy="no-referrer"
             data-photo-fallback>
    @endif

    <div class="species-photo__placeholder" @if ($species->has_image) hidden @endif>
        <x-icon name="leaf" />
        <span>Фото нет</span>
    </div>

    @if ($caption && $species->has_image)
        <figcaption class="species-photo__caption">
            @if ($species->is_microorganism)
                <span class="species-photo__note">Микроорганизм: на снимке из записи наблюдения видны колонии или следы воздействия, а не отдельные клетки.</span>
            @endif
            Фото из наблюдения в GBIF · {{ $species->image_attribution }}
            @if ($species->image_source_url)
                · <a href="{{ $species->image_source_url }}" target="_blank" rel="noopener nofollow">источник</a>
            @endif
            @if ($species->image_occurrence_key)
                · <a href="https://www.gbif.org/occurrence/{{ $species->image_occurrence_key }}" target="_blank" rel="noopener">запись GBIF</a>
            @endif
        </figcaption>
    @elseif ($species->has_image)
        <span class="species-photo__credit" title="{{ $species->image_attribution }}">{{ $species->image_attribution }}</span>
    @endif
</figure>
