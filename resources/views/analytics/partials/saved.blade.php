{{--
    Сохранение текущего анализа и список сохранённых.
    Параметры: $type — вид анализа, $parameters — все параметры, по которым анализ воспроизводится,
    $savedAnalyses — сохранённые анализы, $dynamic — обновляет ли сценарий скрытые поля (страница «Обзор»).
--}}
<section class="panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title">Сохранённые анализы</h2>
            <p class="panel__hint">Сохраняются вид анализа и все его параметры — при открытии результат пересчитывается по актуальным данным</p>
        </div>
    </div>
    <div class="panel__body stack">
        <form method="post" action="{{ route('analytics.save') }}" class="inline-form">
            @csrf
            <input type="hidden" name="type" value="{{ $type }}">

            <div id="save-filters" hidden>
                @foreach ($parameters as $key => $value)
                    @if (is_array($value))
                        @foreach ($value as $item)
                            <input type="hidden" name="{{ $key }}[]" value="{{ $item }}">
                        @endforeach
                    @else
                        <input type="hidden" name="{{ $key }}" value="{{ $value === true ? 1 : $value }}">
                    @endif
                @endforeach
            </div>

            <label class="field">
                <span class="field__label">Название анализа</span>
                <input class="input" type="text" name="name" value="{{ old('name') }}"
                       placeholder="Например, Рысь и бобр: 2015–2024" minlength="2" maxlength="100" required>
            </label>
            <button type="submit" class="btn"><x-icon name="bookmark" /> Сохранить анализ</button>
        </form>

        @if ($savedAnalyses->isEmpty())
            <p class="muted">Сохранённых анализов пока нет.</p>
        @else
            <ul class="saved-list">
                @foreach ($savedAnalyses as $saved)
                    <li>
                        <div>
                            <a href="{{ $saved->url }}" class="table__primary">{{ $saved->name }}</a>
                            <span class="table__secondary">
                                <span class="badge">{{ $saved->type_label }}</span>
                                {{ $saved->created_at->format('d.m.Y') }} ·
                                {{ $saved->description ? implode('; ', $saved->description) : 'без фильтров' }}
                            </span>
                        </div>
                        <form method="post" action="{{ route('analytics.destroy', $saved) }}"
                              data-confirm="Удалить сохранённый анализ «{{ $saved->name }}»?">
                            @csrf
                            @method('delete')
                            <button type="submit" class="btn btn--small btn--icon btn--danger" aria-label="Удалить анализ" title="Удалить анализ">
                                <x-icon name="trash" />
                            </button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
