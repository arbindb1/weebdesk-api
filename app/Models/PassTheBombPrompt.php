<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PassTheBombPrompt extends Model
{
    public const CATEGORIES = ['shonen', 'characters', 'studios_tropes', 'hardcore'];

    public const DIFFICULTIES = ['easy', 'medium', 'hard'];

    protected $fillable = ['prompt', 'category', 'difficulty', 'is_active'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
