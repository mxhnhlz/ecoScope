@extends('layouts.app')

@section('title', 'О проекте')
@section('subtitle', 'Назначение приложения, источник данных и использованные технологии')

@section('content')
    <section class="panel">
        <div class="panel__head"><h2 class="panel__title">Что такое EcoScope</h2></div>
        <div class="panel__body prose">
            <p>
                EcoScope — учебное веб-приложение для анализа наблюдений за биоразнообразием. Оно загружает записи
                о зарегистрированных встречах животных, растений и других организмов из открытого API GBIF,
                сохраняет их в собственной базе данных и позволяет просматривать, фильтровать и сравнивать их
                с помощью статистики, графиков и карты.
            </p>
            <div class="alert alert--info">
                <x-icon name="info" />
                <span>
                    Приложение анализирует <strong>записи о наблюдениях</strong>, а не реальную численность популяций.
                    Большое число записей может означать, что вид легко заметить или что в регионе много наблюдателей.
                </span>
            </div>
        </div>
    </section>

    <div class="grid grid--2">
        <section class="panel">
            <div class="panel__head"><h2 class="panel__title">Источник данных и лицензии</h2></div>
            <div class="panel__body prose">
                <p>
                    Данные получены из <a href="https://www.gbif.org" target="_blank" rel="noopener">GBIF — Global Biodiversity Information Facility</a>
                    через открытый <a href="https://techdocs.gbif.org/en/openapi/" target="_blank" rel="noopener">API</a>
                    (метод <code>occurrence/search</code>). GBIF объединяет наборы данных множества организаций-издателей.
                </p>
                <ul>
                    <li>Каждый набор данных опубликован под одной из лицензий: CC0 1.0, CC BY 4.0 или CC BY-NC 4.0.</li>
                    <li>Для каждой записи EcoScope хранит идентификатор GBIF, набор данных, правообладателя, лицензию и ссылку на исходную запись — они показаны на странице наблюдения и попадают в экспорт CSV.</li>
                    <li>Записи с лицензией CC BY-NC нельзя использовать в коммерческих целях.</li>
                    <li>Фотографии видов взяты из записей GBIF о наблюдениях (в основном iNaturalist) с лицензиями CC0, CC BY или CC BY-NC; автор и лицензия указаны под фото.</li>
                    <li>Русские названия — из Wikidata (CC0, элемент связан с GBIF по ключу таксона) и из GBIF.</li>
                    <li>При использовании данных в работе следует ссылаться на GBIF и на исходные наборы данных.</li>
                </ul>
                <p>Пример ссылки: GBIF.org ({{ now()->year }}), GBIF Occurrence Search, https://www.gbif.org — данные получены через API.</p>
            </div>
        </section>

        <section class="panel">
            <div class="panel__head"><h2 class="panel__title">Технологии</h2></div>
            <div class="panel__body">
                <dl class="details">
                    <dt>Серверная часть</dt><dd>PHP {{ PHP_MAJOR_VERSION }}.{{ PHP_MINOR_VERSION }}, Laravel {{ app()->version() }}</dd>
                    <dt>База данных</dt><dd>PostgreSQL</dd>
                    <dt>Интерфейс</dt><dd>Blade, HTML, CSS, JavaScript без фреймворков</dd>
                    <dt>Графики</dt><dd>Chart.js</dd>
                    <dt>Карта</dt><dd>Leaflet и плитки OpenStreetMap</dd>
                    <dt>Сборка</dt><dd>Vite</dd>
                    <dt>Тесты</dt><dd>PHPUnit (встроенные средства Laravel)</dd>
                </dl>
            </div>
        </section>
    </div>

    <section class="panel">
        <div class="panel__head"><h2 class="panel__title">Разделы приложения</h2></div>
        <div class="panel__body prose">
            <ul>
                <li><a href="{{ route('dashboard') }}">Панель</a> — ключевые показатели, графики и качество данных.</li>
                <li><a href="{{ route('analytics.index') }}">Аналитика</a> — обзор, сравнение видов, динамика и сезонность, география, качество данных; сохранение и экспорт анализа.</li>
                <li><a href="{{ route('map.index') }}">Карта</a> — наблюдения с координатами.</li>
                <li><a href="{{ route('observations.index') }}">Наблюдения</a> — каталог с поиском, сортировкой и экспортом в CSV.</li>
                <li><a href="{{ route('species.index') }}">Виды</a> — карточки видов с фото, русскими и научными названиями.</li>
                <li><a href="{{ route('import.index') }}">Импорт из GBIF</a> — поиск вида в таксономии GBIF, загрузка его наблюдений и история импортов.</li>
            </ul>
            <p>Карта построена на данных © участников <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>.</p>
        </div>
    </section>
@endsection
