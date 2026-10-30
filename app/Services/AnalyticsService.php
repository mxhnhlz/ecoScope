<?php

namespace App\Services;

use App\Models\ImportBatch;
use App\Models\Observation;
use App\Support\Countries;
use Illuminate\Database\Query\Builder;

/**
 * Статистика по сохранённым наблюдениям.
 *
 * Все показатели считает сама база данных (COUNT и GROUP BY),
 * поэтому в память PHP попадают только готовые итоговые строки.
 */
class AnalyticsService
{
    private const MONTHS = ['Янв', 'Фев', 'Мар', 'Апр', 'Май', 'Июн', 'Июл', 'Авг', 'Сен', 'Окт', 'Ноя', 'Дек'];

    /**
     * Полный набор данных для дашборда и страницы аналитики.
     */
    public function report(array $filters = []): array
    {
        return [
            'summary' => $this->summary($filters),
            'byYear' => $this->observationsByYear($filters),
            'byMonth' => $this->observationsByMonth($filters),
            'topSpecies' => $this->topSpecies($filters),
            'countries' => $this->byCountry($filters),
            'classes' => $this->byTaxonClass($filters),
            'quality' => $this->dataQuality($filters),
        ];
    }

    public function summary(array $filters = []): array
    {
        $row = $this->query($filters)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(DISTINCT observations.species_id) AS species')
            ->selectRaw('COUNT(DISTINCT observations.country_code) AS countries')
            ->first();

        return [
            'total' => (int) $row->total,
            'species' => (int) $row->species,
            'countries' => (int) $row->countries,
        ];
    }

    public function lastImport(): ?ImportBatch
    {
        return ImportBatch::where('status', ImportBatch::STATUS_COMPLETED)->latest('finished_at')->first();
    }

    /**
     * Количество наблюдений по годам (только годы, за которые есть записи).
     */
    public function observationsByYear(array $filters = []): array
    {
        $rows = $this->query($filters)
            ->whereNotNull('observations.year')
            ->groupBy('observations.year')
            ->orderBy('observations.year')
            ->selectRaw('observations.year AS year, COUNT(*) AS total')
            ->get();

        return [
            'labels' => $rows->pluck('year')->map(fn ($year) => (string) $year)->all(),
            'values' => $rows->pluck('total')->map(fn ($total) => (int) $total)->all(),
        ];
    }

    /**
     * Сезонность: сколько наблюдений приходится на каждый месяц года.
     */
    public function observationsByMonth(array $filters = []): array
    {
        $totals = $this->query($filters)
            ->whereNotNull('observations.month')
            ->groupBy('observations.month')
            ->selectRaw('observations.month AS month, COUNT(*) AS total')
            ->pluck('total', 'month');

        $values = [];

        for ($month = 1; $month <= 12; $month++) {
            $values[] = (int) ($totals[$month] ?? 0);
        }

        return ['labels' => self::MONTHS, 'values' => $values];
    }

    public function topSpecies(array $filters = [], int $limit = 10): array
    {
        return $this->query($filters)
            ->join('species', 'species.id', '=', 'observations.species_id')
            ->groupBy('species.id', 'species.scientific_name', 'species.vernacular_name_ru', 'species.vernacular_name')
            ->orderByDesc('total')
            ->orderBy('species.scientific_name')
            ->limit($limit)
            ->selectRaw('species.id, species.scientific_name, species.vernacular_name_ru, species.vernacular_name, COUNT(*) AS total')
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                // Главное название — русское, иначе распространённое, иначе научное.
                'name' => $row->vernacular_name_ru ?: ($row->vernacular_name ?: $row->scientific_name),
                'scientificName' => $row->scientific_name,
                'commonName' => $row->vernacular_name_ru ?: $row->vernacular_name,
                'total' => (int) $row->total,
            ])
            ->all();
    }

    /**
     * Сравнение стран: число наблюдений, число видов и доля записей с координатами.
     */
    public function byCountry(array $filters = [], int $limit = 10): array
    {
        return $this->query($filters)
            ->whereNotNull('observations.country_code')
            ->groupBy('observations.country_code')
            ->orderByDesc('total')
            ->orderBy('observations.country_code')
            ->limit($limit)
            ->selectRaw('observations.country_code AS code, COUNT(*) AS total')
            ->selectRaw('COUNT(DISTINCT observations.species_id) AS species')
            ->selectRaw('COUNT(observations.latitude) AS with_coordinates')
            ->get()
            ->map(fn ($row) => [
                'code' => $row->code,
                'name' => Countries::name($row->code),
                'total' => (int) $row->total,
                'species' => (int) $row->species,
                'coordinatesPercent' => $this->percent((int) $row->with_coordinates, (int) $row->total),
            ])
            ->all();
    }

    /**
     * Распределение наблюдений по классам организмов (птицы, млекопитающие и т. д.).
     * Самые крупные классы показываются отдельно, остальные объединяются в «Другие».
     */
    public function byTaxonClass(array $filters = [], int $limit = 6): array
    {
        $rows = $this->query($filters)
            ->join('species', 'species.id', '=', 'observations.species_id')
            ->groupBy('species.class_name')
            ->orderByDesc('total')
            ->selectRaw('species.class_name AS class_name, COUNT(*) AS total')
            ->get();

        $labels = [];
        $values = [];

        foreach ($rows->take($limit) as $row) {
            $labels[] = $row->class_name ?? 'Класс не указан';
            $values[] = (int) $row->total;
        }

        $others = (int) $rows->skip($limit)->sum('total');

        if ($others > 0) {
            $labels[] = 'Другие';
            $values[] = $others;
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /**
     * Полнота данных: какая доля записей содержит то или иное поле.
     * COUNT(столбец) считает только строки, где значение не NULL.
     */
    public function dataQuality(array $filters = []): array
    {
        $row = $this->query($filters)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(observations.latitude) AS coordinates')
            ->selectRaw('COUNT(observations.event_date) AS full_date')
            ->selectRaw('COUNT(observations.year) AS year')
            ->selectRaw('COUNT(observations.country_code) AS country')
            ->selectRaw('COUNT(observations.individual_count) AS individual_count')
            ->selectRaw('COUNT(observations.license) AS license')
            ->first();

        $labels = [
            'coordinates' => 'Есть координаты',
            'full_date' => 'Есть полная дата',
            'year' => 'Указан хотя бы год',
            'country' => 'Указана страна',
            'individual_count' => 'Указано число особей',
            'license' => 'Указана лицензия',
        ];

        $quality = [];

        foreach ($labels as $field => $label) {
            $quality[] = [
                'label' => $label,
                'count' => (int) $row->{$field},
                'percent' => $this->percent((int) $row->{$field}, (int) $row->total),
            ];
        }

        return $quality;
    }

    /**
     * Запрос к таблице наблюдений с уже применёнными фильтрами.
     */
    private function query(array $filters): Builder
    {
        return Observation::query()->filter($filters)->toBase();
    }

    private function percent(int $part, int $total): float
    {
        return $total > 0 ? round($part / $total * 100, 1) : 0.0;
    }
}
