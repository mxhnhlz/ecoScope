<?php

namespace App\Services\Analytics;

use App\Models\Observation;
use App\Models\Species;
use App\Support\Countries;
use App\Support\Plural;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;

/**
 * Сравнение нескольких видов по сохранённым наблюдениям.
 *
 * Сравнивается число и состав записей в базе EcoScope. Вид с бо́льшим числом
 * записей не обязательно многочисленнее в природе: на число записей влияют
 * заметность вида, интерес наблюдателей и объём выполненного импорта.
 */
class SpeciesComparison
{
    public function __construct(private GeographyAnalysis $geography) {}

    /**
     * @param  int[]  $speciesIds
     */
    public function report(array $speciesIds, array $filters): array
    {
        $species = Species::whereIn('id', $speciesIds)->get()->sortBy(fn ($item) => array_search($item->id, $speciesIds))->values();
        $ids = $species->pluck('id')->all();

        if ($ids === []) {
            return ['species' => [], 'summary' => [], 'byYear' => null, 'byMonth' => null, 'countries' => null, 'grids' => [], 'conclusions' => []];
        }

        unset($filters['species_id'], $filters['q']);

        $summary = $this->summary($species, $filters);

        return [
            'species' => $species->map(fn (Species $item) => $item->toSuggestion())->all(),
            'summary' => $summary,
            'byYear' => $this->byYear($species, $filters),
            'byMonth' => $this->byMonthShare($species, $filters),
            'countries' => $this->countries($species, $filters),
            'grids' => $species->map(fn (Species $item) => [
                'name' => $item->display_name,
                'cells' => $this->geography->grid($filters + ['species_id' => $item->id], 2.0, 1000),
            ])->all(),
            'conclusions' => $this->conclusions($summary),
        ];
    }

    /**
     * Сводная таблица: одна строка на вид, всё считается одним запросом с GROUP BY.
     */
    private function summary(Collection $species, array $filters): array
    {
        $rows = $this->query($filters)
            ->whereIn('observations.species_id', $species->pluck('id'))
            ->groupBy('observations.species_id')
            ->selectRaw('observations.species_id AS id, COUNT(*) AS total')
            ->selectRaw('COUNT(DISTINCT observations.country_code) AS countries')
            ->selectRaw('COUNT(observations.latitude) AS coordinates')
            ->selectRaw('COUNT(observations.event_date) AS full_date')
            ->selectRaw('COUNT(observations.year) AS with_year')
            ->selectRaw('MIN(observations.year) AS first_year, MAX(observations.year) AS last_year')
            ->get()
            ->keyBy('id');

        $peakYears = $this->peaks($species, $filters, 'observations.year');
        $topCountries = $this->peaks($species, $filters, 'observations.country_code');

        return $species->map(function (Species $item) use ($rows, $peakYears, $topCountries) {
            $row = $rows[$item->id] ?? null;
            $total = (int) ($row->total ?? 0);

            return [
                'id' => $item->id,
                'name' => $item->display_name,
                'scientificName' => $item->scientific_name,
                'total' => $total,
                'countries' => (int) ($row->countries ?? 0),
                'coordinatesPercent' => Statistics::percent((int) ($row->coordinates ?? 0), $total),
                'datePercent' => Statistics::percent((int) ($row->full_date ?? 0), $total),
                'yearPercent' => Statistics::percent((int) ($row->with_year ?? 0), $total),
                'firstYear' => isset($row->first_year) ? (int) $row->first_year : null,
                'lastYear' => isset($row->last_year) ? (int) $row->last_year : null,
                'peakYear' => $peakYears[$item->id] ?? null,
                'topCountry' => isset($topCountries[$item->id]) ? [
                    'name' => Countries::name($topCountries[$item->id]['value']),
                    'total' => $topCountries[$item->id]['total'],
                ] : null,
            ];
        })->all();
    }

    /**
     * Самое частое значение столбца для каждого вида (год-пик, главная страна).
     * DISTINCT ON — средство PostgreSQL: первая строка в каждой группе species_id.
     */
    private function peaks(Collection $species, array $filters, string $column): array
    {
        $grouped = $this->query($filters)
            ->whereIn('observations.species_id', $species->pluck('id'))
            ->whereNotNull($column)
            ->groupBy('observations.species_id', $column)
            ->selectRaw("observations.species_id AS id, {$column} AS value, COUNT(*) AS total");

        return Observation::query()->toBase()
            ->fromSub($grouped, 'grouped')
            ->selectRaw('DISTINCT ON (id) id, value, total')
            ->orderBy('id')
            ->orderByDesc('total')
            ->orderBy('value')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->id => ['value' => $row->value, 'total' => (int) $row->total]])
            ->all();
    }

    private function byYear(Collection $species, array $filters): array
    {
        $rows = $this->query($filters)
            ->whereIn('observations.species_id', $species->pluck('id'))
            ->whereNotNull('observations.year')
            ->groupBy('observations.species_id', 'observations.year')
            ->selectRaw('observations.species_id AS id, observations.year AS year, COUNT(*) AS total')
            ->get();

        if ($rows->isEmpty()) {
            return ['labels' => [], 'series' => []];
        }

        $first = (int) $rows->min('year');
        $last = (int) $rows->max('year');
        $years = $last - $first <= 200 ? range($first, $last) : $rows->pluck('year')->unique()->sort()->values()->all();

        return [
            'labels' => array_map('strval', $years),
            'series' => $species->map(function (Species $item) use ($rows, $years) {
                $counts = $rows->where('id', $item->id)->pluck('total', 'year');

                return [
                    'label' => $item->display_name,
                    'values' => array_map(fn ($year) => (int) ($counts[$year] ?? 0), $years),
                ];
            })->all(),
        ];
    }

    /**
     * Сезонность в долях: какой процент записей вида приходится на каждый месяц.
     * Доли позволяют сравнивать виды с очень разным числом записей.
     */
    private function byMonthShare(Collection $species, array $filters): array
    {
        $rows = $this->query($filters)
            ->whereIn('observations.species_id', $species->pluck('id'))
            ->whereNotNull('observations.month')
            ->groupBy('observations.species_id', 'observations.month')
            ->selectRaw('observations.species_id AS id, observations.month AS month, COUNT(*) AS total')
            ->get();

        return [
            'labels' => TrendAnalysis::MONTHS,
            'series' => $species->map(function (Species $item) use ($rows) {
                $counts = $rows->where('id', $item->id)->pluck('total', 'month');
                $sum = (int) $counts->sum();

                return [
                    'label' => $item->display_name,
                    'values' => array_map(fn ($month) => Statistics::percent((int) ($counts[$month] ?? 0), $sum), range(1, 12)),
                ];
            })->all(),
        ];
    }

    /**
     * Страны с наибольшим числом записей по всем выбранным видам вместе
     * и распределение этих записей между видами.
     */
    private function countries(Collection $species, array $filters, int $limit = 10): array
    {
        $ids = $species->pluck('id');

        $codes = $this->query($filters)
            ->whereIn('observations.species_id', $ids)
            ->whereNotNull('observations.country_code')
            ->groupBy('observations.country_code')
            ->orderByDesc('total')
            ->orderBy('observations.country_code')
            ->limit($limit)
            ->selectRaw('observations.country_code AS code, COUNT(*) AS total')
            ->pluck('code')
            ->all();

        $rows = $this->query($filters)
            ->whereIn('observations.species_id', $ids)
            ->whereIn('observations.country_code', $codes)
            ->groupBy('observations.species_id', 'observations.country_code')
            ->selectRaw('observations.species_id AS id, observations.country_code AS code, COUNT(*) AS total')
            ->get();

        return [
            'labels' => array_map(fn ($code) => Countries::name($code), $codes),
            'series' => $species->map(function (Species $item) use ($rows, $codes) {
                $counts = $rows->where('id', $item->id)->pluck('total', 'code');

                return [
                    'label' => $item->display_name,
                    'values' => array_map(fn ($code) => (int) ($counts[$code] ?? 0), $codes),
                ];
            })->all(),
        ];
    }

    /**
     * Текстовые выводы. Формулировки описывают данные, а не природу.
     *
     * @return string[]
     */
    private function conclusions(array $summary): array
    {
        $withData = array_values(array_filter($summary, fn ($row) => $row['total'] > 0));
        $without = array_values(array_filter($summary, fn ($row) => $row['total'] === 0));
        $lines = [];

        foreach ($without as $row) {
            $lines[] = "Для вида «{$row['name']}» при выбранных условиях в базе нет записей — это не означает, что вид не встречается.";
        }

        if (count($withData) < 2) {
            if ($withData !== []) {
                $lines[] = 'Для сравнения нужны записи хотя бы двух видов. Импортируйте наблюдения других видов или ослабьте фильтры.';
            }

            return $lines;
        }

        usort($withData, fn ($a, $b) => $b['total'] <=> $a['total']);
        $leader = $withData[0];
        $last = end($withData);

        $ratio = $last['total'] > 0 ? $leader['total'] / $last['total'] : null;
        $lines[] = sprintf(
            'Больше всего записей в базе у вида «%s» — %s%s. Это отражает объём загруженных данных и активность наблюдателей, а не численность вида в природе.',
            $leader['name'],
            Number::format($leader['total']),
            $ratio && $ratio >= 1.5 ? sprintf(', примерно в %s раза больше, чем у вида «%s»', Number::format($ratio, 1), $last['name']) : '',
        );

        usort($withData, fn ($a, $b) => $b['countries'] <=> $a['countries']);

        if ($withData[0]['countries'] > end($withData)['countries']) {
            $lines[] = sprintf('Наибольший географический охват записей — у вида «%s»: %s %s.', $withData[0]['name'], Number::format($withData[0]['countries']), Plural::ru($withData[0]['countries'], ['страна', 'страны', 'стран']));
        }

        usort($withData, fn ($a, $b) => $b['coordinatesPercent'] <=> $a['coordinatesPercent']);
        $lines[] = $withData[0]['coordinatesPercent'] === end($withData)['coordinatesPercent']
            ? sprintf('Доля записей с координатами у всех видов одинакова: %s %%.', Number::format($withData[0]['coordinatesPercent'], 1))
            : sprintf(
                'Доля записей с координатами: от %s %% («%s») до %s %% («%s»). Чем она ниже, тем менее полно карта отражает выборку.',
                Number::format(end($withData)['coordinatesPercent'], 1), end($withData)['name'],
                Number::format($withData[0]['coordinatesPercent'], 1), $withData[0]['name'],
            );

        $ranges = array_filter($withData, fn ($row) => $row['firstYear'] !== null);

        if (count($ranges) >= 2) {
            $start = max(array_column($ranges, 'firstYear'));
            $end = min(array_column($ranges, 'lastYear'));

            $lines[] = $start <= $end
                ? "Общий период, за который есть записи всех видов: {$start}–{$end}. Сравнивать динамику корректнее внутри этого периода."
                : 'Периоды, за которые есть записи разных видов, не пересекаются — сравнивать их динамику напрямую нельзя.';
        }

        return $lines;
    }

    private function query(array $filters): Builder
    {
        return Observation::query()->filter($filters)->toBase();
    }
}
