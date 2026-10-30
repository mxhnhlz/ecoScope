<?php

namespace App\Services\Analytics;

use App\Models\Observation;
use App\Support\BasisOfRecord;
use Illuminate\Database\Query\Builder;

/**
 * Полнота и согласованность данных выборки.
 *
 * Отсутствие необязательного поля не делает запись ошибочной: многие
 * исторические и музейные записи не имеют точной даты или координат.
 * Показатели описывают, для каких видов анализа записи пригодны.
 */
class QualityAnalysis
{
    // Неопределённость координат больше этого значения (в метрах) считается низкой точностью.
    public const LOW_PRECISION_METERS = 10000;

    public function report(array $filters): array
    {
        $row = $this->query($filters)
            ->leftJoin('species', 'species.id', '=', 'observations.species_id')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(observations.latitude) AS coordinates')
            ->selectRaw('COUNT(observations.event_date) AS full_date')
            ->selectRaw('COUNT(*) FILTER (WHERE observations.event_date IS NULL AND observations.year IS NOT NULL) AS partial_date')
            ->selectRaw('COUNT(*) FILTER (WHERE observations.year IS NULL) AS no_date')
            ->selectRaw('COUNT(observations.country_code) AS country')
            ->selectRaw('COUNT(observations.state_province) AS region')
            ->selectRaw("COUNT(*) FILTER (WHERE species.taxon_rank = 'SPECIES') AS to_species")
            ->selectRaw('COUNT(observations.individual_count) AS individual_count')
            ->selectRaw('COUNT(observations.license) AS license')
            ->selectRaw('COUNT(observations.coordinate_uncertainty_m) AS uncertainty_known')
            ->selectRaw('COUNT(*) FILTER (WHERE observations.coordinate_uncertainty_m > ?) AS low_precision', [self::LOW_PRECISION_METERS])
            ->selectRaw('COUNT(*) FILTER (WHERE observations.latitude IS NOT NULL AND observations.country_code IS NULL) AS coordinates_without_country')
            ->selectRaw('COUNT(*) FILTER (WHERE observations.latitude IS NULL AND observations.country_code IS NOT NULL) AS country_without_coordinates')
            ->selectRaw('COUNT(*) FILTER (WHERE observations.latitude IS NULL AND observations.country_code IS NULL) AS no_location')
            ->first();

        $total = (int) $row->total;

        $indicator = fn (string $key, string $label, string $hint, int $count) => [
            'key' => $key,
            'label' => $label,
            'hint' => $hint,
            'count' => $count,
            'percent' => Statistics::percent($count, $total),
        ];

        return [
            'total' => $total,
            'completeness' => [
                $indicator('coordinates', 'Есть координаты', 'Запись можно показать на карте и использовать в пространственном анализе.', (int) $row->coordinates),
                $indicator('full_date', 'Есть полная дата', 'Указаны год, месяц и день — запись пригодна для анализа по дням недели.', (int) $row->full_date),
                $indicator('year', 'Указан хотя бы год', 'Запись участвует в анализе динамики по годам.', $total - (int) $row->no_date),
                $indicator('to_species', 'Определено до вида', 'Таксон записи — вид. Остальные определены только до рода, семейства или выше.', (int) $row->to_species),
                $indicator('country', 'Указана страна', 'Запись участвует в рейтинге стран.', (int) $row->country),
                $indicator('region', 'Указан регион', 'Поле stateProvince заполнено; написание регионов в разных источниках может различаться.', (int) $row->region),
                $indicator('uncertainty', 'Указана точность координат', 'Известно, с какой погрешностью (в метрах) определено место.', (int) $row->uncertainty_known),
                $indicator('individual_count', 'Указано число особей', 'Необязательное поле; чаще всего не заполняется.', (int) $row->individual_count),
                $indicator('license', 'Указана лицензия', 'Известны условия повторного использования записи.', (int) $row->license),
            ],
            'geography' => [
                $indicator('coordinates_without_country', 'Координаты без страны', 'Обычно это точки в открытом море или за пределами границ государств.', (int) $row->coordinates_without_country),
                $indicator('country_without_coordinates', 'Страна без координат', 'Место известно только с точностью до страны — на карте запись не показывается.', (int) $row->country_without_coordinates),
                $indicator('no_location', 'Нет ни страны, ни координат', 'Место наблюдения в записи не указано.', (int) $row->no_location),
                $indicator('low_precision', 'Погрешность координат больше 10 км', 'Точка на карте может заметно отличаться от реального места.', (int) $row->low_precision),
            ],
            'dates' => [
                $indicator('full_date', 'Полная дата', 'Год, месяц и день.', (int) $row->full_date),
                $indicator('partial_date', 'Только год или год и месяц', 'Дата известна частично.', (int) $row->partial_date),
                $indicator('no_date', 'Дата не указана', 'Запись не участвует во временном анализе.', (int) $row->no_date),
            ],
            'byYear' => $this->completenessByYear($filters),
            'basis' => $this->basis($filters, $total),
            'duplicates' => $this->potentialDuplicates($filters),
        ];
    }

    /**
     * По годам: сколько записей и какая доля из них с координатами и полной датой.
     */
    public function completenessByYear(array $filters): array
    {
        $rows = $this->query($filters)
            ->whereNotNull('observations.year')
            ->groupBy('observations.year')
            ->orderBy('observations.year')
            ->selectRaw('observations.year AS year, COUNT(*) AS total')
            ->selectRaw('COUNT(observations.latitude) AS coordinates')
            ->selectRaw('COUNT(observations.event_date) AS full_date')
            ->get();

        return [
            'labels' => $rows->pluck('year')->map(fn ($year) => (string) $year)->all(),
            'totals' => $rows->pluck('total')->map(fn ($total) => (int) $total)->all(),
            'coordinates' => $rows->map(fn ($row) => Statistics::percent((int) $row->coordinates, (int) $row->total))->all(),
            'fullDate' => $rows->map(fn ($row) => Statistics::percent((int) $row->full_date, (int) $row->total))->all(),
        ];
    }

    public function basis(array $filters, int $total): array
    {
        return $this->query($filters)
            ->groupBy('observations.basis_of_record')
            ->orderByDesc('total')
            ->selectRaw('observations.basis_of_record AS basis, COUNT(*) AS total')
            ->get()
            ->map(fn ($row) => [
                'label' => BasisOfRecord::label($row->basis) ?? 'Не указано',
                'total' => (int) $row->total,
                'percent' => Statistics::percent((int) $row->total, $total),
            ])
            ->all();
    }

    /**
     * Потенциальные дубли: разные записи GBIF одного вида с одинаковой полной
     * датой и координатами, совпадающими до 4 знаков (≈ 11 м). Так бывает, когда
     * одно наблюдение опубликовано в нескольких наборах данных. Это повод
     * проверить записи, а не доказательство ошибки: в один день в одном месте
     * могли встретить разных особей.
     */
    public function potentialDuplicates(array $filters, int $examples = 5): array
    {
        $groups = $this->query($filters)
            ->whereNotNull('observations.event_date')
            ->whereNotNull('observations.latitude')
            ->groupBy('observations.species_id', 'observations.event_date')
            ->groupByRaw('ROUND(observations.latitude, 4), ROUND(observations.longitude, 4)')
            ->havingRaw('COUNT(*) > 1')
            ->selectRaw('observations.species_id, observations.event_date, ROUND(observations.latitude, 4) AS lat, ROUND(observations.longitude, 4) AS lng')
            ->selectRaw('COUNT(*) AS total, MIN(observations.id) AS first_id');

        $summary = Observation::query()->toBase()
            ->fromSub($groups, 'groups')
            ->selectRaw('COUNT(*) AS groups, COALESCE(SUM(total), 0) AS records')
            ->first();

        $sample = Observation::query()->toBase()
            ->fromSub($groups, 'groups')
            ->join('species', 'species.id', '=', 'groups.species_id')
            ->orderByDesc('groups.total')
            ->limit($examples)
            ->get(['groups.event_date', 'groups.lat', 'groups.lng', 'groups.total', 'groups.first_id', 'species.scientific_name', 'species.vernacular_name_ru', 'species.vernacular_name']);

        return [
            'groups' => (int) $summary->groups,
            'records' => (int) $summary->records,
            'examples' => $sample->map(fn ($row) => [
                'name' => $row->vernacular_name_ru ?: ($row->vernacular_name ?: $row->scientific_name),
                'scientificName' => $row->scientific_name,
                'date' => date('d.m.Y', strtotime($row->event_date)),
                'coordinates' => sprintf('%.4f, %.4f', $row->lat, $row->lng),
                'total' => (int) $row->total,
                'url' => route('observations.show', $row->first_id),
            ])->all(),
        ];
    }

    private function query(array $filters): Builder
    {
        return Observation::query()->filter($filters)->toBase();
    }
}
