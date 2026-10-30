<?php

namespace App\Services\Gbif;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Единственное место в приложении, где выполняются HTTP-запросы к API GBIF.
 */
class GbifClient
{
    /**
     * Поиск наблюдений. Возвращает ответ GBIF: count, endOfRecords, results.
     */
    public function searchOccurrences(array $filters, int $limit, int $offset = 0): array
    {
        return $this->get('/occurrence/search', $filters + ['limit' => $limit, 'offset' => $offset]);
    }

    /**
     * Народные названия таксона на разных языках.
     */
    public function vernacularNames(int $taxonKey): array
    {
        $data = $this->get("/species/{$taxonKey}/vernacularNames", ['limit' => 200]);

        return is_array($data['results'] ?? null) ? $data['results'] : [];
    }

    /**
     * Научные синонимы принятого таксона.
     */
    public function synonyms(int $taxonKey): array
    {
        $data = $this->get("/species/{$taxonKey}/synonyms", ['limit' => 100]);

        return is_array($data['results'] ?? null) ? $data['results'] : [];
    }

    /**
     * Поиск таксонов ранга «вид» в основной таксономии GBIF (Backbone).
     * Ищет по научным и народным названиям, в том числе по их части.
     */
    public function searchSpecies(string $query, int $limit, int $offset = 0): array
    {
        return $this->get('/species/search', [
            'q' => $query,
            'datasetKey' => config('ecoscope.gbif.backbone_dataset_key'),
            'rank' => 'SPECIES',
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    /**
     * Сопоставление названия с таксономией GBIF с исправлением опечаток.
     */
    public function matchName(string $name): array
    {
        return $this->get('/species/match', ['name' => $name, 'verbose' => 'false']);
    }

    /**
     * Сведения о таксоне по ключу. null — такого таксона в GBIF нет.
     */
    public function species(int $taxonKey): ?array
    {
        return $this->get("/species/{$taxonKey}", [], allowNotFound: true);
    }

    /**
     * Количество наблюдений для нескольких видов одним запросом (фасет по speciesKey).
     *
     * @param  int[]  $speciesKeys
     * @return array<int, int> [ключ вида => число записей]
     */
    public function occurrenceCounts(array $speciesKeys): array
    {
        if ($speciesKeys === []) {
            return [];
        }

        $data = $this->get('/occurrence/search', [
            'speciesKey' => array_values($speciesKeys),
            'occurrenceStatus' => 'PRESENT',
            'limit' => 0,
            'facet' => 'speciesKey',
            'facetLimit' => count($speciesKeys),
        ]);

        $counts = [];

        foreach ($data['facets'][0]['counts'] ?? [] as $row) {
            if (is_numeric($row['name'] ?? null)) {
                $counts[(int) $row['name']] = (int) ($row['count'] ?? 0);
            }
        }

        return $counts;
    }

    /**
     * Записи о наблюдениях вида, к которым приложены фотографии.
     */
    public function occurrencesWithImages(int $taxonKey, int $limit): array
    {
        $data = $this->get('/occurrence/search', [
            'taxonKey' => $taxonKey,
            'mediaType' => 'StillImage',
            'occurrenceStatus' => 'PRESENT',
            // Только лицензии, которые разрешают показ с указанием автора.
            'license' => ['CC0_1_0', 'CC_BY_4_0', 'CC_BY_NC_4_0'],
            'limit' => $limit,
        ]);

        return is_array($data['results'] ?? null) ? $data['results'] : [];
    }

    /**
     * Адрес уменьшенной копии изображения в кэше GBIF: так в браузер
     * не загружается фотография исходного размера.
     */
    public function thumbnailUrl(int $occurrenceKey, string $imageUrl, int $width = 500): string
    {
        return sprintf('%s/image/cache/%dx/occurrence/%d/media/%s',
            rtrim(config('ecoscope.gbif.base_url'), '/'), $width, $occurrenceKey, md5($imageUrl));
    }

    private function get(string $path, array $query, bool $allowNotFound = false): ?array
    {
        $config = config('ecoscope.gbif');

        try {
            $response = Http::baseUrl($config['base_url'])
                ->timeout($config['timeout'])
                ->connectTimeout($config['connect_timeout'])
                ->withUserAgent($config['user_agent'])
                ->acceptJson()
                ->retry(2, 300, throw: false)
                ->get($this->withQuery($path, $query));
        } catch (ConnectionException $exception) {
            throw new GbifException(
                'Не удалось связаться с GBIF: сервер не ответил вовремя. Проверьте подключение к интернету и повторите попытку позже.',
                previous: $exception,
            );
        }

        if ($allowNotFound && $response->notFound()) {
            return null;
        }

        if ($response->status() === 429) {
            throw new GbifException('GBIF временно ограничил число запросов. Подождите минуту и повторите попытку.');
        }

        if ($response->failed()) {
            throw new GbifException("GBIF вернул ошибку (HTTP {$response->status()}). Повторите попытку позже.");
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new GbifException('GBIF вернул ответ в неожиданном формате.');
        }

        return $data;
    }

    /**
     * GBIF ждёт повторяющиеся параметры (speciesKey=1&speciesKey=2), а не
     * speciesKey[0]=1, как их записывает PHP, поэтому строка запроса собирается здесь.
     */
    private function withQuery(string $path, array $query): string
    {
        $parts = [];

        foreach ($query as $key => $value) {
            foreach ((array) $value as $item) {
                $parts[] = rawurlencode($key).'='.rawurlencode((string) $item);
            }
        }

        return $parts === [] ? $path : $path.'?'.implode('&', $parts);
    }
}
