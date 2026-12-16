<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlayerProgression extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_played_date' => 'date', 'league_tier' => 'integer'];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(XpTransaction::class);
    }
}
