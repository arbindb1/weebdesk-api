<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $guest_uuid
 * @property string $drop_date Y-m-d
 * @property int $connections_puzzle_id
 * @property int $guesses_used
 * @property int $mistakes
 * @property list<int> $solved_groups
 * @property list<list<string>> $guesses
 */
class ConnectionsAttempt extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'connections_puzzle_id' => 'integer',
            'guesses_used' => 'integer',
            'mistakes' => 'integer',
            'solved_groups' => 'array',
            'guesses' => 'array',
        ];
    }
}
