<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $anime_title
 * @property string|null $image_url
 * @property array<string, string> $fields
 * @property string $verdict
 * @property string $reason
 */
class GatekeeperId extends Model
{
    public const ADMIT = 'admit';

    public const DENY = 'deny';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['fields' => 'array'];
    }
}
