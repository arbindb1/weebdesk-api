<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MascotItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'price_coins' => 'integer',
            'unlock_level' => 'integer',
            'sort_order' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'metadata' => 'array',
        ];
    }

    /** @return array<string, mixed> The shape of one equipped layer. */
    public function toLayer(): array
    {
        return $this->only(['slug', 'name', 'asset_key', 'rarity', 'metadata']);
    }
}
