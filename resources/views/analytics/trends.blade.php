@extends('layouts.app')

@section('title', 'Динамика и сезонность')
@section('subtitle', 'Как распределены зарегистрированные наблюдения по годам, месяцам, сезонам и дням недели')

@section('actions')
    <a href="{{ route('analytics.export', ['type' => 'trends'] + $parameters) }}" class="btn"><x-icon name="file" /> Экспорт CSV</a>
@endsection

@section('content')
    @include('analytics.partials.nav', ['active' => 'trends', 'carry' => $filters])

    @php
        $byYear = $report['byYear'];
        $periods = $report['periods'];
        $anomalies = $report['anomalies'];
        $total = array_sum($byYear['values']) + $byYear['withoutYear'];
    @endphp

    <section class="panel">
        <div class="panel__body">
            <form method="get" action="{{ route('analytics.trends') }}" class="filters">
                <x-species-picker label="Вид" :selected="$selectedSpecies" placeholder="Все виды или начните вводить название" />
                @include('analytics.partials.period-fields')

                <fieldset class="fieldset">
                    <legend>Сравнить периоды <x-hint text="Укажите годы двух периодов. Если поля пустые, последний год с записями сравнивается с предыдущим." /></legend>
                    <div class="fieldset__row">
                        <label class="field field--narrow"><span class="field__label">Период 1: с</span>
                            <input class="input" type="number" name="period_a_from" value="{{ $parameters['period_a_from'] ?? '' }}" min="1500" max="2100" inputmode="numeric"></label>
                        <label class="field field--narrow"><span class="field__label">по</span>
                            <input class="input" type="number" name="period_a_to" value="{{ $parameters['period_a_to'] ?? '' }}" min="1500" max="2100" inputmode="numeric"></label>
                        <label class="field field--narrow"><span class="field__label">Период 2: с</span>
                            <input class="input" type="number" name="period_b_from" value="{{ $parameters['period_b_from'] ?? '' }}" min="1500" max="2100" inputmode="numeric"></label>
                        <label class="field field--narrow"><span class="field__label">по</span>
                            <input class="input" type="number" name="period_b_to" value="{{ $parameters['period_b_to'] ?? '' }}" min="1500" max="2100" inputmode="numeric"></label>
                    </div>
                </fieldset>

                <div class="filters__actions">
                    <button type="submit" class="btn btn--primary"><x-icon name="refresh" /> Построить</button>
                    <a href="{{ route('analytics.trends') }}" class="btn btn--ghost">Сбросить</a>
                </div>
            </form>
        </div>
    </section>

    @include('analytics.partials.scope')

    @if ($total === 0)
        <section class="panel">
            <x-empty-state icon="calendar" title="Нет записей для анализа"
                           text="По выбранным условиям в базе нет наблюдений. Измените фильтры или импортируйте данные из GBIF.">
                <a href="{{ route('import.index') }}" class="btn">Перейти к импорту</a>
            </x-empty-state>
        </section>
    @else
        @php
            $charts = [
                ['id' => 'chart-trend-years', 'type' => 'bar', 'labels' => $byYear['labels'], 'series' => [['label' => 'Записей', 'values' => $byYear['values']]],
                    'highlight' => collect($anomalies['iqr']['outliers'])->pluck('direction', 'label')],
                ['id' => 'chart-trend-months', 'type' => 'line', 'labels' => $report['byMonth']['labels'], 'series' => [['label' => 'Записей', 'values' => $report['byMonth']['values']]]],
                ['id' => 'chart-trend-seasons', 'type' => 'bar', 'labels' => $report['bySeason']['labels'], 'series' => [['label' => 'Записей', 'values' => $report['bySeason']['values']]]],
                ['id' => 'chart-trend-weekdays', 'type' => 'bar', 'labels' => $report['byWeekday']['labels'], 'series' => [['label' => 'Записей', 'values' => $report['byWeekday']['values']]]],
            ];

            if ($periods) {
                $charts[] = ['id' => 'chart-trend-periods', 'type' => 'bar', 'labels' => $periods['monthLabels'], 'legend' => true, 'series' => [
                    ['label' => 'Период '.$periods['current']['label'], 'values' => $periods['current']['months']],
                    ['label' => 'Период '.$periods['previous']['label'], 'values' => $periods['previous']['months']],
                ]];
            }
        @endphp
        <script type="application/json" data-charts>@json($charts)</script>

        <section class="panel">
            <div class="panel__head">
                <div>
                    <h2 class="panel__title">Записи по годам</h2>
                    <p class="panel__hint">
                        Год события в записи. Красным выделены годы с необычно большим, янтарным — с необычно малым числом записей (метод IQR, см. ниже).
                    </p>
                </div>
            </div>
            <div class="panel__body">
                <x-chart id="trend-years">Столбчатая диаграмма записей по годам</x-chart>
                <p class="muted note">
                    @if ($byYear['gaps'])
                        Лет без записей внутри периода: {{ count($byYear['gaps']) }}
                        ({{ implode(', ', array_slice($byYear['gaps'], 0, 12)) }}{{ count($byYear['gaps']) > 12 ? '…' : '' }}).
                        Отсутствие записей — пропуск в данных, а не доказательство отсутствия вида.
                    @endif
                    @if ($byYear['withoutYear'])
                        Записей без года: {{ Number::format($byYear['withoutYear']) }} — в график не вошли.
                    @endif
                </p>
            </div>
        </section>

        <div class="grid grid--2">
            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">По месяцам</h2>
                        <p class="panel__hint">{{ Number::format($report['byMonth']['used']) }} записей с указанным месяцем</p>
                    </div>
                </div>
                <div class="panel__body"><x-chart id="trend-months">График записей по месяцам</x-chart></div>
            </section>

            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">По сезонам</h2>
                        <p class="panel__hint">
                            Календарные сезоны Северного полушария (зима — декабрь–февраль).
                            @if ($report['bySeason']['southern'])
                                {{ Number::format($report['bySeason']['southern']) }} записей сделаны в Южном полушарии, где сезоны противоположны.
                            @endif
                        </p>
                    </div>
                </div>
                <div class="panel__body"><x-chart id="trend-seasons">Диаграмма записей по сезонам</x-chart></div>
            </section>
        </div>

        <div class="grid grid--2">
            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">По дням недели</h2>
                        <p class="panel__hint">
                            Только {{ Number::format($report['byWeekday']['used']) }} записей с полной датой.
                            Пики в выходные обычно отражают время, когда люди выходят на природу, а не поведение вида.
                        </p>
                    </div>
                </div>
                <div class="panel__body"><x-chart id="trend-weekdays">Диаграмма записей по дням недели</x-chart></div>
            </section>

            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Сравнение периодов</h2>
                        <p class="panel__hint">
                            @if ($periods && $periods['isDefault'])
                                Последний год с записями и предыдущий год. Задайте свои периоды в фильтре выше.
                            @else
                                Периоды, заданные в фильтре.
                            @endif
                        </p>
                    </div>
                </div>
                @if ($periods)
                    <div class="panel__body stack">
                        <div class="result">
                            <div class="result__item">
                                <div class="result__value">{{ Number::format($periods['current']['total']) }}</div>
                                <div class="result__label">{{ $periods['current']['label'] }} · {{ Number::format($periods['current']['perYear'], 1) }} в год</div>
                            </div>
                            <div class="result__item">
                                <div class="result__value">{{ Number::format($periods['previous']['total']) }}</div>
                                <div class="result__label">{{ $periods['previous']['label'] }} · {{ Number::format($periods['previous']['perYear'], 1) }} в год</div>
                            </div>
                            <div class="result__item">
                                <div @class(['result__value', 'is-up' => ($periods['perYearChange'] ?? 0) > 0, 'is-down' => ($periods['perYearChange'] ?? 0) < 0])>
                                    {{ $periods['perYearChange'] === null ? '—' : ($periods['perYearChange'] > 0 ? '+' : '').Number::format($periods['perYearChange'], 1).' %' }}
                                </div>
                                <div class="result__label">изменение среднего числа записей в год</div>
                            </div>
                        </div>
                        <x-chart id="trend-periods">Сравнение распределения записей по месяцам в двух периодах</x-chart>
                        <p class="muted note">
                            @if ($periods['perYearChange'] === null)
                                Во втором периоде записей нет — процентное изменение посчитать нельзя.
                            @else
                                Рост или снижение числа записей может быть вызван изменением активности наблюдателей и объёмом импорта, а не изменением численности вида.
                            @endif
                        </p>
                    </div>
                @else
                    <x-empty-state icon="calendar" title="Нет записей с годом" />
                @endif
            </section>
        </div>

        <section class="panel">
            <div class="panel__head">
                <div>
                    <h2 class="panel__title">Необычные изменения</h2>
                    <p class="panel__hint">Статистические признаки, требующие проверки, — не доказанные биологические события</p>
                </div>
            </div>
            <div class="panel__body stats-grid">
                <div class="stat-block">
                    <h3>Максимум и минимум</h3>
                    @if ($anomalies['extremes']['max'])
                        <p>Больше всего записей: <strong>{{ $anomalies['extremes']['max']['label'] }}</strong> — {{ Number::format($anomalies['extremes']['max']['value']) }}.</p>
                        <p>Меньше всего (среди лет с записями): <strong>{{ $anomalies['extremes']['min']['label'] }}</strong> — {{ Number::format($anomalies['extremes']['min']['value']) }}.</p>
                    @else
                        <p class="muted">Нет записей с указанным годом.</p>
                    @endif
                </div>

                <div class="stat-block">
                    <h3>Межквартильный размах (IQR)
                        <x-hint text="Значения ряда сортируются; Q1 и Q3 — границы первой и последней четверти. Год считается необычным, если число записей выходит за пределы Q1 − 1,5·IQR … Q3 + 1,5·IQR, где IQR = Q3 − Q1 (правило Тьюки)." />
                    </h3>
                    @php($iqr = $anomalies['iqr'])
                    @if (! $iqr['enough'])
                        <p class="muted">Нужно хотя бы 6 лет с записями, сейчас — {{ $iqr['points'] }}. Выводы о необычных годах не делаются.</p>
                    @else
                        <p>По {{ $iqr['points'] }} годам с записями: Q1 = {{ Number::format($iqr['q1'], 1) }}, Q3 = {{ Number::format($iqr['q3'], 1) }}; обычный диапазон — {{ Number::format($iqr['low'], 1) }}…{{ Number::format($iqr['high'], 1) }} записей в год.</p>
                        @if ($iqr['outliers'])
                            <ul class="outliers">
                                @foreach ($iqr['outliers'] as $outlier)
                                    <li @class(['is-high' => $outlier['direction'] === 'high', 'is-low' => $outlier['direction'] === 'low'])>
                                        <strong>{{ $outlier['label'] }}</strong>: {{ Number::format($outlier['value']) }} — {{ $outlier['direction'] === 'high' ? 'необычно много' : 'необычно мало' }}
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p>Необычных лет не найдено.</p>
                        @endif
                    @endif
                </div>

                <div class="stat-block">
                    <h3>Последний год и среднее
                        <x-hint text="Число записей последнего года с данными сравнивается со средним за предыдущие годы. z — на сколько стандартных отклонений значение отличается от среднего; |z| > 2 — заметное отклонение." />
                    </h3>
                    @if ($anomalies['latest'])
                        @php($latest = $anomalies['latest'])
                        <p><strong>{{ $latest['label'] }}</strong>: {{ Number::format($latest['value']) }} записей при среднем {{ Number::format($latest['mean'], 1) }} за предыдущие годы
                            ({{ $latest['change'] === null ? 'сравнить не с чем' : ($latest['change'] > 0 ? '+' : '').Number::format($latest['change'], 1).' %' }}{{ $latest['zScore'] !== null ? ', z = '.Number::format($latest['zScore'], 2) : '' }}).</p>
                        <p class="muted">Последний год может быть неполным: часть наблюдений публикуется в GBIF с задержкой.</p>
                    @else
                        <p class="muted">Нужно хотя бы 4 года с записями.</p>
                    @endif
                </div>
            </div>
            <p class="panel__body muted note">
                Ограничения: расчёт сделан по записям, загруженным в EcoScope. Если импорт был ограничен числом записей,
                GBIF отдаёт их не равномерно по годам, и распределение может сместиться. Используйте выводы как повод
                для проверки, а не как доказательство изменений в природе.
            </p>
        </section>
    @endif

    @include('analytics.partials.saved', ['type' => 'trends'])
@endsection
