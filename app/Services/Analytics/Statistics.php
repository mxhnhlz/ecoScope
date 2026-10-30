<?php

namespace App\Services\Analytics;

/**
 * Простые статистические расчёты над уже агрегированными рядами
 * (десятки значений — например, число записей по годам).
 */
class Statistics
{
    /**
     * Квартиль методом линейной интерполяции (как в Excel QUARTILE.INC).
     *
     * @param  float[]|int[]  $sorted  значения, отсортированные по возрастанию
     */
    public static function quantile(array $sorted, float $q): float
    {
        $count = count($sorted);

        if ($count === 0) {
            return 0.0;
        }

        $position = ($count - 1) * $q;
        $lower = (int) floor($position);
        $upper = (int) ceil($position);

        return $sorted[$lower] + ($sorted[$upper] - $sorted[$lower]) * ($position - $lower);
    }

    public static function mean(array $values): float
    {
        return $values === [] ? 0.0 : array_sum($values) / count($values);
    }

    public static function standardDeviation(array $values): float
    {
        if (count($values) < 2) {
            return 0.0;
        }

        $mean = self::mean($values);
        $squares = array_map(fn ($value) => ($value - $mean) ** 2, $values);

        // Выборочное стандартное отклонение (делитель n − 1).
        return sqrt(array_sum($squares) / (count($values) - 1));
    }

    /**
     * Процентное изменение от $from к $to. null — если сравнивать не с чем (база равна нулю).
     */
    public static function percentChange(int|float $from, int|float $to): ?float
    {
        return $from == 0 ? null : round(($to - $from) / $from * 100, 1);
    }

    /**
     * Необычные значения по правилу Тьюки: ниже Q1 − 1,5·IQR или выше Q3 + 1,5·IQR.
     * Для надёжного вывода нужно хотя бы $minPoints значений.
     *
     * @param  string[]  $labels
     * @param  int[]  $values
     * @return array{enough: bool, points: int, q1: float, q3: float, iqr: float, low: float, high: float, outliers: array}
     */
    public static function iqrOutliers(array $labels, array $values, int $minPoints = 6): array
    {
        $sorted = $values;
        sort($sorted);

        $q1 = self::quantile($sorted, 0.25);
        $q3 = self::quantile($sorted, 0.75);
        $iqr = $q3 - $q1;
        $low = $q1 - 1.5 * $iqr;
        $high = $q3 + 1.5 * $iqr;

        $result = [
            'enough' => count($values) >= $minPoints,
            'points' => count($values),
            'q1' => round($q1, 1),
            'q3' => round($q3, 1),
            'iqr' => round($iqr, 1),
            'low' => round(max($low, 0), 1),
            'high' => round($high, 1),
            'outliers' => [],
        ];

        if (! $result['enough']) {
            return $result;
        }

        foreach ($values as $index => $value) {
            if ($value > $high || $value < $low) {
                $result['outliers'][] = [
                    'label' => $labels[$index],
                    'value' => $value,
                    'direction' => $value > $high ? 'high' : 'low',
                ];
            }
        }

        return $result;
    }

    /**
     * Максимум и минимум ряда с подписями.
     *
     * @return array{max: ?array, min: ?array}
     */
    public static function extremes(array $labels, array $values): array
    {
        if ($values === []) {
            return ['max' => null, 'min' => null];
        }

        $maxIndex = array_keys($values, max($values))[0];
        $minIndex = array_keys($values, min($values))[0];

        return [
            'max' => ['label' => $labels[$maxIndex], 'value' => $values[$maxIndex]],
            'min' => ['label' => $labels[$minIndex], 'value' => $values[$minIndex]],
        ];
    }

    public static function percent(int $part, int $total): float
    {
        return $total > 0 ? round($part / $total * 100, 1) : 0.0;
    }
}
