<?php

namespace App\Services\Wikidata;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Получение русских названий таксона из Wikidata.
 *
 * Элемент Wikidata ищется строго по свойству P846 («идентификатор таксона GBIF»),
 * поэтому название относится именно к этому таксону, а не к похожему.
 * Любая ошибка возвращает null: Wikidata — необязательный источник.
 */
class WikidataClient
{
    /**
     * @return array{label: ?string, aliases: string[], englishLabel: ?string, entity: string}|null
     */
    public function namesForGbifTaxon(int $taxonKey): ?array
    {
        if (! config('ecoscope.wikidata.enabled')) {
            return null;
        }

        $search = $this->get([
            'action' => 'query',
            'list' => 'search',
            'srsearch' => 'haswbstatement:P846='.$taxonKey,
            'srprop' => '',
            'srlimit' => 2,
        ]);

        $hits = $search['query']['search'] ?? [];

        // Если с одним ключом GBIF связано несколько элементов, название неоднозначно.
        if (! is_array($hits) || count($hits) !== 1 || ! preg_match('/^Q\d+$/', (string) ($hits[0]['title'] ?? ''))) {
            return null;
        }

        $entityId = $hits[0]['title'];

        $data = $this->get([
            'action' => 'wbgetentities',
            'ids' => $entityId,
            'props' => 'labels|aliases|claims',
            'languages' => 'ru|en',
        ]);

        $entity = $data['entities'][$entityId] ?? null;

        if (! is_array($entity) || ! $this->claimsGbifKey($entity, $taxonKey)) {
            return null;
        }

        $aliases = [];

        foreach ($entity['aliases']['ru'] ?? [] as $alias) {
            if (is_string($alias['value'] ?? null)) {
                $aliases[] = $alias['value'];
            }
        }

        return [
            'label' => $entity['labels']['ru']['value'] ?? null,
            'aliases' => $aliases,
            'englishLabel' => $entity['labels']['en']['value'] ?? null,
            'entity' => $entityId,
        ];
    }

    /**
     * Повторная проверка: у найденного элемента действительно указан этот ключ GBIF.
     */
    private function claimsGbifKey(array $entity, int $taxonKey): bool
    {
        foreach ($entity['claims']['P846'] ?? [] as $claim) {
            if ((string) ($claim['mainsnak']['datavalue']['value'] ?? '') === (string) $taxonKey) {
                return true;
            }
        }

        return false;
    }

    private function get(array $query): ?array
    {
        try {
            $response = Http::timeout(config('ecoscope.wikidata.timeout'))
                ->connectTimeout(5)
                // Wikimedia требует понятный User-Agent у программ, обращающихся к API.
                ->withUserAgent(config('ecoscope.gbif.user_agent'))
                ->acceptJson()
                ->get(config('ecoscope.wikidata.base_url'), $query + ['format' => 'json']);
        } catch (ConnectionException) {
            return null;
        }

        return $response->successful() && is_array($response->json()) ? $response->json() : null;
    }
}
