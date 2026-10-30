<?php

namespace App\Http\Requests;

use App\Models\SavedAnalysis;
use Illuminate\Validation\Rule;

/**
 * Сохранение анализа: те же параметры, что у страниц аналитики, плюс название и вид анализа.
 */
class SaveAnalysisRequest extends AnalysisRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'type' => ['nullable', Rule::in(array_keys(SavedAnalysis::TYPES))],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'name.required' => 'Введите название отчёта.',
            'name.min' => 'Название отчёта должно содержать не менее 2 символов.',
            'name.max' => 'Название отчёта не должно быть длиннее 100 символов.',
            'type.in' => 'Неизвестный вид анализа.',
        ];
    }

    public function type(): string
    {
        return $this->validated('type') ?? 'overview';
    }
}
