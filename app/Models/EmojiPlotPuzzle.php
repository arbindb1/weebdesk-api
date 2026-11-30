<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $drop_date Y-m-d
 * @property int $anime_id
 * @property list<string> $emojis
 * @property-read Anime $anime
 */
class EmojiPlotPuzzle extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'anime_id' => 'integer',
            'emojis' => 'array',
        ];
    }

    /** @return BelongsTo<Anime, $this> */
    public function anime(): BelongsTo
    {
        return $this->belongsTo(Anime::class);
    }
}
