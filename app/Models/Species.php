<?php

namespace App\Models;

use App\Support\License;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Species extends Model
{
    use HasFactory;

    protected $table = 'species';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_favorite' => 'boolean',
            'names_checked_at' => 'datetime',
            'image_checked_at' => 'datetime',
        ];
    }

    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class);
    }

    public function names(): HasMany
    {
        return $this->hasMany(SpeciesName::class);
    }

    /**
     * Поиск без учёта регистра по научному названию, основным народным
     * названиям и всем сохранённым вариантам (синонимам, другим русским названиям).
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $pattern = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(function (Builder $inner) use ($pattern) {
            $inner->whereLike('species.scientific_name', $pattern)
                ->orWhereLike('species.vernacular_name', $pattern)
                ->orWhereLike('species.vernacular_name_ru', $pattern)
                ->orWhereExists(function ($names) use ($pattern) {
                    $names->selectRaw('1')
                        ->from('species_names')
                        ->whereColumn('species_names.species_id', 'species.id')
                        ->whereLike('species_names.name', $pattern);
                });
        });
    }

    /**
     * Распространённое название: русское, иначе английское, иначе пусто.
     */
    public function getCommonNameAttribute(): ?string
    {
        return $this->vernacular_name_ru ?: $this->vernacular_name;
    }

    /**
     * Главное название для интерфейса: русское → распространённое → научное.
     * Перевод научного названия не придумывается.
     */
    public function getDisplayNameAttribute(): string
    {
        return $this->common_name ?: $this->scientific_name;
    }

    /**
     * Есть ли у вида название, отличное от научного.
     */
    public function getHasCommonNameAttribute(): bool
    {
        return $this->common_name !== null && $this->common_name !== '';
    }

    public function getHasImageAttribute(): bool
    {
        return (bool) ($this->image_thumbnail_url || $this->image_url);
    }

    /**
     * Бактерии, археи и вирусы: на их фотографиях видны колонии или следы
     * воздействия на хозяина, а не сам организм — это поясняется в подписи.
     */
    public function getIsMicroorganismAttribute(): bool
    {
        return in_array($this->kingdom, ['Bacteria', 'Archaea', 'Viruses'], true);
    }

    public function getImageLicenseLabelAttribute(): ?string
    {
        return License::label($this->image_license);
    }

    /**
     * Подпись к фото: автор, лицензия. Нужна по условиям лицензий CC BY и CC BY-NC.
     */
    public function getImageAttributionAttribute(): ?string
    {
        if (! $this->has_image) {
            return null;
        }

        $author = $this->image_creator ?: $this->image_rights_holder;

        return implode(' · ', array_filter([
            $author ? '© '.$author : null,
            $this->image_license_label,
        ]));
    }

    public function getGbifUrlAttribute(): string
    {
        return 'https://www.gbif.org/species/'.$this->gbif_taxon_key;
    }

    public function getGbifOccurrencesUrlAttribute(): string
    {
        return 'https://www.gbif.org/occurrence/search?taxon_key='.$this->gbif_taxon_key;
    }

    /**
     * Краткая систематика для карточки: класс, отряд, семейство.
     */
    public function getShortClassificationAttribute(): array
    {
        return array_values(array_filter([$this->class_name, $this->order_name, $this->family]));
    }

    /**
     * Данные вида для JSON (автодополнение, графики): только простые строки и числа.
     */
    public function toSuggestion(?int $observations = null): array
    {
        return [
            'id' => $this->id,
            'name' => $this->display_name,
            'scientificName' => $this->scientific_name,
            'hasCommonName' => $this->has_common_name,
            'rank' => $this->taxon_rank,
            'className' => $this->class_name,
            'observations' => $observations ?? $this->observations_count,
        ];
    }
}
