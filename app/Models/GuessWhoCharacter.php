<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $anime_title
 * @property string|null $image_url
 * @property array<string, bool> $traits_json
 */
class GuessWhoCharacter extends Model
{
    /** The preset yes/no questions a player may ask. */
    public const TRAITS = [
        'has_sword',
        'white_hair',
        'dark_hair',
        'is_villain',
        'uses_energy_or_magic',
        'wears_mask_or_glasses',
        'is_leader',
        'died_in_canon',
        'is_female',
        'teen_hero',
        'has_scar_or_mark',
        'super_strength',
    ];

    protected $fillable = ['name', 'anime_title', 'image_url', 'traits_json'];

    protected function casts(): array
    {
        return ['traits_json' => 'array'];
    }

    public function hasTrait(string $key): bool
    {
        return (bool) ($this->traits_json[$key] ?? false);
    }
}
