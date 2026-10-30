@extends('layouts.app')

@section('title', $observation->species->display_name)
@section('subtitle', 'Наблюдение № '.$observation->gbif_key.' в GBIF'.($observation->species->has_common_name ? ' · '.$observation->species->scientific_name : ''))

@section('actions')
    <a href="{{ route('observations.index') }}" class="btn btn--ghost"><x-icon name="arrow-left" /> К каталогу</a>
    <x-favorite-button :action="route('observations.favorite', $observation)" :active="$observation->is_favorite" with-label />
    <a href="{{ $observation->gbif_url }}" class="btn btn--primary" target="_blank" rel="noopener">
        <x-icon name="external" /> Запись в GBIF
    </a>
@endsection

@section('content')
    <div class="grid grid--2">
        <section class="panel">
            <div class="panel__head"><h2 class="panel__title">Сведения о наблюдении</h2></div>
            <div class="panel__body">
                <dl class="details">
                    <dt>Вид</dt>
                    <dd><x-species-name :species="$observation->species" link /></dd>

                    <dt>Дата</dt>
                    <dd>{{ $observation->date_label ?? 'не указана' }}</dd>

                    <dt>Страна</dt>
                    <dd>{{ $observation->country_name ?? 'не указана' }}</dd>

                    <dt>Регион</dt>
                    <dd>{{ $observation->state_province ?? 'не указан' }}</dd>

                    <dt>Местность</dt>
                    <dd>{{ $observation->locality ?? 'не указана' }}</dd>

                    <dt>Основание записи</dt>
                    <dd>{{ $observation->basis_label ?? 'не указано' }}</dd>

                    <dt>Число особей</dt>
                    <dd>{{ $observation->individual_count ?? 'не указано' }}</dd>

                    <dt>Наблюдатель</dt>
                    <dd>{{ $observation->recorded_by ?? 'не указан' }}</dd>
                </dl>
            </div>
        </section>

        <section class="panel">
            <div class="panel__head">
                <div>
                    <h2 class="panel__title">Местоположение</h2>
                    @if ($observation->hasCoordinates())
                        <p class="panel__hint">
                            {{ $observation->latitude }}, {{ $observation->longitude }}
                            @if ($observation->coordinate_uncertainty_m)
                                · погрешность около {{ Number::format($observation->coordinate_uncertainty_m) }} м
                            @endif
                        </p>
                    @endif
                </div>
            </div>
            <div class="panel__body">
                @if ($observation->hasCoordinates())
                    <div class="map map--small" data-map="single"
                         data-lat="{{ $observation->latitude }}" data-lng="{{ $observation->longitude }}"></div>
                @else
                    <x-empty-state icon="map" title="Координаты не указаны"
                                   text="В исходной записи GBIF нет координат, поэтому показать точку на карте нельзя." />
                @endif
            </div>
        </section>
    </div>

    <section class="panel">
        <div class="panel__head">
            <div>
                <h2 class="panel__title">Источник и лицензия</h2>
                <p class="panel__hint">При использовании записи указывайте её источник и соблюдайте условия лицензии</p>
            </div>
        </div>
        <div class="panel__body">
            <dl class="details">
                <dt>Набор данных</dt>
                <dd>
                    @if ($observation->dataset_key)
                        <a href="https://www.gbif.org/dataset/{{ $observation->dataset_key }}" target="_blank" rel="noopener">{{ $observation->dataset_name ?? $observation->dataset_key }}</a>
                    @else
                        {{ $observation->dataset_name ?? 'не указан' }}
                    @endif
                </dd>

                <dt>Организация</dt>
                <dd>{{ $observation->institution_code ?? 'не указана' }}</dd>

                <dt>Правообладатель</dt>
                <dd>{{ $observation->rights_holder ?? 'не указан' }}</dd>

                <dt>Лицензия</dt>
                <dd>
                    @if ($observation->license && Str::startsWith($observation->license, 'http'))
                        <a href="{{ $observation->license }}" target="_blank" rel="noopener license">{{ $observation->license_label }}</a>
                    @else
                        {{ $observation->license_label ?? 'не указана' }}
                    @endif
                </dd>

                <dt>Идентификатор GBIF</dt>
                <dd><a href="{{ $observation->gbif_url }}" target="_blank" rel="noopener">{{ $observation->gbif_key }}</a></dd>

                <dt>Исходная запись</dt>
                <dd>
                    @if ($observation->source_url)
                        <a href="{{ $observation->source_url }}" target="_blank" rel="noopener">{{ $observation->source_url }}</a>
                    @else
                        ссылка не предоставлена издателем
                    @endif
                </dd>

                <dt>Добавлено в EcoScope</dt>
                <dd>{{ $observation->created_at->format('d.m.Y H:i') }}</dd>
            </dl>
        </div>
    </section>
@endsection
