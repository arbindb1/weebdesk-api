<?php

namespace App\Services;

use DateTimeInterface;

/** Reddit-style "hot" ranking: net votes (log-scaled) plus a linear time decay. */
class HotScoreService
{
    public function score(int $upvotes, int $downvotes, DateTimeInterface $createdAt): float
    {
        $net = $upvotes - $downvotes;
        $order = log10(max(abs($net), 1));
        $sign = $net > 0 ? 1 : ($net < 0 ? -1 : 0);
        $seconds = $createdAt->getTimestamp() - config('tier_lists.hot_epoch');

        return round($sign * $order + $seconds / 45000, 7);
    }
}
