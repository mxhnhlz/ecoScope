<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Тесты не должны обращаться к настоящему GBIF: любой запрос,
        // для которого не задан поддельный ответ, приведёт к ошибке теста.
        Http::preventStrayRequests();
    }

    /**
     * Запись GBIF в том виде, в каком её возвращает occurrence/search.
     */
    protected function gbifRecord(array $overrides = []): array
    {
        return array_merge([
            'key' => 4000000001,
            'datasetKey' => '50c9509d-22c7-4a22-a47d-8c48425ef4a7',
            'datasetName' => 'iNaturalist research-grade observations',
            'basisOfRecord' => 'HUMAN_OBSERVATION',
            'taxonKey' => 2435240,
            'speciesKey' => 2435240,
            'scientificName' => 'Lynx lynx (Linnaeus, 1758)',
            'species' => 'Lynx lynx',
            'kingdom' => 'Animalia',
            'phylum' => 'Chordata',
            'class' => 'Mammalia',
            'order' => 'Carnivora',
            'family' => 'Felidae',
            'genus' => 'Lynx',
            'taxonRank' => 'SPECIES',
            'iucnRedListCategory' => 'LC',
            'decimalLatitude' => 57.040604,
            'decimalLongitude' => 65.587237,
            'year' => 2024,
            'month' => 1,
            'day' => 10,
            'eventDate' => '2024-01-10T12:16:07',
            'countryCode' => 'RU',
            'stateProvince' => 'Tyumen',
            'recordedBy' => 'observer',
            'rightsHolder' => 'observer',
            'license' => 'http://creativecommons.org/licenses/by-nc/4.0/legalcode',
            'references' => 'https://www.inaturalist.org/observations/1',
        ], $overrides);
    }

    /**
     * Страница ответа GBIF со списком записей.
     */
    protected function gbifPage(array $records, ?int $count = null, bool $endOfRecords = true): array
    {
        return [
            'offset' => 0,
            'limit' => 300,
            'endOfRecords' => $endOfRecords,
            'count' => $count ?? count($records),
            'results' => $records,
        ];
    }

    /**
     * Подменяет ответы GBIF: поиск наблюдений, народные названия и синонимы.
     * Запрос фотографий (mediaType=StillImage) получает пустой ответ.
     */
    protected function fakeGbif(array $occurrencePage, array $vernacularNames = [], array $synonyms = []): void
    {
        Http::fake([
            '*/occurrence/search*mediaType=StillImage*' => Http::response($this->gbifPage([])),
            '*/occurrence/search*' => Http::response($occurrencePage),
            '*/species/*/vernacularNames*' => Http::response(['results' => $vernacularNames]),
            '*/species/*/synonyms*' => Http::response(['results' => $synonyms]),
        ]);
    }

    /**
     * Таксон в том виде, в каком его возвращают species/search и species/{key}.
     */
    protected function gbifTaxon(array $overrides = []): array
    {
        return array_merge([
            'key' => 2435240,
            'nubKey' => 2435240,
            'scientificName' => 'Lynx lynx (Linnaeus, 1758)',
            'canonicalName' => 'Lynx lynx',
            'rank' => 'SPECIES',
            'taxonomicStatus' => 'ACCEPTED',
            'kingdom' => 'Animalia',
            'phylum' => 'Chordata',
            'class' => 'Mammalia',
            'order' => 'Carnivora',
            'family' => 'Felidae',
            'genus' => 'Lynx',
            'vernacularNames' => [
                ['vernacularName' => 'Eurasian Lynx', 'language' => 'eng'],
                ['vernacularName' => 'Рысь', 'language' => 'rus'],
            ],
        ], $overrides);
    }
}
