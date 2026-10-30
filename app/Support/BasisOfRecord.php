<?php

namespace App\Support;

/**
 * Русские подписи для поля GBIF basisOfRecord («основание записи»).
 */
class BasisOfRecord
{
    public const LABELS = [
        'HUMAN_OBSERVATION' => 'Наблюдение человеком',
        'MACHINE_OBSERVATION' => 'Автоматическая регистрация',
        'OBSERVATION' => 'Наблюдение',
        'PRESERVED_SPECIMEN' => 'Коллекционный образец',
        'LIVING_SPECIMEN' => 'Живой экземпляр',
        'FOSSIL_SPECIMEN' => 'Ископаемый образец',
        'MATERIAL_SAMPLE' => 'Образец материала',
        'MATERIAL_CITATION' => 'Упоминание в публикации',
        'OCCURRENCE' => 'Запись без уточнения',
    ];

    public static function label(?string $code): ?string
    {
        if (! $code) {
            return null;
        }

        return self::LABELS[$code] ?? $code;
    }
}
