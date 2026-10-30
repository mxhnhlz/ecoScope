<?php

namespace App\Support;

use Locale;
use ResourceBundle;

/**
 * Русские названия стран по двухбуквенным кодам ISO 3166-1.
 * Названия берутся из стандартного расширения PHP intl, поэтому
 * отдельная таблица стран в базе не нужна.
 */
class Countries
{
    // Коды из справочника intl, которые не являются странами.
    private const NOT_COUNTRIES = ['EU', 'EZ', 'UN', 'QO', 'XA', 'XB', 'ZZ'];

    private static ?array $all = null;

    /**
     * Все страны в виде [код => название], отсортированные по названию.
     */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }

        $countries = [];
        $bundle = ResourceBundle::create('ru', 'ICUDATA-region');

        foreach ($bundle->get('Countries') as $code => $name) {
            if (preg_match('/^[A-Z]{2}$/', $code) && ! in_array($code, self::NOT_COUNTRIES, true)) {
                $countries[$code] = $name;
            }
        }

        asort($countries, SORT_LOCALE_STRING);

        return self::$all = $countries;
    }

    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function name(?string $code): ?string
    {
        if (! $code) {
            return null;
        }

        return self::all()[$code] ?? Locale::getDisplayRegion('-'.$code, 'ru');
    }
}
