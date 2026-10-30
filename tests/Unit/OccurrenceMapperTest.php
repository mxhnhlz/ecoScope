<?php

namespace Tests\Unit;

use App\Services\Gbif\OccurrenceMapper;
use PHPUnit\Framework\TestCase;

/**
 * Преобразование записи GBIF и обработка отсутствующих полей.
 */
class OccurrenceMapperTest extends TestCase
{
    private function map(array $record): ?array
    {
        return (new OccurrenceMapper)->map($record);
    }

    public function test_full_record_is_mapped_to_species_and_observation(): void
    {
        $result = $this->map([
            'key' => 4000000001,
            'speciesKey' => 2435240,
            'species' => 'Lynx lynx',
            'class' => 'Mammalia',
            'decimalLatitude' => 57.0406041,
            'decimalLongitude' => 65.587237,
            'year' => 2024,
            'month' => 1,
            'day' => 10,
            'countryCode' => 'ru',
            'references' => 'https://example.org/record/1',
        ]);

        $this->assertSame(2435240, $result['species']['gbif_taxon_key']);
        $this->assertSame('Lynx lynx', $result['species']['scientific_name']);
        $this->assertSame('Mammalia', $result['species']['class_name']);
        $this->assertSame(4000000001, $result['observation']['gbif_key']);
        $this->assertSame('2024-01-10', $result['observation']['event_date']);
        $this->assertSame('RU', $result['observation']['country_code']);
        $this->assertSame(57.040604, $result['observation']['latitude']);
        $this->assertSame('https://example.org/record/1', $result['observation']['source_url']);
    }

    public function test_missing_optional_fields_become_null(): void
    {
        $result = $this->map(['key' => 1, 'taxonKey' => 5, 'scientificName' => 'Aves']);

        $this->assertNotNull($result);
        $this->assertSame('Aves', $result['species']['scientific_name']);

        foreach (['event_date', 'year', 'month', 'country_code', 'latitude', 'longitude', 'license', 'source_url', 'recorded_by'] as $field) {
            $this->assertNull($result['observation'][$field], "Поле {$field} должно быть пустым");
        }
    }

    public function test_record_without_required_identifiers_is_rejected(): void
    {
        $this->assertNull($this->map(['speciesKey' => 5, 'species' => 'Lynx lynx']), 'нет ключа записи');
        $this->assertNull($this->map(['key' => 1, 'species' => 'Lynx lynx']), 'нет ключа таксона');
        $this->assertNull($this->map(['key' => 1, 'speciesKey' => 5]), 'нет названия');
    }

    public function test_partial_date_keeps_year_and_month_without_full_date(): void
    {
        $result = $this->map(['key' => 1, 'speciesKey' => 5, 'species' => 'Lynx lynx', 'year' => 1998, 'month' => 7]);

        $this->assertSame(1998, $result['observation']['year']);
        $this->assertSame(7, $result['observation']['month']);
        $this->assertNull($result['observation']['event_date']);
    }

    public function test_impossible_date_and_coordinates_are_dropped(): void
    {
        $result = $this->map([
            'key' => 1,
            'speciesKey' => 5,
            'species' => 'Lynx lynx',
            'year' => 2023,
            'month' => 2,
            'day' => 31,
            'decimalLatitude' => 120,
            'decimalLongitude' => 30,
        ]);

        $this->assertNull($result['observation']['event_date']);
        $this->assertSame(2023, $result['observation']['year']);
        $this->assertNull($result['observation']['latitude']);
        $this->assertNull($result['observation']['longitude']);
    }

    public function test_latitude_without_longitude_is_not_saved(): void
    {
        $result = $this->map(['key' => 1, 'speciesKey' => 5, 'species' => 'Lynx lynx', 'decimalLatitude' => 55.1]);

        $this->assertNull($result['observation']['latitude']);
        $this->assertNull($result['observation']['longitude']);
    }
}
