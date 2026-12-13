<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WeebFeudQuestion extends Model
{
    public const CATEGORIES = ['shonen', 'characters', 'tropes_memes', 'studios_culture'];

    public const DIFFICULTIES = ['easy', 'medium', 'hard'];

    protected $fillable = ['prompt', 'category', 'difficulty', 'answers', 'is_active'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['answers' => 'array', 'is_active' => 'boolean'];
    }
}
