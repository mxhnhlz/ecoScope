@extends('layouts.app')

@section('title', 'Аналитика')
@section('subtitle', 'Статистика по сохранённым наблюдениям с учётом выбранных фильтров')

@section('actions')
    {{-- Адреса этих ссылок сценарий обновляет вместе с фильтрами (атрибут data-filter-link) --}}
    <a href="{{ route('observations.index', $filters) }}" data-filter-link="{{ route('observations.index') }}" class="btn"><x-icon name="list" /> В каталоге</a>
    <a href="{{ route('analytics.export', ['type' => 'overview'] + $filters) }}" data-filter-link="{{ route('analytics.export', ['type' => 'overview']) }}" class="btn"><x-icon name="file" /> Отчёт CSV</a>
    <a href="{{ route('observations.export', $filters) }}" data-filter-link="{{ route('observations.export') }}" class="btn"><x-icon name="download" /> Записи CSV</a>
@endsection

@section('content')
    @include('analytics.partials.nav', ['active' => 'overview', 'carry' => $filters])

    <section class="panel">
        <div class="panel__body">
            <form method="get" action="{{ route('analytics.index') }}" class="filters" id="analytics-filters">
                @include('partials.filter-fields', ['selectedSpecies' => $selectedSpecies])

                <div class="filters__actions">
                    <button type="submit" class="btn btn--primary"><x-icon name="refresh" /> Обновить графики</button>
                    <a href="{{ route('analytics.index') }}" class="btn btn--ghost">Сбросить фильтры</a>
                    <span class="loading-note" id="report-loading"><span class="spinner"></span> Пересчитываем…</span>
                </div>
            </form>
        </div>
    </section>

    <div class="alert alert--error" id="report-error" role="alert" hidden></div>

    <div class="alert alert--info" id="report-empty" @if ($report['summary']['total'] > 0) hidden @endif>
        <x-icon name="info" />
        <span>По выбранным условиям наблюдений нет. Измените фильтры или <a href="{{ route('import.index') }}">импортируйте данные</a>.</span>
    </div>

    <div id="report" class="report" data-endpoint="{{ route('analytics.data') }}">
        <script type="application/json" id="report-data">@json($report)</script>

        <section class="kpis" style="grid-template-columns: repeat(3, minmax(0, 1fr))" aria-label="Показатели выборки">
            <div class="kpi kpi--primary">
                <div class="kpi__label"><x-icon name="eye" /> Наблюдений в выборке</div>
                <div class="kpi__value" data-stat="total">{{ Number::format($report['summary']['total']) }}</div>
            </div>
            <div class="kpi">
                <div class="kpi__label"><x-icon name="leaf" /> Видов</div>
                <div class="kpi__value" data-stat="species">{{ Number::format($report['summary']['species']) }}</div>
            </div>
            <div class="kpi">
                <div class="kpi__label"><x-icon name="globe" /> Стран</div>
                <div class="kpi__value" data-stat="countries">{{ Number::format($report['summary']['countries']) }}</div>
            </div>
        </section>

        <div class="grid grid--2">
            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Динамика по годам</h2>
                        <p class="panel__hint">Сколько наблюдений приходится на каждый год</p>
                    </div>
                </div>
                <div class="panel__body"><x-chart id="years">Столбчатая диаграмма наблюдений по годам</x-chart></div>
            </section>

            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Сезонность</h2>
                        <p class="panel__hint">Распределение наблюдений по месяцам года</p>
                    </div>
                </div>
                <div class="panel__body"><x-chart id="months">График наблюдений по месяцам</x-chart></div>
            </section>
        </div>

        <div class="grid grid--2">
            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Самые частые виды</h2>
                        <p class="panel__hint">Десять видов с наибольшим числом записей в базе — это не самые многочисленные виды в природе</p>
                    </div>
                </div>
                <div class="panel__body"><x-chart id="species" tall>Диаграмма самых частых видов</x-chart></div>
            </section>

            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Группы организмов</h2>
                        <p class="panel__hint">Доли наблюдений по классам</p>
                    </div>
                </div>
                <div class="panel__body"><x-chart id="classes" tall>Круговая диаграмма по классам организмов</x-chart></div>
            </section>
        </div>

        <div class="grid grid--2">
            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Сравнение стран</h2>
                        <p class="panel__hint">Десять стран с наибольшим числом наблюдений</p>
                    </div>
                </div>
                <div class="panel__body"><x-chart id="countries">Диаграмма наблюдений по странам</x-chart></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Страна</th>
                                <th class="numeric">Наблюдений</th>
                                <th class="numeric">Видов</th>
                                <th class="numeric">С координатами</th>
                            </tr>
                        </thead>
                        <tbody id="countries-table"></tbody>
                    </table>
                </div>
                <p class="panel__body muted" id="countries-empty" hidden>В выборке нет записей с указанной страной.</p>
            </section>

            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Полнота данных</h2>
                        <p class="panel__hint">Доля записей выборки, в которых поле заполнено</p>
                    </div>
                </div>
                <div class="panel__body"><ul class="quality" id="quality-list"></ul></div>
            </section>
        </div>
    </div>

    @include('analytics.partials.saved', ['type' => 'overview', 'parameters' => $filters])
@endsection
