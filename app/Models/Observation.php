<?php

namespace App\Models;

use App\Support\BasisOfRecord;
use App\Support\Countries;
use App\Support\License;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Observation extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'latitude' => 'float',
            'longitude' => 'float',
            'is_favorite' => 'boolean',
        ];
    }

    public function species(): BelongsTo
    {
        return $this->belongsTo(Species::class);
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }

    /**
     * Общие фильтры наблюдений. Один и тот же набор используется в каталоге,
     * экспорте CSV, на карте и в аналитике, чтобы логика не дублировалась.
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['q'] ?? null, function (Builder $q, string $term) {
                $q->whereHas('species', fn (Builder $species) => $species->search($term));
            })
            ->when($filters['species_id'] ?? null, fn (Builder $q, $id) => $q->where('observations.species_id', $id))
            ->when($filters['species_ids'] ?? null, fn (Builder $q, array $ids) => $q->whereIn('observations.species_id', $ids))
            ->when($filters['country'] ?? null, fn (Builder $q, $code) => $q->where('observations.country_code', $code))
            ->when($filters['region'] ?? null, fn (Builder $q, $region) => $q->where('observations.state_province', $region))
            ->when($filters['year_from'] ?? null, fn (Builder $q, $year) => $q->where('observations.year', '>=', $year))
            ->when($filters['year_to'] ?? null, fn (Builder $q, $year) => $q->where('observations.year', '<=', $year))
            ->when($filters['basis'] ?? null, fn (Builder $q, $basis) => $q->where('observations.basis_of_record', $basis))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $date) => $q->whereDate('observations.event_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $date) => $q->whereDate('observations.event_date', '<=', $date))
            ->when($filters['has_coordinates'] ?? false, fn (Builder $q) => $q->withCoordinates())
            ->when($filters['favorites'] ?? false, fn (Builder $q) => $q->where('observations.is_favorite', true));
    }

    public function scopeWithCoordinates(Builder $query): Builder
    {
        return $query->whereNotNull('observations.latitude')->whereNotNull('observations.longitude');
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    public function getGbifUrlAttribute(): string
    {
        return 'https://www.gbif.org/occurrence/'.$this->gbif_key;
    }

    public function getCountryNameAttribute(): ?string
    {
        return Countries::name($this->country_code);
    }

    public function getBasisLabelAttribute(): ?string
    {
        return BasisOfRecord::label($this->basis_of_record);
    }

    /**
     * Дата для показа: полная, либо «месяц.год», либо только год.
     */
    public function getDateLabelAttribute(): ?string
    {
        if ($this->event_date) {
            return $this->event_date->format('d.m.Y');
        }

        if ($this->year && $this->month) {
            return sprintf('%02d.%d', $this->month, $this->year);
        }

        return $this->year ? (string) $this->year : null;
    }

    /**
     * Короткое обозначение лицензии Creative Commons по её адресу.
     */
    public function getLicenseLabelAttribute(): ?string
    {
        return License::label($this->license);
    }
}
