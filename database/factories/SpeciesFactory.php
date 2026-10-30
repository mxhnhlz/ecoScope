<?php

namespace Database\Factories;

use App\Models\Species;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Вымышленные виды — только для автоматических тестов.
 *
 * @extends Factory<Species>
 */
class SpeciesFactory extends Factory
{
    public function definition(): array
    {
        return [
            'gbif_taxon_key' => fake()->unique()->numberBetween(1_000_000, 9_999_999),
            'scientific_name' => ucfirst(fake()->unique()->lexify('??????')).' '.fake()->lexify('??????'),
            'taxon_rank' => 'SPECIES',
            'kingdom' => 'Animalia',
            'phylum' => 'Chordata',
            'class_name' => 'Aves',
        ];
    }
}
