<?php

namespace App\Services;

use App\Models\Anime;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Builds a guaranteed-solvable 3x3 Anime Tic-Tac-Toe grid from the real catalog. Every cell (row x col)
 * must have at least MIN_PER_CELL matching anime and the nine cells together at least MIN_UNION distinct ones.
 * Criteria: genre, studio, era (year), score_tier, episodes — all evaluated by matchesCriterion().
 */
class AnimeTicTacToeBoardGenerator
{
    public const MIN_PER_CELL = 2;

    public const MIN_UNION = 9;

    private const RANDOM_ATTEMPTS = 300;

    private const DETERMINISTIC_TOP = 10;

    /** Pools are tried from rich criteria (>= N anime) down to anything with 2 matches. */
    private const POOL_THRESHOLDS = [8, 2];

    private const MAX_GENRES = 20;

    private const MAX_STUDIOS = 15;

    private const ERAS = [
        'pre_2010' => ['Pre-2010', 'Pre-2010'],
        '2010s' => ['2010–2019', '2010s'],
        '2020s' => ['2020+', '2020+'],
    ];

    private const SCORES = ['7.0', '8.0', '8.5'];

    private const EPISODES = [
        '1-13' => ['1–13 Eps', '1–13 eps'],
        '24+' => ['24+ Eps', '24+ eps'],
    ];

    /**
     * @return array{rows: list<array<string, string>>, cols: list<array<string, string>>}
     */
    public function generate(?int $seed = null): array
    {
        $catalog = Anime::query()->select('id', 'genres', 'studios', 'year', 'score', 'episodes')->get();
        $candidates = $this->candidates($catalog);

        $sets = [];
        foreach ($candidates as $c) {
            $sets[$c['id']] = [];
        }
        foreach ($catalog as $anime) {
            foreach ($candidates as $c) {
                if ($this->matchesCriterion($anime, $c)) {
                    $sets[$c['id']][$anime->id] = true;
                }
            }
        }
        $byId = array_column($candidates, null, 'id');
        $rng = new Randomizer(new Mt19937($seed ?? random_int(1, PHP_INT_MAX)));

        foreach (self::POOL_THRESHOLDS as $min) {
            $pool = array_values(array_filter(array_keys($byId), fn ($id) => count($sets[$id]) >= $min));
            if (count($pool) < 6) {
                continue;
            }
            for ($i = 0; $i < self::RANDOM_ATTEMPTS; $i++) {
                $pick = array_slice($rng->shuffleArray($pool), 0, 6);
                if ($this->isSolvable(array_slice($pick, 0, 3), array_slice($pick, 3), $byId, $sets)) {
                    return $this->result(array_slice($pick, 0, 3), array_slice($pick, 3), $byId);
                }
            }
        }

        // Deterministic fallback: exhaustively try the broadest criteria.
        $top = array_keys($byId);
        usort($top, fn ($a, $b) => count($sets[$b]) <=> count($sets[$a]) ?: strcmp($a, $b));
        $top = array_slice($top, 0, self::DETERMINISTIC_TOP);
        $n = count($top);
        for ($a = 0; $a < $n - 2; $a++) {
            for ($b = $a + 1; $b < $n - 1; $b++) {
                for ($c = $b + 1; $c < $n; $c++) {
                    $rows = [$top[$a], $top[$b], $top[$c]];
                    $rest = array_values(array_diff($top, $rows));
                    $m = count($rest);
                    for ($d = 0; $d < $m - 2; $d++) {
                        for ($e = $d + 1; $e < $m - 1; $e++) {
                            for ($f = $e + 1; $f < $m; $f++) {
                                $cols = [$rest[$d], $rest[$e], $rest[$f]];
                                if ($this->isSolvable($rows, $cols, $byId, $sets)) {
                                    return $this->result($rows, $cols, $byId);
                                }
                            }
                        }
                    }
                }
            }
        }

        abort(503, 'The anime catalog is too small to build a Tic-Tac-Toe board.');
    }

    /** Single source of truth for board generation and move validation. */
    public function matchesCriterion(Anime $anime, array $criterion): bool
    {
        $value = (string) ($criterion['value'] ?? '');

        switch ($criterion['type'] ?? '') {
            case 'genre':
                return $this->inList($anime->genres, $value);
            case 'studio':
                return $this->inList($anime->studios, $value);
            case 'era':
                $year = $anime->year;
                if ($year === null) {
                    return false;
                }

                return match ($value) {
                    'pre_2010' => $year < 2010,
                    '2010s' => $year >= 2010 && $year <= 2019,
                    '2020s' => $year >= 2020,
                    default => false,
                };
            case 'score_tier':
                return $anime->score !== null && (float) $anime->score >= (float) $value;
            case 'episodes':
                $eps = $anime->episodes;
                if ($eps === null) {
                    return false;
                }

                return match ($value) {
                    '1-13' => $eps >= 1 && $eps <= 13,
                    '24+' => $eps >= 24,
                    default => false,
                };
            default:
                return false;
        }
    }

    /** @param  mixed  $list */
    private function inList($list, string $value): bool
    {
        if (! is_array($list)) {
            return false;
        }
        foreach ($list as $item) {
            if (is_string($item) && mb_strtolower(trim($item)) === mb_strtolower($value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Candidate criteria: fixed buckets plus the most common genres/studios actually present in the catalog.
     *
     * @return list<array<string, string>>
     */
    private function candidates($catalog): array
    {
        $genres = [];
        $studios = [];
        foreach ($catalog as $a) {
            foreach (array_unique(array_filter((array) $a->genres, 'is_string')) as $g) {
                $genres[trim($g)] = ($genres[trim($g)] ?? 0) + 1;
            }
            foreach (array_unique(array_filter((array) $a->studios, 'is_string')) as $s) {
                $studios[trim($s)] = ($studios[trim($s)] ?? 0) + 1;
            }
        }
        arsort($genres);
        arsort($studios);

        $out = [];
        foreach (array_slice(array_keys($genres), 0, self::MAX_GENRES) as $g) {
            $out[] = $this->criterion('genre', $g, $g, $g);
        }
        foreach (array_slice(array_keys($studios), 0, self::MAX_STUDIOS) as $s) {
            $out[] = $this->criterion('studio', $s, $s, $s);
        }
        foreach (self::ERAS as $v => [$label, $short]) {
            $out[] = $this->criterion('era', $v, $label, $short);
        }
        foreach (self::SCORES as $v) {
            $out[] = $this->criterion('score_tier', $v, "Score {$v}+", "{$v}+");
        }
        foreach (self::EPISODES as $v => [$label, $short]) {
            $out[] = $this->criterion('episodes', $v, $label, $short);
        }

        return $out;
    }

    /** @return array<string, string> */
    private function criterion(string $type, string $value, string $label, string $short): array
    {
        return [
            'id' => $type.':'.mb_strtolower($value),
            'type' => $type,
            'value' => $value,
            'label' => $label,
            'short_label' => $short,
        ];
    }

    /**
     * @param  list<string>  $rows  criterion ids
     * @param  list<string>  $cols  criterion ids
     * @param  array<string, array<string, string>>  $byId
     * @param  array<string, array<int, true>>  $sets
     */
    private function isSolvable(array $rows, array $cols, array $byId, array $sets): bool
    {
        if (count(array_unique([...$rows, ...$cols])) !== 6) {
            return false;
        }
        $union = [];
        foreach ($rows as $r) {
            foreach ($cols as $c) {
                // Nested score tiers (8.0+ vs 8.5+) are not a meaningful pair.
                if ($byId[$r]['type'] === 'score_tier' && $byId[$c]['type'] === 'score_tier') {
                    return false;
                }
                $cell = array_intersect_key($sets[$r], $sets[$c]);
                if (count($cell) < self::MIN_PER_CELL) {
                    return false;
                }
                $union += $cell;
            }
        }

        return count($union) >= self::MIN_UNION;
    }

    /**
     * @param  list<string>  $rows
     * @param  list<string>  $cols
     * @param  array<string, array<string, string>>  $byId
     * @return array{rows: list<array<string, string>>, cols: list<array<string, string>>}
     */
    private function result(array $rows, array $cols, array $byId): array
    {
        return [
            'rows' => array_map(fn ($id) => $byId[$id], $rows),
            'cols' => array_map(fn ($id) => $byId[$id], $cols),
        ];
    }
}
