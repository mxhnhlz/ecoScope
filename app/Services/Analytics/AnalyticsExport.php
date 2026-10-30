<?php

namespace App\Services\Analytics;

use App\Models\SavedAnalysis;
use App\Services\AnalyticsService;
use App\Support\FilterDescription;

/**
 * Строки CSV-отчёта для каждого вида анализа. Отчёт начинается с заголовка:
 * название анализа, дата формирования и использованные фильтры, — чтобы
 * результат можно было понять и воспроизвести без приложения.
 */
class AnalyticsExport
{
    public function __construct(
        private AnalyticsService $overview,
        private SpeciesComparison $comparison,
        private TrendAnalysis $trends,
        private GeographyAnalysis $geography,
        private QualityAnalysis $quality,
    ) {}

    /**
     * @return array<int, array<int, mixed>>
     */
    public function rows(string $type, array $parameters, array $filters, array $speciesIds = [], array $territories = [], array $periods = []): array
    {
        $description = FilterDescription::lines($parameters);

        $rows = [
            ['EcoScope — '.(SavedAnalysis::TYPES[$type][0] ?? $type)],
            ['Сформирован', now()->format('d.m.Y H:i')],
            ['Источник', 'Наблюдения, сохранённые в базе EcoScope (импорт из GBIF.org)'],
            ['Фильтры', $description === [] ? 'не заданы' : implode('; ', $description)],
            ['Примечание', 'Число записей о наблюдениях не равно численности вида в природе.'],
            [],
        ];

        return array_merge($rows, match ($type) {
            'compare' => $this->compare($speciesIds, $filters),
            'trends' => $this->trends($filters, $periods),
            'geography' => $this->geography($filters, $territories),
            'quality' => $this->quality($filters),
            default => $this->overview($filters),
        });
    }

    private function overview(array $filters): array
    {
        $report = $this->overview->report($filters);

        $rows = [['Показатель', 'Значение'],
            ['Наблюдений', $report['summary']['total']],
            ['Видов', $report['summary']['species']],
            ['Стран', $report['summary']['countries']],
            [], ['Год', 'Наблюдений']];

        foreach ($report['byYear']['labels'] as $index => $year) {
            $rows[] = [$year, $report['byYear']['values'][$index]];
        }

        $rows[] = [];
        $rows[] = ['Вид (русское или распространённое название)', 'Научное название', 'Наблюдений'];

        foreach ($report['topSpecies'] as $species) {
            $rows[] = [$species['name'], $species['scientificName'], $species['total']];
        }

        $rows[] = [];
        $rows[] = ['Страна', 'Наблюдений', 'Видов', 'С координатами, %'];

        foreach ($report['countries'] as $country) {
            $rows[] = [$country['name'], $country['total'], $country['species'], $country['coordinatesPercent']];
        }

        return $rows;
    }

    private function compare(array $speciesIds, array $filters): array
    {
        $report = $this->comparison->report($speciesIds, $filters);

        $rows = [['Вид', 'Научное название', 'Записей', 'Стран', 'С координатами, %', 'С полной датой, %', 'Первый год', 'Последний год', 'Год с наибольшим числом записей', 'Страна с наибольшим числом записей']];

        foreach ($report['summary'] as $row) {
            $rows[] = [
                $row['name'], $row['scientificName'], $row['total'], $row['countries'],
                $row['coordinatesPercent'], $row['datePercent'], $row['firstYear'], $row['lastYear'],
                $row['peakYear']['value'] ?? null, $row['topCountry']['name'] ?? null,
            ];
        }

        if ($report['byYear'] && $report['byYear']['labels']) {
            $rows[] = [];
            $rows[] = ['Год', ...array_column($report['byYear']['series'], 'label')];

            foreach ($report['byYear']['labels'] as $index => $year) {
                $rows[] = [$year, ...array_map(fn ($series) => $series['values'][$index], $report['byYear']['series'])];
            }
        }

        $rows[] = [];

        foreach ($report['conclusions'] as $line) {
            $rows[] = ['Вывод', $line];
        }

        return $rows;
    }

    private function trends(array $filters, array $periods): array
    {
        $report = $this->trends->report($filters, $periods);
        $rows = [['Год', 'Записей', 'Примечание']];

        $outliers = collect($report['anomalies']['iqr']['outliers'])->keyBy('label');

        foreach ($report['byYear']['labels'] as $index => $year) {
            $value = $report['byYear']['values'][$index];
            $note = $value === 0 ? 'нет записей (пропуск данных)' : match ($outliers[$year]['direction'] ?? null) {
                'high' => 'необычно много (IQR)',
                'low' => 'необычно мало (IQR)',
                default => '',
            };
            $rows[] = [$year, $value, $note];
        }

        $rows[] = [];
        $rows[] = ['Месяц', 'Записей'];

        foreach ($report['byMonth']['labels'] as $index => $month) {
            $rows[] = [$month, $report['byMonth']['values'][$index]];
        }

        $rows[] = [];
        $rows[] = ['Сезон', 'Записей'];

        foreach ($report['bySeason']['labels'] as $index => $season) {
            $rows[] = [$season, $report['bySeason']['values'][$index]];
        }

        $rows[] = [];
        $rows[] = ['День недели (только записи с полной датой)', 'Записей'];

        foreach ($report['byWeekday']['labels'] as $index => $day) {
            $rows[] = [$day, $report['byWeekday']['values'][$index]];
        }

        if ($report['periods']) {
            $periodsReport = $report['periods'];
            $rows[] = [];
            $rows[] = ['Период', 'Записей', 'Лет', 'В среднем за год'];
            $rows[] = [$periodsReport['current']['label'], $periodsReport['current']['total'], $periodsReport['current']['years'], $periodsReport['current']['perYear']];
            $rows[] = [$periodsReport['previous']['label'], $periodsReport['previous']['total'], $periodsReport['previous']['years'], $periodsReport['previous']['perYear']];
            $rows[] = ['Изменение, %', $periodsReport['change'] ?? 'нет базы для сравнения'];
        }

        $iqr = $report['anomalies']['iqr'];
        $rows[] = [];
        $rows[] = ['Метод', 'Межквартильный размах по годам с записями', 'Q1', $iqr['q1'], 'Q3', $iqr['q3'], 'Границы', $iqr['low'], $iqr['high']];

        return $rows;
    }

    private function geography(array $filters, array $territories): array
    {
        $report = $this->geography->report($filters, $territories);
        $rows = [['Страна', 'Записей', 'Доля, %', 'Видов', 'С координатами, %', 'Первый год', 'Последний год']];

        foreach ($report['countries'] as $country) {
            $rows[] = [$country['name'], $country['total'], $country['share'], $country['species'], $country['coordinatesPercent'], $country['firstYear'], $country['lastYear']];
        }

        $rows[] = [];
        $rows[] = ['Регион', 'Страна', 'Записей', 'Доля, %'];

        foreach ($report['regions'] as $region) {
            $rows[] = [$region['region'], $region['country'], $region['total'], $region['share']];
        }

        if ($report['territories']) {
            $rows[] = [];
            $rows[] = ['Год', ...array_column($report['territories']['series'], 'label')];

            foreach ($report['territories']['labels'] as $index => $year) {
                $rows[] = [$year, ...array_map(fn ($series) => $series['values'][$index], $report['territories']['series'])];
            }
        }

        return $rows;
    }

    private function quality(array $filters): array
    {
        $report = $this->quality->report($filters);
        $rows = [['Показатель', 'Записей', 'Доля, %', 'Пояснение'], ['Всего записей', $report['total'], 100, '']];

        foreach ([...$report['completeness'], ...$report['geography'], ...$report['dates']] as $indicator) {
            $rows[] = [$indicator['label'], $indicator['count'], $indicator['percent'], $indicator['hint']];
        }

        $rows[] = ['Групп потенциальных дублей', $report['duplicates']['groups'], '', 'Один вид, одна дата, координаты совпадают до 4 знаков'];
        $rows[] = ['Записей в этих группах', $report['duplicates']['records'], '', ''];

        return $rows;
    }
}
