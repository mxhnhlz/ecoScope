@extends('layouts.app')

@section('title', 'Страница не найдена')

@section('content')
    <div class="panel">
        <x-empty-state icon="search" title="Такой страницы нет"
                       text="Возможно, запись была удалена или адрес введён с ошибкой.">
            <a href="{{ route('dashboard') }}" class="btn btn--primary">На главную</a>
        </x-empty-state>
    </div>
@endsection
