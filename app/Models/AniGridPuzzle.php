<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $drop_date Y-m-d
 * @property list<array{type: string, value: string}> $rows
 * @property list<array{type: string, value: string}> $cols
 */
class AniGridPuzzle extends Model
{
    protected $table = 'anigrid_puzzles';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'rows' => 'array',
            'cols' => 'array',
        ];
    }
}
