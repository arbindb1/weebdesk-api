<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $drop_date Y-m-d
 * @property int $cell_index
 * @property int $anime_id
 * @property int $picks_count
 */
class AniGridPick extends Model
{
    protected $table = 'anigrid_picks';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'cell_index' => 'integer',
            'anime_id' => 'integer',
            'picks_count' => 'integer',
        ];
    }

    /** @return BelongsTo<Anime, $this> */
    public function anime(): BelongsTo
    {
        return $this->belongsTo(Anime::class);
    }
}
