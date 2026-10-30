<?php

namespace Tests\Feature;

use App\Models\Observation;
use App\Models\SavedAnalysis;
use App\Models\Species;
use App\Services\Analytics\GeographyAnalysis;
use App\Services\Analytics\QualityAnalysis;
use App\Services\Analytics\SpeciesComparison;
use App\Services\Analytics\TrendAnalysis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Сравнение видов, динамика, география, качество данных, сохранение и экспорт анализа.
 * Все числа заранее известны из набора наблюдений в setUp.
 */
class AdvancedAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private Species $lynx;

    private Species $owl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lynx = Species::factory()->create(['scientific_name' => 'Lynx lynx', 'vernacular_name_ru' => 'Рысь']);
        $this->owl = Species::factory()->create(['scientific_name' => 'Bubo bubo', 'vernacular_name_ru' => 'Филин', 'class_name' => 'Aves']);

        // Рысь: 2020 — 2 записи, 2021 — нет (пропуск), 2022 — 3 записи; Россия и Финляндия
        Observation::factory()->for($this->lynx)->onDate('2020-01-15')->count(2)->create(['country_code' => 'RU', 'state_province' => 'Altay']);
        Observation::factory()->for($this->lynx)->onDate('2022-07-04')->count(3)->create(['country_code' => 'FI', 'state_province' => 'Lapland']);

        // Филин: 1 запись 2022 года без координат и 1 запись без даты и страны
        Observation::factory()->for($this->owl)->onDate('2022-07-09')->withoutCoordinates()->create(['country_code' => 'RU']);
        Observation::factory()->for($this->owl)->withoutDate()->withoutCoordinates()->create(['country_code' => null]);
    }

    public function test_species_are_compared_without_claims_about_abundance(): void
    {
        $report = app(SpeciesComparison::class)->report([$this->lynx->id, $this->owl->id], []);

        [$lynx, $owl] = $report['summary'];

        $this->assertSame(['Рысь', 5, 2, 100.0, 100.0, 2020, 2022], [$lynx['name'], $lynx['total'], $lynx['countries'], $lynx['coordinatesPercent'], $lynx['datePercent'], $lynx['firstYear'], $lynx['lastYear']]);
        $this->assertSame(2022, $lynx['peakYear']['value']);
        $this->assertSame('Финляндия', $lynx['topCountry']['name']);

        $this->assertSame([2, 1, 0.0, 50.0], [$owl['total'], $owl['countries'], $owl['coordinatesPercent'], $owl['datePercent']]);

        // Годы без записей включены в ряд нулём
        $this->assertSame(['2020', '2021', '2022'], $report['byYear']['labels']);
        $this->assertSame([2, 0, 3], $report['byYear']['series'][0]['values']);

        // Сезонность в процентах от записей вида
        $this->assertSame(40.0, $report['byMonth']['series'][0]['values'][0]);
        $this->assertSame(100.0, $report['byMonth']['series'][1]['values'][6]);

        $text = implode(' ', $report['conclusions']);
        $this->assertStringContainsString('не численность вида в природе', $text);
        $this->assertStringContainsString('2022–2022', $text);
    }

    public function test_compare_page_and_csv_export(): void
    {
        $params = ['species' => [$this->lynx->id, $this->owl->id]];

        $this->get(route('analytics.compare', $params))
            ->assertOk()
            ->assertSee('Таблица сравнения')
            ->assertSeeInOrder(['Рысь', 'Lynx lynx', 'Филин', 'Bubo bubo']);

        $csv = $this->get(route('analytics.export', ['type' => 'compare'] + $params))->assertOk()->streamedContent();

        $this->assertStringContainsString('EcoScope — Сравнение видов', $csv);
        $this->assertStringContainsString('Сформирован', $csv);
        $this->assertStringContainsString('Виды: Рысь (Lynx lynx), Филин (Bubo bubo)', $csv);
        $this->assertStringContainsString('Рысь;"Lynx lynx";5;2;100;100;2020;2022;2022;Финляндия', $csv);
    }

    public function test_compare_validates_selection(): void
    {
        $this->get(route('analytics.compare'))->assertOk()->assertSee('Выберите хотя бы два вида');
        $this->get(route('analytics.compare', ['species' => [1, 2, 3, 4, 5, 6]]))->assertSessionHasErrors('species');
        $this->get(route('analytics.compare', ['species' => [$this->lynx->id, $this->lynx->id]]))->assertSessionHasErrors('species.0');
    }

    public function test_trends_show_gaps_seasons_weekdays_and_periods(): void
    {
        $report = app(TrendAnalysis::class)->report(['species_id' => $this->lynx->id]);

        $this->assertSame([2021], $report['byYear']['gaps']);
        $this->assertSame(['Зима', 'Весна', 'Лето', 'Осень'], $report['bySeason']['labels']);
        $this->assertSame([2, 0, 3, 0], $report['bySeason']['values']);

        // 15.01.2020 — среда, 04.07.2022 — понедельник
        $this->assertSame([3, 0, 2, 0, 0, 0, 0], $report['byWeekday']['values']);

        // По умолчанию последний год с записями сравнивается с предыдущим
        $this->assertSame('2022', $report['periods']['current']['label']);
        $this->assertSame('2021', $report['periods']['previous']['label']);
        $this->assertNull($report['periods']['change']); // в 2021 записей нет — сравнивать не с чем

        $custom = app(TrendAnalysis::class)->report(['species_id' => $this->lynx->id], [
            'period_a_from' => 2022, 'period_a_to' => 2022, 'period_b_from' => 2020, 'period_b_to' => 2020,
        ]);
        $this->assertSame(50.0, $custom['periods']['change']);

        // Для IQR трёх лет недостаточно — вывод не делается
        $this->assertFalse($report['anomalies']['iqr']['enough']);
        $this->assertSame('2022', $report['anomalies']['extremes']['max']['label']);

        $this->get(route('analytics.trends', ['species_id' => $this->lynx->id]))
            ->assertOk()
            ->assertSee('Нужно хотя бы 6 лет с записями')
            ->assertSee('Лет без записей внутри периода: 1');
    }

    public function test_geography_ranks_countries_regions_and_builds_grid(): void
    {
        $report = app(GeographyAnalysis::class)->report([], ['RU', 'FI']);

        $this->assertSame(7, $report['total']);
        $this->assertSame(['FI', 'RU'], array_column($report['countries'], 'code'));
        $this->assertSame([3, 3], array_column($report['countries'], 'total'));
        $this->assertSame(42.9, $report['countries'][0]['share']);
        $this->assertSame('Lapland', $report['regions'][0]['region']);

        $this->assertSame(['Россия', 'Финляндия'], array_column($report['territories']['series'], 'label'));
        $this->assertSame(['2020', '2022'], $report['territories']['labels']);
        $this->assertSame([2, 1], $report['territories']['series'][0]['values']);

        // Все 5 записей с координатами (55.75, 37.62) попадают в одну ячейку 1°×1°
        $this->assertSame([['lat' => 55.5, 'lng' => 37.5, 'count' => 5]], $report['grid']);

        $this->get(route('analytics.geography', ['country' => 'RU']))->assertOk()->assertSee('Altay');
        $this->get(route('analytics.geography', ['territories' => ['XX1']]))->assertSessionHasErrors('territories.0');
    }

    public function test_quality_indicators_and_potential_duplicates(): void
    {
        $report = app(QualityAnalysis::class)->report([]);
        $byKey = collect($report['completeness'])->keyBy('key');

        $this->assertSame(7, $report['total']);
        $this->assertSame(5, $byKey['coordinates']['count']);
        $this->assertSame(71.4, $byKey['coordinates']['percent']);
        $this->assertSame(6, $byKey['full_date']['count']);
        $this->assertSame(7, $byKey['to_species']['count']);

        $geography = collect($report['geography'])->keyBy('key');
        $this->assertSame(1, $geography['country_without_coordinates']['count']);
        $this->assertSame(1, $geography['no_location']['count']);

        // 2 записи рыси от 15.01.2020 и 3 от 04.07.2022 в одной точке — две группы потенциальных дублей
        $this->assertSame(2, $report['duplicates']['groups']);
        $this->assertSame(5, $report['duplicates']['records']);

        $this->get(route('analytics.quality'))->assertOk()->assertSee('Потенциальные дубли')->assertSee('не делает запись ошибочной');
    }

    public function test_analysis_is_saved_with_all_parameters_and_reopened(): void
    {
        $this->post(route('analytics.save'), [
            'name' => 'Рысь и филин',
            'type' => 'compare',
            'species' => [$this->lynx->id, $this->owl->id],
            'year_from' => 2020,
            'year_to' => 2022,
        ])->assertRedirect();

        $saved = SavedAnalysis::first();
        $this->assertSame('compare', $saved->type);
        $this->assertSame([$this->lynx->id, $this->owl->id], array_map('intval', $saved->filters['species']));
        $this->assertSame(2020, $saved->filters['year_from']);

        $this->assertStringContainsString('/analytics/compare?', $saved->url);
        $this->get($saved->url)->assertOk()->assertSeeInOrder(['Рысь', 'Филин']);

        $this->get(route('analytics.trends'))->assertSee('Рысь и филин')->assertSee('Сравнение видов');

        $this->post(route('analytics.save'), ['name' => 'Ошибка', 'type' => 'unknown'])->assertSessionHasErrors('type');
    }

    public function test_every_analytics_export_has_header_and_needs_no_gbif(): void
    {
        foreach (['overview', 'trends', 'geography', 'quality'] as $type) {
            $csv = $this->get(route('analytics.export', ['type' => $type, 'country' => 'RU']))->assertOk()->streamedContent();

            $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
            $this->assertStringContainsString('Фильтры;"Страна: Россия"', $csv);
        }

        $this->get(route('analytics.export', ['type' => 'bad']))->assertSessionHasErrors('type');

        Http::assertNothingSent();
    }

    public function test_all_analytics_pages_open_with_empty_database(): void
    {
        Observation::query()->delete();

        foreach (['analytics.index', 'analytics.compare', 'analytics.trends', 'analytics.geography', 'analytics.quality'] as $route) {
            $this->get(route($route))->assertOk();
        }

        $this->get(route('analytics.compare', ['species' => [$this->lynx->id, $this->owl->id]]))->assertOk()->assertSee('нет записей');
    }
}
