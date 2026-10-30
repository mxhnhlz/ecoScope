<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\Observation;
use App\Models\Species;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Импорт из GBIF. Все ответы GBIF поддельные — настоящие запросы не отправляются.
 */
class ImportTest extends TestCase
{
    use RefreshDatabase;

    private array $validForm = ['scientific_name' => 'Lynx lynx', 'country' => 'RU', 'limit' => 100];

    public function test_successful_import_saves_observations_species_and_history(): void
    {
        $this->fakeGbif(
            $this->gbifPage([
                $this->gbifRecord(['key' => 1001]),
                $this->gbifRecord(['key' => 1002, 'year' => 2023, 'month' => 6, 'day' => 2]),
            ], count: 603),
            [
                ['vernacularName' => 'Eurasian Lynx', 'language' => 'eng'],
                ['vernacularName' => 'европейская рысь', 'language' => 'rus'],
            ],
        );

        $response = $this->post(route('import.store'), $this->validForm);

        $response->assertRedirect(route('import.index'));

        $this->assertSame(2, Observation::count());
        $this->assertSame(1, Species::count());

        $species = Species::first();
        $this->assertSame('Lynx lynx', $species->scientific_name);
        $this->assertSame('Европейская рысь', $species->vernacular_name_ru);
        $this->assertSame('Eurasian Lynx', $species->vernacular_name);

        $observation = Observation::where('gbif_key', 1001)->first();
        $this->assertSame('2024-01-10', $observation->event_date->toDateString());
        $this->assertSame('RU', $observation->country_code);
        $this->assertSame('https://www.inaturalist.org/observations/1', $observation->source_url);
        $this->assertSame('CC BY-NC 4.0', $observation->license_label);

        $batch = ImportBatch::first();
        $this->assertSame(ImportBatch::STATUS_COMPLETED, $batch->status);
        $this->assertSame(603, $batch->total_found);
        $this->assertSame(2, $batch->fetched_count);
        $this->assertSame(2, $batch->added_count);
        $this->assertSame(0, $batch->skipped_count);
        $this->assertSame($batch->id, $observation->import_batch_id);

        // Страница результата показывает итог импорта
        $this->followRedirects($response)->assertSee('Импорт завершён')->assertSee('добавлено в базу');
    }

    public function test_form_parameters_are_sent_to_gbif(): void
    {
        $this->fakeGbif($this->gbifPage([]));

        $this->post(route('import.store'), [
            'scientific_name' => 'Lynx lynx',
            'country' => 'ru',
            'date_from' => '2020-01-01',
            'date_to' => '2021-12-31',
            'limit' => 50,
            'only_with_coordinates' => '1',
        ]);

        Http::assertSent(function (Request $request) {
            return str_contains($request->url(), '/occurrence/search')
                && $request['scientificName'] === 'Lynx lynx'
                && $request['country'] === 'RU'
                && $request['eventDate'] === '2020-01-01,2021-12-31'
                && $request['hasCoordinate'] === 'true'
                && (int) $request['limit'] === 50;
        });
    }

    public function test_records_with_missing_fields_are_saved_with_empty_values(): void
    {
        $this->fakeGbif($this->gbifPage([
            // Нет координат, даты, страны и лицензии
            ['key' => 2001, 'taxonKey' => 212, 'scientificName' => 'Aves', 'taxonRank' => 'CLASS'],
            // Нет идентификатора записи — сохранить нельзя
            ['speciesKey' => 2435240, 'species' => 'Lynx lynx'],
        ]));

        $this->post(route('import.store'), $this->validForm);

        $this->assertSame(1, Observation::count());

        $observation = Observation::first();
        $this->assertNull($observation->latitude);
        $this->assertNull($observation->event_date);
        $this->assertNull($observation->country_code);
        $this->assertNull($observation->date_label);
        $this->assertSame('CLASS', $observation->species->taxon_rank);

        $batch = ImportBatch::first();
        $this->assertSame(1, $batch->added_count);
        $this->assertSame(1, $batch->invalid_count);

        // Страницы с неполной записью открываются без ошибок
        $this->get(route('observations.show', $observation))->assertOk()->assertSee('Координаты не указаны');
        $this->get(route('observations.index'))->assertOk();
    }

    public function test_same_observation_is_not_saved_twice(): void
    {
        $page = $this->gbifPage([
            $this->gbifRecord(['key' => 3001]),
            $this->gbifRecord(['key' => 3002]),
            $this->gbifRecord(['key' => 3002]), // повтор внутри одного ответа
        ]);

        $this->fakeGbif($page);

        $this->post(route('import.store'), $this->validForm);
        $this->post(route('import.store'), $this->validForm);

        $this->assertSame(2, Observation::count());
        $this->assertSame(1, Species::count());

        [$first, $second] = ImportBatch::orderBy('id')->get();

        $this->assertSame(2, $first->added_count);
        $this->assertSame(1, $first->duplicate_count);
        $this->assertSame(0, $second->added_count);
        $this->assertSame(3, $second->duplicate_count);
    }

    public function test_import_loads_several_pages_and_respects_the_limit(): void
    {
        config(['ecoscope.gbif.page_size' => 2]);

        Http::fake([
            '*/occurrence/search*' => Http::sequence()
                ->push($this->gbifPage([$this->gbifRecord(['key' => 1]), $this->gbifRecord(['key' => 2])], count: 10, endOfRecords: false))
                ->push($this->gbifPage([$this->gbifRecord(['key' => 3])], count: 10, endOfRecords: false)),
            '*/species/*/vernacularNames*' => Http::response(['results' => []]),
        ]);

        $this->post(route('import.store'), ['country' => 'RU', 'limit' => 3]);

        $this->assertSame(3, Observation::count());
        $this->assertSame(3, ImportBatch::first()->fetched_count);

        // Второй запрос просит только одну недостающую запись, начиная с третьей
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/occurrence/search')
            && (int) $request['offset'] === 2 && (int) $request['limit'] === 1);
    }

    public function test_gbif_server_error_is_recorded_and_shown_to_user(): void
    {
        Http::fake(['*' => Http::response('Service Unavailable', 503)]);

        $response = $this->post(route('import.store'), $this->validForm);

        $this->assertSame(0, Observation::count());

        $batch = ImportBatch::first();
        $this->assertSame(ImportBatch::STATUS_FAILED, $batch->status);
        $this->assertStringContainsString('503', $batch->error_message);
        $this->assertNotNull($batch->finished_at);

        $this->followRedirects($response)->assertOk()->assertSee('Импорт завершился с ошибкой');
    }

    public function test_gbif_timeout_is_handled(): void
    {
        Http::fake(fn () => throw new ConnectionException('Operation timed out'));

        $this->post(route('import.store'), $this->validForm)->assertRedirect(route('import.index'));

        $batch = ImportBatch::first();
        $this->assertSame(ImportBatch::STATUS_FAILED, $batch->status);
        $this->assertStringContainsString('не ответил вовремя', $batch->error_message);
        $this->assertSame(0, Observation::count());
    }

    public function test_unexpected_response_format_is_handled(): void
    {
        Http::fake(['*' => Http::response('<html>не JSON</html>', 200)]);

        $this->post(route('import.store'), $this->validForm);

        $this->assertSame(ImportBatch::STATUS_FAILED, ImportBatch::first()->status);
    }

    public function test_failed_name_lookup_does_not_break_import(): void
    {
        Http::fake([
            '*/occurrence/search*' => Http::response($this->gbifPage([$this->gbifRecord()])),
            '*/species/*/vernacularNames*' => Http::response('error', 500),
        ]);

        $this->post(route('import.store'), $this->validForm);

        $this->assertSame(ImportBatch::STATUS_COMPLETED, ImportBatch::first()->status);
        $this->assertSame(1, Observation::count());
        $this->assertNull(Species::first()->vernacular_name_ru);
    }

    public function test_import_parameters_are_validated(): void
    {
        Http::fake();

        // Не указаны ни название, ни страна
        $this->post(route('import.store'), ['limit' => 100])
            ->assertSessionHasErrors(['scientific_name', 'country']);

        // Слишком много записей, ноль и не число
        $tooMany = config('ecoscope.gbif.max_records') + 1;
        $this->post(route('import.store'), ['country' => 'RU', 'limit' => $tooMany])->assertSessionHasErrors('limit');
        $this->post(route('import.store'), ['country' => 'RU', 'limit' => 0])->assertSessionHasErrors('limit');
        $this->post(route('import.store'), ['country' => 'RU', 'limit' => 'много'])->assertSessionHasErrors('limit');
        $this->post(route('import.store'), ['country' => 'RU'])->assertSessionHasErrors('limit');

        // Несуществующая страна и недопустимые символы в названии
        $this->post(route('import.store'), ['country' => 'XX', 'limit' => 10])->assertSessionHasErrors('country');
        $this->post(route('import.store'), ['scientific_name' => 'Lynx<script>', 'limit' => 10])->assertSessionHasErrors('scientific_name');

        // Перепутанные и будущие даты
        $this->post(route('import.store'), ['country' => 'RU', 'limit' => 10, 'date_from' => '2024-05-01', 'date_to' => '2024-01-01'])
            ->assertSessionHasErrors('date_to');
        $this->post(route('import.store'), ['country' => 'RU', 'limit' => 10, 'date_from' => now()->addYear()->toDateString()])
            ->assertSessionHasErrors('date_from');

        // При ошибках валидации импорт не запускается и GBIF не вызывается
        $this->assertSame(0, ImportBatch::count());
        Http::assertNothingSent();
    }

    public function test_only_end_date_is_accepted(): void
    {
        $this->fakeGbif($this->gbifPage([]));

        $this->post(route('import.store'), ['country' => 'RU', 'limit' => 10, 'date_to' => '2020-12-31'])
            ->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $request) => $request['eventDate'] === '*,2020-12-31');
    }

    public function test_pages_do_not_call_gbif_when_opened(): void
    {
        Http::fake();
        Observation::factory()->create();

        foreach (['dashboard', 'observations.index', 'species.index', 'import.index', 'analytics.index', 'map.index'] as $route) {
            $this->get(route($route))->assertOk();
        }

        Http::assertNothingSent();
    }
}
