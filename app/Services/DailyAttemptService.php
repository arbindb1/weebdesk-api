<?php

namespace App\Services;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Shared daily pick and guess tracking: one attempt per game, guest and date. */
class DailyAttemptService
{
    public const MAX_GUESSES = 6;

    /**
     * Deterministic pick so every guest gets the same target on a given date.
     * The game name salts the hash so games don't walk their pools in step.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $pool
     */
    public function pickId(Builder $pool, string $game, string $date): int
    {
        $ids = $pool->orderBy('id')->pluck('id');

        abort_if($ids->isEmpty(), 503, 'This daily puzzle has no pool yet.');

        return (int) $ids[crc32("{$game}:{$date}") % $ids->count()];
    }

    /**
     * Today's attempt, created on first visit. The target is stored so a sync
     * during the day cannot change a puzzle already in progress.
     *
     * @param  Closure(string): int  $pickTarget  receives the date as Y-m-d
     * @return array{id: int, target_id: int, attempts_used: int, solved: bool}
     */
    public function today(string $game, string $guestUuid, Closure $pickTarget): array
    {
        $date = Carbon::today()->toDateString();
        $key = ['game' => $game, 'guest_uuid' => $guestUuid, 'drop_date' => $date];

        $row = $this->table()->where($key)->first();

        if ($row === null) {
            // Ignores the unique-key clash when two first requests race.
            $this->table()->insertOrIgnore($key + [
                'target_id' => $pickTarget($date),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $row = $this->table()->where($key)->first();
        }

        abort_if($row === null, 500);

        return [
            'id' => (int) $row->id,
            'target_id' => (int) $row->target_id,
            'attempts_used' => (int) $row->attempts_used,
            'solved' => (bool) $row->solved,
        ];
    }

    /**
     * Count one guess. The limit is checked in the UPDATE itself, so parallel
     * requests cannot exceed it.
     *
     * @param  array{id: int, target_id: int, attempts_used: int, solved: bool}  $attempt
     * @return array{id: int, target_id: int, attempts_used: int, solved: bool}
     */
    public function record(array $attempt, bool $correct): array
    {
        $updated = $this->table()
            ->where('id', $attempt['id'])
            ->where('solved', false)
            ->where('attempts_used', '<', self::MAX_GUESSES)
            ->increment('attempts_used', 1, ['solved' => $correct, 'updated_at' => now()]);

        abort_if($updated === 0, 422, 'This puzzle is already finished.');

        $attempt['attempts_used']++;
        $attempt['solved'] = $correct;

        return $attempt;
    }

    /** @param  array{id: int, target_id: int, attempts_used: int, solved: bool}  $attempt */
    public function isFinished(array $attempt): bool
    {
        return $attempt['solved'] || $attempt['attempts_used'] >= self::MAX_GUESSES;
    }

    private function table(): QueryBuilder
    {
        return DB::table('arcade_attempts');
    }
}
