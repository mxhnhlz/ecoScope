<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Проверка фильтров наблюдений. Используется каталогом, экспортом,
 * картой и аналитикой — правила описаны один раз.
 */
class ObservationFilterRequest extends FormRequest
{
    public const SORT_OPTIONS = ['date', 'species', 'country', 'added'];

    private const FILTER_KEYS = ['q', 'species_id', 'country', 'region', 'basis', 'date_from', 'date_to', 'year_from', 'year_to', 'has_coordinates', 'favorites'];

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'species_id' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'country' => ['nullable', 'string', 'size:2', 'alpha:ascii'],
            'region' => ['nullable', 'string', 'max:255'],
            'basis' => ['nullable', 'string', 'max:40'],
            'year_from' => ['nullable', 'integer', 'min:1500', 'max:2100'],
            'year_to' => ['nullable', 'integer', 'min:1500', 'max:2100', ...($this->filled('year_from') ? ['gte:year_from'] : [])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            // Сравнивать даты имеет смысл, только если начальная дата задана.
            'date_to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('date_from') ? ['after_or_equal:date_from'] : [])],
            'has_coordinates' => ['nullable', 'boolean'],
            'favorites' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'in:'.implode(',', self::SORT_OPTIONS)],
            'direction' => ['nullable', 'in:asc,desc'],
        ];
    }

    public function messages(): array
    {
        return [
            'q.max' => 'Поисковый запрос не должен быть длиннее 100 символов.',
            'country.size' => 'Код страны должен состоять из двух букв.',
            'country.alpha' => 'Код страны должен состоять из двух латинских букв.',
            'date_from.date_format' => 'Начальная дата указана неверно.',
            'date_to.date_format' => 'Конечная дата указана неверно.',
            'date_to.after_or_equal' => 'Конечная дата не может быть раньше начальной.',
            'year_from.integer' => 'Начальный год должен быть числом.',
            'year_from.min' => 'Начальный год не может быть раньше 1500.',
            'year_from.max' => 'Начальный год указан неверно.',
            'year_to.integer' => 'Конечный год должен быть числом.',
            'year_to.min' => 'Конечный год не может быть раньше 1500.',
            'year_to.max' => 'Конечный год указан неверно.',
            'year_to.gte' => 'Конечный год не может быть раньше начального.',
            'region.max' => 'Название региона слишком длинное.',
            'sort.in' => 'Неизвестный способ сортировки.',
            'direction.in' => 'Неизвестное направление сортировки.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('country'))) {
            $this->merge(['country' => strtoupper($this->input('country'))]);
        }
    }

    /**
     * Только заполненные фильтры — в том виде, в каком их ждёт Observation::filter().
     */
    public function filters(): array
    {
        $filters = array_intersect_key($this->validated(), array_flip(self::FILTER_KEYS));

        foreach (['has_coordinates', 'favorites'] as $flag) {
            if (isset($filters[$flag])) {
                $filters[$flag] = filter_var($filters[$flag], FILTER_VALIDATE_BOOLEAN);
            }
        }

        foreach (['species_id', 'year_from', 'year_to'] as $number) {
            if (isset($filters[$number])) {
                $filters[$number] = (int) $filters[$number];
            }
        }

        return array_filter($filters, fn ($value) => $value !== null && $value !== '' && $value !== false);
    }

    public function sort(): string
    {
        return $this->validated('sort') ?? 'date';
    }

    public function direction(): string
    {
        return $this->validated('direction') ?? 'desc';
    }
}
