<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Дополнительное название вида: народное название на каком-либо языке
 * или научный синоним. Используется для поиска и показывается справочно.
 */
class SpeciesName extends Model
{
    use HasFactory;

    public const KIND_VERNACULAR = 'vernacular';

    public const KIND_SYNONYM = 'synonym';

    public const SOURCE_GBIF = 'gbif';

    public const SOURCE_WIKIDATA = 'wikidata';

    protected $guarded = [];

    public function species(): BelongsTo
    {
        return $this->belongsTo(Species::class);
    }
}
