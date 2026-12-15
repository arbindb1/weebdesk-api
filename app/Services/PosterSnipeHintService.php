<?php

namespace App\Services;

use App\Models\Anime;
use Illuminate\Support\Str;

/**
 * Five Poster Snipe hints, vaguest first. One unlocks per guess used, and
 * locked tiers are never built into the response.
 */
class PosterSnipeHintService
{
    private const TIERS = 5;

    /** Tier 1 fallback, keyed by the first genre. */
    private const VIBES = [
        'Action' => 'Somebody is about to throw the first punch.',
        'Adventure' => 'The road is long and home is far behind.',
        'Comedy' => 'Nobody here can keep a straight face.',
        'Drama' => 'Quiet words land the hardest.',
        'Fantasy' => 'The rules of our world do not apply.',
        'Horror' => 'Do not look behind you.',
        'Mystery' => 'Every answer opens another question.',
        'Romance' => 'Two hearts, and plenty left unsaid.',
        'Sci-Fi' => 'Tomorrow arrived with complications.',
        'Slice of Life' => 'Small days that stay with you.',
        'Sports' => 'Sweat, rivals and one more try.',
        'Supernatural' => 'Something unseen is keeping watch.',
        'Suspense' => 'One wrong move and it all unravels.',
    ];

    private const DEFAULT_VIBE = 'A story that is hard to put into words.';

    public function __construct(private AnimeFranchiseService $franchises) {}

    /** @return list<string> the first min($attemptsUsed, 5) hints */
    public function unlocked(Anime $anime, int $attemptsUsed): array
    {
        $count = max(0, min($attemptsUsed, self::TIERS));
        $hints = [];

        for ($tier = 1; $tier <= $count; $tier++) {
            $hints[] = match ($tier) {
                1 => $this->abstract($anime),
                2 => $this->metadata($anime),
                3 => $this->production($anime),
                4 => $this->identity($anime),
                default => $this->giveaway($anime),
            };
        }

        return $hints;
    }

    private function abstract(Anime $anime): string
    {
        $seeded = trim((string) $anime->abstract_hint);

        if ($seeded !== '') {
            return $this->maskTitle($anime, $seeded);
        }

        return self::VIBES[$anime->genres[0] ?? ''] ?? self::DEFAULT_VIBE;
    }

    private function metadata(Anime $anime): string
    {
        $genres = array_slice($anime->genres ?? [], 0, 2);

        return implode(' · ', [
            $anime->year ?? 'Unknown year',
            $genres === [] ? 'Unknown genres' : implode(', ', $genres),
        ]);
    }

    private function production(Anime $anime): string
    {
        return implode(' · ', [
            $anime->studios[0] ?? 'Unknown studio',
            $anime->episodes ? "{$anime->episodes} eps" : 'Unknown episode count',
        ]);
    }

    /** The most favorited character whose name does not give the title away. */
    private function identity(Anime $anime): string
    {
        $name = $anime->characters()
            ->orderByDesc('favorites')
            ->orderBy('id')
            ->pluck('name')
            ->first(fn (string $name) => $this->maskTitle($anime, $name) === $name);

        if ($name !== null) {
            return "Top character: {$name}";
        }

        $tier = match (true) {
            $anime->score === null => 'Unrated on MAL',
            $anime->score >= 8.5 => 'MAL score 8.5+',
            $anime->score >= 7.5 => 'MAL score 7.5 to 8.49',
            $anime->score >= 6.5 => 'MAL score 6.5 to 7.49',
            default => 'MAL score under 6.5',
        };

        return $tier.' · '.($anime->season ? Str::ucfirst($anime->season).' season' : 'Unknown season');
    }

    /** First letter of the title, every other letter blanked, with word lengths. */
    private function giveaway(Anime $anime): string
    {
        $title = Str::squish($anime->title_english ?: $anime->title);
        // A one-character title would be given away whole by its first letter.
        $keep = preg_match_all('/[\p{L}\p{N}]/u', $title) > 1 ? 1 : 0;
        $seen = 0;
        $masked = preg_replace_callback(
            '/[\p{L}\p{N}]/u',
            function (array $match) use (&$seen, $keep): string {
                return $seen++ < $keep ? $match[0] : '_';
            },
            $title,
        ) ?? '';

        $lengths = [];
        foreach (explode(' ', $title) as $word) {
            $length = preg_match_all('/[\p{L}\p{N}]/u', $word);
            if ($length > 0) {
                $lengths[] = $length;
            }
        }

        $unit = $lengths === [1] ? 'letter' : 'letters';

        return "{$masked} (".implode(', ', $lengths)." {$unit})";
    }

    /** Blanks either full title, its abbreviations, and any title word of 4+ characters. */
    private function maskTitle(Anime $anime, string $text): string
    {
        $patterns = [];
        $whole = fn (string $name): string => '/(?<![\p{L}\p{N}])'.preg_quote($name, '/').'(?![\p{L}\p{N}])/iu';

        foreach (array_filter([$anime->title, $anime->title_english]) as $title) {
            $patterns[] = $whole($title);

            foreach (preg_split('/[^\p{L}\p{N}]+/u', $title) ?: [] as $word) {
                if (mb_strlen($word) >= 4) {
                    $patterns[] = '/'.preg_quote($word, '/').'/iu';
                }
            }
        }

        $patterns = [...$patterns, ...array_map($whole, $this->franchises->abbreviations($anime))];

        return preg_replace($patterns, '_____', $text) ?? self::DEFAULT_VIBE;
    }
}
