<?php

namespace Tests\Feature;

use App\Models\Observation;
use App\Models\Species;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Каталог видов, страница вида и обновление названий.
 */
class SpeciesCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_species_list_shows_observation_counts_and_can_be_searched(): void
    {
        $lynx = Species::factory()->create(['scientific_name' => 'Lynx lynx', 'vernacular_name_ru' => 'Европейская рысь', 'class_name' => 'Mammalia']);
        $owl = Species::factory()->create(['scientific_name' => 'Bubo bubo', 'vernacular_name_ru' => 'Филин', 'class_name' => 'Aves']);

        Observation::factory()->for($lynx)->count(3)->create();
        Observation::factory()->for($owl)->create();

        $species = $this->get(route('species.index'))->assertOk()->viewData('species');

        // По умолчанию первым идёт вид с наибольшим числом наблюдений
        $this->assertSame(['Lynx lynx', 'Bubo bubo'], $species->pluck('scientific_name')->all());
        $this->assertSame([3, 1], $species->pluck('observations_count')->all());

        // Сортировка по названию, которое видит пользователь: «Европейская рысь» раньше «Филина»
        $byName = $this->get(route('species.index', ['sort' => 'name']))->viewData('species');
        $this->assertSame(['Lynx lynx', 'Bubo bubo'], $byName->pluck('scientific_name')->all());

        $found = $this->get(route('species.index', ['q' => 'рысь']))->viewData('species');
        $this->assertSame(['Lynx lynx'], $found->pluck('scientific_name')->all());

        $birds = $this->get(route('species.index', ['class' => 'Aves']))->viewData('species');
        $this->assertSame(['Bubo bubo'], $birds->pluck('scientific_name')->all());
    }

    public function test_species_page_shows_statistics(): void
    {
        $species = Species::factory()->create(['scientific_name' => 'Lynx lynx', 'family' => 'Felidae']);

        Observation::factory()->for($species)->onDate('2021-04-01')->create(['country_code' => 'RU']);
        Observation::factory()->for($species)->onDate('2024-04-01')->create(['country_code' => 'FI']);

        $response = $this->get(route('species.show', $species))->assertOk();

        $response->assertSee('Felidae')->assertSee('2021–2024')->assertSee('Финляндия');
        $this->assertSame(2, $response->viewData('summary')['total']);

        $this->get(route('species.show', 999999))->assertNotFound();
    }

    public function test_species_can_be_added_to_favorites(): void
    {
        $species = Species::factory()->create();

        $this->post(route('species.favorite', $species))->assertRedirect();
        $this->assertTrue($species->refresh()->is_favorite);

        $favorites = $this->get(route('species.index', ['favorites' => 1]))->viewData('species');
        $this->assertCount(1, $favorites);
    }

    public function test_names_can_be_refreshed_from_gbif(): void
    {
        $species = Species::factory()->create(['gbif_taxon_key' => 2435240]);

        Http::fake([
            '*/species/2435240/vernacularNames*' => Http::response(['results' => [
                ['vernacularName' => 'Lince', 'language' => 'spa'],
                ['vernacularName' => 'рысь обыкновенная', 'language' => 'rus'],
            ]]),
            '*/species/2435240/synonyms*' => Http::response(['results' => []]),
            '*/occurrence/search*' => Http::response($this->gbifPage([])),
        ]);

        $this->post(route('species.names', $species))->assertSessionHas('success');

        $species->refresh();
        $this->assertSame('Рысь обыкновенная', $species->vernacular_name_ru);
        $this->assertNull($species->vernacular_name);
        $this->assertNotNull($species->names_checked_at);
    }

    public function test_name_refresh_reports_gbif_failure(): void
    {
        $species = Species::factory()->create(['vernacular_name_ru' => 'Старое название']);

        Http::fake(['*' => Http::response('error', 500)]);

        $this->post(route('species.names', $species))->assertSessionHas('error');

        $this->assertSame('Старое название', $species->refresh()->vernacular_name_ru);
    }
}
