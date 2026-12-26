<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GameRoom extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_ranked' => 'boolean',
            'settings' => 'array',
            'state' => 'array',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(PlayerProgression::class, 'host_progression_id');
    }

    public function players(): HasMany
    {
        return $this->hasMany(GameRoomPlayer::class)->orderBy('seat_number');
    }
}
