<?php

namespace App\Services\Analytics;

use App\Models\Observation;
use App\Support\Countries;
use Illuminate\Database\Query\Builder;

/**
 * География зарегистрированных наблюдений.
 *
 * Число записей в стране отражает и распространение вида, и активность
 * наблюдателей, доступность территории, полноту оцифровки данных —
 * поэтому это не оценка плотности популяции.
 */
class GeographyAnalysis
{
    public function report(array $filters, array $territories = []): array
    {
        $total = $this->query($filters)->count();

        return [
            'total' => $total,
            'withCountry' => $this->query($filters)->whereNotNull('observations.country_code')->count(),
            'countries' => $this->countries($filters, $total),
            'regions' => $this->regions($filters, $total),
            'territories' => $this->compareTerritories($filters, $territories),
            'grid' => $this->grid($filters),
        ];
    }

    /**
     * Рейтинг стран: записи, доля от выборки, число видов, доля с координатами, годы.
     */
    public function countries(array $filters, int $total, int $limit = 15): array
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
            ->selectRaw('MIN(observations.year) AS first_year, MAX(observations.year) AS last_year')
            ->get()
            ->map(fn ($row) => [
                'code' => $row->code,
                'name' => Countries::name($row->code),
                'total' => (int) $row->total,
                'share' => Statistics::percent((int) $row->total, $total),
                'species' => (int) $row->species,
                'coordinatesPercent' => Statistics::percent((int) $row->with_coordinates, (int) $row->total),
                'firstYear' => $row->first_year ? (int) $row->first_year : null,
                'lastYear' => $row->last_year ? (int) $row->last_year : null,
            ])
            ->all();
    }

    /**
     * Регионы (поле stateProvince в GBIF). Названия регионов приходят из разных
     * источников и могут быть записаны по-разному — они показываются как есть.
     */
    public function regions(array $filters, int $total, int $limit = 15): array
    {
        return $this->query($filters)
            ->whereNotNull('observations.state_province')
            ->groupBy('observations.country_code', 'observations.state_province')
            ->orderByDesc('total')
            ->orderBy('observations.state_province')
            ->limit($limit)
            ->selectRaw('observations.country_code AS code, observations.state_province AS region, COUNT(*) AS total')
            ->get()
            ->map(fn ($row) => [
                'region' => $row->region,
                'country' => Countries::name($row->code),
                'code' => $row->code,
                'total' => (int) $row->total,
                'share' => Statistics::percent((int) $row->total, $total),
            ])
            ->all();
    }

    /**
     * Сравнение выбранных стран по годам.
     *
     * @param  string[]  $codes
     */
    public function compareTerritories(array $filters, array $codes): ?array
    {
        if ($codes === []) {
            return null;
        }

        // Фильтр по одной стране здесь не нужен: сравниваются сами территории.
        unset($filters['country'], $filters['region']);

        $rows = $this->query($filters)
            ->whereIn('observations.country_code', $codes)
            ->whereNotNull('observations.year')
            ->groupBy('observations.country_code', 'observations.year')
            ->orderBy('observations.year')
            ->selectRaw('observations.country_code AS code, observations.year AS year, COUNT(*) AS total')
            ->get();

        $years = $rows->pluck('year')->unique()->sort()->values();
        $labels = $years->map(fn ($year) => (string) $year)->all();

        $series = [];
        $summary = [];

        foreach ($codes as $code) {
            $byYear = $rows->where('code', $code)->pluck('total', 'year');
            $series[] = [
                'label' => Countries::name($code),
                'values' => $years->map(fn ($year) => (int) ($byYear[$year] ?? 0))->all(),
            ];

            $totals = $this->query($filters)
                ->where('observations.country_code', $code)
                ->selectRaw('COUNT(*) AS total, COUNT(DISTINCT observations.species_id) AS species, COUNT(observations.latitude) AS with_coordinates')
                ->first();

            $summary[] = [
                'code' => $code,
                'name' => Countries::name($code),
                'total' => (int) $totals->total,
                'species' => (int) $totals->species,
                'coordinatesPercent' => Statistics::percent((int) $totals->with_coordinates, (int) $totals->total),
            ];
        }

        return ['labels' => $labels, 'series' => $series, 'summary' => $summary];
    }

    /**
     * Сетка для карты: записи с координатами группируются в ячейки
     * размером $cellSize градусов. В браузер уходят ячейки, а не тысячи точек.
     *
     * @return array<int, array{lat: float, lng: float, count: int}>
     */
    public function grid(array $filters, float $cellSize = 1.0, int $limit = 3000): array
    {
        // Размер ячейки — число типа float из кода, а не ввод пользователя, поэтому его можно
        // подставить в SQL литералом: иначе PostgreSQL не сопоставит выражения в SELECT и GROUP BY.
        $size = sprintf('%.4F', $cellSize);

        return $this->query($filters)
            ->whereNotNull('observations.latitude')
            ->whereNotNull('observations.longitude')
            ->groupByRaw("FLOOR(observations.latitude / {$size}), FLOOR(observations.longitude / {$size})")
            ->orderByDesc('total')
            ->limit($limit)
            ->selectRaw("FLOOR(observations.latitude / {$size}) AS lat_cell, FLOOR(observations.longitude / {$size}) AS lng_cell, COUNT(*) AS total")
            ->get()
            ->map(fn ($row) => [
                'lat' => round(($row->lat_cell + 0.5) * $cellSize, 4),
                'lng' => round(($row->lng_cell + 0.5) * $cellSize, 4),
                'count' => (int) $row->total,
            ])
            ->all();
    }

    private function query(array $filters): Builder
    {
        return Observation::query()->filter($filters)->toBase();
    }
}
