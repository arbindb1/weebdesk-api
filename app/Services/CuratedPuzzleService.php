<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Picks the hand-written puzzle for a date. */
class CuratedPuzzleService
{
    /**
     * The row dated `$date`, or else one from the whole set, cycling in
     * drop_date order (in both directions) so uncurated dates still play.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $puzzles
     * @return TModel
     */
    public function forDate(Builder $puzzles, string $date): Model
    {
        $dated = (clone $puzzles)->where('drop_date', $date)->first();

        if ($dated !== null) {
            return $dated;
        }

        $rows = (clone $puzzles)->orderBy('drop_date')->get(['id', 'drop_date']);

        abort_if($rows->isEmpty(), 503, 'This daily puzzle has not been set up yet.');

        $first = Carbon::parse((string) $rows->first()->getAttribute('drop_date'));
        $days = (int) $first->diffInDays(Carbon::parse($date));
        $count = $rows->count();
        $id = $rows->modelKeys()[($days % $count + $count) % $count];

        return $puzzles->whereKey($id)->firstOrFail();
    }
}
