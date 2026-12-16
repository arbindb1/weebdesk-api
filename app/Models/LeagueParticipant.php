<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeagueParticipant extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'weekly_xp' => 'integer',
            'final_rank' => 'integer',
            'reward_coins' => 'integer',
            'reward_claimed_at' => 'datetime',
            'joined_at' => 'datetime',
        ];
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(LeagueSeason::class, 'league_season_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(LeagueGroup::class, 'league_group_id');
    }

    public function progression(): BelongsTo
    {
        return $this->belongsTo(PlayerProgression::class, 'player_progression_id');
    }
}
