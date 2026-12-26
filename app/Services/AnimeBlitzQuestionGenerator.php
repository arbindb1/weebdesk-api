<?php

namespace App\Services;

use App\Models\Anime;
use Illuminate\Support\Collection;

/**
 * Builds rapid-fire 4-option rounds from real `anime` columns (studios, year, score, episodes,
 * abstract_hint). No trivia table exists in this schema, so there is no `trivia` archetype yet.
 */
class AnimeBlitzQuestionGenerator
{
    public const POOL_SIZE = 400;

    private const OPTION_IDS = ['a', 'b', 'c', 'd'];

    private const BUILDERS = [
        'studio' => 'studioQuestion',
        'release_year' => 'yearQuestion',
        'higher_score' => 'scoreQuestion',
        'episode_count' => 'episodeQuestion',
        'synopsis_clue' => 'clueQuestion',
    ];

    /** @return list<array<string, mixed>> */
    public function generate(int $total): array
    {
        $pool = $this->loadPool();
        if ($pool->count() < 4) {
            abort(503, 'Not enough anime are available to start an Anime Blitz match.');
        }

        $order = collect(array_keys(self::BUILDERS))->shuffle()->values()->all();
        $used = [];
        $rounds = [];

        for ($i = 0; $i < $total; $i++) {
            $isFinal = $i === $total - 1;
            $question = null;
            for ($k = 0; $k < count($order) && $question === null; $k++) {
                $category = $order[($i + $k) % count($order)];
                $question = $this->{self::BUILDERS[$category]}($pool, $used);
                if ($question !== null) {
                    $question['category'] = $category;
                }
            }
            if ($question === null) {
                abort(503, 'Not enough anime data is available to build an Anime Blitz match.');
            }
            $used[$question['primary_id']] = true;

            $options = collect($question['options'])->shuffle()->values()
                ->map(fn (string $label, int $n) => ['id' => self::OPTION_IDS[$n], 'label' => $label])->all();
            $correct = collect($options)->firstWhere('label', $question['correct']);

            $rounds[] = [
                'index' => $i,
                'category' => $question['category'],
                'prompt' => $question['prompt'],
                'badge_label' => $isFinal ? 'FINAL 2X' : $question['badge'],
                'image_url' => $question['image_url'],
                'is_double_points' => $isFinal,
                'options' => $options,
                'correct_option_id' => $correct['id'],
                'answers' => [],
                'resolved' => false,
            ];
        }

        return $rounds;
    }

    /** @return Collection<int, Anime> */
    private function loadPool(): Collection
    {
        $columns = ['id', 'title', 'title_english', 'image_url', 'studios', 'year', 'score', 'episodes', 'abstract_hint', 'aliases'];
        $pool = Anime::query()->select($columns)->where('popularity', '>', 0)
            ->orderBy('popularity')->orderBy('id')->limit(self::POOL_SIZE)->get();
        if ($pool->unique('title')->count() < 4) {
            $pool = Anime::query()->select($columns)->orderBy('id')->limit(self::POOL_SIZE)->get();
        }

        return $pool->unique('title')->values();
    }

    /** @return ?array<string, mixed> */
    private function studioQuestion(Collection $pool, array $used): ?array
    {
        $all = $pool->flatMap(fn (Anime $a) => $this->studios($a))->unique()->values();
        foreach ($pool->shuffle() as $anime) {
            $studios = $this->studios($anime);
            if (isset($used[$anime->id]) || $studios === []) {
                continue;
            }
            $distractors = $all->reject(fn ($s) => in_array($s, $studios, true))->shuffle()->take(3)->all();
            if (count($distractors) < 3) {
                continue;
            }

            return $this->question($anime, "Which studio animated {$anime->title}?", 'STUDIO', $this->poster($anime), $studios[0], $distractors);
        }

        return null;
    }

    /** @return ?array<string, mixed> */
    private function yearQuestion(Collection $pool, array $used): ?array
    {
        $max = (int) date('Y') + 1;
        foreach ($pool->shuffle() as $anime) {
            $year = (int) $anime->year;
            if (isset($used[$anime->id]) || $year < 1960 || $year > $max) {
                continue;
            }
            $near = collect(range(-5, 5))->reject(fn ($d) => $d === 0)
                ->map(fn ($d) => $year + $d)->filter(fn ($y) => $y >= 1960 && $y <= $max)->shuffle()->take(3)->all();
            if (count($near) < 3) {
                continue;
            }

            return $this->question($anime, "When did {$anime->title} first air?", 'YEAR', $this->poster($anime), (string) $year, array_map('strval', $near));
        }

        return null;
    }

    /** @return ?array<string, mixed> */
    private function scoreQuestion(Collection $pool, array $used): ?array
    {
        return $this->highestOf($pool, $used, 'score', 'Which of these anime has the highest rating?', 'TOP RATED', fn ($v) => $v !== null && (float) $v > 0);
    }

    /** @return ?array<string, mixed> */
    private function episodeQuestion(Collection $pool, array $used): ?array
    {
        return $this->highestOf($pool, $used, 'episodes', 'Which anime has the most episodes?', 'MOST EPISODES', fn ($v) => $v !== null && (int) $v > 0);
    }

    /** @return ?array<string, mixed> */
    private function clueQuestion(Collection $pool, array $used): ?array
    {
        foreach ($pool->shuffle() as $anime) {
            if (isset($used[$anime->id])) {
                continue;
            }
            $clue = $this->scrub((string) $anime->abstract_hint, $anime);
            if (mb_strlen($clue) < 40) {
                continue;
            }
            $distractors = $pool->where('id', '!=', $anime->id)->pluck('title')->unique()->reject(fn ($t) => $t === $anime->title)->shuffle()->take(3)->all();
            if (count($distractors) < 3) {
                continue;
            }

            return $this->question($anime, "Which anime matches this clue?\n\n“{$clue}”", 'CLUE', null, $anime->title, $distractors);
        }

        return null;
    }

    /** Four anime with distinct, non-null values of $column; the unique maximum is the answer. */
    private function highestOf(Collection $pool, array $used, string $column, string $prompt, string $badge, callable $valid): ?array
    {
        $eligible = $pool->filter(fn (Anime $a) => $valid($a->{$column}));
        foreach ($eligible->reject(fn (Anime $a) => isset($used[$a->id]))->shuffle() as $top) {
            $others = $eligible->filter(fn (Anime $a) => $a->id !== $top->id && (float) $a->{$column} < (float) $top->{$column})
                ->shuffle()->unique(fn (Anime $a) => (float) $a->{$column})->unique('title')->take(3);
            if ($others->count() < 3) {
                continue;
            }

            return $this->question($top, $prompt, $badge, null, $top->title, $others->pluck('title')->all());
        }

        return null;
    }

    /**
     * @param  list<string>  $distractors
     * @return array<string, mixed>
     */
    private function question(Anime $primary, string $prompt, string $badge, ?string $image, string $correct, array $distractors): array
    {
        return [
            'primary_id' => $primary->id,
            'prompt' => $prompt,
            'badge' => $badge,
            'image_url' => $image,
            'correct' => $correct,
            'options' => array_merge([$correct], $distractors),
        ];
    }

    /** @return list<string> */
    private function studios(Anime $anime): array
    {
        return collect($anime->studios ?? [])->map(fn ($s) => trim((string) $s))->filter()->unique()->values()->all();
    }

    private function poster(Anime $anime): ?string
    {
        $url = (string) $anime->image_url;
        foreach (PosterSnipeService::NO_IMAGE_PATTERNS as $pattern) {
            if (str_contains(strtolower($url), strtolower(trim($pattern, '%')))) {
                return null;
            }
        }

        return $url === '' ? null : $url;
    }

    /** Masks every known name of the anime so the clue cannot give itself away. */
    private function scrub(string $text, Anime $anime): string
    {
        $names = collect([$anime->title, $anime->title_english, ...($anime->aliases ?? [])])
            ->map(fn ($n) => trim((string) $n))->filter(fn ($n) => mb_strlen($n) >= 3)
            ->sortByDesc(fn ($n) => mb_strlen($n))->all();
        foreach ($names as $name) {
            $text = preg_replace('/'.preg_quote($name, '/').'/iu', '____', $text) ?? $text;
        }
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? $text);

        return mb_strlen($text) > 180 ? rtrim(mb_substr($text, 0, 177)).'…' : $text;
    }
}
