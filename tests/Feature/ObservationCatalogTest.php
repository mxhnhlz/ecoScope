<?php

namespace Tests\Feature;

use App\Models\Observation;
use App\Models\Species;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Каталог наблюдений: фильтрация, сортировка, пагинация, избранное, карта.
 */
class ObservationCatalogTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Идентификаторы GBIF наблюдений, попавших на страницу каталога.
     */
    private function listedKeys(array $query = []): array
    {
        $response = $this->get(route('observations.index', $query))->assertOk();

        return $response->viewData('observations')->pluck('gbif_key')->all();
    }

    public function test_catalog_can_be_searched_by_scientific_and_common_name(): void
    {
        $lynx = Species::factory()->create(['scientific_name' => 'Lynx lynx', 'vernacular_name_ru' => 'Европейская рысь']);
        $owl = Species::factory()->create(['scientific_name' => 'Bubo bubo']);

        Observation::factory()->for($lynx)->create(['gbif_key' => 1]);
        Observation::factory()->for($owl)->create(['gbif_key' => 2]);

        $this->assertSame([1], $this->listedKeys(['q' => 'lynx']));
        $this->assertSame([1], $this->listedKeys(['q' => 'LYNX LY']));
        $this->assertSame([1], $this->listedKeys(['q' => 'рысь']));
        $this->assertSame([2], $this->listedKeys(['q' => 'bubo']));
        $this->assertSame([], $this->listedKeys(['q' => 'нет такого вида']));
    }

    public function test_percent_sign_in_search_is_treated_as_text(): void
    {
        Observation::factory()->create();

        $this->assertSame([], $this->listedKeys(['q' => '%']));
    }

    public function test_catalog_can_be_filtered_by_country_date_and_other_fields(): void
    {
        Observation::factory()->onDate('2023-02-01')->create(['gbif_key' => 1, 'country_code' => 'RU']);
        Observation::factory()->onDate('2024-06-15')->create(['gbif_key' => 2, 'country_code' => 'FI', 'basis_of_record' => 'PRESERVED_SPECIMEN']);
        Observation::factory()->onDate('2024-09-30')->withoutCoordinates()->create(['gbif_key' => 3, 'country_code' => 'RU', 'is_favorite' => true]);

        $this->assertEqualsCanonicalizing([1, 3], $this->listedKeys(['country' => 'RU']));
        $this->assertEqualsCanonicalizing([2, 3], $this->listedKeys(['date_from' => '2024-01-01']));
        $this->assertSame([2], $this->listedKeys(['date_from' => '2024-01-01', 'date_to' => '2024-06-30']));
        $this->assertSame([2], $this->listedKeys(['basis' => 'PRESERVED_SPECIMEN']));
        $this->assertEqualsCanonicalizing([1, 2], $this->listedKeys(['has_coordinates' => 1]));
        $this->assertSame([3], $this->listedKeys(['favorites' => 1]));
        $this->assertSame([3], $this->listedKeys(['country' => 'RU', 'date_from' => '2024-01-01']));
    }

    public function test_catalog_can_be_sorted(): void
    {
        $a = Species::factory()->create(['scientific_name' => 'Alces alces']);
        $z = Species::factory()->create(['scientific_name' => 'Zootoca vivipara']);

        Observation::factory()->for($z)->onDate('2022-01-01')->create(['gbif_key' => 1]);
        Observation::factory()->for($a)->onDate('2024-01-01')->create(['gbif_key' => 2]);
        Observation::factory()->for($a)->withoutDate()->create(['gbif_key' => 3]);

        // По умолчанию — сначала новые, записи без даты в конце
        $this->assertSame([2, 1, 3], $this->listedKeys());
        $this->assertSame([1, 2, 3], $this->listedKeys(['sort' => 'date', 'direction' => 'asc']));
        $this->assertSame([2, 3, 1], $this->listedKeys(['sort' => 'species', 'direction' => 'asc']));
        $this->assertSame([1, 2, 3], $this->listedKeys(['sort' => 'species', 'direction' => 'desc']));
    }

    public function test_catalog_is_paginated_and_keeps_filters_in_links(): void
    {
        Observation::factory()->count(30)->create(['country_code' => 'RU']);
        Observation::factory()->count(3)->create(['country_code' => 'FI']);

        $firstPage = $this->get(route('observations.index', ['country' => 'RU']))->assertOk()->viewData('observations');

        $this->assertCount(25, $firstPage);
        $this->assertSame(30, $firstPage->total());
        $this->assertStringContainsString('country=RU', $firstPage->nextPageUrl());

        $secondPage = $this->get(route('observations.index', ['country' => 'RU', 'page' => 2]))->assertOk()->viewData('observations');

        $this->assertCount(5, $secondPage);
        $this->assertEmpty(array_intersect($firstPage->pluck('id')->all(), $secondPage->pluck('id')->all()));
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->get(route('observations.index', ['country' => 'RUS']))->assertSessionHasErrors('country');
        $this->get(route('observations.index', ['sort' => 'password']))->assertSessionHasErrors('sort');
        $this->get(route('observations.index', ['direction' => 'asc; DROP TABLE observations']))->assertSessionHasErrors('direction');
        $this->get(route('observations.index', ['date_from' => 'вчера']))->assertSessionHasErrors('date_from');
        $this->get(route('observations.index', ['date_from' => '2024-02-01', 'date_to' => '2024-01-01']))->assertSessionHasErrors('date_to');
    }

    public function test_empty_states_are_shown(): void
    {
        $this->get(route('observations.index'))->assertOk()->assertSee('Каталог пока пуст');

        Observation::factory()->create(['country_code' => 'RU']);

        $this->get(route('observations.index', ['country' => 'FI']))->assertOk()->assertSee('Ничего не найдено');
    }

    public function test_observation_page_shows_details_and_source_links(): void
    {
        $observation = Observation::factory()->create([
            'gbif_key' => 4000000001,
            'source_url' => 'https://www.inaturalist.org/observations/1',
            'dataset_name' => 'Тестовый набор данных',
        ]);

        $this->get(route('observations.show', $observation))
            ->assertOk()
            ->assertSee($observation->species->scientific_name)
            ->assertSee('https://www.gbif.org/occurrence/4000000001')
            ->assertSee('https://www.inaturalist.org/observations/1')
            ->assertSee('Тестовый набор данных')
            ->assertSee('CC BY 4.0');

        $this->get(route('observations.show', 999999))->assertNotFound();
    }

    public function test_observation_can_be_added_to_and_removed_from_favorites(): void
    {
        $observation = Observation::factory()->create();

        $this->post(route('observations.favorite', $observation))->assertRedirect();
        $this->assertTrue($observation->refresh()->is_favorite);

        $this->get(route('favorites.index'))->assertOk()->assertSee($observation->species->scientific_name);

        $this->post(route('observations.favorite', $observation));
        $this->assertFalse($observation->refresh()->is_favorite);
    }

    public function test_map_returns_only_points_with_coordinates_and_respects_limit(): void
    {
        config(['ecoscope.map_point_limit' => 2]);

        Observation::factory()->count(3)->create(['country_code' => 'RU']);
        Observation::factory()->withoutCoordinates()->create(['country_code' => 'RU']);
        Observation::factory()->create(['country_code' => 'FI']);

        $this->getJson(route('map.points', ['country' => 'RU']))
            ->assertOk()
            ->assertJsonPath('total', 3)
            ->assertJsonPath('limit', 2)
            ->assertJsonCount(2, 'points')
            ->assertJsonStructure(['points' => [['id', 'lat', 'lng', 'name', 'date', 'country', 'url']]]);

        $this->get(route('map.index'))->assertOk();
    }
}
