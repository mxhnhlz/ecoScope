<?php

namespace App\Support;

/**
 * Лицензии Creative Commons, под которыми GBIF публикует записи и фотографии.
 */
class License
{
    /**
     * Короткое обозначение лицензии по её адресу.
     */
    public static function label(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        return match (true) {
            str_contains($url, 'publicdomain/zero') || $url === 'CC0_1_0' => 'CC0 1.0',
            str_contains($url, 'licenses/by-nc') || $url === 'CC_BY_NC_4_0' => 'CC BY-NC 4.0',
            str_contains($url, 'licenses/by') || $url === 'CC_BY_4_0' => 'CC BY 4.0',
            default => $url,
        };
    }

    /**
     * Разрешает ли лицензия показывать материал в учебном некоммерческом проекте
     * (при указании автора). Лицензии «без производных» и неизвестные — нет.
     */
    public static function allowsDisplay(?string $url): bool
    {
        if (! $url || str_contains($url, '-nd')) {
            return false;
        }

        return in_array(self::label($url), ['CC0 1.0', 'CC BY 4.0', 'CC BY-NC 4.0'], true)
            || (bool) preg_match('#creativecommons\.org/(licenses/(by|by-nc|by-sa|by-nc-sa)/|publicdomain/)#', $url);
    }

    /**
     * Ссылка на текст лицензии (для атрибуции).
     */
    public static function url(?string $value): ?string
    {
        return $value !== null && preg_match('#^https?://#', $value) ? $value : null;
    }
}
