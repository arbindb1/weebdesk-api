<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $option_a
 * @property string $option_b
 * @property ?string $category
 * @property int $votes_a
 * @property int $votes_b
 * @property ?string $image_a_url
 * @property ?string $image_b_url
 */
class WyrPrompt extends Model
{
    protected $guarded = [];

    protected $attributes = ['votes_a' => 0, 'votes_b' => 0];

    protected function casts(): array
    {
        return ['votes_a' => 'integer', 'votes_b' => 'integer'];
    }
}
