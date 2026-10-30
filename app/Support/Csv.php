<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Выгрузка CSV для русскоязычного Excel: UTF-8 с меткой BOM, разделитель «;».
 */
class Csv
{
    /**
     * @param  callable(callable(array): void): void  $writer  получает функцию записи одной строки
     */
    public static function download(string $filename, callable $writer): StreamedResponse
    {
        return response()->streamDownload(function () use ($writer) {
            $output = fopen('php://output', 'w');

            // Метка UTF-8, чтобы Excel правильно показал кириллицу.
            fwrite($output, "\xEF\xBB\xBF");

            $writer(fn (array $values) => self::writeRow($output, $values));

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  resource  $output
     */
    public static function writeRow($output, array $values): void
    {
        // Текст, начинающийся с «=», «+», «-» или «@», Excel принял бы за формулу.
        // Апостроф в начале заставляет показать его как обычный текст.
        $values = array_map(function ($value) {
            return is_string($value) && ! is_numeric($value) && preg_match('/^[=+\-@]/', $value)
                ? "'".$value
                : $value;
        }, $values);

        // Разделитель «;» — его ожидает русскоязычный Excel.
        fputcsv($output, $values, ';', '"', '');
    }
}
