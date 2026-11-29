<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $guest_uuid
 * @property string $drop_date Y-m-d
 * @property int $guesses_used
 * @property array<int|string, int>|null $cells cell_index => anime_id
 */
class AniGridBoard extends Model
{
    protected $table = 'anigrid_boards';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'guesses_used' => 'integer',
            'cells' => 'array',
        ];
    }
}
