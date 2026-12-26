<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatchmakingTicket extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['elo_rating' => 'integer', 'expires_at' => 'datetime'];
    }

    public function playerProgression(): BelongsTo
    {
        return $this->belongsTo(PlayerProgression::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(GameRoom::class, 'matched_room_id');
    }
}
