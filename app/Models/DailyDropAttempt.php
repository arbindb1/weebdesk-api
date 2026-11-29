<?php

namespace App\Models;

use Database\Factories\DailyDropAttemptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $guest_uuid
 * @property Carbon $drop_date
 * @property int $anime_id
 * @property int $guesses_used
 * @property bool $solved
 * @property-read Anime $anime
 */
class DailyDropAttempt extends Model
{
    /** @use HasFactory<DailyDropAttemptFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'drop_date' => 'date',
            'solved' => 'boolean',
        ];
    }

    /** @return BelongsTo<Anime, $this> */
    public function anime(): BelongsTo
    {
        return $this->belongsTo(Anime::class);
    }
}
