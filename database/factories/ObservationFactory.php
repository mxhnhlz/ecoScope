<?php

namespace Database\Factories;

use App\Models\Observation;
use App\Models\Species;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Вымышленные наблюдения — только для автоматических тестов.
 *
 * @extends Factory<Observation>
 */
class ObservationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'gbif_key' => fake()->unique()->numberBetween(1_000_000_000, 9_999_999_999),
            'species_id' => Species::factory(),
            'event_date' => '2024-05-15',
            'year' => 2024,
            'month' => 5,
            'country_code' => 'RU',
            'latitude' => 55.75,
            'longitude' => 37.62,
            'basis_of_record' => 'HUMAN_OBSERVATION',
            'license' => 'http://creativecommons.org/licenses/by/4.0/legalcode',
        ];
    }

    /**
     * Наблюдение с заданной датой: год и месяц заполняются согласованно.
     */
    public function onDate(string $date): static
    {
        return $this->state([
            'event_date' => $date,
            'year' => (int) substr($date, 0, 4),
            'month' => (int) substr($date, 5, 2),
        ]);
    }

    public function withoutCoordinates(): static
    {
        return $this->state(['latitude' => null, 'longitude' => null]);
    }

    public function withoutDate(): static
    {
        return $this->state(['event_date' => null, 'year' => null, 'month' => null]);
    }
}
