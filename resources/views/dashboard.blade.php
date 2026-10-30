@extends('layouts.app')

@section('title', 'Панель')
@section('subtitle', 'Сводка по наблюдениям, сохранённым в базе данных EcoScope')

@section('actions')
    <a href="{{ route('import.index') }}" class="btn btn--primary"><x-icon name="download" /> Импорт данных</a>
@endsection

@section('content')
    @if ($report['summary']['total'] === 0)
        <div class="panel">
            <x-empty-state icon="download" title="В базе пока нет наблюдений"
                           text="Загрузите первые записи из открытого API GBIF — после этого здесь появятся показатели, графики и сведения о качестве данных.">
                <a href="{{ route('import.index') }}" class="btn btn--primary">Перейти к импорту</a>
            </x-empty-state>
        </div>
    @else
        <section class="kpis" aria-label="Ключевые показатели">
            <div class="kpi kpi--primary">
                <div class="kpi__label"><x-icon name="eye" /> Наблюдений в базе</div>
                <div class="kpi__value" data-stat="total">{{ Number::format($report['summary']['total']) }}</div>
                <div class="kpi__note">Записи о встречах видов, а не оценка численности</div>
            </div>

            <div class="kpi">
                <div class="kpi__label"><x-icon name="leaf" /> Уникальных видов</div>
                <div class="kpi__value" data-stat="species">{{ Number::format($report['summary']['species']) }}</div>
                <div class="kpi__note"><a href="{{ route('species.index') }}">Каталог видов</a></div>
            </div>

            <div class="kpi">
                <div class="kpi__label"><x-icon name="globe" /> Стран</div>
                <div class="kpi__value" data-stat="countries">{{ Number::format($report['summary']['countries']) }}</div>
                <div class="kpi__note">представлено в данных</div>
            </div>

            <div class="kpi">
                <div class="kpi__label"><x-icon name="clock" /> Последний импорт</div>
                @if ($lastImport)
                    <div class="kpi__value kpi__value--text">{{ $lastImport->finished_at->format('d.m.Y') }}</div>
                    <div class="kpi__note">в {{ $lastImport->finished_at->format('H:i') }}, добавлено {{ Number::format($lastImport->added_count) }}</div>
                @else
                    <div class="kpi__value kpi__value--text">—</div>
                    <div class="kpi__note">успешных импортов ещё не было</div>
                @endif
            </div>
        </section>

        {{-- Блок #report читает сценарий resources/js/report.js и строит по нему графики --}}
        <div id="report" class="report">
            <script type="application/json" id="report-data">@json($report)</script>

            <div class="grid grid--wide-narrow">
                <section class="panel">
                    <div class="panel__head">
                        <div>
                            <h2 class="panel__title">Наблюдения по годам</h2>
                            <p class="panel__hint">Год события, указанный в записи</p>
                        </div>
                        <a href="{{ route('analytics.index') }}" class="btn btn--small btn--ghost">Подробная аналитика</a>
                    </div>
                    <div class="panel__body"><x-chart id="years">Столбчатая диаграмма наблюдений по годам</x-chart></div>
                </section>

                <section class="panel">
                    <div class="panel__head">
                        <div>
                            <h2 class="panel__title">Качество данных</h2>
                            <p class="panel__hint">Доля записей с заполненным полем</p>
                        </div>
                    </div>
                    <div class="panel__body"><ul class="quality" id="quality-list"></ul></div>
                </section>
            </div>

            <div class="grid grid--2">
                <section class="panel">
                    <div class="panel__head">
                        <div>
                            <h2 class="panel__title">Самые частые виды</h2>
                            <p class="panel__hint">По числу сохранённых наблюдений</p>
                        </div>
                    </div>
                    <div class="panel__body"><x-chart id="species" tall>Диаграмма десяти самых частых видов</x-chart></div>
                </section>

                <section class="panel">
                    <div class="panel__head">
                        <div>
                            <h2 class="panel__title">Сравнение стран</h2>
                            <p class="panel__hint">Число наблюдений по странам</p>
                        </div>
                    </div>
                    <div class="panel__body"><x-chart id="countries" tall>Диаграмма наблюдений по странам</x-chart></div>
                </section>
            </div>
        </div>
    @endif

    @if ($recentImports->isNotEmpty())
        <section class="panel">
            <div class="panel__head">
                <h2 class="panel__title">Недавние импорты</h2>
                <a href="{{ route('import.index') }}" class="btn btn--small btn--ghost">Вся история</a>
            </div>
            <div class="panel__body panel__body--flush">
                @include('import.partials.history-table', ['batches' => $recentImports])
            </div>
        </section>
    @endif
@endsection
