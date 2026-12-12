<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $anime_title
 * @property string|null $image_url
 * @property int $tier
 * @property int $hp
 * @property int $attack
 * @property string $weakness
 */
class SurvivalBoss extends Model
{
    protected $guarded = [];
}
