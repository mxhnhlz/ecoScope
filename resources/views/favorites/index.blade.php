@extends('layouts.app')

@section('title', 'Избранное')
@section('subtitle', 'Виды и наблюдения, отмеченные звёздочкой')

@section('content')
    <section class="panel">
        <div class="panel__head"><h2 class="panel__title">Избранные виды</h2></div>

        @if ($species->isEmpty())
            <x-empty-state icon="star" title="Избранных видов нет"
                           text="Нажмите на звёздочку в каталоге видов, чтобы быстро возвращаться к интересным видам.">
                <a href="{{ route('species.index') }}" class="btn">Открыть каталог видов</a>
            </x-empty-state>
        @else
            <div class="panel__body">
                <div class="species-grid">
                    @foreach ($species as $item)
                        <x-species-card :species="$item" />
                    @endforeach
                </div>
            </div>
        @endif
    </section>

    <section class="panel">
        <div class="panel__head"><h2 class="panel__title">Избранные наблюдения</h2></div>

        @if ($observations->isEmpty())
            <x-empty-state icon="star" title="Избранных наблюдений нет"
                           text="Отмечайте наблюдения звёздочкой в каталоге или на странице записи.">
                <a href="{{ route('observations.index') }}" class="btn">Открыть каталог наблюдений</a>
            </x-empty-state>
        @else
            <div class="panel__body panel__body--flush">
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr><th>Вид</th><th>Дата</th><th>Место</th><th></th></tr>
                        </thead>
                        <tbody>
                            @foreach ($observations as $observation)
                                <tr>
                                    <td><a href="{{ route('observations.show', $observation) }}" class="table__primary">{{ $observation->species->display_name }}</a>
                                        @if ($observation->species->has_common_name)<span class="table__secondary latin">{{ $observation->species->scientific_name }}</span>@endif</td>
                                    <td class="nowrap">{{ $observation->date_label ?? '—' }}</td>
                                    <td>{{ $observation->country_name ?? '—' }}</td>
                                    <td><x-favorite-button :action="route('observations.favorite', $observation)" :active="true" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </section>
@endsection
