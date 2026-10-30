@extends('layouts.app')

@section('title', 'Качество данных')
@section('subtitle', 'Полнота и согласованность записей: для каких видов анализа они пригодны')

@section('actions')
    <a href="{{ route('analytics.export', ['type' => 'quality'] + $parameters) }}" class="btn"><x-icon name="file" /> Экспорт CSV</a>
@endsection

@section('content')
    @include('analytics.partials.nav', ['active' => 'quality', 'carry' => $filters])

    <section class="panel">
        <div class="panel__body">
            <form method="get" action="{{ route('analytics.quality') }}" class="filters">
                <x-species-picker label="Вид" :selected="$selectedSpecies" placeholder="Все виды или начните вводить название" />
                @include('analytics.partials.period-fields')

                <label class="field">
                    <span class="field__label">Основание записи</span>
                    <select class="input" name="basis">
                        <option value="">Любое</option>
                        @foreach ($basisTypes as $code => $label)
                            <option value="{{ $code }}" @selected(($filters['basis'] ?? '') === $code)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <div class="filters__actions">
                    <button type="submit" class="btn btn--primary"><x-icon name="shield" /> Проверить</button>
                    <a href="{{ route('analytics.quality') }}" class="btn btn--ghost">Сбросить</a>
                </div>
            </form>
        </div>
    </section>

    @include('analytics.partials.scope', ['total' => $report['total']])

    @if ($report['total'] === 0)
        <section class="panel">
            <x-empty-state icon="shield" title="Нет записей для проверки" text="По выбранным условиям в базе нет наблюдений." />
        </section>
    @else
        <div class="alert alert--info">
            <x-icon name="info" />
            <span>Пустое необязательное поле не делает запись ошибочной: например, у музейных образцов часто нет точной даты или координат.
                Показатели говорят о том, в каких видах анализа запись может участвовать.</span>
        </div>

        <div class="grid grid--2">
            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Полнота полей</h2>
                        <p class="panel__hint">Доля записей, в которых поле заполнено</p>
                    </div>
                </div>
                <div class="panel__body">@include('analytics.partials.quality-list', ['indicators' => $report['completeness']])</div>
            </section>

            <div class="stack">
                <section class="panel">
                    <div class="panel__head">
                        <div>
                            <h2 class="panel__title">Неполные географические данные</h2>
                            <p class="panel__hint">Чем меньше доля, тем лучше для пространственного анализа</p>
                        </div>
                    </div>
                    <div class="panel__body">@include('analytics.partials.quality-list', ['indicators' => $report['geography'], 'inverse' => true])</div>
                </section>

                <section class="panel">
                    <div class="panel__head">
                        <div>
                            <h2 class="panel__title">Точность даты</h2>
                            <p class="panel__hint">Как подробно указана дата наблюдения</p>
                        </div>
                    </div>
                    <div class="panel__body">@include('analytics.partials.quality-list', ['indicators' => $report['dates'], 'inverse' => false])</div>
                </section>
            </div>
        </div>

        @php
            $charts = [
                ['id' => 'chart-quality-years', 'type' => 'bar', 'labels' => $report['byYear']['labels'], 'series' => [['label' => 'Записей', 'values' => $report['byYear']['totals']]]],
                ['id' => 'chart-quality-completeness', 'type' => 'line', 'labels' => $report['byYear']['labels'], 'legend' => true, 'percent' => true, 'series' => [
                    ['label' => 'С координатами, %', 'values' => $report['byYear']['coordinates']],
                    ['label' => 'С полной датой, %', 'values' => $report['byYear']['fullDate']],
                ]],
                ['id' => 'chart-quality-basis', 'type' => 'doughnut', 'labels' => array_column($report['basis'], 'label'), 'legend' => true, 'series' => [['label' => 'Записей', 'values' => array_column($report['basis'], 'total')]]],
            ];
        @endphp
        <script type="application/json" data-charts>@json($charts)</script>

        <div class="grid grid--2">
            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Распределение записей по годам</h2>
                        <p class="panel__hint">Показывает, за какие годы данных больше всего</p>
                    </div>
                </div>
                <div class="panel__body"><x-chart id="quality-years">Столбчатая диаграмма записей по годам</x-chart></div>
            </section>

            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Полнота по годам</h2>
                        <p class="panel__hint">Доля записей года с координатами и с полной датой</p>
                    </div>
                </div>
                <div class="panel__body"><x-chart id="quality-completeness">Линейный график полноты данных по годам</x-chart></div>
            </section>
        </div>

        <div class="grid grid--2">
            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Основание записи</h2>
                        <p class="panel__hint">Наблюдение человеком, музейный образец, автоматическая регистрация и т. д.</p>
                    </div>
                </div>
                <div class="panel__body"><x-chart id="quality-basis" tall>Круговая диаграмма записей по основанию записи</x-chart></div>
            </section>

            <section class="panel">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Потенциальные дубли
                            <x-hint text="Разные записи GBIF (разные идентификаторы) одного вида с одинаковой полной датой и координатами, совпадающими до 4 знаков после запятой (около 11 м). Записи с одинаковым идентификатором GBIF EcoScope повторно не сохраняет." />
                        </h2>
                        <p class="panel__hint">Повод проверить, а не доказательство ошибки: в один день в одном месте могли встретить разных особей</p>
                    </div>
                </div>
                <div class="panel__body stack">
                    <div class="result">
                        <div class="result__item">
                            <div class="result__value">{{ Number::format($report['duplicates']['groups']) }}</div>
                            <div class="result__label">групп совпадающих записей</div>
                        </div>
                        <div class="result__item">
                            <div class="result__value">{{ Number::format($report['duplicates']['records']) }}</div>
                            <div class="result__label">записей в этих группах</div>
                        </div>
                    </div>
                    @if ($report['duplicates']['examples'])
                        <div class="table-wrap">
                            <table class="table">
                                <thead><tr><th>Вид</th><th>Дата</th><th>Координаты</th><th class="numeric">Записей</th><th></th></tr></thead>
                                <tbody>
                                    @foreach ($report['duplicates']['examples'] as $example)
                                        <tr>
                                            <td>
                                                <span class="table__primary">{{ $example['name'] }}</span>
                                                @if ($example['name'] !== $example['scientificName'])
                                                    <span class="table__secondary latin">{{ $example['scientificName'] }}</span>
                                                @endif
                                            </td>
                                            <td class="nowrap">{{ $example['date'] }}</td>
                                            <td class="nowrap">{{ $example['coordinates'] }}</td>
                                            <td class="numeric">{{ $example['total'] }}</td>
                                            <td class="numeric"><a href="{{ $example['url'] }}">Пример</a></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </section>
        </div>
    @endif

    @include('analytics.partials.saved', ['type' => 'quality'])
@endsection
