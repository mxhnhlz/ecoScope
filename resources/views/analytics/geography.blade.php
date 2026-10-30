@extends('layouts.app')

@section('title', 'География')
@section('subtitle', 'Где зарегистрированы наблюдения: страны, регионы, сравнение территорий и карта')

@section('actions')
    <a href="{{ route('analytics.export', ['type' => 'geography'] + $parameters) }}" class="btn"><x-icon name="file" /> Экспорт CSV</a>
@endsection

@section('content')
    @include('analytics.partials.nav', ['active' => 'geography', 'carry' => $filters])

    <section class="panel">
        <div class="panel__body">
            <form method="get" action="{{ route('analytics.geography') }}" class="filters">
                <x-species-picker label="Вид" :selected="$selectedSpecies" placeholder="Все виды или начните вводить название" />
                @include('analytics.partials.period-fields')

                <label class="field">
                    <span class="field__label">Регион</span>
                    <select class="input" name="region" @disabled(! $regions)>
                        <option value="">{{ $regions ? 'Все регионы' : 'Сначала выберите страну' }}</option>
                        @foreach ($regions as $region)
                            <option value="{{ $region }}" @selected(($filters['region'] ?? '') === $region)>{{ $region }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="field field--wide">
                    <span class="field__label">Сравнить страны <x-hint text="Выберите до пяти стран (Ctrl или ⌘ — несколько). Для них будет построена динамика записей по годам." /></span>
                    <select class="input input--multiple" name="territories[]" multiple size="4">
                        @foreach ($countries as $code => $name)
                            <option value="{{ $code }}" @selected(in_array($code, $territories, true))>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>

                <div class="filters__actions">
                    <button type="submit" class="btn btn--primary"><x-icon name="globe" /> Построить</button>
                    <a href="{{ route('analytics.geography') }}" class="btn btn--ghost">Сбросить</a>
                </div>
            </form>
        </div>
    </section>

    @include('analytics.partials.scope', ['total' => $report['total']])

    @if ($report['total'] === 0)
        <section class="panel">
            <x-empty-state icon="globe" title="Нет записей для анализа" text="По выбранным условиям в базе нет наблюдений." />
        </section>
    @else
        @php
            $top = array_slice($report['countries'], 0, 10);
            $charts = [
                ['id' => 'chart-geo-countries', 'type' => 'barH', 'labels' => array_column($top, 'name'), 'series' => [['label' => 'Записей', 'values' => array_column($top, 'total')]]],
            ];

            if ($report['territories']) {
                $charts[] = ['id' => 'chart-geo-territories', 'type' => 'line', 'labels' => $report['territories']['labels'], 'series' => $report['territories']['series'], 'legend' => true];
            }
        @endphp
        <script type="application/json" data-charts>@json($charts)</script>

        <div class="grid grid--2">
            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Рейтинг стран</h2>
                        <p class="panel__hint">
                            Страна указана у {{ Number::format($report['withCountry']) }} из {{ Number::format($report['total']) }} записей.
                            Больше записей — не значит выше плотность популяции: важны активность наблюдателей и доступность территории.
                        </p>
                    </div>
                </div>
                <div class="panel__body"><x-chart id="geo-countries" tall>Горизонтальная диаграмма записей по странам</x-chart></div>
            </section>

            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Карта плотности записей</h2>
                        <p class="panel__hint">Ячейки 1°×1°; размер и цвет круга — число записей в ячейке</p>
                    </div>
                </div>
                @if ($report['grid'])
                    <div class="map-shell">
                        <div class="map map--medium" data-map="grid" data-cells="geo-grid"></div>
                    </div>
                    <script type="application/json" id="geo-grid">@json([['name' => 'Записи', 'cells' => $report['grid']]])</script>
                @else
                    <x-empty-state icon="map" title="Нет записей с координатами" />
                @endif
            </section>
        </div>

        <section class="panel">
            <div class="panel__head"><h2 class="panel__title">Страны подробно</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>#</th><th>Страна</th><th class="numeric">Записей</th><th class="numeric">Доля выборки</th>
                            <th class="numeric">Видов</th><th class="numeric">С координатами</th><th>Годы записей</th><th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($report['countries'] as $index => $country)
                            <tr>
                                <td class="muted">{{ $index + 1 }}</td>
                                <td class="table__primary">{{ $country['name'] }}</td>
                                <td class="numeric"><strong>{{ Number::format($country['total']) }}</strong></td>
                                <td class="numeric">{{ Number::format($country['share'], 1) }} %</td>
                                <td class="numeric">{{ Number::format($country['species']) }}</td>
                                <td class="numeric">{{ Number::format($country['coordinatesPercent'], 1) }} %</td>
                                <td class="nowrap">{{ $country['firstYear'] ? $country['firstYear'].'–'.$country['lastYear'] : '—' }}</td>
                                <td class="numeric"><a href="{{ route('analytics.geography', ['country' => $country['code']] + Arr::except($filters, ['country', 'region'])) }}">Регионы</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <div class="grid grid--2">
            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Регионы с наибольшим числом записей</h2>
                        <p class="panel__hint">Поле stateProvince: названия даны так, как их записали источники</p>
                    </div>
                </div>
                @if ($report['regions'])
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>Регион</th><th>Страна</th><th class="numeric">Записей</th><th class="numeric">Доля</th></tr></thead>
                            <tbody>
                                @foreach ($report['regions'] as $region)
                                    <tr>
                                        <td class="table__primary">{{ $region['region'] }}</td>
                                        <td>{{ $region['country'] ?? '—' }}</td>
                                        <td class="numeric">{{ Number::format($region['total']) }}</td>
                                        <td class="numeric">{{ Number::format($region['share'], 1) }} %</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <x-empty-state icon="map" title="Регион не указан" text="В записях выборки поле «регион» не заполнено." />
                @endif
            </section>

            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Сравнение территорий</h2>
                        <p class="panel__hint">Записи выбранных стран по годам (остальные фильтры сохраняются)</p>
                    </div>
                </div>
                @if ($report['territories'])
                    <div class="panel__body"><x-chart id="geo-territories">Линейный график записей выбранных стран по годам</x-chart></div>
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>Страна</th><th class="numeric">Записей</th><th class="numeric">Видов</th><th class="numeric">С координатами</th></tr></thead>
                            <tbody>
                                @foreach ($report['territories']['summary'] as $row)
                                    <tr>
                                        <td class="table__primary">{{ $row['name'] }}</td>
                                        <td class="numeric">{{ Number::format($row['total']) }}</td>
                                        <td class="numeric">{{ Number::format($row['species']) }}</td>
                                        <td class="numeric">{{ Number::format($row['coordinatesPercent'], 1) }} %</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <x-empty-state icon="compare" title="Страны не выбраны" text="Выберите от одной до пяти стран в поле «Сравнить страны»." />
                @endif
            </section>
        </div>
    @endif

    @include('analytics.partials.saved', ['type' => 'geography'])
@endsection
