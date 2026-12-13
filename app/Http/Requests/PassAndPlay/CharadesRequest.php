<?php

namespace App\Http\Requests\PassAndPlay;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CharadesRequest extends FormRequest
{
    public const DECKS = [
        'popular_anime' => 'Popular Anime',
        'iconic_characters' => 'Iconic Characters',
        'shonen_action' => 'Shonen & Action',
        'movies' => 'Anime Movies',
        'mixed' => 'Chaos Mix',
    ];

    /** Difficulty => how many of the most popular entries are eligible. */
    public const POOL_SIZES = [
        'easy' => 150,
        'medium' => 400,
        'hard' => 1000,
        'all' => 500,
    ];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'deck' => ['nullable', Rule::in(array_keys(self::DECKS))],
            'difficulty' => ['nullable', Rule::in(array_keys(self::POOL_SIZES))],
            'count' => ['nullable', 'integer', 'min:10', 'max:80'],
        ];
    }
}
