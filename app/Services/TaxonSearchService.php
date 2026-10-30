<?php

namespace App\Services;

use App\Models\Species;
use App\Services\Gbif\GbifClient;
use App\Services\Gbif\GbifException;
use Illuminate\Support\Facades\Cache;

/**
 * Поиск видов в таксономии GBIF (Species API) для выбора перед импортом.
 *
 * Ответы кэшируются: повторный поиск того же запроса GBIF не нагружает.
 * Число наблюдений для всей страницы результатов запрашивается одним
 * фасетным запросом к Occurrence API, а не отдельно для каждого вида.
 */
class TaxonSearchService
{
    public function __construct(private GbifClient $client) {}

    /**
     * @return array{query: string, page: int, total: int, pages: int, results: array, suggestion: ?array}
     *
     * @throws GbifException
     */
    public function search(string $query, int $page = 1): array
    {
        $perPage = config('ecoscope.gbif.search_page_size');
        $cacheKey = 'gbif-taxa:'.md5(mb_strtolower($query).'|'.$page);

        $data = Cache::remember($cacheKey, now()->addMinutes(config('ecoscope.gbif.search_cache_minutes')), function () use ($query, $page, $perPage) {
            $response = $this->client->searchSpecies($query, $perPage, ($page - 1) * $perPage);
            $results = array_values(array_filter(array_map(fn ($row) => $this->mapTaxon($row), $response['results'] ?? [])));

            // Если ничего не нашлось — возможно, в названии опечатка: GBIF умеет нечёткое сопоставление.
            $suggestion = $results === [] && $page === 1 ? $this->suggestion($query) : null;

            return [
                'total' => (int) ($response['count'] ?? 0),
                'results' => $this->withOccurrenceCounts($results),
                'suggestion' => $suggestion,
            ];
        });

        $data['results'] = $this->withLocalData($data['results']);

        return [
            'query' => $query,
            'page' => $page,
            'total' => $data['total'],
            'pages' => (int) max(1, ceil($data['total'] / $perPage)),
            'results' => $data['results'],
            'suggestion' => $data['suggestion'],
        ];
    }

    /**
     * Проверка выбранного таксона: существует ли он в GBIF и является ли видом.
     * Для синонима возвращается принятый вид.
     *
     * @return array{taxon: ?array, error: ?string}
     *
     * @throws GbifException
     */
    public function resolve(int $taxonKey): array
    {
        $taxon = Cache::remember('gbif-taxon:'.$taxonKey, now()->addDay(), fn () => $this->client->species($taxonKey) ?? false);

        if (! $taxon) {
            return ['taxon' => null, 'error' => 'Таксон с таким ключом не найден в GBIF.'];
        }

        if (! empty($taxon['acceptedKey']) && (int) $taxon['acceptedKey'] !== $taxonKey) {
            return $this->resolve((int) $taxon['acceptedKey']);
        }

        $mapped = $this->mapTaxon($taxon);

        if ($mapped === null) {
            return ['taxon' => null, 'error' => 'GBIF вернул неполные сведения о таксоне.'];
        }

        if ($mapped['rank'] !== 'SPECIES') {
            return ['taxon' => null, 'error' => "Выбранный таксон имеет ранг «{$mapped['rankLabel']}», а не «вид». Найдите конкретный вид или воспользуйтесь расширенным импортом по научному названию."];
        }

        $counts = $this->withOccurrenceCounts([$mapped]);

        return ['taxon' => $this->withLocalData($counts)[0], 'error' => null];
    }

    /**
     * Приводит запись Species API к виду, удобному для шаблона.
     */
    private function mapTaxon(mixed $row): ?array
    {
        if (! is_array($row) || ! is_numeric($row['key'] ?? null)) {
            return null;
        }

        $isSynonym = ! empty($row['acceptedKey']) && $row['acceptedKey'] !== $row['key'];
        $rank = is_string($row['rank'] ?? null) ? $row['rank'] : null;

        return [
            'key' => (int) $row['key'],
            // Наблюдения в GBIF привязаны к принятому названию.
            'acceptedKey' => $isSynonym ? (int) $row['acceptedKey'] : (int) $row['key'],
            'isSynonym' => $isSynonym,
            'accepted' => $isSynonym ? ($row['accepted'] ?? null) : null,
            'scientificName' => (string) ($row['scientificName'] ?? $row['canonicalName'] ?? ''),
            'canonicalName' => (string) ($row['canonicalName'] ?? $row['scientificName'] ?? ''),
            'rank' => $rank,
            'rankLabel' => self::rankLabel($rank),
            'status' => $row['taxonomicStatus'] ?? null,
            'russianName' => $this->vernacular($row, 'rus'),
            'commonName' => $this->vernacular($row, 'eng') ?? (is_string($row['vernacularName'] ?? null) ? $row['vernacularName'] : null),
            'classification' => array_values(array_filter([
                $row['kingdom'] ?? null, $row['phylum'] ?? null, $row['class'] ?? null,
                $row['order'] ?? null, $row['family'] ?? null,
            ], 'is_string')),
            'extinct' => (bool) ($row['extinct'] ?? false),
        ];
    }

    private function vernacular(array $row, string $language): ?string
    {
        foreach ($row['vernacularNames'] ?? [] as $entry) {
            if (($entry['language'] ?? null) === $language && is_string($entry['vernacularName'] ?? null) && trim($entry['vernacularName']) !== '') {
                return mb_strtoupper(mb_substr(trim($entry['vernacularName']), 0, 1)).mb_substr(trim($entry['vernacularName']), 1);
            }
        }

        return null;
    }

    /**
     * Сколько записей о присутствии вида есть в GBIF. Сбой подсчёта не мешает
     * показать результаты поиска — тогда число просто не отображается.
     */
    private function withOccurrenceCounts(array $results): array
    {
        try {
            $counts = $this->client->occurrenceCounts(array_unique(array_column($results, 'acceptedKey')));
        } catch (GbifException) {
            $counts = null;
        }

        return array_map(function (array $taxon) use ($counts) {
            $taxon['gbifOccurrences'] = $counts === null ? null : ($counts[$taxon['acceptedKey']] ?? 0);

            return $taxon;
        }, $results);
    }

    /**
     * Сведения из нашей базы: есть ли вид в каталоге и сколько у него наблюдений.
     * Не кэшируются, чтобы сразу отражать только что выполненный импорт.
     */
    private function withLocalData(array $results): array
    {
        $local = Species::whereIn('gbif_taxon_key', array_column($results, 'acceptedKey'))
            ->withCount('observations')
            ->get()
            ->keyBy('gbif_taxon_key');

        return array_map(function (array $taxon) use ($local) {
            $species = $local[$taxon['acceptedKey']] ?? null;
            $taxon['localId'] = $species?->id;
            $taxon['localObservations'] = $species?->observations_count ?? 0;
            $taxon['russianName'] = $species?->vernacular_name_ru ?? $taxon['russianName'];

            return $taxon;
        }, $results);
    }

    private function suggestion(string $query): ?array
    {
        try {
            $match = $this->client->matchName($query);
        } catch (GbifException) {
            return null;
        }

        if (($match['matchType'] ?? 'NONE') === 'NONE' || empty($match['usageKey']) || empty($match['canonicalName'])) {
            return null;
        }

        if (mb_strtolower($match['canonicalName']) === mb_strtolower($query)) {
            return null;
        }

        return [
            'name' => $match['canonicalName'],
            'rank' => self::rankLabel($match['rank'] ?? null),
            'fuzzy' => $match['matchType'] === 'FUZZY',
        ];
    }

    public static function rankLabel(?string $rank): string
    {
        return match ($rank) {
            'KINGDOM' => 'царство',
            'PHYLUM' => 'тип',
            'CLASS' => 'класс',
            'ORDER' => 'отряд',
            'FAMILY' => 'семейство',
            'GENUS' => 'род',
            'SPECIES' => 'вид',
            'SUBSPECIES' => 'подвид',
            'VARIETY' => 'разновидность',
            'FORM' => 'форма',
            null => 'не указан',
            default => mb_strtolower($rank),
        };
    }
}
