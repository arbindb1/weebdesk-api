<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameRoomPlayer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_ready' => 'boolean',
            'is_connected' => 'boolean',
            'seat_number' => 'integer',
            'score' => 'integer',
            'last_seen_at' => 'datetime',
            'joined_at' => 'datetime',
        ];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(GameRoom::class, 'game_room_id');
    }

    public function playerProgression(): BelongsTo
    {
        return $this->belongsTo(PlayerProgression::class);
    }
}
