<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\Observation;
use App\Models\SavedAnalysis;
use App\Models\Species;
use App\Services\AnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Расчёт статистики по сохранённым наблюдениям.
 */
class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private Species $lynx;

    private Species $owl;

    /**
     * Набор из 6 наблюдений с заранее известными итогами.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->lynx = Species::factory()->create(['scientific_name' => 'Lynx lynx', 'class_name' => 'Mammalia', 'vernacular_name_ru' => 'Рысь']);
        $this->owl = Species::factory()->create(['scientific_name' => 'Bubo bubo', 'class_name' => 'Aves']);

        Observation::factory()->for($this->lynx)->onDate('2023-03-10')->count(3)->create(['country_code' => 'RU']);
        Observation::factory()->for($this->lynx)->onDate('2024-07-01')->create(['country_code' => 'FI']);
        Observation::factory()->for($this->owl)->onDate('2024-07-20')->withoutCoordinates()->create(['country_code' => 'RU']);
        Observation::factory()->for($this->owl)->withoutDate()->withoutCoordinates()->create(['country_code' => null, 'license' => null]);
    }

    private function analytics(): AnalyticsService
    {
        return app(AnalyticsService::class);
    }

    public function test_summary_counts_observations_species_and_countries(): void
    {
        $this->assertSame(
            ['total' => 6, 'species' => 2, 'countries' => 2],
            $this->analytics()->summary(),
        );
    }

    public function test_observations_are_grouped_by_year_and_month(): void
    {
        $byYear = $this->analytics()->observationsByYear();

        $this->assertSame(['2023', '2024'], $byYear['labels']);
        $this->assertSame([3, 2], $byYear['values']);

        $byMonth = $this->analytics()->observationsByMonth();

        $this->assertCount(12, $byMonth['values']);
        $this->assertSame(3, $byMonth['values'][2]); // март
        $this->assertSame(2, $byMonth['values'][6]); // июль
        $this->assertSame(5, array_sum($byMonth['values'])); // запись без даты не учитывается
    }

    public function test_top_species_are_ordered_by_number_of_observations(): void
    {
        $top = $this->analytics()->topSpecies();

        // Главное название — русское, если оно есть; научное хранится отдельно
        $this->assertSame(['Рысь', 'Bubo bubo'], array_column($top, 'name'));
        $this->assertSame(['Lynx lynx', 'Bubo bubo'], array_column($top, 'scientificName'));
        $this->assertSame([4, 2], array_column($top, 'total'));
        $this->assertSame('Рысь', $top[0]['commonName']);

        $this->assertCount(1, $this->analytics()->topSpecies(limit: 1));
    }

    public function test_countries_are_compared(): void
    {
        $countries = $this->analytics()->byCountry();

        $this->assertSame('RU', $countries[0]['code']);
        $this->assertSame('Россия', $countries[0]['name']);
        $this->assertSame(4, $countries[0]['total']);
        $this->assertSame(2, $countries[0]['species']);
        $this->assertSame(75.0, $countries[0]['coordinatesPercent']);

        $this->assertSame('FI', $countries[1]['code']);
        $this->assertSame(1, $countries[1]['total']);
    }

    public function test_taxon_classes_are_counted(): void
    {
        $classes = $this->analytics()->byTaxonClass();

        $this->assertSame(['Mammalia', 'Aves'], $classes['labels']);
        $this->assertSame([4, 2], $classes['values']);
    }

    public function test_data_quality_shares_are_calculated(): void
    {
        $quality = collect($this->analytics()->dataQuality())->keyBy('label');

        $this->assertSame(4, $quality['Есть координаты']['count']);
        $this->assertSame(66.7, $quality['Есть координаты']['percent']);
        $this->assertSame(83.3, $quality['Есть полная дата']['percent']);
        $this->assertSame(83.3, $quality['Указана страна']['percent']);
        $this->assertSame(0.0, $quality['Указано число особей']['percent']);
    }

    public function test_statistics_respect_filters(): void
    {
        $this->assertSame(4, $this->analytics()->summary(['country' => 'RU'])['total']);
        $this->assertSame(4, $this->analytics()->summary(['q' => 'lynx'])['total']);
        $this->assertSame(4, $this->analytics()->summary(['q' => 'рысь'])['total']);
        $this->assertSame(2, $this->analytics()->summary(['date_from' => '2024-01-01'])['total']);
        $this->assertSame(4, $this->analytics()->summary(['has_coordinates' => true])['total']);
        $this->assertSame(1, $this->analytics()->summary(['species_id' => $this->owl->id, 'country' => 'RU'])['total']);
    }

    public function test_empty_database_gives_zeroes_without_errors(): void
    {
        Observation::query()->delete();

        $report = $this->analytics()->report();

        $this->assertSame(0, $report['summary']['total']);
        $this->assertSame([], $report['byYear']['values']);
        $this->assertSame([], $report['topSpecies']);
        $this->assertSame(0.0, $report['quality'][0]['percent']);

        $this->get(route('dashboard'))->assertOk()->assertSee('В базе пока нет наблюдений');
        $this->get(route('analytics.index'))->assertOk();
    }

    public function test_last_import_is_the_latest_completed_one(): void
    {
        ImportBatch::factory()->create(['finished_at' => now()->subDays(3)]);
        $latest = ImportBatch::factory()->create(['finished_at' => now()->subDay()]);
        ImportBatch::factory()->create(['status' => ImportBatch::STATUS_FAILED, 'finished_at' => now()]);

        $this->assertTrue($this->analytics()->lastImport()->is($latest));
    }

    public function test_dashboard_shows_numbers_from_database(): void
    {
        $response = $this->get(route('dashboard'))->assertOk();

        $this->assertSame(6, $response->viewData('report')['summary']['total']);
        $response->assertSee('Наблюдения по годам')->assertSee('Качество данных');
    }

    public function test_analytics_endpoint_returns_filtered_json(): void
    {
        $this->getJson(route('analytics.data', ['country' => 'FI']))
            ->assertOk()
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('byYear.labels', ['2024'])
            ->assertJsonPath('countries.0.name', 'Финляндия')
            ->assertJsonStructure(['summary', 'byYear', 'byMonth', 'topSpecies', 'countries', 'classes', 'quality']);
    }

    public function test_analytics_endpoint_rejects_invalid_filters(): void
    {
        $this->getJson(route('analytics.data', ['country' => 'RUS']))->assertStatus(422)->assertJsonValidationErrors('country');

        $this->getJson(route('analytics.data', ['date_from' => '2024-05-01', 'date_to' => '2024-01-01']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('date_to');
    }

    public function test_analysis_filters_can_be_saved_and_deleted(): void
    {
        $this->post(route('analytics.save'), ['name' => 'Рысь в России', 'country' => 'ru', 'q' => 'Lynx'])
            ->assertRedirect(route('analytics.index', ['q' => 'Lynx', 'country' => 'RU']));

        $saved = SavedAnalysis::first();
        $this->assertSame('Рысь в России', $saved->name);
        $this->assertSame(['q' => 'Lynx', 'country' => 'RU'], $saved->filters);

        $this->get(route('analytics.index'))->assertSee('Рысь в России');

        $this->delete(route('analytics.destroy', $saved))->assertRedirect();
        $this->assertSame(0, SavedAnalysis::count());
    }

    public function test_saved_analysis_requires_a_name(): void
    {
        $this->post(route('analytics.save'), ['country' => 'RU'])->assertSessionHasErrors('name');

        $this->assertSame(0, SavedAnalysis::count());
    }
}
