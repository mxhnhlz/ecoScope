@props(['species'])

{{-- Карточка вида для каталога и избранного --}}
<article class="species-card">
    <a href="{{ route('species.show', $species) }}" class="species-card__media" tabindex="-1" aria-hidden="true">
        <x-species-photo :species="$species" />
    </a>

    <div class="species-card__body">
        <div class="species-card__head">
            <x-species-name :species="$species" link />
            <x-favorite-button :action="route('species.favorite', $species)" :active="$species->is_favorite" />
        </div>

        @if ($species->short_classification)
            <p class="species-card__taxonomy">{{ implode(' · ', $species->short_classification) }}</p>
        @endif

        <div class="species-card__meta">
            <a href="{{ route('observations.index', ['species_id' => $species->id]) }}" class="species-card__count"
               title="Наблюдений этого вида в базе EcoScope">
                <x-icon name="eye" /> {{ Number::format($species->observations_count) }}
                <span>{{ \App\Support\Plural::ru($species->observations_count, ['наблюдение', 'наблюдения', 'наблюдений']) }}</span>
            </a>
            <span class="chips">
                @if ($species->taxon_rank && $species->taxon_rank !== 'SPECIES')
                    <span class="badge" title="Таксон определён не до вида">{{ \App\Services\TaxonSearchService::rankLabel($species->taxon_rank) }}</span>
                @endif
                @if ($species->iucn_category)
                    <span @class(['badge', 'badge--amber' => in_array($species->iucn_category, ['VU', 'EN', 'CR', 'EW', 'EX'])])
                          title="Категория Красного списка МСОП">МСОП: {{ $species->iucn_category }}</span>
                @endif
            </span>
        </div>
    </div>
</article>
