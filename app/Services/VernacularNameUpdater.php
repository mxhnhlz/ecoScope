<?php

namespace App\Services;

use App\Models\Species;
use App\Models\SpeciesName;
use App\Services\Gbif\GbifClient;
use App\Services\Gbif\GbifException;
use App\Services\Wikidata\WikidataClient;
use Illuminate\Support\Str;

/**
 * Загружает названия вида: русские и английские народные названия
 * (GBIF и Wikidata) и научные синонимы (GBIF).
 *
 * Основное русское название выбирается так:
 *  1. метка Wikidata на русском — элемент найден по ключу таксона GBIF;
 *  2. русское название из GBIF, которое чаще других встречается в источниках;
 *  3. иначе русского названия нет — перевод не придумывается.
 * Все остальные варианты сохраняются в species_names для поиска.
 */
class VernacularNameUpdater
{
    public function __construct(
        private GbifClient $client,
        private WikidataClient $wikidata,
    ) {}

    /**
     * Возвращает false, если GBIF недоступен. Отсутствие названий ошибкой не считается.
     */
    public function update(Species $species): bool
    {
        try {
            $vernacular = $this->client->vernacularNames($species->gbif_taxon_key);
        } catch (GbifException) {
            return false;
        }

        // Синонимы и Wikidata необязательны: их сбой не мешает сохранить остальное.
        try {
            $synonyms = $this->client->synonyms($species->gbif_taxon_key);
        } catch (GbifException) {
            $synonyms = [];
        }

        $wikidata = $this->wikidata->namesForGbifTaxon($species->gbif_taxon_key);

        $gbifRussian = $this->namesIn($vernacular, 'rus');
        $gbifEnglish = $this->namesIn($vernacular, 'eng');

        $wikidataLabel = $this->russianName($wikidata['label'] ?? null, $species);
        $wikidataAliases = array_values(array_filter(array_map(
            fn ($alias) => $this->russianName($alias, $species),
            $wikidata['aliases'] ?? [],
        )));

        [$russianName, $russianSource] = match (true) {
            $wikidataLabel !== null => [$wikidataLabel, SpeciesName::SOURCE_WIKIDATA],
            $gbifRussian !== [] => [$this->mostFrequent($gbifRussian), SpeciesName::SOURCE_GBIF],
            default => [$species->vernacular_name_ru, $species->vernacular_name_ru_source],
        };

        $englishName = $gbifEnglish !== []
            ? $this->mostFrequent($gbifEnglish)
            : ($this->englishName($wikidata['englishLabel'] ?? null, $species) ?? $species->vernacular_name);

        $species->update([
            'vernacular_name_ru' => $russianName,
            'vernacular_name_ru_source' => $russianName !== null ? $russianSource : null,
            'vernacular_name' => $englishName,
            'names_checked_at' => now(),
        ]);

        $this->storeNames($species, [
            ...array_map(fn ($name) => [$name, 'rus', SpeciesName::KIND_VERNACULAR, SpeciesName::SOURCE_GBIF], $gbifRussian),
            ...array_map(fn ($name) => [$name, 'eng', SpeciesName::KIND_VERNACULAR, SpeciesName::SOURCE_GBIF], $gbifEnglish),
            ...array_map(fn ($name) => [$name, 'rus', SpeciesName::KIND_VERNACULAR, SpeciesName::SOURCE_WIKIDATA], array_filter([$wikidataLabel, ...$wikidataAliases])),
            ...array_map(fn ($name) => [$name, null, SpeciesName::KIND_SYNONYM, SpeciesName::SOURCE_GBIF], $this->synonymNames($synonyms, $species)),
        ]);

        return true;
    }

    /**
     * Все непустые названия на заданном языке в порядке GBIF (с повторами —
     * повтор означает, что название приводят несколько источников).
     *
     * @return string[]
     */
    private function namesIn(array $names, string $language): array
    {
        $result = [];

        foreach ($names as $entry) {
            $name = is_array($entry) ? $this->clean($entry['vernacularName'] ?? null) : null;

            if ($name !== null && ($entry['language'] ?? null) === $language) {
                $result[] = $name;
            }
        }

        return $result;
    }

    /**
     * Название, которое встречается чаще всего; при равенстве — первое по порядку.
     */
    private function mostFrequent(array $names): string
    {
        $counts = array_count_values(array_map('mb_strtolower', $names));
        $best = $names[0];

        foreach ($names as $name) {
            if ($counts[mb_strtolower($name)] > $counts[mb_strtolower($best)]) {
                $best = $name;
            }
        }

        return $best;
    }

    /**
     * Русское название из Wikidata: должно быть написано кириллицей.
     * Латинская метка (так бывает, если русского названия нет) отбрасывается.
     */
    private function russianName(mixed $value, Species $species): ?string
    {
        $name = $this->clean($value);

        if ($name === null || ! preg_match('/\p{Cyrillic}/u', $name) || preg_match('/\p{Latin}/u', $name)) {
            return null;
        }

        return mb_strtolower($name) === mb_strtolower($species->scientific_name) ? null : $name;
    }

    private function englishName(mixed $value, Species $species): ?string
    {
        $name = $this->clean($value);

        return $name !== null && mb_strtolower($name) !== mb_strtolower($species->scientific_name) ? $name : null;
    }

    /**
     * Научные названия синонимов без автора (canonicalName), кроме самого вида.
     *
     * @return string[]
     */
    private function synonymNames(array $synonyms, Species $species): array
    {
        $names = [];

        foreach ($synonyms as $synonym) {
            $name = is_array($synonym) ? $this->clean($synonym['canonicalName'] ?? $synonym['scientificName'] ?? null, false) : null;

            if ($name !== null && $name !== $species->scientific_name) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * Сохраняет варианты названий. Повторы (в том числе отличающиеся
     * только регистром) не дублируются; источник сохраняется у первого найденного.
     *
     * @param  array<int, array{0: string, 1: ?string, 2: string, 3: string}>  $rows
     */
    private function storeNames(Species $species, array $rows): void
    {
        $existing = $species->names()->get()
            ->mapWithKeys(fn (SpeciesName $name) => [$name->kind.'|'.mb_strtolower($name->name) => true])
            ->all();

        $now = now();
        $insert = [];

        foreach ($rows as [$name, $language, $kind, $source]) {
            $key = $kind.'|'.mb_strtolower($name);

            if (isset($existing[$key])) {
                continue;
            }

            $existing[$key] = true;
            $insert[] = [
                'species_id' => $species->id,
                'name' => $name,
                'language' => $language,
                'kind' => $kind,
                'source' => $source,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($insert !== []) {
            SpeciesName::insert($insert);
        }
    }

    private function clean(mixed $value, bool $capitalize = true): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(preg_replace('/\s+/u', ' ', $value));

        if ($value === '') {
            return null;
        }

        $value = mb_substr($value, 0, 255);

        return $capitalize ? Str::ucfirst($value) : $value;
    }
}
