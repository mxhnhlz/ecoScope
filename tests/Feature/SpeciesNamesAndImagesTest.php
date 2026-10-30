<?php

namespace Tests\Feature;

use App\Models\Observation;
use App\Models\Species;
use App\Models\SpeciesName;
use App\Services\SpeciesImageFinder;
use App\Services\VernacularNameUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Русские названия (Wikidata и GBIF), синонимы и фотографии видов.
 */
class SpeciesNamesAndImagesTest extends TestCase
{
    use RefreshDatabase;

    private function fakeNames(array $vernacular, ?array $wikidataEntity = null, int $hits = 1): void
    {
        config(['ecoscope.wikidata.enabled' => true]);

        Http::fake([
            '*/species/*/vernacularNames*' => Http::response(['results' => $vernacular]),
            '*/species/*/synonyms*' => Http::response(['results' => [['canonicalName' => 'Felis lynx', 'scientificName' => 'Felis lynx Linnaeus, 1758']]]),
            'www.wikidata.org/*list=search*' => Http::response(['query' => ['search' => array_fill(0, $hits, ['title' => 'Q43375'])]]),
            'www.wikidata.org/*wbgetentities*' => Http::response(['entities' => ['Q43375' => $wikidataEntity]]),
        ]);
    }

    private function wikidataEntity(string $label, array $aliases = [], int $gbifKey = 2435240): array
    {
        return [
            'labels' => ['ru' => ['value' => $label], 'en' => ['value' => 'Eurasian lynx']],
            'aliases' => ['ru' => array_map(fn ($alias) => ['value' => $alias], $aliases)],
            'claims' => ['P846' => [['mainsnak' => ['datavalue' => ['value' => (string) $gbifKey]]]]],
        ];
    }

    public function test_wikidata_label_is_preferred_and_all_variants_are_stored(): void
    {
        $species = Species::factory()->create(['gbif_taxon_key' => 2435240, 'scientific_name' => 'Lynx lynx']);

        $this->fakeNames(
            [['vernacularName' => 'Европейская рысь', 'language' => 'rus'], ['vernacularName' => 'Eurasian Lynx', 'language' => 'eng']],
            $this->wikidataEntity('обыкновенная рысь', ['Рысь', 'Lynx lynx']),
        );

        $this->assertTrue(app(VernacularNameUpdater::class)->update($species));

        $species->refresh();
        $this->assertSame('Обыкновенная рысь', $species->vernacular_name_ru);
        $this->assertSame('wikidata', $species->vernacular_name_ru_source);
        $this->assertSame('Eurasian Lynx', $species->vernacular_name);

        // Варианты хранятся раздельно: язык, вид названия и источник
        $names = $species->names()->get();
        $this->assertTrue($names->contains(fn ($name) => $name->name === 'Европейская рысь' && $name->language === 'rus' && $name->source === 'gbif'));
        $this->assertTrue($names->contains(fn ($name) => $name->name === 'Рысь' && $name->source === 'wikidata'));
        $this->assertTrue($names->contains(fn ($name) => $name->name === 'Felis lynx' && $name->kind === SpeciesName::KIND_SYNONYM && $name->language === null));
        // Латинский псевдоним из Wikidata не считается русским названием
        $this->assertFalse($names->contains('name', 'Lynx lynx'));

        // Повторное обновление не создаёт дублей
        app(VernacularNameUpdater::class)->update($species);
        $this->assertSame($names->count(), $species->names()->count());

        // По синониму и по альтернативному русскому названию вид находится в поиске
        Observation::factory()->for($species)->create();
        $this->assertSame([$species->id], Species::search('felis lyn')->pluck('id')->all());
        $this->assertSame([$species->id], Species::search('европейская')->pluck('id')->all());
    }

    public function test_latin_wikidata_label_falls_back_to_gbif(): void
    {
        $species = Species::factory()->create(['gbif_taxon_key' => 2435240, 'scientific_name' => 'Lynx lynx']);

        // Метка Wikidata записана латиницей — это не русское название
        $this->fakeNames([['vernacularName' => 'рысь', 'language' => 'rus']], $this->wikidataEntity('Lynx lynx'));
        app(VernacularNameUpdater::class)->update($species);
        $this->assertSame('Рысь', $species->refresh()->vernacular_name_ru);
        $this->assertSame('gbif', $species->vernacular_name_ru_source);
    }

    public function test_ambiguous_wikidata_match_is_ignored(): void
    {
        // С ключом GBIF связаны два элемента Wikidata — их метки не используются
        $species = Species::factory()->create(['gbif_taxon_key' => 2435241]);
        $this->fakeNames([], $this->wikidataEntity('рысь', gbifKey: 2435241), hits: 2);

        app(VernacularNameUpdater::class)->update($species);

        $this->assertNull($species->refresh()->vernacular_name_ru);
    }

    public function test_missing_names_are_not_invented(): void
    {
        $species = Species::factory()->create(['scientific_name' => 'Phytoplasma pini']);
        $this->fakeNames([], null, hits: 0);

        app(VernacularNameUpdater::class)->update($species);

        $species->refresh();
        $this->assertNull($species->vernacular_name_ru);
        $this->assertSame('Phytoplasma pini', $species->display_name);
        $this->assertFalse($species->has_common_name);
    }

    public function test_image_is_taken_only_from_records_of_the_same_species_with_open_license(): void
    {
        $species = Species::factory()->create(['gbif_taxon_key' => 2435240]);

        Http::fake(['*/occurrence/search*' => Http::response($this->gbifPage([
            // Другое животное (кошка) — не подходит
            $this->gbifRecord(['key' => 10, 'speciesKey' => 2435022, 'media' => [['type' => 'StillImage', 'identifier' => 'https://example.org/cat.jpg', 'license' => 'http://creativecommons.org/licenses/by/4.0/']]]),
            // Тот же вид, но лицензия «без производных» и аудио — не подходят
            $this->gbifRecord(['key' => 11, 'media' => [
                ['type' => 'StillImage', 'identifier' => 'https://example.org/nd.jpg', 'license' => 'http://creativecommons.org/licenses/by-nc-nd/4.0/'],
                ['type' => 'Sound', 'identifier' => 'https://example.org/lynx.mp3', 'license' => 'http://creativecommons.org/licenses/by/4.0/'],
            ]]),
            $this->gbifRecord(['key' => 12, 'media' => [['type' => 'StillImage', 'identifier' => 'https://example.org/lynx.jpg', 'license' => 'http://creativecommons.org/licenses/by-nc/4.0/', 'creator' => 'Olli', 'references' => 'https://www.inaturalist.org/photos/1']]]),
        ]))]);

        $this->assertTrue(app(SpeciesImageFinder::class)->update($species));

        $species->refresh();
        $this->assertSame('https://example.org/lynx.jpg', $species->image_url);
        $this->assertStringContainsString('/image/cache/500x/occurrence/12/media/'.md5('https://example.org/lynx.jpg'), $species->image_thumbnail_url);
        $this->assertSame('© Olli · CC BY-NC 4.0', $species->image_attribution);
        $this->assertSame(12, $species->image_occurrence_key);
        $this->assertNotNull($species->image_checked_at);
    }

    public function test_species_without_photo_shows_placeholder(): void
    {
        $species = Species::factory()->create(['scientific_name' => 'Nostoc commune']);
        Observation::factory()->for($species)->create();

        Http::fake(['*/occurrence/search*' => Http::response($this->gbifPage([]))]);
        app(SpeciesImageFinder::class)->update($species);

        $this->assertFalse($species->refresh()->has_image);
        $this->assertNotNull($species->image_checked_at);

        $this->get(route('species.index'))->assertOk()->assertSee('Фото нет')->assertDontSee('data-photo-fallback', false);
    }

    public function test_cards_show_russian_name_first_and_attribution(): void
    {
        $species = Species::factory()->create([
            'scientific_name' => 'Lynx lynx', 'vernacular_name_ru' => 'Обыкновенная рысь', 'class_name' => 'Mammalia',
            'image_url' => 'https://example.org/lynx.jpg', 'image_thumbnail_url' => 'https://api.gbif.org/v1/image/cache/500x/occurrence/1/media/x',
            'image_creator' => 'Olli', 'image_license' => 'http://creativecommons.org/licenses/by-nc/4.0/',
        ]);
        Observation::factory()->for($species)->count(5)->create();

        $this->get(route('species.index'))
            ->assertOk()
            ->assertSeeInOrder(['Обыкновенная рысь', 'Lynx lynx', '5', 'наблюдений'])
            ->assertSee('© Olli · CC BY-NC 4.0')
            ->assertSee('data-photo-fallback', false);

        $this->get(route('species.show', $species))->assertOk()->assertSeeInOrder(['Обыкновенная рысь', 'Lynx lynx'])->assertSee('Фото из наблюдения в GBIF');
    }

    public function test_pages_do_not_request_names_or_images_when_opened(): void
    {
        $species = Species::factory()->create();
        Observation::factory()->for($species)->create();

        $this->get(route('species.index'))->assertOk();
        $this->get(route('species.show', $species))->assertOk();

        Http::assertNothingSent();
    }

    public function test_artisan_command_enriches_unchecked_species(): void
    {
        $species = Species::factory()->create(['gbif_taxon_key' => 2435240]);

        Http::fake([
            '*/species/*/vernacularNames*' => Http::response(['results' => [['vernacularName' => 'рысь', 'language' => 'rus']]]),
            '*/species/*/synonyms*' => Http::response(['results' => []]),
            '*/occurrence/search*' => Http::response($this->gbifPage([])),
        ]);

        $this->artisan('ecoscope:enrich-species')->assertSuccessful();

        $species->refresh();
        $this->assertSame('Рысь', $species->vernacular_name_ru);
        $this->assertNotNull($species->image_checked_at);
    }
}
