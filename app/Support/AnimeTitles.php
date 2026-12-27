<?php

namespace App\Support;

use App\Models\Anime;

/**
 * The title keys every anime-returning endpoint shares. `anime.title` holds the romaji
 * (there is no kanji column), so it serves as both the Japanese and the romaji name.
 */
final class AnimeTitles
{
    /** The name to show first: English, or the romaji title when there is none. */
    public static function display(Anime $anime): string
    {
        return (string) ($anime->title_english ?: $anime->title);
    }

    /** @return array{title_english: ?string, title_japanese: ?string, title_romaji: ?string} */
    public static function for(?Anime $anime): array
    {
        return [
            'title_english' => $anime?->title_english ?: $anime?->title,
            'title_japanese' => $anime?->title,
            'title_romaji' => $anime?->title,
        ];
    }
}
