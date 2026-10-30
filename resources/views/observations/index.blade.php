@extends('layouts.app')

@section('title', 'Наблюдения')
@section('subtitle', 'Каталог сохранённых записей о наблюдениях видов')

@section('actions')
    <a href="{{ route('map.index', Arr::except($filters, ['has_coordinates', 'favorites'])) }}" class="btn"><x-icon name="map" /> На карте</a>
    <a href="{{ route('observations.export', $filters) }}" class="btn"><x-icon name="file" /> Экспорт CSV</a>
@endsection

@section('content')
    <section class="panel">
        <div class="panel__body">
            <form method="get" action="{{ route('observations.index') }}" class="filters">
                @include('partials.filter-fields', ['selectedSpecies' => $filteredSpecies])

                <label class="checkbox">
                    <input type="checkbox" name="favorites" value="1" @checked($filters['favorites'] ?? false)>
                    Только избранные
                </label>

                {{-- Сортировка и выбранный вид сохраняются при применении фильтров --}}
                <input type="hidden" name="sort" value="{{ $sort }}">
                <input type="hidden" name="direction" value="{{ $direction }}">

                <div class="filters__actions">
                    <button type="submit" class="btn btn--primary"><x-icon name="search" /> Применить</button>
                    @if ($filters)
                        <a href="{{ route('observations.index') }}" class="btn btn--ghost">Сбросить фильтры</a>
                    @endif
                </div>
            </form>
        </div>
    </section>

    @if ($filteredSpecies)
        <div class="alert alert--info">
            <x-icon name="leaf" />
            <span>
                Показаны наблюдения вида «{{ $filteredSpecies->display_name }}»@if ($filteredSpecies->has_common_name) (<em>{{ $filteredSpecies->scientific_name }}</em>)@endif.
                <a href="{{ route('observations.index', Arr::except($filters, 'species_id')) }}">Показать все виды</a>
            </span>
        </div>
    @endif

    <section class="panel">
        @if ($observations->isEmpty())
            @if ($filters)
                <x-empty-state icon="search" title="Ничего не найдено"
                               text="По выбранным условиям нет наблюдений. Измените или сбросьте фильтры.">
                    <a href="{{ route('observations.index') }}" class="btn">Сбросить фильтры</a>
                </x-empty-state>
            @else
                <x-empty-state icon="download" title="Каталог пока пуст"
                               text="Импортируйте наблюдения из GBIF — они появятся в этой таблице.">
                    <a href="{{ route('import.index') }}" class="btn btn--primary">Перейти к импорту</a>
                </x-empty-state>
            @endif
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th><x-sort-link column="species" :sort="$sort" :direction="$direction">Вид</x-sort-link></th>
                            <th><x-sort-link column="date" :sort="$sort" :direction="$direction">Дата</x-sort-link></th>
                            <th><x-sort-link column="country" :sort="$sort" :direction="$direction">Место</x-sort-link></th>
                            <th>Основание записи</th>
                            <th>Координаты</th>
                            <th><x-sort-link column="added" :sort="$sort" :direction="$direction">Добавлено</x-sort-link></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($observations as $observation)
                            <tr>
                                <td>
                                    <a href="{{ route('observations.show', $observation) }}" @class(['table__primary', 'latin' => ! $observation->species->has_common_name])>{{ $observation->species->display_name }}</a>
                                    @if ($observation->species->has_common_name)
                                        <span class="table__secondary latin">{{ $observation->species->scientific_name }}</span>
                                    @endif
                                </td>
                                <td class="nowrap">{{ $observation->date_label ?? '—' }}</td>
                                <td>
                                    {{ $observation->country_name ?? '—' }}
                                    @if ($observation->state_province)
                                        <span class="table__secondary">{{ $observation->state_province }}</span>
                                    @endif
                                </td>
                                <td>{{ $observation->basis_label ?? '—' }}</td>
                                <td>
                                    @if ($observation->hasCoordinates())
                                        <span class="badge badge--teal">есть</span>
                                    @else
                                        <span class="badge">нет</span>
                                    @endif
                                </td>
                                <td class="nowrap muted">{{ $observation->created_at->format('d.m.Y') }}</td>
                                <td>
                                    <x-favorite-button :action="route('observations.favorite', $observation)" :active="$observation->is_favorite" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="table-footer">
                <span>
                    Показано {{ $observations->firstItem() }}–{{ $observations->lastItem() }}
                    из {{ Number::format($observations->total()) }}
                </span>
                {{ $observations->links() }}
            </div>
        @endif
    </section>
@endsection
