<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $anime_title
 * @property string|null $image_url
 * @property string $vague_clue
 * @property int $power_level
 * @property array{attack: int, speed: int, iq: int, hax: int, durability: int} $stats
 */
class AuctionCharacter extends Model
{
    public const STATS = ['attack', 'speed', 'iq', 'hax', 'durability'];

    protected $fillable = ['name', 'anime_title', 'image_url', 'vague_clue', 'power_level', 'stats'];

    protected function casts(): array
    {
        return [
            'power_level' => 'integer',
            'stats' => 'array',
        ];
    }
}
