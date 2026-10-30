<?php

namespace App\Support;

use App\Models\Species;

/**
 * Описание параметров анализа понятным текстом — для сохранённых отчётов и CSV.
 */
class FilterDescription
{
    /**
     * @return string[]
     */
    public static function lines(array $parameters): array
    {
        $lines = [];

        $speciesIds = array_filter([...($parameters['species'] ?? []), $parameters['species_id'] ?? null]);

        if ($speciesIds !== []) {
            $names = Species::whereIn('id', $speciesIds)->get()
                ->map(fn (Species $species) => $species->has_common_name
                    ? "{$species->display_name} ({$species->scientific_name})"
                    : $species->scientific_name)
                ->all();

            $lines[] = (count($names) > 1 ? 'Виды: ' : 'Вид: ').implode(', ', $names);
        }

        if (! empty($parameters['q'])) {
            $lines[] = "Название содержит: «{$parameters['q']}»";
        }

        if (! empty($parameters['country'])) {
            $lines[] = 'Страна: '.Countries::name($parameters['country']);
        }

        if (! empty($parameters['region'])) {
            $lines[] = "Регион: {$parameters['region']}";
        }

        if (! empty($parameters['territories'])) {
            $lines[] = 'Сравниваемые страны: '.implode(', ', array_map(fn ($code) => Countries::name($code), $parameters['territories']));
        }

        if (! empty($parameters['year_from']) || ! empty($parameters['year_to'])) {
            $lines[] = 'Годы: '.($parameters['year_from'] ?? '…').'–'.($parameters['year_to'] ?? '…');
        }

        if (! empty($parameters['date_from']) || ! empty($parameters['date_to'])) {
            $lines[] = 'Даты: '.($parameters['date_from'] ?? '…').' — '.($parameters['date_to'] ?? '…');
        }

        if (! empty($parameters['period_a_from'])) {
            $lines[] = 'Период 1: '.$parameters['period_a_from'].'–'.($parameters['period_a_to'] ?? $parameters['period_a_from']);
        }

        if (! empty($parameters['period_b_from'])) {
            $lines[] = 'Период 2: '.$parameters['period_b_from'].'–'.($parameters['period_b_to'] ?? $parameters['period_b_from']);
        }

        if (! empty($parameters['basis'])) {
            $lines[] = 'Основание записи: '.BasisOfRecord::label($parameters['basis']);
        }

        if (! empty($parameters['has_coordinates'])) {
            $lines[] = 'Только записи с координатами';
        }

        if (! empty($parameters['favorites'])) {
            $lines[] = 'Только избранные наблюдения';
        }

        return $lines;
    }
}
