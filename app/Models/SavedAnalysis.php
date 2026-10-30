<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SavedAnalysis extends Model
{
    /** Виды анализа и маршруты страниц, на которых они строятся. */
    public const TYPES = [
        'overview' => ['Обзор', 'analytics.index'],
        'compare' => ['Сравнение видов', 'analytics.compare'],
        'trends' => ['Динамика и сезонность', 'analytics.trends'],
        'geography' => ['География', 'analytics.geography'],
        'quality' => ['Качество данных', 'analytics.quality'],
    ];

    protected $guarded = [];

    protected $attributes = [
        'type' => 'overview',
    ];

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type][0] ?? $this->type;
    }

    /**
     * Адрес страницы, на которой анализ воспроизводится с сохранёнными параметрами.
     */
    public function getUrlAttribute(): string
    {
        return route(self::TYPES[$this->type][1] ?? 'analytics.index', $this->filters ?? []);
    }

    protected function casts(): array
    {
        return [
            'filters' => 'array',
        ];
    }
}
