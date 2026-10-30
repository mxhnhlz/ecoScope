<?php

namespace Tests\Feature;

use App\Models\Observation;
use App\Models\Species;
use App\Models\SpeciesName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Автодополнение видов: только реальные виды из базы, у которых есть наблюдения.
 */
class SpeciesSuggestTest extends TestCase
{
    use RefreshDatabase;

    private Species $lynx;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lynx = Species::factory()->create(['scientific_name' => 'Lynx lynx', 'vernacular_name_ru' => 'Обыкновенная рысь', 'class_name' => 'Mammalia']);
        Observation::factory()->for($this->lynx)->count(3)->create();
        SpeciesName::factory()->synonym()->for($this->lynx)->create(['name' => 'Felis lynx']);
    }

    public function test_species_are_found_by_russian_scientific_and_synonym_names(): void
    {
        foreach (['рысь', 'РЫС', 'lynx ly', 'Felis'] as $query) {
            $this->getJson(route('species.suggest', ['q' => $query]))
                ->assertOk()
                ->assertJsonPath('results.0.id', $this->lynx->id)
                ->assertJsonPath('results.0.name', 'Обыкновенная рысь')
                ->assertJsonPath('results.0.scientificName', 'Lynx lynx')
                ->assertJsonPath('results.0.observations', 3);
        }
    }

    public function test_species_with_same_russian_name_are_distinguished_by_id_and_latin_name(): void
    {
        $caracal = Species::factory()->create(['scientific_name' => 'Caracal caracal', 'vernacular_name_ru' => 'Обыкновенная рысь степная']);
        Observation::factory()->for($caracal)->create();

        $results = $this->getJson(route('species.suggest', ['q' => 'обыкновенная рысь']))->json('results');

        $this->assertCount(2, $results);
        // Сначала вид с бо́льшим числом наблюдений среди одинаково подходящих
        $this->assertSame([$this->lynx->id, $caracal->id], array_column($results, 'id'));
        $this->assertSame(['Lynx lynx', 'Caracal caracal'], array_column($results, 'scientificName'));
    }

    public function test_species_without_observations_are_not_suggested(): void
    {
        Species::factory()->create(['scientific_name' => 'Lynx rufus', 'vernacular_name_ru' => 'Рыжая рысь']);

        $this->assertCount(1, $this->getJson(route('species.suggest', ['q' => 'рысь']))->json('results'));
    }

    public function test_input_is_validated_and_special_characters_are_treated_as_text(): void
    {
        $this->getJson(route('species.suggest', ['q' => 'р']))->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->getJson(route('species.suggest', ['q' => str_repeat('a', 101)]))->assertUnprocessable();

        $this->getJson(route('species.suggest', ['q' => '%%']))->assertOk()->assertJsonCount(0, 'results');
        $this->getJson(route('species.suggest', ['q' => "' OR 1=1 --"]))->assertOk()->assertJsonCount(0, 'results');
    }

    public function test_names_with_html_are_returned_as_plain_json_strings(): void
    {
        $species = Species::factory()->create(['scientific_name' => 'Testus testus', 'vernacular_name_ru' => '<img src=x onerror=alert(1)>рысь']);
        Observation::factory()->for($species)->create();

        $response = $this->get(route('species.suggest', ['q' => 'onerror']));

        $response->assertOk()->assertHeader('Content-Type', 'application/json');
        $this->assertSame('<img src=x onerror=alert(1)>рысь', $response->json('results.0.name'));

        // На странице вида то же название экранировано
        $this->get(route('species.show', $species))->assertSee('&lt;img src=x onerror=alert(1)&gt;рысь', false);
    }

    public function test_selected_species_id_filters_analytics(): void
    {
        $owl = Species::factory()->create(['scientific_name' => 'Bubo bubo']);
        Observation::factory()->for($owl)->count(2)->create();

        $this->getJson(route('analytics.data', ['species_id' => $owl->id]))->assertJsonPath('summary.total', 2);

        $this->get(route('analytics.index', ['species_id' => $this->lynx->id]))
            ->assertOk()
            ->assertSee('value="'.$this->lynx->id.'"', false)
            ->assertSee('Обыкновенная рысь');
    }
}
