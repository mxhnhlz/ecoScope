<?php

namespace Database\Factories;

use App\Models\Species;
use App\Models\SpeciesName;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Вымышленные названия видов — только для автоматических тестов.
 *
 * @extends Factory<SpeciesName>
 */
class SpeciesNameFactory extends Factory
{
    public function definition(): array
    {
        return [
            'species_id' => Species::factory(),
            'name' => fake()->unique()->lexify('????????'),
            'language' => 'rus',
            'kind' => SpeciesName::KIND_VERNACULAR,
            'source' => SpeciesName::SOURCE_GBIF,
        ];
    }

    public function synonym(): static
    {
        return $this->state(['language' => null, 'kind' => SpeciesName::KIND_SYNONYM]);
    }
}
