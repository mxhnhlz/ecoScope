<?php

namespace App\Support;

/**
 * Русское склонение слова после числа: 1 наблюдение, 2 наблюдения, 5 наблюдений.
 */
class Plural
{
    /**
     * @param  array{0: string, 1: string, 2: string}  $forms
     */
    public static function ru(int $count, array $forms): string
    {
        $mod10 = abs($count) % 10;
        $mod100 = abs($count) % 100;

        if ($mod10 === 1 && $mod100 !== 11) {
            return $forms[0];
        }

        return $mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14) ? $forms[1] : $forms[2];
    }
}
