<?php

namespace App\Services;

use App\Models\Anime;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Title matching and letter maths for Anime Chain. Matchable titles come from the catalog's
 * `title`, `title_english` and the JSON `aliases` column (romaji + synonyms).
 */
class AnimeChainHelper
{
    public const MIN_CATALOG = 10;

    public const SAFE_REMAINING = 5;

    public function firstAlphaLetter(string $title): ?string
    {
        return preg_match('/[A-Za-z]/', Str::ascii($title), $m) ? strtoupper($m[0]) : null;
    }

    public function lastAlphaLetter(string $title): ?string
    {
        return preg_match('/([A-Za-z])[^A-Za-z]*$/', Str::ascii($title), $m) ? strtoupper($m[1]) : null;
    }

    /** Lowercase, punctuation-free key so "re zero" and "Re:Zero" compare equal. */
    public function key(string $title): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($title))) ?? '';
    }

    /** @return list<string> every matchable, de-duplicated title of the anime (main title first) */
    public function titlesFor(Anime $anime): array
    {
        $titles = [];
        $seen = [];
        foreach ([$anime->title, $anime->title_english, ...($anime->aliases ?? [])] as $t) {
            $t = is_string($t) ? trim($t) : '';
            if ($t === '' || isset($seen[$k = $this->key($t)]) || $k === '') {
                continue;
            }
            $seen[$k] = true;
            $titles[] = $t;
        }

        return $titles;
    }

    /** Title to display for the anime: the main title, or English when the main one has no letters. */
    public function displayTitle(Anime $anime): ?string
    {
        foreach ([$anime->title, $anime->title_english] as $t) {
            if (is_string($t) && $this->firstAlphaLetter($t) !== null && $this->lastAlphaLetter($t) !== null) {
                return $t;
            }
        }

        return null;
    }

    /** Best title of the anime that starts with $letter, or null. */
    public function titleStartingWith(Anime $anime, string $letter): ?string
    {
        foreach ($this->titlesFor($anime) as $t) {
            if ($this->firstAlphaLetter($t) === $letter && $this->lastAlphaLetter($t) !== null) {
                return $t;
            }
        }

        return null;
    }

    public function findByTitle(string $raw): ?Anime
    {
        $key = $this->key($raw);
        if ($key === '') {
            return null;
        }
        $words = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($raw)), -1, PREG_SPLIT_NO_EMPTY);
        $pattern = '%'.implode('%', $words).'%';

        $candidates = $this->matchingQuery($pattern)->limit(60)->get();
        foreach ($candidates as $anime) {
            foreach ($this->titlesFor($anime) as $t) {
                if ($this->key($t) === $key) {
                    return $anime;
                }
            }
        }

        return null;
    }

    /** @return Collection<int, Anime> prefix matches first, then contains; max $limit */
    public function search(string $query, int $limit = 6): Collection
    {
        $q = Str::lower(trim($query));
        $escaped = addcslashes($q, '%_\\');
        $found = collect();
        foreach (["{$escaped}%", "%{$escaped}%"] as $pattern) {
            $found = $found->merge($this->matchingQuery($pattern, escape: true)->orderBy('popularity')->limit($limit)->get())
                ->unique('id');
            if ($found->count() >= $limit) {
                break;
            }
        }

        return $found->take($limit)->values();
    }

    /** Case-insensitive LIKE across title, English title and the aliases JSON (cast to text; Postgres + SQLite). */
    private function matchingQuery(string $pattern, bool $escape = false)
    {
        $esc = $escape ? " ESCAPE '\\'" : '';

        return Anime::query()->where(function ($q) use ($pattern, $esc) {
            $q->whereRaw("LOWER(title) LIKE ?{$esc}", [$pattern])
                ->orWhereRaw("LOWER(title_english) LIKE ?{$esc}", [$pattern])
                ->orWhereRaw("LOWER(CAST(aliases AS TEXT)) LIKE ?{$esc}", [$pattern]);
        });
    }

    /**
     * Opening / replacement seed: its last letter has >= SAFE_REMAINING other unused anime starting with
     * it; otherwise the letter with the most left. 503 when the catalog is too small.
     *
     * @param  list<int>  $usedIds
     */
    public function pickSeed(array $usedIds): Anime
    {
        $used = array_flip($usedIds);
        /** @var array<string, list<int>> $byStart letter => anime ids having any title starting with it */
        $byStart = [];
        /** @var array<int, array{title: string, end: string}> $candidates */
        $candidates = [];
        $valid = 0;

        foreach (Anime::query()->select('id', 'title', 'title_english', 'aliases')->cursor() as $row) {
            $anime = $row;
            $display = $this->displayTitle($anime);
            if ($display === null) {
                continue;
            }
            $valid++;
            foreach ($this->titlesFor($anime) as $t) {
                if ($l = $this->firstAlphaLetter($t)) {
                    $byStart[$l][$row->id] = true;
                }
            }
            if (! isset($used[$row->id])) {
                $candidates[$row->id] = ['end' => $this->lastAlphaLetter($display)];
            }
        }

        if ($valid < self::MIN_CATALOG || $candidates === []) {
            abort(503, 'The anime catalog is too small for Anime Chain.');
        }

        $remaining = function (int $id, string $letter) use ($byStart, $used): int {
            $ids = $byStart[$letter] ?? [];
            unset($ids[$id]);

            return count(array_diff_key($ids, $used));
        };

        $safe = [];
        $best = [];
        $bestCount = -1;
        foreach ($candidates as $id => $c) {
            $n = $remaining($id, $c['end']);
            if ($n >= self::SAFE_REMAINING) {
                $safe[] = $id;
            }
            if ($n > $bestCount) {
                $bestCount = $n;
                $best = [$id];
            } elseif ($n === $bestCount) {
                $best[] = $id;
            }
        }
        $pool = $safe !== [] ? $safe : $best;

        return Anime::findOrFail($pool[array_rand($pool)]);
    }

    /** @param  list<int>  $usedIds */
    public function unusedStartingWith(string $letter, array $usedIds): int
    {
        $used = array_flip($usedIds);
        $count = 0;
        foreach (Anime::query()->select('id', 'title', 'title_english', 'aliases')->cursor() as $row) {
            if (isset($used[$row->id])) {
                continue;
            }
            $anime = $row;
            foreach ($this->titlesFor($anime) as $t) {
                if ($this->firstAlphaLetter($t) === $letter && $this->lastAlphaLetter($t) !== null) {
                    $count++;
                    break;
                }
            }
        }

        return $count;
    }
}
