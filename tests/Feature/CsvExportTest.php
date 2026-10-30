<?php

namespace Tests\Feature;

use App\Models\Observation;
use App\Models\Species;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Экспорт наблюдений в CSV.
 */
class CsvExportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Скачивает CSV и разбирает его в массив строк.
     */
    private function exportRows(array $query = []): array
    {
        $response = $this->get(route('observations.export', $query))->assertOk();

        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));

        $content = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content, 'Файл должен начинаться с метки UTF-8');

        $lines = explode("\n", trim(substr($content, 3)));

        return array_map(fn (string $line) => str_getcsv($line, ';', '"', ''), $lines);
    }

    public function test_export_contains_header_and_observation_data(): void
    {
        $species = Species::factory()->create(['scientific_name' => 'Lynx lynx', 'vernacular_name_ru' => 'Европейская рысь']);

        Observation::factory()->for($species)->onDate('2024-01-10')->create([
            'gbif_key' => 4000000001,
            'country_code' => 'RU',
            'locality' => 'Лес; у реки "Тура"',
            'source_url' => 'https://www.inaturalist.org/observations/1',
        ]);

        $rows = $this->exportRows();

        $this->assertCount(2, $rows);
        $this->assertSame('GBIF ID', $rows[0][0]);
        $this->assertContains('Лицензия', $rows[0]);

        $row = array_combine($rows[0], $rows[1]);

        $this->assertSame('4000000001', $row['GBIF ID']);
        $this->assertSame('Lynx lynx', $row['Научное название']);
        $this->assertSame('Европейская рысь', $row['Русское название']);
        $this->assertSame('2024-01-10', $row['Дата']);
        $this->assertSame('Россия', $row['Страна']);
        $this->assertSame('Лес; у реки "Тура"', $row['Местность']);
        $this->assertSame('CC BY 4.0', $row['Лицензия']);
        $this->assertSame('https://www.gbif.org/occurrence/4000000001', $row['Ссылка GBIF']);
        $this->assertSame('https://www.inaturalist.org/observations/1', $row['Исходная запись']);
    }

    public function test_export_respects_filters(): void
    {
        Observation::factory()->count(2)->create(['country_code' => 'RU']);
        Observation::factory()->create(['country_code' => 'FI']);

        $this->assertCount(4, $this->exportRows());
        $this->assertCount(3, $this->exportRows(['country' => 'RU']));
        $this->assertCount(1, $this->exportRows(['country' => 'DE']), 'Без подходящих записей остаётся только заголовок');
    }

    public function test_export_handles_missing_fields(): void
    {
        Observation::factory()->withoutDate()->withoutCoordinates()->create(['country_code' => null, 'license' => null]);

        $rows = $this->exportRows();
        $row = array_combine($rows[0], $rows[1]);

        $this->assertSame('', $row['Дата']);
        $this->assertSame('', $row['Страна']);
        $this->assertSame('', $row['Широта']);
        $this->assertSame('', $row['Лицензия']);
    }

    public function test_export_respects_row_limit(): void
    {
        config(['ecoscope.export_row_limit' => 2]);

        Observation::factory()->count(5)->create();

        $this->assertCount(3, $this->exportRows());
    }

    public function test_text_that_looks_like_a_formula_is_neutralised(): void
    {
        Observation::factory()->create(['recorded_by' => '=HYPERLINK("http://example.org")', 'latitude' => -12.5]);

        $rows = $this->exportRows();
        $row = array_combine($rows[0], $rows[1]);

        $this->assertSame('\'=HYPERLINK("http://example.org")', $row['Наблюдатель']);
        $this->assertSame('-12.5', $row['Широта'], 'Отрицательные числа не изменяются');
    }

    public function test_export_rejects_invalid_filters(): void
    {
        $this->get(route('observations.export', ['country' => 'RUS']))->assertSessionHasErrors('country');
    }
}
