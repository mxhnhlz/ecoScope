<?php

namespace Database\Factories;

use App\Models\ImportBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Вымышленные записи истории импортов — только для автоматических тестов.
 *
 * @extends Factory<ImportBatch>
 */
class ImportBatchFactory extends Factory
{
    public function definition(): array
    {
        return [
            'status' => ImportBatch::STATUS_COMPLETED,
            'parameters' => ['country' => 'RU', 'limit' => 100],
            'total_found' => 100,
            'fetched_count' => 100,
            'added_count' => 100,
            'started_at' => now(),
            'finished_at' => now(),
        ];
    }
}
