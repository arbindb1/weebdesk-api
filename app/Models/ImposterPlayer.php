<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $room_id
 * @property string $player_uuid
 * @property string $player_name
 * @property Carbon $joined_at
 */
class ImposterPlayer extends Model
{
    public $timestamps = false;

    protected $fillable = ['room_id', 'player_uuid', 'player_name', 'joined_at'];

    protected function casts(): array
    {
        return ['joined_at' => 'datetime'];
    }

    /** @return BelongsTo<ImposterRoom, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(ImposterRoom::class, 'room_id');
    }
}
