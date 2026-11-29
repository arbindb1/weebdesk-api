<?php

namespace App\Services;

use App\Http\Resources\AnimeSummaryResource;
use App\Models\Anime;

class ArenaService
{
    /**
     * Random bracket of independent matchups; both sides stay hidden until voted on.
     *
     * @return list<array{left: Anime, right: Anime}>
     */
    public function bracket(int $size): array
    {
        $anime = Anime::query()
            ->inRandomOrder()
            ->limit($size)
            ->get(AnimeSummaryResource::COLUMNS)
            ->values();

        $pairs = [];
        for ($i = 0; $i + 1 < $anime->count(); $i += 2) {
            $pairs[] = ['left' => $anime[$i], 'right' => $anime[$i + 1]];
        }

        return $pairs;
    }

    /**
     * Resolve a matchup by comparing the chosen stat. Ties favor the left side.
     *
     * @return array{correct: bool, winner: Anime, stat: string, left: Anime, right: Anime}
     */
    public function vote(Anime $left, Anime $right, string $stat, int $pickedId): array
    {
        $winner = ($right->{$stat} ?? 0) > ($left->{$stat} ?? 0) ? $right : $left;

        return [
            'correct' => $pickedId === $winner->id,
            'winner' => $winner,
            'stat' => $stat,
            'left' => $left,
            'right' => $right,
        ];
    }

    /**
     * Pair up the previous round's winners into the next round, or crown a champion.
     *
     * @param  list<Anime>  $winners
     * @return array{champion: Anime}|array{pairs: list<array{left: Anime, right: Anime}>}
     */
    public function nextRound(array $winners): array
    {
        if (count($winners) === 1) {
            return ['champion' => $winners[0]];
        }

        $shuffled = collect($winners)->shuffle()->values();

        $pairs = [];
        for ($i = 0; $i + 1 < $shuffled->count(); $i += 2) {
            $pairs[] = ['left' => $shuffled[$i], 'right' => $shuffled[$i + 1]];
        }

        return ['pairs' => $pairs];
    }
}
