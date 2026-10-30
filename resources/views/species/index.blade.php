@extends('layouts.app')

@section('title', 'Виды')
@section('subtitle', 'Виды и другие таксоны, наблюдения которых сохранены в базе EcoScope')

@section('actions')
    <a href="{{ route('import.index') }}" class="btn btn--primary"><x-icon name="plus" /> Найти новый вид в GBIF</a>
@endsection

@section('content')
    <section class="panel">
        <div class="panel__body">
            <form method="get" action="{{ route('species.index') }}" class="filters">
                <label class="field">
                    <span class="field__label">Название</span>
                    <input class="input" type="search" name="q" value="{{ $filters['q'] ?? '' }}"
                           placeholder="Русское, научное или синоним" maxlength="100">
                </label>

                <label class="field">
                    <span class="field__label">Класс</span>
                    <select class="input" name="class">
                        <option value="">Все классы</option>
                        @foreach ($classes as $class)
                            <option value="{{ $class }}" @selected(($filters['class'] ?? '') === $class)>{{ $class }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="field">
                    <span class="field__label">Сортировка</span>
                    <select class="input" name="sort">
                        <option value="observations" @selected($sort === 'observations')>По числу наблюдений</option>
                        <option value="name" @selected($sort === 'name')>По названию</option>
                    </select>
                </label>

                <label class="checkbox">
                    <input type="checkbox" name="photo" value="1" @checked($filters['photo'] ?? false)>
                    Только с фото
                </label>

                <label class="checkbox">
                    <input type="checkbox" name="favorites" value="1" @checked($filters['favorites'] ?? false)>
                    Только избранные
                </label>

                <div class="filters__actions">
                    <button type="submit" class="btn btn--primary"><x-icon name="search" /> Применить</button>
                    @if (request()->hasAny(['q', 'class', 'favorites', 'photo']))
                        <a href="{{ route('species.index') }}" class="btn btn--ghost">Сбросить фильтры</a>
                    @endif
                </div>
            </form>
        </div>
    </section>

    @if ($species->isEmpty())
        <section class="panel">
            @if (request()->hasAny(['q', 'class', 'favorites', 'photo']))
                <x-empty-state icon="search" title="В базе таких видов нет"
                               text="Попробуйте изменить условия поиска. Если нужного вида ещё нет в EcoScope, найдите его в GBIF и импортируйте наблюдения.">
                    <a href="{{ route('species.index') }}" class="btn">Сбросить фильтры</a>
                    @if (! empty($filters['q']) && mb_strlen($filters['q']) >= 2)
                        <a href="{{ route('import.index', ['q' => $filters['q']]) }}" class="btn btn--primary">Искать «{{ $filters['q'] }}» в GBIF</a>
                    @endif
                </x-empty-state>
            @else
                <x-empty-state icon="leaf" title="Видов пока нет"
                               text="Каталог видов заполняется при импорте наблюдений из GBIF. Найдите вид по названию и загрузите его наблюдения.">
                    <a href="{{ route('import.index') }}" class="btn btn--primary">Найти вид в GBIF</a>
                </x-empty-state>
            @endif
        </section>
    @else
        <div class="species-grid">
            @foreach ($species as $item)
                <x-species-card :species="$item" />
            @endforeach
        </div>

        <div class="table-footer table-footer--plain">
            <span>Показано {{ $species->firstItem() }}–{{ $species->lastItem() }} из {{ Number::format($species->total()) }}</span>
            {{ $species->links() }}
        </div>

        <p class="muted note">
            Фотографии взяты из записей GBIF о наблюдениях этого же вида и показываются с указанием автора и лицензии.
            Если подходящего снимка с открытой лицензией нет, вместо фото выводится заглушка.
        </p>
    @endif
@endsection
