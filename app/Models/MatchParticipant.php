<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatchParticipant extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function matchRecord(): BelongsTo
    {
        return $this->belongsTo(MatchRecord::class);
    }

    public function playerProgression(): BelongsTo
    {
        return $this->belongsTo(PlayerProgression::class);
    }
}
