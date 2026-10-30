<?php

namespace App\Http\Requests;

/**
 * Параметры страниц аналитики: общие фильтры наблюдений плюс
 * выбранные для сравнения виды, территории и периоды.
 */
class AnalysisRequest extends ObservationFilterRequest
{
    private const EXTRA_KEYS = ['species', 'territories', 'period_a_from', 'period_a_to', 'period_b_from', 'period_b_to'];

    public function rules(): array
    {
        return parent::rules() + [
            'species' => ['nullable', 'array', 'max:'.config('ecoscope.compare_limit')],
            'species.*' => ['integer', 'min:1', 'max:2147483647', 'distinct'],
            'territories' => ['nullable', 'array', 'max:5'],
            'territories.*' => ['string', 'size:2', 'alpha:ascii', 'distinct'],
            'period_a_from' => ['nullable', 'integer', 'min:1500', 'max:2100'],
            'period_a_to' => ['nullable', 'integer', 'min:1500', 'max:2100'],
            'period_b_from' => ['nullable', 'integer', 'min:1500', 'max:2100'],
            'period_b_to' => ['nullable', 'integer', 'min:1500', 'max:2100'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'species.max' => 'Одновременно можно сравнить не более :max видов.',
            'species.*.integer' => 'Вид выбран неверно.',
            'species.*.distinct' => 'Один и тот же вид выбран дважды.',
            'territories.max' => 'Одновременно можно сравнить не более :max стран.',
            'territories.*.size' => 'Код страны должен состоять из двух букв.',
            'territories.*.distinct' => 'Одна и та же страна выбрана дважды.',
            'period_a_from.*' => 'Начало первого периода указано неверно.',
            'period_a_to.*' => 'Конец первого периода указан неверно.',
            'period_b_from.*' => 'Начало второго периода указано неверно.',
            'period_b_to.*' => 'Конец второго периода указан неверно.',
        ];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // Пустые элементы списка (незаполненные поля формы) не считаются выбором.
        foreach (['species', 'territories'] as $list) {
            if (is_array($this->input($list))) {
                $values = array_values(array_filter($this->input($list), fn ($value) => $value !== null && $value !== ''));
                $this->merge([$list => $list === 'territories' ? array_map(fn ($code) => is_string($code) ? strtoupper($code) : $code, $values) : $values]);
            }
        }
    }

    /**
     * @return int[]
     */
    public function speciesIds(): array
    {
        return array_map('intval', $this->validated('species') ?? []);
    }

    /**
     * @return string[]
     */
    public function territories(): array
    {
        return $this->validated('territories') ?? [];
    }

    public function periods(): array
    {
        return array_map('intval', array_filter(
            array_intersect_key($this->validated(), array_flip(['period_a_from', 'period_a_to', 'period_b_from', 'period_b_to'])),
            fn ($value) => $value !== null && $value !== '',
        ));
    }

    /**
     * Все параметры анализа — по ним анализ можно воспроизвести (сохранение, экспорт).
     */
    public function parameters(): array
    {
        $extra = array_filter(
            array_intersect_key($this->validated(), array_flip(self::EXTRA_KEYS)),
            fn ($value) => $value !== null && $value !== '' && $value !== [],
        );

        return $this->filters() + $extra;
    }
}
