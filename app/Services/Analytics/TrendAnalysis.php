<?php

namespace App\Services\Analytics;

use App\Models\Observation;
use Illuminate\Database\Query\Builder;

/**
 * Временная динамика и сезонность зарегистрированных наблюдений.
 *
 * Считается число записей в базе EcoScope, а не численность вида:
 * годы и месяцы без записей означают отсутствие данных, а не отсутствие вида.
 */
class TrendAnalysis
{
    public const MONTHS = ['Янв', 'Фев', 'Мар', 'Апр', 'Май', 'Июн', 'Июл', 'Авг', 'Сен', 'Окт', 'Ноя', 'Дек'];

    public const SEASONS = [
        'winter' => ['Зима', [12, 1, 2]],
        'spring' => ['Весна', [3, 4, 5]],
        'summer' => ['Лето', [6, 7, 8]],
        'autumn' => ['Осень', [9, 10, 11]],
    ];

    public const WEEKDAYS = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'];

    // Если годы данных растянуты сильнее, пустые годы не дорисовываются, чтобы график оставался читаемым.
    private const MAX_FILLED_SPAN = 200;

    public function report(array $filters, array $periods = []): array
    {
        $byYear = $this->byYear($filters);

        return [
            'byYear' => $byYear,
            'byMonth' => $this->byMonth($filters),
            'bySeason' => $this->bySeason($filters),
            'byWeekday' => $this->byWeekday($filters),
            'periods' => $this->comparePeriods($filters, $periods, $byYear),
            'anomalies' => $this->anomalies($byYear),
        ];
    }

    /**
     * Число записей по годам. Годы внутри диапазона, за которые записей нет,
     * добавляются со значением 0 и перечисляются отдельно как пропуски.
     */
    public function byYear(array $filters): array
    {
        $totals = $this->query($filters)
            ->whereNotNull('observations.year')
            ->groupBy('observations.year')
            ->orderBy('observations.year')
            ->selectRaw('observations.year AS year, COUNT(*) AS total')
            ->pluck('total', 'year')
            ->map(fn ($total) => (int) $total)
            ->all();

        $withoutYear = $this->query($filters)->whereNull('observations.year')->count();

        if ($totals === []) {
            return ['labels' => [], 'values' => [], 'gaps' => [], 'filled' => false, 'withoutYear' => $withoutYear];
        }

        $first = (int) ($filters['year_from'] ?? array_key_first($totals));
        $last = (int) ($filters['year_to'] ?? array_key_last($totals));
        $first = min($first, array_key_first($totals));
        $last = max($last, array_key_last($totals));

        if ($last - $first > self::MAX_FILLED_SPAN) {
            return [
                'labels' => array_map('strval', array_keys($totals)),
                'values' => array_values($totals),
                'gaps' => [],
                'filled' => false,
                'withoutYear' => $withoutYear,
            ];
        }

        $labels = [];
        $values = [];
        $gaps = [];

        for ($year = $first; $year <= $last; $year++) {
            $labels[] = (string) $year;
            $values[] = $totals[$year] ?? 0;

            if (! isset($totals[$year])) {
                $gaps[] = $year;
            }
        }

        return ['labels' => $labels, 'values' => $values, 'gaps' => $gaps, 'filled' => true, 'withoutYear' => $withoutYear];
    }

    public function byMonth(array $filters): array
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

        return ['labels' => self::MONTHS, 'values' => $values, 'used' => array_sum($values)];
    }

    /**
     * Календарные сезоны Северного полушария. Записи из Южного полушария
     * (широта < 0) считаются отдельно, потому что сезоны там противоположны.
     */
    public function bySeason(array $filters): array
    {
        $row = $this->query($filters)
            ->whereNotNull('observations.month')
            ->selectRaw('COUNT(*) FILTER (WHERE observations.month IN (12, 1, 2)) AS winter')
            ->selectRaw('COUNT(*) FILTER (WHERE observations.month IN (3, 4, 5)) AS spring')
            ->selectRaw('COUNT(*) FILTER (WHERE observations.month IN (6, 7, 8)) AS summer')
            ->selectRaw('COUNT(*) FILTER (WHERE observations.month IN (9, 10, 11)) AS autumn')
            ->selectRaw('COUNT(*) FILTER (WHERE observations.latitude < 0) AS southern')
            ->first();

        $labels = [];
        $values = [];

        foreach (self::SEASONS as $key => [$label]) {
            $labels[] = $label;
            $values[] = (int) $row->{$key};
        }

        return ['labels' => $labels, 'values' => $values, 'used' => array_sum($values), 'southern' => (int) $row->southern];
    }

    /**
     * Дни недели — только для записей с полной датой. Показывает в первую очередь
     * режим работы наблюдателей (выходные), а не поведение вида.
     */
    public function byWeekday(array $filters): array
    {
        $totals = $this->query($filters)
            ->whereNotNull('observations.event_date')
            ->groupByRaw('EXTRACT(ISODOW FROM observations.event_date)')
            ->selectRaw('EXTRACT(ISODOW FROM observations.event_date)::int AS weekday, COUNT(*) AS total')
            ->pluck('total', 'weekday');

        $values = [];

        for ($day = 1; $day <= 7; $day++) {
            $values[] = (int) ($totals[$day] ?? 0);
        }

        return ['labels' => self::WEEKDAYS, 'values' => $values, 'used' => array_sum($values)];
    }

    /**
     * Сравнение двух периодов (по годам). Если периоды не заданы — последний год
     * с записями сравнивается с предыдущим годом.
     */
    public function comparePeriods(array $filters, array $periods, array $byYear): ?array
    {
        if ($byYear['labels'] === []) {
            return null;
        }

        $lastYear = (int) end($byYear['labels']);

        $a = [
            (int) ($periods['period_a_from'] ?? $lastYear),
            (int) ($periods['period_a_to'] ?? $periods['period_a_from'] ?? $lastYear),
        ];
        $b = [
            (int) ($periods['period_b_from'] ?? $a[0] - ($a[1] - $a[0] + 1)),
            (int) ($periods['period_b_to'] ?? ($periods['period_b_from'] ?? $a[0] - 1)),
        ];

        $periodA = $this->period($filters, $a);
        $periodB = $this->period($filters, $b);

        return [
            'current' => $periodA,
            'previous' => $periodB,
            'change' => Statistics::percentChange($periodB['total'], $periodA['total']),
            'perYearChange' => Statistics::percentChange($periodB['perYear'], $periodA['perYear']),
            'monthLabels' => self::MONTHS,
            'isDefault' => empty($periods['period_a_from']),
        ];
    }

    private function period(array $filters, array $years): array
    {
        [$from, $to] = $years[0] <= $years[1] ? $years : [$years[1], $years[0]];

        $months = $this->query($filters)
            ->whereBetween('observations.year', [$from, $to])
            ->whereNotNull('observations.month')
            ->groupBy('observations.month')
            ->selectRaw('observations.month AS month, COUNT(*) AS total')
            ->pluck('total', 'month');

        $total = $this->query($filters)->whereBetween('observations.year', [$from, $to])->count();
        $length = $to - $from + 1;

        $values = [];

        for ($month = 1; $month <= 12; $month++) {
            $values[] = (int) ($months[$month] ?? 0);
        }

        return [
            'label' => $from === $to ? (string) $from : "{$from}–{$to}",
            'from' => $from,
            'to' => $to,
            'total' => $total,
            'years' => $length,
            'perYear' => round($total / $length, 1),
            'months' => $values,
        ];
    }

    /**
     * Необычные годы по межквартильному размаху и сравнение последнего года
     * со средним за предыдущие годы. Годы без записей считаются пропусками
     * данных и в расчёт не входят.
     */
    public function anomalies(array $byYear): array
    {
        $labels = [];
        $values = [];

        foreach ($byYear['values'] as $index => $value) {
            if ($value > 0) {
                $labels[] = $byYear['labels'][$index];
                $values[] = $value;
            }
        }

        $iqr = Statistics::iqrOutliers($labels, $values);
        $extremes = Statistics::extremes($labels, $values);

        $latest = null;

        if (count($values) >= 4) {
            $history = array_slice($values, 0, -1);
            $mean = Statistics::mean($history);
            $deviation = Statistics::standardDeviation($history);
            $current = end($values);

            $latest = [
                'label' => end($labels),
                'value' => $current,
                'mean' => round($mean, 1),
                'deviation' => round($deviation, 1),
                'zScore' => $deviation > 0 ? round(($current - $mean) / $deviation, 2) : null,
                'change' => Statistics::percentChange($mean, $current),
            ];
        }

        return ['iqr' => $iqr, 'extremes' => $extremes, 'latest' => $latest];
    }

    private function query(array $filters): Builder
    {
        return Observation::query()->filter($filters)->toBase();
    }
}
