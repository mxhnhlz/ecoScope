@extends('layouts.app')

@section('title', 'Сравнение видов')
@section('subtitle', 'Число, динамика, география и полнота записей нескольких видов на одних графиках')

@section('actions')
    @if ($report && count($report['summary']) > 0)
        <a href="{{ route('analytics.export', ['type' => 'compare'] + $parameters) }}" class="btn"><x-icon name="file" /> Таблица сравнения CSV</a>
    @endif
@endsection

@section('content')
    @include('analytics.partials.nav', ['active' => 'compare', 'carry' => $filters])

    <section class="panel">
        <div class="panel__body">
            <form method="get" action="{{ route('analytics.compare') }}" class="filters">
                <x-species-picker label="Виды для сравнения" name="species" multiple :max="config('ecoscope.compare_limit')"
                                  :selected="$selectedList"
                                  placeholder="Добавьте вид: рысь, Bubo bubo…" class="field--wide" />

                @include('analytics.partials.period-fields')

                <div class="filters__actions">
                    <button type="submit" class="btn btn--primary"><x-icon name="compare" /> Сравнить</button>
                    <a href="{{ route('analytics.compare') }}" class="btn btn--ghost">Сбросить</a>
                </div>
            </form>
        </div>
    </section>

    @if (! $report)
        <section class="panel">
            <x-empty-state icon="compare" title="Выберите хотя бы два вида"
                           text="Начните вводить русское или научное название в поле выше и выберите вид из подсказок. Сравнение строится только по наблюдениям, сохранённым в базе EcoScope." />
        </section>
    @else
        @include('analytics.partials.scope', ['total' => array_sum(array_column($report['summary'], 'total'))])

        @if (count($report['summary']) < 2)
            <div class="alert alert--info"><x-icon name="info" /> Выбран один вид. Добавьте ещё хотя бы один, чтобы сравнить их.</div>
        @endif

        <section class="panel">
            <div class="panel__head">
                <div>
                    <h2 class="panel__title">Выводы</h2>
                    <p class="panel__hint">Составлены автоматически по данным таблицы ниже</p>
                </div>
            </div>
            <div class="panel__body prose">
                @if ($report['conclusions'])
                    <ul>
                        @foreach ($report['conclusions'] as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                @else
                    <p class="muted">Для выводов недостаточно данных.</p>
                @endif
            </div>
        </section>

        <section class="panel">
            <div class="panel__head">
                <div>
                    <h2 class="panel__title">Таблица сравнения</h2>
                    <p class="panel__hint">Все показатели посчитаны по записям в базе с учётом фильтров</p>
                </div>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Вид</th>
                            <th class="numeric">Записей</th>
                            <th class="numeric">Стран</th>
                            <th class="numeric">С координатами <x-hint text="Доля записей, которые можно показать на карте." /></th>
                            <th class="numeric">С полной датой <x-hint text="Доля записей, где указаны год, месяц и день." /></th>
                            <th>Период данных</th>
                            <th>Пик записей <x-hint text="Год, на который приходится больше всего записей. Часто это год, когда вид активнее всего фотографировали, а не год наибольшей численности." /></th>
                            <th>Главная страна</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($report['summary'] as $index => $row)
                            <tr>
                                <td>
                                    <span class="series-dot" data-series="{{ $index }}"></span>
                                    <a href="{{ route('species.show', $row['id']) }}" class="table__primary">{{ $row['name'] }}</a>
                                    @if ($row['name'] !== $row['scientificName'])
                                        <span class="table__secondary latin">{{ $row['scientificName'] }}</span>
                                    @endif
                                </td>
                                <td class="numeric"><strong>{{ Number::format($row['total']) }}</strong></td>
                                <td class="numeric">{{ Number::format($row['countries']) }}</td>
                                <td class="numeric">{{ Number::format($row['coordinatesPercent'], 1) }} %</td>
                                <td class="numeric">{{ Number::format($row['datePercent'], 1) }} %</td>
                                <td class="nowrap">{{ $row['firstYear'] ? $row['firstYear'].'–'.$row['lastYear'] : '—' }}</td>
                                <td class="nowrap">{{ $row['peakYear'] ? $row['peakYear']['value'].' ('.Number::format($row['peakYear']['total']).')' : '—' }}</td>
                                <td>{{ $row['topCountry'] ? $row['topCountry']['name'].' ('.Number::format($row['topCountry']['total']).')' : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        @php
            $charts = [
                ['id' => 'chart-compare-years', 'type' => 'line', 'labels' => $report['byYear']['labels'], 'series' => $report['byYear']['series'], 'legend' => true],
                ['id' => 'chart-compare-months', 'type' => 'line', 'labels' => $report['byMonth']['labels'], 'series' => $report['byMonth']['series'], 'legend' => true, 'percent' => true],
                ['id' => 'chart-compare-countries', 'type' => 'bar', 'labels' => $report['countries']['labels'], 'series' => $report['countries']['series'], 'legend' => true],
            ];
        @endphp
        <script type="application/json" data-charts>@json($charts)</script>

        <div class="grid grid--2">
            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Записи по годам</h2>
                        <p class="panel__hint">Годы без записей показаны нулём — это пропуск в данных, а не отсутствие вида</p>
                    </div>
                </div>
                <div class="panel__body"><x-chart id="compare-years" tall>Линейный график записей выбранных видов по годам</x-chart></div>
            </section>

            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Сезонность, % записей вида</h2>
                        <p class="panel__hint">Доли позволяют сравнить виды с разным числом записей</p>
                    </div>
                </div>
                <div class="panel__body"><x-chart id="compare-months" tall>График долей записей по месяцам для выбранных видов</x-chart></div>
            </section>
        </div>

        <section class="panel">
            <div class="panel__head">
                <div>
                    <h2 class="panel__title">Страны</h2>
                    <p class="panel__hint">Десять стран с наибольшим числом записей выбранных видов вместе</p>
                </div>
            </div>
            <div class="panel__body"><x-chart id="compare-countries" tall>Сгруппированная диаграмма записей видов по странам</x-chart></div>
        </section>

        <section class="panel">
            <div class="panel__head">
                <div>
                    <h2 class="panel__title">Карта записей</h2>
                    <p class="panel__hint">Ячейки 2°×2°, цвет — вид, размер круга — число записей в ячейке. Отражает места наблюдений, а не ареал.</p>
                </div>
            </div>
            @if (collect($report['grids'])->pluck('cells')->flatten(1)->isNotEmpty())
                <div class="map-shell">
                    <div class="map map--medium" data-map="grid" data-cells="compare-grid"></div>
                </div>
                <script type="application/json" id="compare-grid">@json($report['grids'])</script>
            @else
                <x-empty-state icon="map" title="Нет записей с координатами" text="Ни у одной записи выбранных видов нет координат." />
            @endif
        </section>
    @endif

    @include('analytics.partials.saved', ['type' => 'compare'])
@endsection
