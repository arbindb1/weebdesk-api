<?php

namespace App\Http\Requests\PassAndPlay;

use App\Http\Requests\Concerns\HasExcludeIds;
use App\Support\ExcludeIds;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CharadesRequest extends FormRequest
{
    use HasExcludeIds;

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

    /**
     * Anime and characters have separate ids. A card id ("anime_12") excludes that
     * card; a bare number excludes both.
     *
     * @return list<int>
     */
    public function excluded(string $type): array
    {
        return ExcludeIds::parse($this->input('exclude_ids'), $type);
    }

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
            'exclude_ids' => $this->excludeIdsRules(),
            'count' => ['nullable', 'integer', 'min:10', 'max:80'],
        ];
    }
}
