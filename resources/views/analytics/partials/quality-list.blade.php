{{-- Полосы полноты данных. Параметры: $indicators (label, hint, count, percent), необязательный $inverse — для показателей, где меньше значит лучше --}}
<ul class="quality">
    @foreach ($indicators as $indicator)
        <li>
            <div class="quality__row">
                <span>
                    {{ $indicator['label'] }}
                    @if (! empty($indicator['hint']))
                        <x-hint :text="$indicator['hint']" />
                    @endif
                </span>
                <span class="quality__percent" title="{{ Number::format($indicator['count']) }} записей">
                    {{ Number::format($indicator['percent'], 1) }} %
                    <small>{{ Number::format($indicator['count']) }}</small>
                </span>
            </div>
            <div class="quality__bar">
                <div @class(['quality__fill', 'is-low' => ($inverse ?? false) ? $indicator['percent'] > 20 : $indicator['percent'] < 50, 'is-neutral' => $inverse ?? false])
                     style="width: {{ min(100, max(0, $indicator['percent'])) }}%"></div>
            </div>
        </li>
    @endforeach
</ul>
