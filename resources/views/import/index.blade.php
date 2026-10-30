@extends('layouts.app')

@section('title', 'Импорт из GBIF')
@section('subtitle', 'Найдите вид в таксономии GBIF и загрузите его наблюдения в базу EcoScope')

@section('content')
    @if ($result)
        <section class="panel">
            <div class="panel__head">
                <div>
                    <h2 class="panel__title">
                        @if ($result->status === \App\Models\ImportBatch::STATUS_COMPLETED)
                            Импорт завершён
                        @else
                            Импорт завершился с ошибкой
                        @endif
                    </h2>
                    <p class="panel__hint">
                        Запуск от {{ $result->created_at->format('d.m.Y H:i') }}
                        @isset($result->parameters['taxon_name'])
                            · {{ $result->parameters['taxon_name_ru'] ?? '' }} <span class="latin">{{ $result->parameters['taxon_name'] }}</span>
                        @endisset
                    </p>
                </div>
                <div class="topbar__actions">
                    @if ($resultSpecies)
                        <a href="{{ route('species.show', $resultSpecies) }}" class="btn btn--small btn--primary">Страница вида</a>
                    @endif
                    <a href="{{ route('observations.index', ['sort' => 'added']) }}" class="btn btn--small">Открыть каталог</a>
                </div>
            </div>
            <div class="panel__body stack">
                @if ($result->error_message)
                    <div class="alert alert--error" role="alert"><x-icon name="alert" /> {{ $result->error_message }}</div>
                @elseif ($result->total_found === 0)
                    <div class="alert alert--info">
                        <x-icon name="info" />
                        <span>
                            @isset($result->parameters['taxon_key'])
                                Таксон существует в GBIF, но по заданным условиям (страна, даты, координаты) записей о наблюдениях нет.
                                Попробуйте убрать часть условий.
                            @else
                                GBIF не нашёл записей по этим условиям. Проверьте написание научного названия или найдите вид через поиск выше.
                            @endisset
                        </span>
                    </div>
                @elseif ($result->added_count === 0)
                    <div class="alert alert--info"><x-icon name="info" /> Новых записей нет: всё полученное уже было в базе.</div>
                @endif

                <div class="result">
                    <div class="result__item">
                        <div class="result__value">{{ Number::format($result->total_found) }}</div>
                        <div class="result__label">найдено в GBIF</div>
                    </div>
                    <div class="result__item">
                        <div class="result__value">{{ Number::format($result->fetched_count) }}</div>
                        <div class="result__label">загружено из GBIF</div>
                    </div>
                    <div class="result__item">
                        <div class="result__value is-up">{{ Number::format($result->added_count) }}</div>
                        <div class="result__label">добавлено в базу</div>
                    </div>
                    <div class="result__item">
                        <div class="result__value">{{ Number::format($result->duplicate_count) }}</div>
                        <div class="result__label">уже существовали в базе</div>
                    </div>
                    <div class="result__item">
                        <div class="result__value">{{ Number::format($result->invalid_count) }}</div>
                        <div class="result__label">пропущено как неполные</div>
                    </div>
                </div>
            </div>
        </section>
    @endif

    <div class="grid grid--wide-narrow">
        <div class="stack">
            {{-- Шаг 1. Поиск таксона в GBIF Species API --}}
            <section class="panel" id="search">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title"><span class="step">1</span> Найдите вид</h2>
                        <p class="panel__hint">Поиск по таксономии GBIF: русское, английское или научное название, можно часть слова</p>
                    </div>
                </div>
                <div class="panel__body stack">
                    <form method="get" action="{{ route('import.index') }}#search" class="search-row" role="search">
                        <label class="sr-only" for="taxon-query">Название организма</label>
                        <input class="input" type="search" id="taxon-query" name="q" value="{{ $query }}" minlength="2" maxlength="100" required
                               placeholder="Например: рысь, Bubo bubo, белый гриб, Quercus robur">
                        <button type="submit" class="btn btn--primary"><x-icon name="search" /> Искать в GBIF</button>
                    </form>

                    @if ($searchError)
                        <div class="alert alert--error" role="alert"><x-icon name="alert" /> {{ $searchError }}</div>
                    @endif

                    @if ($search)
                        @if ($search['results'] === [])
                            <x-empty-state icon="search" title="Вид не найден"
                                           text="В таксономии GBIF нет видов, название которых содержит «{{ $search['query'] }}». Проверьте написание или попробуйте научное название.">
                                @if ($search['suggestion'])
                                    <a href="{{ route('import.index', ['q' => $search['suggestion']['name']]) }}#search" class="btn btn--primary">
                                        Возможно, вы имели в виду: <span class="latin">{{ $search['suggestion']['name'] }}</span> ({{ $search['suggestion']['rank'] }})
                                    </a>
                                @endif
                            </x-empty-state>
                        @else
                            <p class="muted note">Найдено видов: {{ Number::format($search['total']) }}. Сравните научное название и систематику, чтобы не перепутать похожие виды.</p>

                            <ul class="taxon-list">
                                @foreach ($search['results'] as $taxon)
                                    <li @class(['taxon', 'is-selected' => $selected && $selected['acceptedKey'] === $taxon['acceptedKey']])>
                                        <div class="taxon__names">
                                            <span class="taxon__primary">{{ $taxon['russianName'] ?? $taxon['commonName'] ?? $taxon['canonicalName'] }}</span>
                                            <span class="taxon__latin latin">{{ $taxon['scientificName'] }}</span>
                                            @if ($taxon['russianName'] && $taxon['commonName'])
                                                <span class="taxon__other">{{ $taxon['commonName'] }}</span>
                                            @endif
                                        </div>
                                        <div class="taxon__meta">
                                            <span class="badge">{{ $taxon['rankLabel'] }}</span>
                                            @if ($taxon['isSynonym'])
                                                <span class="badge badge--amber" title="Импорт будет выполнен по принятому названию">синоним → <span class="latin">{{ $taxon['accepted'] }}</span></span>
                                            @endif
                                            @if ($taxon['extinct'])
                                                <span class="badge">вымерший</span>
                                            @endif
                                            @if ($taxon['classification'])
                                                <span class="taxon__classification">{{ implode(' › ', $taxon['classification']) }}</span>
                                            @endif
                                        </div>
                                        <div class="taxon__counts">
                                            <span title="Записей о присутствии вида в GBIF">
                                                GBIF: {{ $taxon['gbifOccurrences'] === null ? 'нет данных' : Number::format($taxon['gbifOccurrences']).' записей' }}
                                            </span>
                                            <span>
                                                в EcoScope:
                                                @if ($taxon['localId'])
                                                    <a href="{{ route('species.show', $taxon['localId']) }}">{{ Number::format($taxon['localObservations']) }}</a>
                                                @else
                                                    0
                                                @endif
                                            </span>
                                            <a href="https://www.gbif.org/species/{{ $taxon['acceptedKey'] }}" target="_blank" rel="noopener" class="muted">ключ {{ $taxon['acceptedKey'] }}</a>
                                        </div>
                                        <div class="taxon__action">
                                            @if ($taxon['gbifOccurrences'] === 0)
                                                <span class="muted note-inline">В GBIF нет наблюдений</span>
                                            @else
                                                <a href="{{ route('import.index', ['q' => $search['query'], 'page' => $search['page'] > 1 ? $search['page'] : null, 'taxon' => $taxon['acceptedKey']]) }}#import-form"
                                                   class="btn btn--small {{ $selected && $selected['acceptedKey'] === $taxon['acceptedKey'] ? 'btn--primary' : '' }}">Выбрать</a>
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>

                            @if ($search['pages'] > 1)
                                <nav class="pagination" aria-label="Страницы результатов поиска">
                                    @if ($search['page'] > 1)
                                        <a href="{{ route('import.index', ['q' => $search['query'], 'page' => $search['page'] - 1]) }}#search">‹ Назад</a>
                                    @endif
                                    <span class="is-current">Страница {{ $search['page'] }} из {{ min($search['pages'], 50) }}</span>
                                    @if ($search['page'] < min($search['pages'], 50))
                                        <a href="{{ route('import.index', ['q' => $search['query'], 'page' => $search['page'] + 1]) }}#search">Далее ›</a>
                                    @endif
                                </nav>
                            @endif
                        @endif
                    @endif
                </div>
            </section>

            {{-- Шаг 2. Параметры импорта для выбранного таксона --}}
            @if ($selectError)
                <div class="alert alert--error" role="alert"><x-icon name="alert" /> {{ $selectError }}</div>
            @endif

            @if ($selected)
                <section class="panel" id="import-form">
                    <div class="panel__head">
                        <div>
                            <h2 class="panel__title"><span class="step">2</span> Импорт наблюдений</h2>
                            <p class="panel__hint">Вид проверен через GBIF Species API. Наблюдения загрузятся через Occurrence API по ключу таксона.</p>
                        </div>
                    </div>
                    <div class="panel__body stack">
                        <div class="selected-taxon">
                            <div>
                                <span class="taxon__primary">{{ $selected['russianName'] ?? $selected['commonName'] ?? $selected['canonicalName'] }}</span>
                                <span class="taxon__latin latin">{{ $selected['scientificName'] }}</span>
                                <span class="taxon__classification">{{ implode(' › ', $selected['classification']) }}</span>
                            </div>
                            <div class="taxon__counts">
                                <span>GBIF: {{ $selected['gbifOccurrences'] === null ? 'нет данных' : Number::format($selected['gbifOccurrences']).' записей' }}</span>
                                <span>в EcoScope: {{ Number::format($selected['localObservations']) }}</span>
                                <span class="muted">ключ {{ $selected['acceptedKey'] }}</span>
                            </div>
                        </div>

                        @if ($selected['gbifOccurrences'] === 0)
                            <div class="alert alert--info"><x-icon name="info" /> Вид есть в таксономии GBIF, но записей о его наблюдениях в GBIF нет. Импортировать пока нечего.</div>
                        @else
                            <form method="post" action="{{ route('import.store') }}" class="form-grid" data-loading-text="Загружаем наблюдения из GBIF…">
                                @csrf
                                <input type="hidden" name="taxon_key" value="{{ $selected['acceptedKey'] }}">
                                @include('import.partials.options')
                                <div class="span-2">
                                    <button type="submit" class="btn btn--primary"><x-icon name="download" /> Импортировать наблюдения</button>
                                </div>
                            </form>
                        @endif
                    </div>
                </section>
            @endif

            {{-- Расширенный импорт: прежний способ по научному названию и/или стране --}}
            <details class="panel panel--details" @if ($errors->has('scientific_name')) open @endif>
                <summary class="panel__head">
                    <div>
                        <h2 class="panel__title">Расширенный импорт</h2>
                        <p class="panel__hint">По научному названию любой группы (род, семейство) и/или по стране — как в API GBIF</p>
                    </div>
                </summary>
                <div class="panel__body">
                    <form method="post" action="{{ route('import.store') }}" class="form-grid" data-loading-text="Загружаем данные из GBIF…">
                        @csrf
                        <label class="field span-2">
                            <span class="field__label">Научное название</span>
                            <input @class(['input', 'is-invalid' => $errors->has('scientific_name')]) type="text"
                                   name="scientific_name" value="{{ old('scientific_name') }}"
                                   placeholder="Например, Lynx lynx, Felis или Felidae" maxlength="120">
                            @error('scientific_name')
                                <span class="field__error">{{ $message }}</span>
                            @else
                                <span class="field__hint">GBIF сопоставит название со своей таксономией. Русские названия здесь не распознаются — используйте поиск выше.</span>
                            @enderror
                        </label>
                        @include('import.partials.options')
                        <div class="span-2">
                            <button type="submit" class="btn"><x-icon name="download" /> Запустить импорт</button>
                        </div>
                    </form>
                </div>
            </details>
        </div>

        <aside class="panel panel--soft">
            <div class="panel__head"><h2 class="panel__title">Как это работает</h2></div>
            <div class="panel__body prose help">
                <h3>Что такое GBIF</h3>
                <p>
                    <a href="https://www.gbif.org" target="_blank" rel="noopener">GBIF</a> — международная открытая сеть данных о биоразнообразии.
                    Музеи, научные проекты и сервисы вроде iNaturalist публикуют в ней записи о том, где и когда встречен организм.
                </p>

                <h3>Что считается видом</h3>
                <p>
                    Поиск идёт по основной таксономии GBIF и показывает таксоны ранга «вид». Синоним — другое научное название того же вида:
                    импорт выполняется по принятому названию. Похожие виды различайте по научному названию и систематике.
                </p>

                <h3>Что импортируется</h3>
                <ul>
                    <li>Записи о присутствии вида (occurrence) вместе с подвидами: дата, место, координаты, источник и лицензия.</li>
                    <li>Повторно запись не сохраняется — дубли определяются по идентификатору GBIF.</li>
                    <li>Записи без идентификатора или названия таксона пропускаются как неполные.</li>
                    <li>Для вида загружаются русское название (Wikidata и GBIF) и фото из записей GBIF с открытой лицензией.</li>
                </ul>

                <h3>Почему наблюдений может не быть</h3>
                <p>
                    Вид может существовать в таксономии, но никто не опубликовал его наблюдений: редкие, малоизученные, вымершие виды,
                    а также виды из труднодоступных мест. Отсутствие записей — это отсутствие данных, а не доказательство того, что вида нет.
                </p>

                <h3>Ограничения</h3>
                <p>GBIF запрашивается только по нажатию кнопок. Результаты поиска кэшируются на час; не больше 30 поисков и 10 импортов в минуту.</p>
            </div>
        </aside>
    </div>

    <section class="panel">
        <div class="panel__head"><h2 class="panel__title">История импортов</h2></div>

        @if ($batches->isEmpty())
            <x-empty-state icon="clock" title="Импортов ещё не было"
                           text="После первого запуска здесь появится запись со статусом и числом обработанных записей." />
        @else
            @include('import.partials.history-table', ['batches' => $batches])
            @if ($batches->hasPages())
                <div class="table-footer">
                    <span>Запусков: {{ $batches->total() }}</span>
                    {{ $batches->links() }}
                </div>
            @endif
        @endif
    </section>
@endsection
