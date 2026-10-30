@props(['id', 'tall' => false])

{{-- Холст для графика Chart.js и заглушка на случай отсутствия данных --}}
<div @class(['chart-box', 'chart-box--tall' => $tall])>
    <canvas id="chart-{{ $id }}" role="img" aria-label="{{ $slot }}"></canvas>
    <p class="chart-box__empty">Для этого графика пока нет данных</p>
</div>
