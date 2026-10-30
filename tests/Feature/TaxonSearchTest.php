<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\Observation;
use App\Models\Species;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Number;
use Tests\TestCase;

/**
 * Поиск таксонов через GBIF Species API и импорт наблюдений выбранного вида.
 * Все ответы GBIF поддельные.
 */
class TaxonSearchTest extends TestCase
{
    use RefreshDatabase;

    private function fakeSearch(array $results, ?int $count = null, array $facets = []): void
    {
        Http::fake([
            '*/species/search*' => Http::response(['count' => $count ?? count($results), 'results' => $results]),
            '*/species/match*' => Http::response(['matchType' => 'NONE']),
            '*/occurrence/search*' => Http::response(['count' => 0, 'results' => [], 'facets' => [['field' => 'SPECIES_KEY', 'counts' => $facets]]]),
        ]);
    }

    public function test_search_shows_taxa_with_russian_name_rank_key_and_counts(): void
    {
        $this->fakeSearch(
            [$this->gbifTaxon(), $this->gbifTaxon(['key' => 2435246, 'scientificName' => 'Lynx rufus (Schreber, 1777)', 'canonicalName' => 'Lynx rufus', 'vernacularNames' => []])],
            facets: [['name' => '2435240', 'count' => 120081]],
        );

        $local = Species::factory()->create(['gbif_taxon_key' => 2435240, 'scientific_name' => 'Lynx lynx']);
        Observation::factory()->for($local)->count(2)->create();

        $response = $this->get(route('import.index', ['q' => 'рысь']))->assertOk();

        $response->assertSee('Рысь')->assertSee('Lynx lynx (Linnaeus, 1758)')->assertSee('Lynx rufus')
            ->assertSee('ключ 2435240')->assertSee(Number::format(120081));

        $search = $response->viewData('search');
        $this->assertSame(2, $search['total']);
        $this->assertSame('вид', $search['results'][0]['rankLabel']);
        $this->assertSame($local->id, $search['results'][0]['localId']);
        $this->assertSame(2, $search['results'][0]['localObservations']);
        // У второго вида в GBIF нет наблюдений — импортировать его нельзя
        $this->assertSame(0, $search['results'][1]['gbifOccurrences']);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/species/search')
            && ($request['q'] ?? null) === 'рысь' && ($request['rank'] ?? null) === 'SPECIES');

        // Подсчёт наблюдений для всей страницы — одним запросом с повторяющимся speciesKey
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'speciesKey=2435240&speciesKey=2435246')
            && ($request['facet'] ?? null) === 'speciesKey');
    }

    public function test_repeated_search_is_served_from_cache(): void
    {
        $this->fakeSearch([$this->gbifTaxon()]);

        $this->get(route('import.index', ['q' => 'Lynx']))->assertOk();
        $this->get(route('import.index', ['q' => 'lynx']))->assertOk();

        Http::assertSentCount(2); // поиск и подсчёт — только при первом обращении
    }

    public function test_misspelled_name_offers_fuzzy_suggestion(): void
    {
        Http::fake([
            '*/species/search*' => Http::response(['count' => 0, 'results' => []]),
            '*/species/match*' => Http::response(['usageKey' => 2435240, 'canonicalName' => 'Lynx lynx', 'rank' => 'SPECIES', 'matchType' => 'FUZZY']),
            '*/occurrence/search*' => Http::response(['count' => 0, 'results' => [], 'facets' => []]),
        ]);

        $this->get(route('import.index', ['q' => 'Lynx lyns']))
            ->assertOk()
            ->assertSee('Вид не найден')
            ->assertSee('Возможно, вы имели в виду')
            ->assertSee('Lynx lynx');
    }

    public function test_gbif_errors_during_search_are_shown(): void
    {
        Http::fake(['*' => Http::response('busy', 429)]);

        $this->get(route('import.index', ['q' => 'рысь']))
            ->assertOk()
            ->assertSee('GBIF временно ограничил число запросов');
    }

    public function test_search_query_is_validated(): void
    {
        $this->get(route('import.index', ['q' => 'a']))->assertSessionHasErrors('q');
        $this->get(route('import.index', ['taxon' => 'abc']))->assertSessionHasErrors('taxon');

        Http::assertNothingSent();
    }

    public function test_selected_taxon_is_imported_by_taxon_key(): void
    {
        Http::fake([
            '*/species/2435240/vernacularNames*' => Http::response(['results' => [['vernacularName' => 'Рысь', 'language' => 'rus']]]),
            '*/species/2435240/synonyms*' => Http::response(['results' => [['canonicalName' => 'Felis lynx']]]),
            '*/species/2435240*' => Http::response($this->gbifTaxon()),
            '*/occurrence/search*mediaType=StillImage*' => Http::response($this->gbifPage([])),
            '*/occurrence/search*limit=0*' => Http::response(['count' => 5, 'results' => [], 'facets' => [['counts' => [['name' => '2435240', 'count' => 5]]]]]),
            '*/occurrence/search*' => Http::response($this->gbifPage([
                $this->gbifRecord(['key' => 1]),
                $this->gbifRecord(['key' => 2]),
            ], count: 5)),
        ]);

        $existing = Species::factory()->create(['gbif_taxon_key' => 2435240, 'scientific_name' => 'Lynx lynx']);
        Observation::factory()->for($existing)->create(['gbif_key' => 1]);

        $this->post(route('import.store'), ['taxon_key' => 2435240, 'limit' => 100])->assertRedirect(route('import.index'));

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/occurrence/search')
            && ($request['taxonKey'] ?? null) === '2435240' && ! isset($request['scientificName']));

        $batch = ImportBatch::first();
        $this->assertSame(ImportBatch::STATUS_COMPLETED, $batch->status);
        $this->assertSame('Lynx lynx', $batch->parameters['taxon_name']);
        $this->assertSame(5, $batch->total_found);
        $this->assertSame(2, $batch->fetched_count);
        $this->assertSame(1, $batch->added_count);
        $this->assertSame(1, $batch->duplicate_count); // запись 1 уже была в базе

        $existing->refresh();
        $this->assertSame('Рысь', $existing->vernacular_name_ru);
        $this->assertTrue($existing->names()->where('name', 'Felis lynx')->exists());

        $this->followRedirects($this->get(route('import.index')))->assertOk();
    }

    public function test_synonym_is_resolved_to_accepted_species(): void
    {
        Http::fake([
            '*/species/7746899*' => Http::response($this->gbifTaxon(['key' => 7746899, 'acceptedKey' => 2435240, 'taxonomicStatus' => 'HOMOTYPIC_SYNONYM'])),
            '*/species/2435240/*' => Http::response(['results' => []]),
            '*/species/2435240*' => Http::response($this->gbifTaxon()),
            '*/occurrence/search*' => Http::response(['count' => 0, 'results' => [], 'facets' => []]),
        ]);

        $this->post(route('import.store'), ['taxon_key' => 7746899, 'limit' => 10]);

        $this->assertSame(2435240, ImportBatch::first()->parameters['taxon_key']);
        Http::assertSent(fn (Request $request) => ($request['taxonKey'] ?? null) === '2435240');
    }

    public function test_non_species_and_unknown_taxa_are_rejected(): void
    {
        Http::fake([
            '*/species/2435022*' => Http::response($this->gbifTaxon(['key' => 2435022, 'rank' => 'GENUS', 'canonicalName' => 'Felis'])),
            '*/species/999*' => Http::response(['error' => 'not found'], 404),
        ]);

        $this->post(route('import.store'), ['taxon_key' => 2435022, 'limit' => 10]);
        $this->post(route('import.store'), ['taxon_key' => 999, 'limit' => 10]);

        $batches = ImportBatch::orderBy('id')->get();
        $this->assertSame(ImportBatch::STATUS_FAILED, $batches[0]->status);
        $this->assertStringContainsString('ранг «род»', $batches[0]->error_message);
        $this->assertStringContainsString('не найден в GBIF', $batches[1]->error_message);

        // Наблюдения при этом не запрашивались
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/occurrence/search'));
        $this->assertSame(0, Observation::count());
    }

    public function test_selected_taxon_without_observations_explains_why(): void
    {
        Http::fake([
            '*/species/5000*' => Http::response($this->gbifTaxon(['key' => 5000, 'canonicalName' => 'Rarus rarissimus', 'scientificName' => 'Rarus rarissimus', 'vernacularNames' => []])),
            '*/occurrence/search*' => Http::response(['count' => 0, 'results' => [], 'facets' => [['counts' => []]]]),
        ]);

        $this->get(route('import.index', ['taxon' => 5000]))
            ->assertOk()
            ->assertSee('Rarus rarissimus')
            ->assertSee('записей о его наблюдениях в GBIF нет');
    }
}
