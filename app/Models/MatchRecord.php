<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MatchRecord extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'played_at' => 'datetime', 'is_ranked' => 'boolean'];
    }

    public function participants(): HasMany
    {
        return $this->hasMany(MatchParticipant::class);
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(PlayerProgression::class, 'winner_progression_id');
    }
}
