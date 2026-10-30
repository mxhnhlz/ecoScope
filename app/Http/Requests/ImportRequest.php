<?php

namespace App\Http\Requests;

use App\Support\Countries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Проверка параметров формы импорта из GBIF.
 *
 * Основной способ — ключ таксона, выбранного в поиске (taxon_key).
 * Расширенный способ — научное название и/или страна, как в API GBIF.
 */
class ImportRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'taxon_key' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            // Нужно указать вид, научное название или страну, иначе запрос охватит весь GBIF.
            'scientific_name' => ['nullable', 'required_without_all:country,taxon_key', 'string', 'min:3', 'max:120', 'regex:/^[\pL][\pL\s.\-×]*$/u'],
            'country' => ['nullable', 'required_without_all:scientific_name,taxon_key', 'string', Rule::in(Countries::codes())],
            'date_from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1700-01-01', 'before_or_equal:today'],
            // Сравнивать даты имеет смысл, только если начальная дата задана.
            'date_to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', ...($this->filled('date_from') ? ['after_or_equal:date_from'] : [])],
            'limit' => ['required', 'integer', 'min:1', 'max:'.config('ecoscope.gbif.max_records')],
            'only_with_coordinates' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'taxon_key.integer' => 'Ключ таксона GBIF должен быть числом.',
            'taxon_key.min' => 'Ключ таксона GBIF указан неверно.',
            'taxon_key.max' => 'Ключ таксона GBIF указан неверно.',
            'scientific_name.required_without_all' => 'Выберите вид в поиске, укажите научное название или выберите страну.',
            'scientific_name.min' => 'Научное название должно содержать не менее 3 символов.',
            'scientific_name.max' => 'Научное название не должно быть длиннее 120 символов.',
            'scientific_name.regex' => 'Научное название может содержать только буквы, пробелы, точки и дефисы.',
            'country.required_without_all' => 'Выберите страну, вид или укажите научное название.',
            'country.in' => 'Выберите страну из списка.',
            'date_from.date_format' => 'Начальная дата указана неверно.',
            'date_from.after_or_equal' => 'Начальная дата не может быть раньше 1700 года.',
            'date_from.before_or_equal' => 'Начальная дата не может быть в будущем.',
            'date_to.date_format' => 'Конечная дата указана неверно.',
            'date_to.after_or_equal' => 'Конечная дата не может быть раньше начальной.',
            'date_to.before_or_equal' => 'Конечная дата не может быть в будущем.',
            'limit.required' => 'Укажите, сколько записей загрузить.',
            'limit.integer' => 'Количество записей должно быть целым числом.',
            'limit.min' => 'Нужно загрузить хотя бы одну запись.',
            'limit.max' => 'За один импорт можно загрузить не более :max записей.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'country' => is_string($this->input('country')) ? strtoupper(trim($this->input('country'))) : $this->input('country'),
            'scientific_name' => is_string($this->input('scientific_name'))
                ? preg_replace('/\s+/u', ' ', trim($this->input('scientific_name')))
                : $this->input('scientific_name'),
        ]);
    }

    /**
     * Параметры импорта без пустых значений — в таком виде они сохраняются в истории.
     */
    public function parameters(): array
    {
        $parameters = $this->validated();
        $parameters['limit'] = (int) $parameters['limit'];
        $parameters['only_with_coordinates'] = $this->boolean('only_with_coordinates');

        if (! empty($parameters['taxon_key'])) {
            // Выбран конкретный вид: научное название из расширенной формы не нужно.
            $parameters['taxon_key'] = (int) $parameters['taxon_key'];
            unset($parameters['scientific_name']);
        }

        return array_filter($parameters, fn ($value) => $value !== null && $value !== '' && $value !== false);
    }
}
