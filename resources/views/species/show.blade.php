@extends('layouts.app')

@section('title', $species->display_name)
@section('subtitle', $species->has_common_name ? $species->scientific_name : 'Русское или распространённое название не найдено в GBIF и Wikidata')

@section('actions')
    <a href="{{ route('species.index') }}" class="btn btn--ghost"><x-icon name="arrow-left" /> К видам</a>
    <x-favorite-button :action="route('species.favorite', $species)" :active="$species->is_favorite" with-label />
    <a href="{{ route('import.index', ['taxon' => $species->gbif_taxon_key]) }}" class="btn"><x-icon name="download" /> Загрузить ещё</a>
    <a href="{{ $species->gbif_url }}" class="btn btn--primary" target="_blank" rel="noopener">
        <x-icon name="external" /> Вид в GBIF
    </a>
@endsection

@section('content')
    <section class="panel species-hero">
        <x-species-photo :species="$species" size="hero" caption />

        <div class="species-hero__info">
            <div>
                <p class="eyebrow">{{ $species->taxon_rank ? Str::ucfirst(\App\Services\TaxonSearchService::rankLabel($species->taxon_rank)) : 'Таксон' }}</p>
                <h2 class="species-hero__name">{{ $species->display_name }}</h2>
                @if ($species->has_common_name)
                    <p class="species-hero__latin latin">{{ $species->scientific_name }}</p>
                @endif
            </div>

            <div class="taxonomy">
                @foreach (['Царство' => $species->kingdom, 'Тип' => $species->phylum, 'Класс' => $species->class_name, 'Отряд' => $species->order_name, 'Семейство' => $species->family, 'Род' => $species->genus] as $rank => $value)
                    @if ($value)
                        <span><small>{{ $rank }}</small> {{ $value }}</span>
                    @endif
                @endforeach
            </div>

            <dl class="details">
                <dt>Русское название</dt>
                <dd>
                    {{ $species->vernacular_name_ru ?? 'нет данных' }}
                    @if ($species->vernacular_name_ru_source)
                        <span class="muted">· источник: {{ $species->vernacular_name_ru_source === 'wikidata' ? 'Wikidata' : 'GBIF' }}</span>
                    @endif
                </dd>

                @if ($russianNames->reject(fn ($name) => $name === $species->vernacular_name_ru)->isNotEmpty())
                    <dt>Другие русские названия</dt>
                    <dd>{{ $russianNames->reject(fn ($name) => $name === $species->vernacular_name_ru)->implode(', ') }}</dd>
                @endif

                <dt>Английское название</dt>
                <dd>{{ $species->vernacular_name ?? 'нет данных' }}</dd>

                @if ($synonyms->isNotEmpty())
                    <dt>Научные синонимы <x-hint text="Другие научные названия того же таксона по данным GBIF. По ним вид тоже находится в поиске." /></dt>
                    <dd class="latin">{{ $synonyms->take(8)->implode(', ') }}{{ $synonyms->count() > 8 ? ' и ещё '.($synonyms->count() - 8) : '' }}</dd>
                @endif

                <dt>Статус МСОП</dt>
                <dd>{{ $species->iucn_category ?? 'не указан' }}</dd>

                <dt>Ключ таксона GBIF</dt>
                <dd><a href="{{ $species->gbif_url }}" target="_blank" rel="noopener">{{ $species->gbif_taxon_key }}</a>
                    · <a href="{{ $species->gbif_occurrences_url }}" target="_blank" rel="noopener">все наблюдения в GBIF</a></dd>
            </dl>

            <form method="post" action="{{ route('species.names', $species) }}" data-loading-text="Запрашиваем GBIF и Wikidata…">
                @csrf
                <button type="submit" class="btn btn--small"><x-icon name="refresh" /> Обновить названия и фото</button>
                @if ($species->names_checked_at)
                    <span class="muted note-inline">названия проверены {{ $species->names_checked_at->format('d.m.Y') }}</span>
                @endif
            </form>
        </div>
    </section>

    <section class="kpis kpis--5" aria-label="Показатели вида">
        <div class="kpi kpi--primary">
            <div class="kpi__label"><x-icon name="eye" /> Наблюдений в базе</div>
            <div class="kpi__value">{{ Number::format($summary['total']) }}</div>
            <div class="kpi__note"><a href="{{ route('observations.index', ['species_id' => $species->id]) }}">Открыть в каталоге</a></div>
        </div>
        <div class="kpi">
            <div class="kpi__label"><x-icon name="globe" /> Стран</div>
            <div class="kpi__value">{{ Number::format($summary['countries']) }}</div>
            <div class="kpi__note">где зарегистрированы записи</div>
        </div>
        <div class="kpi">
            <div class="kpi__label"><x-icon name="clock" /> Годы записей</div>
            <div class="kpi__value kpi__value--text">
                @if ($byYear['labels'])
                    {{ $byYear['labels'][0] }}{{ count($byYear['labels']) > 1 ? '–'.end($byYear['labels']) : '' }}
                @else
                    —
                @endif
            </div>
            <div class="kpi__note">по записям с указанным годом</div>
        </div>
        <div class="kpi">
            <div class="kpi__label"><x-icon name="map" /> С координатами</div>
            <div class="kpi__value">{{ Number::format($quality['completeness'][0]['percent'], 1) }} %</div>
            <div class="kpi__note"><a href="{{ route('map.index', ['species_id' => $species->id]) }}">Показать на карте</a></div>
        </div>
        <div class="kpi">
            <div class="kpi__label"><x-icon name="download" /> Последний импорт</div>
            <div class="kpi__value kpi__value--text">{{ $lastImportedAt ? \Illuminate\Support\Carbon::parse($lastImportedAt)->format('d.m.Y') : '—' }}</div>
            <div class="kpi__note">когда добавлены последние записи</div>
        </div>
    </section>

    <nav class="quick-links" aria-label="Анализ вида">
        <a href="{{ route('analytics.trends', ['species_id' => $species->id]) }}" class="btn btn--small"><x-icon name="calendar" /> Динамика и сезонность</a>
        <a href="{{ route('analytics.geography', ['species_id' => $species->id]) }}" class="btn btn--small"><x-icon name="globe" /> География</a>
        <a href="{{ route('analytics.quality', ['species_id' => $species->id]) }}" class="btn btn--small"><x-icon name="shield" /> Качество данных</a>
        <a href="{{ route('analytics.compare', ['species' => [$species->id]]) }}" class="btn btn--small"><x-icon name="compare" /> Сравнить с другими видами</a>
    </nav>

    @php
        $charts = [
            ['id' => 'chart-species-years', 'type' => 'bar', 'labels' => $byYear['labels'], 'series' => [['label' => 'Записей', 'values' => $byYear['values']]]],
            ['id' => 'chart-species-months', 'type' => 'line', 'labels' => $byMonth['labels'], 'series' => [['label' => 'Записей', 'values' => $byMonth['values']]]],
        ];
    @endphp
    <script type="application/json" data-charts>@json($charts)</script>

    <div class="grid grid--wide-narrow">
        <section class="panel">
            <div class="panel__head">
                <div>
                    <h2 class="panel__title">Записи по годам</h2>
                    <p class="panel__hint">
                        Год события в записи.
                        @if ($byYear['gaps'])
                            Лет без записей внутри периода: {{ count($byYear['gaps']) }} — это пропуски в данных, а не доказательство отсутствия вида.
                        @endif
                    </p>
                </div>
            </div>
            <div class="panel__body"><x-chart id="species-years">Столбчатая диаграмма записей вида по годам</x-chart></div>
        </section>

        <section class="panel">
            <div class="panel__head">
                <div>
                    <h2 class="panel__title">Сезонность</h2>
                    <p class="panel__hint">Записей по месяцам ({{ Number::format($byMonth['used']) }} записей с указанным месяцем)</p>
                </div>
            </div>
            <div class="panel__body"><x-chart id="species-months">График записей вида по месяцам</x-chart></div>
        </section>
    </div>

    <div class="grid grid--2">
        <section class="panel">
            <div class="panel__head">
                <div>
                    <h2 class="panel__title">Страны</h2>
                    <p class="panel__hint">Где зарегистрировано больше всего записей</p>
                </div>
                <a href="{{ route('analytics.geography', ['species_id' => $species->id]) }}" class="btn btn--small btn--ghost">Подробнее</a>
            </div>
            @if ($countries)
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr><th>Страна</th><th class="numeric">Записей</th><th class="numeric">Доля</th><th class="numeric">С координатами</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($countries as $country)
                                <tr>
                                    <td class="table__primary">{{ $country['name'] }}</td>
                                    <td class="numeric">{{ Number::format($country['total']) }}</td>
                                    <td class="numeric">{{ Number::format($country['share'], 1) }} %</td>
                                    <td class="numeric">{{ Number::format($country['coordinatesPercent'], 1) }} %</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-empty-state icon="globe" title="Страна не указана" text="В записях этого вида нет сведений о стране." />
            @endif
        </section>

        <section class="panel">
            <div class="panel__head">
                <div>
                    <h2 class="panel__title">Регионы</h2>
                    <p class="panel__hint">Поле «регион» (stateProvince) в записях GBIF</p>
                </div>
            </div>
            @if ($regions)
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr><th>Регион</th><th>Страна</th><th class="numeric">Записей</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($regions as $region)
                                <tr>
                                    <td class="table__primary">{{ $region['region'] }}</td>
                                    <td>{{ $region['country'] ?? '—' }}</td>
                                    <td class="numeric">{{ Number::format($region['total']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-empty-state icon="map" title="Регион не указан" text="В записях этого вида регион не заполнен." />
            @endif
        </section>
    </div>

    <section class="panel">
        <div class="panel__head">
            <div>
                <h2 class="panel__title">Карта записей</h2>
                <p class="panel__hint">Записи с координатами, сгруппированные в ячейки 1°×1°. Размер круга — число записей в ячейке, а не численность вида.</p>
            </div>
            <a href="{{ route('map.index', ['species_id' => $species->id]) }}" class="btn btn--small btn--ghost">Точки на карте</a>
        </div>
        @if ($grid)
            <div class="map-shell">
                <div class="map map--medium" data-map="grid" data-cells="species-grid"></div>
            </div>
            <script type="application/json" id="species-grid">@json([['name' => $species->display_name, 'cells' => $grid]])</script>
        @else
            <x-empty-state icon="map" title="Нет записей с координатами" text="Карту можно построить только по записям, в которых указаны координаты." />
        @endif
    </section>

    <section class="panel">
        <div class="panel__head">
            <div>
                <h2 class="panel__title">Качество и полнота данных</h2>
                <p class="panel__hint">Доля записей вида, в которых заполнено поле. Пустое необязательное поле не делает запись ошибочной.</p>
            </div>
            <a href="{{ route('analytics.quality', ['species_id' => $species->id]) }}" class="btn btn--small btn--ghost">Подробнее</a>
        </div>
        <div class="panel__body">
            @include('analytics.partials.quality-list', ['indicators' => array_slice($quality['completeness'], 0, 6)])
            <p class="muted note">
                Потенциальных дублей: {{ Number::format($quality['duplicates']['groups']) }}
                <x-hint text="Группы разных записей одного вида с одинаковой датой и координатами (совпадение до 4 знаков, около 11 м). Так бывает, когда одно наблюдение опубликовано в нескольких наборах данных. Это повод проверить записи, а не доказательство ошибки." />
            </p>
        </div>
    </section>

    <section class="panel">
        <div class="panel__head">
            <h2 class="panel__title">Последние наблюдения</h2>
            <a href="{{ route('observations.index', ['species_id' => $species->id]) }}" class="btn btn--small btn--ghost">Все наблюдения вида</a>
        </div>
        @if ($recentObservations->isEmpty())
            <x-empty-state icon="list" title="Наблюдений нет" />
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr><th>Дата</th><th>Место</th><th>Основание записи</th><th>Наблюдатель</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($recentObservations as $observation)
                            <tr>
                                <td class="nowrap">{{ $observation->date_label ?? '—' }}</td>
                                <td>
                                    {{ $observation->country_name ?? '—' }}
                                    @if ($observation->state_province)
                                        <span class="table__secondary">{{ $observation->state_province }}</span>
                                    @endif
                                </td>
                                <td>{{ $observation->basis_label ?? '—' }}</td>
                                <td>{{ $observation->recorded_by ?? '—' }}</td>
                                <td class="numeric"><a href="{{ route('observations.show', $observation) }}">Открыть</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
