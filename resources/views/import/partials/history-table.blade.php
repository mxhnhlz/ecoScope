{{-- Таблица истории импортов. Параметр: $batches --}}
<div class="table-wrap">
    <table class="table">
        <thead>
            <tr>
                <th>Дата</th>
                <th>Параметры запроса</th>
                <th>Статус</th>
                <th class="numeric">Найдено в GBIF</th>
                <th class="numeric">Получено</th>
                <th class="numeric">Добавлено</th>
                <th class="numeric">Пропущено</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($batches as $batch)
                <tr>
                    <td class="nowrap">{{ $batch->created_at->format('d.m.Y H:i') }}</td>
                    <td>
                        <div class="chips">
                            @isset($batch->parameters['taxon_name'])
                                <span class="badge badge--teal" title="Вид выбран в поиске, ключ GBIF {{ $batch->parameters['taxon_key'] }}">
                                    {{ isset($batch->parameters['taxon_name_ru']) ? $batch->parameters['taxon_name_ru'].' · ' : '' }}<span class="latin">{{ $batch->parameters['taxon_name'] }}</span>
                                </span>
                            @elseif (isset($batch->parameters['taxon_key']))
                                <span class="badge">таксон {{ $batch->parameters['taxon_key'] }}</span>
                            @endisset
                            @isset($batch->parameters['scientific_name'])
                                <span class="badge latin">{{ $batch->parameters['scientific_name'] }}</span>
                            @endisset
                            @isset($batch->parameters['country'])
                                <span class="badge">{{ \App\Support\Countries::name($batch->parameters['country']) }}</span>
                            @endisset
                            @if (isset($batch->parameters['date_from']) || isset($batch->parameters['date_to']))
                                <span class="badge">{{ $batch->parameters['date_from'] ?? '…' }} — {{ $batch->parameters['date_to'] ?? '…' }}</span>
                            @endif
                            @if ($batch->parameters['only_with_coordinates'] ?? false)
                                <span class="badge">с координатами</span>
                            @endif
                            <span class="badge">до {{ $batch->parameters['limit'] ?? '?' }} записей</span>
                        </div>
                        @if ($batch->error_message)
                            <span class="table__secondary" style="color: var(--danger)">{{ $batch->error_message }}</span>
                        @endif
                    </td>
                    <td>
                        <span @class([
                            'badge',
                            'badge--success' => $batch->status === \App\Models\ImportBatch::STATUS_COMPLETED,
                            'badge--danger' => $batch->status === \App\Models\ImportBatch::STATUS_FAILED,
                            'badge--amber' => $batch->status === \App\Models\ImportBatch::STATUS_RUNNING,
                        ])>{{ $batch->status_label }}</span>
                    </td>
                    <td class="numeric">{{ Number::format($batch->total_found) }}</td>
                    <td class="numeric">{{ Number::format($batch->fetched_count) }}</td>
                    <td class="numeric"><strong>{{ Number::format($batch->added_count) }}</strong></td>
                    <td class="numeric" title="Уже были в базе: {{ $batch->duplicate_count }}, без обязательных полей: {{ $batch->invalid_count }}">
                        {{ Number::format($batch->skipped_count) }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
