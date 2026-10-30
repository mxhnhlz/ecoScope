{{-- Строка «на каких данных построен анализ»: параметры выборки и общее предупреждение. Параметры: $parameters, $total --}}
@php($lines = \App\Support\FilterDescription::lines($parameters))
<div class="scope">
    <x-icon name="info" />
    <div>
        <strong>Выборка: {{ Number::format($total) }} {{ \App\Support\Plural::ru($total, ['запись', 'записи', 'записей']) }}</strong>
        из базы EcoScope{{ $lines ? ' · '.implode(' · ', $lines) : ' · без фильтров' }}.
        <span class="muted">Показатели описывают зарегистрированные наблюдения: их число зависит от активности наблюдателей и объёма импорта, а не только от численности вида.</span>
    </div>
</div>
