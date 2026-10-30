<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — EcoScope</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    @php
        // Пункты меню: имя маршрута, подпись, значок и шаблон для подсветки активного раздела
        $navigation = [
            'Обзор' => [
                ['dashboard', 'Панель', 'grid', 'dashboard'],
                ['analytics.index', 'Аналитика', 'chart', 'analytics.*'],
                ['map.index', 'Карта', 'map', 'map.*'],
            ],
            'Данные' => [
                ['observations.index', 'Наблюдения', 'list', 'observations.*'],
                ['species.index', 'Виды', 'leaf', 'species.*'],
                ['favorites.index', 'Избранное', 'star', 'favorites.*'],
                ['import.index', 'Импорт из GBIF', 'download', 'import.*'],
            ],
            'Справка' => [
                ['about', 'О проекте', 'info', 'about'],
            ],
        ];
    @endphp

    <aside class="sidebar" id="sidebar">
        <a href="{{ route('dashboard') }}" class="brand">
            <span class="brand__mark"><x-icon name="leaf" /></span>
            <span>
                <span class="brand__name">EcoScope</span>
                <span class="brand__tagline">Анализ биоразнообразия</span>
            </span>
        </a>

        <nav class="nav" aria-label="Основное меню">
            @foreach ($navigation as $group => $links)
                <div class="nav__label">{{ $group }}</div>
                @foreach ($links as [$route, $label, $icon, $pattern])
                    <a href="{{ route($route) }}" @class(['nav__link', 'is-active' => request()->routeIs($pattern)])
                       @if (request()->routeIs($pattern)) aria-current="page" @endif>
                        <x-icon :name="$icon" />
                        {{ $label }}
                    </a>
                @endforeach
            @endforeach
        </nav>

        <div class="sidebar__footer">
            Источник данных —
            <a href="https://www.gbif.org" target="_blank" rel="noopener">GBIF.org</a>.
            Показаны записи о наблюдениях, а не численность популяций.
        </div>
    </aside>

    <div class="sidebar-backdrop" data-sidebar-backdrop></div>

    <div class="main">
        <header class="topbar">
            <button type="button" class="btn btn--icon menu-button" data-menu-button
                    aria-label="Открыть меню" aria-controls="sidebar" aria-expanded="false">
                <x-icon name="menu" />
            </button>

            <div class="topbar__titles">
                <h1>@yield('title')</h1>
                @hasSection('subtitle')
                    <p class="topbar__subtitle">@yield('subtitle')</p>
                @endif
            </div>

            <div class="topbar__actions">@yield('actions')</div>
        </header>

        @if (session('success') || session('error') || $errors->any())
            <div class="alerts">
                @if (session('success'))
                    <div class="alert alert--success" role="status" data-auto-dismiss>
                        <x-icon name="check" /> {{ session('success') }}
                    </div>
                @endif

                @if (session('error'))
                    <div class="alert alert--error" role="alert">
                        <x-icon name="alert" /> {{ session('error') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="alert alert--error" role="alert">
                        <x-icon name="alert" />
                        <ul>
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        @endif

        <main class="content">
            @yield('content')
        </main>

        <footer class="page-footer">
            EcoScope — учебный проект. Данные о наблюдениях предоставлены сетью
            <a href="https://www.gbif.org" target="_blank" rel="noopener">GBIF</a>
            и её издателями данных на условиях лицензий CC0, CC BY и CC BY-NC;
            лицензия и источник указаны в каждой записи.
        </footer>
    </div>
</body>
</html>
