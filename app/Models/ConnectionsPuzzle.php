<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $drop_date Y-m-d
 * @property list<array{title: string, difficulty: int, items: list<string>}> $groups
 */
class ConnectionsPuzzle extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['groups' => 'array'];
    }
}
