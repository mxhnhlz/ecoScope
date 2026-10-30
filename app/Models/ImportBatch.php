<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    use HasFactory;

    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $guarded = [];

    // Счётчики новой записи начинаются с нуля ещё до сохранения в базу.
    protected $attributes = [
        'total_found' => 0,
        'fetched_count' => 0,
        'added_count' => 0,
        'duplicate_count' => 0,
        'invalid_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'parameters' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class);
    }

    /**
     * Пропущенные записи: уже были в базе либо не содержали обязательных полей.
     */
    public function getSkippedCountAttribute(): int
    {
        return $this->duplicate_count + $this->invalid_count;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_COMPLETED => 'Завершён',
            self::STATUS_FAILED => 'Ошибка',
            default => 'Выполняется',
        };
    }
}
