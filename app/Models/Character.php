<?php

namespace App\Models;

use Database\Factories\CharacterFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property list<string>|null $tags */
class Character extends Model
{
    /** @use HasFactory<CharacterFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tags' => 'array'];
    }

    /** @return BelongsTo<Anime, $this> */
    public function anime(): BelongsTo
    {
        return $this->belongsTo(Anime::class);
    }
}
