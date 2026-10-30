<?php

namespace App\Services\Gbif;

/**
 * Преобразует одну запись GBIF в данные для таблиц species и observations.
 * Здесь же обрабатываются отсутствующие и некорректные поля.
 */
class OccurrenceMapper
{
    // Наибольшее значение столбца integer в PostgreSQL.
    private const MAX_COUNTER = 2147483647;

    /**
     * Возвращает ['species' => [...], 'observation' => [...]]
     * или null, если в записи нет обязательных полей.
     */
    public function map(array $record): ?array
    {
        $gbifKey = $this->positiveInteger($record['key'] ?? null);
        $taxonKey = $this->positiveInteger($record['speciesKey'] ?? $record['acceptedTaxonKey'] ?? $record['taxonKey'] ?? null);
        $scientificName = $this->text($record['species'] ?? $record['acceptedScientificName'] ?? $record['scientificName'] ?? null);

        if ($gbifKey === null || $taxonKey === null || $scientificName === null) {
            return null;
        }

        [$latitude, $longitude] = $this->coordinates($record);
        [$year, $month, $eventDate] = $this->dateParts($record);

        return [
            'species' => [
                'gbif_taxon_key' => $taxonKey,
                'scientific_name' => $scientificName,
                // Если видового ключа нет, запись определена только до рода или семейства.
                'taxon_rank' => isset($record['speciesKey']) ? 'SPECIES' : $this->text($record['taxonRank'] ?? null, 30),
                'kingdom' => $this->text($record['kingdom'] ?? null),
                'phylum' => $this->text($record['phylum'] ?? null),
                'class_name' => $this->text($record['class'] ?? null),
                'order_name' => $this->text($record['order'] ?? null),
                'family' => $this->text($record['family'] ?? null),
                'genus' => $this->text($record['genus'] ?? null),
                'iucn_category' => $this->text($record['iucnRedListCategory'] ?? null, 10),
            ],
            'observation' => [
                'gbif_key' => $gbifKey,
                'event_date' => $eventDate,
                'year' => $year,
                'month' => $month,
                'country_code' => $this->countryCode($record['countryCode'] ?? null),
                'state_province' => $this->text($record['stateProvince'] ?? null),
                'locality' => $this->text($record['locality'] ?? $record['verbatimLocality'] ?? null, 500),
                'latitude' => $latitude,
                'longitude' => $longitude,
                'coordinate_uncertainty_m' => $this->positiveInteger($record['coordinateUncertaintyInMeters'] ?? null, self::MAX_COUNTER),
                'basis_of_record' => $this->text($record['basisOfRecord'] ?? null, 40),
                'individual_count' => $this->positiveInteger($record['individualCount'] ?? null, self::MAX_COUNTER),
                'recorded_by' => $this->text($record['recordedBy'] ?? null),
                'dataset_key' => $this->uuid($record['datasetKey'] ?? null),
                'dataset_name' => $this->text($record['datasetName'] ?? null),
                'institution_code' => $this->text($record['institutionCode'] ?? null),
                'rights_holder' => $this->text($record['rightsHolder'] ?? null),
                'license' => $this->text($record['license'] ?? null),
                'source_url' => $this->url($record['references'] ?? null),
            ],
        ];
    }

    /**
     * Строка без лишних пробелов, обрезанная до длины столбца; пустая строка — это null.
     */
    private function text(mixed $value, int $maxLength = 255): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $maxLength);
    }

    /**
     * Целое положительное число не больше $max, иначе null.
     */
    private function positiveInteger(mixed $value, int $max = PHP_INT_MAX): ?int
    {
        if (! is_numeric($value) || $value < 1 || $value > $max) {
            return null;
        }

        return (int) $value;
    }

    /**
     * Координаты сохраняются только парой и только в допустимых пределах.
     */
    private function coordinates(array $record): array
    {
        $latitude = $record['decimalLatitude'] ?? null;
        $longitude = $record['decimalLongitude'] ?? null;

        if (! is_numeric($latitude) || ! is_numeric($longitude)) {
            return [null, null];
        }

        if (abs($latitude) > 90 || abs($longitude) > 180) {
            return [null, null];
        }

        return [round((float) $latitude, 6), round((float) $longitude, 6)];
    }

    /**
     * Возвращает [год, месяц, полная дата]. Любая часть может отсутствовать.
     */
    private function dateParts(array $record): array
    {
        $year = $this->positiveInteger($record['year'] ?? null);
        $month = $this->positiveInteger($record['month'] ?? null);
        $day = $this->positiveInteger($record['day'] ?? null);

        if ($year === null || $year < 1500 || $year > (int) date('Y') + 1) {
            return [null, null, null];
        }

        if ($month === null || $month > 12) {
            return [$year, null, null];
        }

        $eventDate = ($day !== null && checkdate($month, $day, $year))
            ? sprintf('%04d-%02d-%02d', $year, $month, $day)
            : null;

        return [$year, $month, $eventDate];
    }

    private function countryCode(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[A-Za-z]{2}$/', $value) ? strtoupper($value) : null;
    }

    private function uuid(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $value) ? strtolower($value) : null;
    }

    private function url(mixed $value): ?string
    {
        $value = $this->text($value, 500);

        return $value !== null && preg_match('#^https?://#i', $value) ? $value : null;
    }
}
