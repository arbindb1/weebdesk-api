<?php

namespace App\Services;

use App\Http\Resources\AnimeSummaryResource;
use App\Models\AniGridBoard;
use App\Models\AniGridPick;
use App\Models\AniGridPuzzle;
use App\Models\Anime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Daily AniGrid: a 3x3 grid where each cell takes one anime matching both its
 * row and column rule. Nine guesses per board; wrong guesses use one up, and an
 * anime can appear on a board only once. Rarity is the share of correct picks
 * for that cell that chose the same anime.
 *
 * @phpstan-type Cell array{row: int, col: int, anime: ?Anime, rarity_percent: ?float}
 * @phpstan-type Board array{guesses_used: int, guesses_left: int, cells: list<Cell>}
 */
class AniGridService
{
    public const MAX_GUESSES = 9;

    public function __construct(private AniGridGenerator $generator) {}

    /**
     * The puzzle for a date, generated and stored on first use. Stored grids
     * never change, so a sync during the day can't move the goalposts.
     */
    public function puzzle(string $date): AniGridPuzzle
    {
        $puzzle = AniGridPuzzle::query()->where('drop_date', $date)->first();

        if ($puzzle === null) {
            try {
                $grid = $this->generator->generate($date);
            } catch (RuntimeException) {
                abort(503, 'AniGrid is not available yet.');
            }

            // Ignores the unique-key clash when two first requests race.
            AniGridPuzzle::query()->insertOrIgnore([
                'drop_date' => $date,
                'rows' => json_encode(array_map(fn (AniGridConstraint $c) => $c->toArray(), $grid['rows'])),
                'cols' => json_encode(array_map(fn (AniGridConstraint $c) => $c->toArray(), $grid['cols'])),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $puzzle = AniGridPuzzle::query()->where('drop_date', $date)->firstOrFail();
        }

        return $puzzle;
    }

    /** @return array{drop_date: string, rows: list<AniGridConstraint>, cols: list<AniGridConstraint>, board: Board} */
    public function show(string $guestUuid): array
    {
        $date = $this->today();
        $puzzle = $this->puzzle($date);
        $board = AniGridBoard::query()->where(['guest_uuid' => $guestUuid, 'drop_date' => $date])->first();

        return [
            'drop_date' => $date,
            'rows' => $this->constraints($puzzle->rows),
            'cols' => $this->constraints($puzzle->cols),
            'board' => $this->state($date, $board->guesses_used ?? 0, $this->cells($board)),
        ];
    }

    /** @return array{correct: bool, rarity_percent: ?float, board: Board} */
    public function guess(string $guestUuid, int $row, int $col, int $animeId): array
    {
        $date = $this->today();
        $puzzle = $this->puzzle($date);
        $board = $this->board($guestUuid, $date);
        $cells = $this->cells($board);
        $index = $row * 3 + $col;

        abort_if($this->isFinished($board->guesses_used, $cells), 422, 'This grid is already finished.');
        abort_if(isset($cells[$index]), 422, 'That cell is already filled.');
        abort_if(in_array($animeId, $cells, true), 422, 'That anime is already on your board.');

        $anime = Anime::query()->select(['id', 'year', 'score', 'episodes', 'genres', 'studios'])->findOrFail($animeId);
        $correct = $this->constraints($puzzle->rows)[$row]->matches($anime)
            && $this->constraints($puzzle->cols)[$col]->matches($anime);

        if ($correct) {
            $cells[$index] = $animeId;
        }

        DB::transaction(function () use ($board, $cells, $correct, $date, $index, $animeId) {
            // Compare-and-set on guesses_used: a parallel guess can't double-spend.
            $updated = AniGridBoard::query()
                ->whereKey($board->id)
                ->where('guesses_used', $board->guesses_used)
                ->update([
                    'guesses_used' => $board->guesses_used + 1,
                    'cells' => json_encode($cells, JSON_FORCE_OBJECT),
                    'updated_at' => now(),
                ]);

            abort_if($updated === 0, 409, 'Another guess was just recorded. Refresh and try again.');

            if ($correct) {
                AniGridPick::query()->upsert(
                    [[
                        'drop_date' => $date, 'cell_index' => $index, 'anime_id' => $animeId,
                        'picks_count' => 1, 'created_at' => now(), 'updated_at' => now(),
                    ]],
                    ['drop_date', 'cell_index', 'anime_id'],
                    ['picks_count' => DB::raw('picks_count + 1'), 'updated_at' => now()],
                );
            }
        });

        $state = $this->state($date, $board->guesses_used + 1, $cells);

        return [
            'correct' => $correct,
            'rarity_percent' => $correct ? $state['cells'][$index]['rarity_percent'] : null,
            'board' => $state,
        ];
    }

    /** Share of correct picks for a cell that chose this anime, as 0-100 with one decimal. */
    public static function rarity(int $picks, int $totalPicks): float
    {
        return $totalPicks > 0 ? round($picks / $totalPicks * 100, 1) : 0.0;
    }

    /**
     * @param  array<int, int>  $cells  cell_index => anime_id
     * @return Board
     */
    private function state(string $date, int $guessesUsed, array $cells): array
    {
        $anime = Anime::query()->whereKey(array_values($cells))->get(AnimeSummaryResource::COLUMNS)->keyBy('id');
        $rarities = $this->rarities($date, $cells);

        $state = [];
        for ($i = 0; $i < 9; $i++) {
            $state[] = [
                'row' => intdiv($i, 3),
                'col' => $i % 3,
                'anime' => isset($cells[$i]) ? $anime->get($cells[$i]) : null,
                'rarity_percent' => $rarities[$i] ?? null,
            ];
        }

        return [
            'guesses_used' => $guessesUsed,
            'guesses_left' => $this->isFinished($guessesUsed, $cells) ? 0 : self::MAX_GUESSES - $guessesUsed,
            'cells' => $state,
        ];
    }

    /**
     * Current rarity of each filled cell, in two queries.
     *
     * @param  array<int, int>  $cells
     * @return array<int, float>
     */
    private function rarities(string $date, array $cells): array
    {
        if ($cells === []) {
            return [];
        }

        $totals = AniGridPick::query()
            ->where('drop_date', $date)
            ->whereIn('cell_index', array_keys($cells))
            ->groupBy('cell_index')
            ->selectRaw('cell_index, SUM(picks_count) as total')
            ->pluck('total', 'cell_index');

        $picks = AniGridPick::query()
            ->where('drop_date', $date)
            ->whereIn('cell_index', array_keys($cells))
            ->whereIn('anime_id', array_values($cells))
            ->get(['cell_index', 'anime_id', 'picks_count']);

        $rarities = [];
        foreach ($picks as $pick) {
            if (($cells[$pick->cell_index] ?? null) === $pick->anime_id) {
                $rarities[$pick->cell_index] = self::rarity($pick->picks_count, (int) $totals->get($pick->cell_index, 0));
            }
        }

        return $rarities;
    }

    private function board(string $guestUuid, string $date): AniGridBoard
    {
        $key = ['guest_uuid' => $guestUuid, 'drop_date' => $date];

        // Ignores the unique-key clash when two first guesses race.
        AniGridBoard::query()->insertOrIgnore($key + ['guesses_used' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return AniGridBoard::query()->where($key)->firstOrFail();
    }

    /** @return array<int, int> cell_index => anime_id */
    private function cells(?AniGridBoard $board): array
    {
        $cells = [];
        foreach ($board->cells ?? [] as $index => $animeId) {
            $cells[(int) $index] = (int) $animeId;
        }

        return $cells;
    }

    /** @param  array<int, int>  $cells */
    private function isFinished(int $guessesUsed, array $cells): bool
    {
        return $guessesUsed >= self::MAX_GUESSES || count($cells) === 9;
    }

    /**
     * @param  list<array{type: string, value: string}>  $stored
     * @return list<AniGridConstraint>
     */
    private function constraints(array $stored): array
    {
        return array_map(fn (array $c) => AniGridConstraint::fromArray($c), $stored);
    }

    private function today(): string
    {
        return Carbon::today()->toDateString();
    }
}
