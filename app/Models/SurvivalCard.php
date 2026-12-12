<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $type
 * @property int $cost
 * @property int $power
 * @property string $description
 * @property string|null $image_url
 */
class SurvivalCard extends Model
{
    public const TYPES = ['attack', 'defense', 'heal', 'trick'];

    protected $guarded = [];
}
