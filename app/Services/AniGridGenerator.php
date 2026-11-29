<?php

namespace App\Services;

use App\Models\Anime;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Builds a 3x3 AniGrid from the local anime table. Every cell has at least
 * MIN_PER_CELL matching anime, and the nine cells can be filled with nine
 * different anime, since a board rejects repeats.
 */
class AniGridGenerator
{
    public const MIN_PER_CELL = 3;

    private const MAX_ATTEMPTS = 300;

    /** @var array<string, int> */
    private array $overlapCache = [];

    /**
     * Seeded by the date, so the same data yields the same grid.
     *
     * @return array{rows: list<AniGridConstraint>, cols: list<AniGridConstraint>}
     *
     * @throws RuntimeException when the data can't support a grid
     */
    public function generate(string $date): array
    {
        $this->overlapCache = [];
        $pools = $this->pools();
        $keys = array_keys($pools);
        $random = new Randomizer(new Mt19937(crc32("anigrid:{$date}")));

        if (count($keys) >= 6) {
            for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
                $rows = $random->shuffleArray($random->pickArrayKeys(array_flip($keys), 3));

                $compatible = array_values(array_filter($keys, fn (string $col) => $this->fitsRows($col, $rows, $pools)));
                if (count($compatible) < 3) {
                    continue;
                }

                $cols = $random->shuffleArray($random->pickArrayKeys(array_flip($compatible), 3));

                if ($this->hasDistinctFill($rows, $cols, $pools)) {
                    return [
                        'rows' => array_map(fn (string $k) => $pools[$k]['constraint'], $rows),
                        'cols' => array_map(fn (string $k) => $pools[$k]['constraint'], $cols),
                    ];
                }
            }
        }

        throw new RuntimeException('Not enough anime data to build an AniGrid.');
    }

    /**
     * Matching anime ids per constraint, keeping only constraints with enough
     * anime to fill a cell. Sorted by key so the seeded shuffle is stable.
     *
     * @return array<string, array{constraint: AniGridConstraint, ids: array<int, true>}>
     */
    private function pools(): array
    {
        $pools = [];

        $anime = Anime::query()->select(['id', 'year', 'score', 'episodes', 'genres', 'studios'])->lazyById(1000);

        foreach ($anime as $row) {
            foreach (AniGridConstraint::allFor($row) as $constraint) {
                $pools[$constraint->key()]['constraint'] = $constraint;
                $pools[$constraint->key()]['ids'][$row->id] = true;
            }
        }

        $pools = array_filter($pools, fn (array $pool) => count($pool['ids']) >= self::MIN_PER_CELL);
        ksort($pools);

        return $pools;
    }

    /**
     * @param  list<string>  $rows
     * @param  array<string, array{constraint: AniGridConstraint, ids: array<int, true>}>  $pools
     */
    private function fitsRows(string $col, array $rows, array $pools): bool
    {
        if (in_array($col, $rows, true)) {
            return false;
        }

        foreach ($rows as $row) {
            if ($pools[$col]['constraint']->conflictsWith($pools[$row]['constraint'])
                || $this->overlap($row, $col, $pools) < self::MIN_PER_CELL) {
                return false;
            }
        }

        return true;
    }

    /** @param  array<string, array{constraint: AniGridConstraint, ids: array<int, true>}>  $pools */
    private function overlap(string $a, string $b, array $pools): int
    {
        return $this->overlapCache["{$a}|{$b}"] ??= count(array_intersect_key($pools[$a]['ids'], $pools[$b]['ids']));
    }

    /**
     * Whether nine different anime can fill the nine cells (bipartite matching
     * via augmenting paths).
     *
     * @param  list<string>  $rows
     * @param  list<string>  $cols
     * @param  array<string, array{constraint: AniGridConstraint, ids: array<int, true>}>  $pools
     */
    private function hasDistinctFill(array $rows, array $cols, array $pools): bool
    {
        $cells = [];
        foreach ($rows as $row) {
            foreach ($cols as $col) {
                $cells[] = array_keys(array_intersect_key($pools[$row]['ids'], $pools[$col]['ids']));
            }
        }

        /** @var array<int, int> $owner anime id => cell index */
        $owner = [];

        $assign = function (int $cell, array &$seen) use (&$assign, &$owner, $cells): bool {
            foreach ($cells[$cell] as $animeId) {
                if (isset($seen[$animeId])) {
                    continue;
                }
                $seen[$animeId] = true;

                if (! isset($owner[$animeId]) || $assign($owner[$animeId], $seen)) {
                    $owner[$animeId] = $cell;

                    return true;
                }
            }

            return false;
        };

        foreach (array_keys($cells) as $cell) {
            $seen = [];
            if (! $assign($cell, $seen)) {
                return false;
            }
        }

        return true;
    }
}
