@extends('layouts.app')

@section('title', 'Карта')
@section('subtitle', 'Наблюдения, для которых в записи указаны координаты')

@section('content')
    <section class="panel">
        <div class="panel__body">
            <form method="get" action="{{ route('map.index') }}" class="filters" id="map-filters">
                @include('partials.filter-fields', ['showCoordinates' => false])

                <div class="filters__actions">
                    <button type="submit" class="btn btn--primary"><x-icon name="map" /> Показать на карте</button>
                    <a href="{{ route('map.index') }}" class="btn btn--ghost">Сбросить фильтры</a>
                    <span class="muted" id="map-status" role="status"></span>
                </div>
            </form>
        </div>

        <div class="map-shell">
            <div class="map" data-map="explorer" data-endpoint="{{ route('map.points') }}"></div>
            <div class="map-overlay is-visible" id="map-overlay">
                <p id="map-overlay-text">Загружаем точки…</p>
            </div>
        </div>
    </section>

    <p class="muted" style="font-size: 13px">
        Одновременно на карте отображается не более {{ Number::format($pointLimit) }} точек — самые недавно добавленные записи.
        Точка показывает место одной записи о наблюдении и не отражает численность вида.
    </p>
@endsection
