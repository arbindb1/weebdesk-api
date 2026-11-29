<?php

namespace App\Services;

use App\Models\Character;
use Illuminate\Support\Collection;

/**
 * Rule-based scoring only: no model or AI API calls, ever.
 *
 * @phpstan-type Archetype array{id: int, title: string, roast_copy: string, badge_color: string, traits: array<string, float>}
 */
class RedFlagScorer
{
    /**
     * Derive red-flag tags from a character biography.
     *
     * @return list<string>
     */
    public function extractTags(?string $about): array
    {
        $about = mb_strtolower((string) $about);
        $tags = [];

        foreach (config('redflags.keywords') as $tag => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($about, $needle)) {
                    $tags[] = $tag;
                    break;
                }
            }
        }

        return $tags;
    }

    /**
     * Score one character by its tags. Unknown tags are ignored.
     *
     * @return array{score: int, flags: array<string, int>, verdict: string}
     */
    public function scoreCharacter(Character $character): array
    {
        $weights = config('redflags.weights');
        $flags = [];

        foreach (array_unique($character->tags ?? []) as $tag) {
            if (isset($weights[$tag])) {
                $flags[$tag] = $weights[$tag];
            }
        }

        $score = min(100, array_sum($flags));

        return ['score' => $score, 'flags' => $flags, 'verdict' => $this->verdict($score)];
    }

    /**
     * Score a set of characters, worst offender first, and match the set to an archetype.
     *
     * @param  Collection<int, Character>  $characters
     * @return array{total: int, average: float, percentage: int, archetype: Archetype, results: list<array<string, mixed>>}
     */
    public function scan(Collection $characters): array
    {
        $results = $characters
            ->map(fn (Character $c) => ['character' => $c] + $this->scoreCharacter($c))
            ->sortByDesc('score')
            ->values();

        $total = (int) $results->sum('score');
        $average = $results->isEmpty() ? 0.0 : round($total / $results->count(), 1);

        // Sum each tag's weight across the picks; order of picks cannot change the sum.
        $traits = [];
        foreach ($results as $result) {
            foreach ($result['flags'] as $tag => $weight) {
                $traits[$tag] = ($traits[$tag] ?? 0) + $weight;
            }
        }

        return [
            'total' => $total,
            'average' => $average,
            // Each character score is capped at 100, so the average is already a percentage.
            'percentage' => (int) round($average),
            'archetype' => $this->matchArchetype($traits),
            'results' => array_values($results->all()),
        ];
    }

    /**
     * Archetype with the highest cosine similarity to the trait vector; ties go to the
     * lowest id. A zero vector (no red flags at all) returns the fallback archetype.
     *
     * @param  array<string, int|float>  $traits
     * @return Archetype
     */
    public function matchArchetype(array $traits): array
    {
        /** @var Archetype $fallback */
        $fallback = config('redflags.fallback_archetype');

        if ($this->magnitude($traits) == 0) {
            return $fallback;
        }

        /** @var list<Archetype> $archetypes */
        $archetypes = config('redflags.archetypes');
        usort($archetypes, fn (array $a, array $b) => $a['id'] <=> $b['id']);

        $best = $fallback;
        $bestScore = 0.0;

        foreach ($archetypes as $archetype) {
            $score = $this->cosine($traits, $archetype['traits']);

            // Strictly greater, so on a tie the earlier (lower id) archetype is kept.
            if ($score > $bestScore + 1e-9) {
                $best = $archetype;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * @param  array<string, int|float>  $a
     * @param  array<string, int|float>  $b
     */
    private function cosine(array $a, array $b): float
    {
        $magnitudes = $this->magnitude($a) * $this->magnitude($b);

        if ($magnitudes == 0) {
            return 0.0;
        }

        $dot = 0.0;
        foreach ($a as $key => $value) {
            $dot += $value * ($b[$key] ?? 0);
        }

        return $dot / $magnitudes;
    }

    /** @param  array<string, int|float>  $vector */
    private function magnitude(array $vector): float
    {
        return sqrt(array_sum(array_map(fn ($v) => $v * $v, $vector)));
    }

    public function verdict(int $score): string
    {
        $verdicts = config('redflags.verdicts');
        krsort($verdicts);

        foreach ($verdicts as $min => $label) {
            if ($score >= $min) {
                return $label;
            }
        }

        return 'Green flag';
    }
}
