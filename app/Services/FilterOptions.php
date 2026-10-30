<?php

namespace App\Services;

use App\Models\Observation;
use App\Support\BasisOfRecord;
use App\Support\Countries;

/**
 * Варианты для выпадающих списков фильтров: только те значения,
 * которые действительно встречаются в сохранённых наблюдениях.
 */
class FilterOptions
{
    /**
     * @return array<string, string> [код страны => название]
     */
    public function countries(): array
    {
        $countries = [];

        foreach ($this->distinctValues('country_code') as $code) {
            $countries[$code] = Countries::name($code);
        }

        asort($countries, SORT_LOCALE_STRING);

        return $countries;
    }

    /**
     * @return array<string, string> [код основания записи => подпись]
     */
    public function basisTypes(): array
    {
        $types = [];

        foreach ($this->distinctValues('basis_of_record') as $code) {
            $types[$code] = BasisOfRecord::label($code);
        }

        return $types;
    }

    /**
     * Регионы, встречающиеся в наблюдениях выбранной страны (без страны список не строится:
     * одинаковые названия регионов бывают в разных странах).
     *
     * @return string[]
     */
    public function regions(?string $country): array
    {
        if (! $country) {
            return [];
        }

        return Observation::query()
            ->where('country_code', $country)
            ->whereNotNull('state_province')
            ->distinct()
            ->orderBy('state_province')
            ->limit(500)
            ->pluck('state_province')
            ->all();
    }

    private function distinctValues(string $column): array
    {
        return Observation::query()
            ->whereNotNull($column)
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->all();
    }
}
