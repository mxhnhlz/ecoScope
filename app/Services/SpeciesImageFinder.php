<?php

namespace App\Services;

use App\Models\Species;
use App\Services\Gbif\GbifClient;
use App\Services\Gbif\GbifException;
use App\Support\License;

/**
 * Подбирает фотографию вида из записей GBIF о наблюдениях с фото.
 *
 * Берётся только снимок из записи, которая определена до этого же вида
 * (speciesKey совпадает с ключом вида), поэтому фото другого животного
 * в карточку не попадёт. Если подходящего снимка нет, поле остаётся пустым
 * и интерфейс показывает заглушку. Результат сохраняется в базе, поэтому
 * при открытии страниц GBIF повторно не запрашивается.
 */
class SpeciesImageFinder
{
    public function __construct(private GbifClient $client) {}

    /**
     * Возвращает false, если GBIF недоступен; отсутствие фото ошибкой не считается.
     */
    public function update(Species $species): bool
    {
        try {
            $records = $this->client->occurrencesWithImages(
                $species->gbif_taxon_key,
                config('ecoscope.gbif.image_candidates'),
            );
        } catch (GbifException) {
            return false;
        }

        $image = $this->pick($records, $species->gbif_taxon_key);

        $species->update([
            'image_url' => $image['url'] ?? null,
            'image_thumbnail_url' => $image['thumbnail'] ?? null,
            'image_license' => $image['license'] ?? null,
            'image_creator' => $image['creator'] ?? null,
            'image_rights_holder' => $image['rightsHolder'] ?? null,
            'image_source_url' => $image['source'] ?? null,
            'image_occurrence_key' => $image['occurrenceKey'] ?? null,
            'image_checked_at' => now(),
        ]);

        return true;
    }

    private function pick(array $records, int $taxonKey): ?array
    {
        foreach ($records as $record) {
            if (! is_array($record) || ! is_numeric($record['key'] ?? null)) {
                continue;
            }

            // Запись должна относиться к этому виду (подвиды допускаются — у них тот же speciesKey).
            $speciesKey = $record['speciesKey'] ?? $record['acceptedTaxonKey'] ?? null;

            if ((int) $speciesKey !== $taxonKey) {
                continue;
            }

            foreach ($record['media'] ?? [] as $media) {
                $image = $this->imageFrom($media, $record);

                if ($image !== null) {
                    return $image;
                }
            }
        }

        return null;
    }

    private function imageFrom(mixed $media, array $record): ?array
    {
        if (! is_array($media) || ($media['type'] ?? null) !== 'StillImage') {
            return null;
        }

        $url = $media['identifier'] ?? null;

        if (! is_string($url) || ! preg_match('#^https?://#i', $url) || mb_strlen($url) > 1000) {
            return null;
        }

        // Лицензия снимка, а если её нет — лицензия всей записи.
        $license = $media['license'] ?? $record['license'] ?? null;

        if (! License::allowsDisplay($license)) {
            return null;
        }

        $occurrenceKey = (int) $record['key'];

        return [
            'url' => $url,
            'thumbnail' => $this->client->thumbnailUrl($occurrenceKey, $url),
            'license' => mb_substr($license, 0, 255),
            'creator' => $this->text($media['creator'] ?? $record['recordedBy'] ?? null),
            'rightsHolder' => $this->text($media['rightsHolder'] ?? $record['rightsHolder'] ?? null),
            'source' => $this->link($media['references'] ?? null) ?? 'https://www.gbif.org/occurrence/'.$occurrenceKey,
            'occurrenceKey' => $occurrenceKey,
        ];
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 255) : null;
    }

    private function link(mixed $value): ?string
    {
        return is_string($value) && preg_match('#^https?://#i', $value) && mb_strlen($value) <= 1000 ? $value : null;
    }
}
