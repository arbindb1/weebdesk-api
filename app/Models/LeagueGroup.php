<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeagueGroup extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tier' => 'integer', 'member_count' => 'integer'];
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(LeagueSeason::class, 'league_season_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(LeagueParticipant::class);
    }
}
