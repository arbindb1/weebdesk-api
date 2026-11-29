<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\TierList;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Support\Facades\DB;

class VoteService
{
    /**
     * Cast, change, or retract a vote. Casting the same value again retracts it.
     *
     * @return array{value: int|null, upvotes_count: int, downvotes_count: int}
     */
    public function apply(User $user, TierList|Comment $votable, int $value): array
    {
        return DB::transaction(function () use ($user, $votable, $value) {
            $existing = Vote::query()
                ->where('user_id', $user->id)
                ->where('votable_type', $votable->getMorphClass())
                ->where('votable_id', $votable->getKey())
                ->first();

            $current = $existing?->value;

            if ($existing && $existing->value === $value) {
                $existing->delete();
                $this->adjustCount($votable, $value, -1);
                $current = null;
            } elseif ($existing) {
                $oldValue = $existing->value;
                $existing->update(['value' => $value]);
                $this->adjustCount($votable, $oldValue, -1);
                $this->adjustCount($votable, $value, 1);
                $current = $value;
            } else {
                Vote::create([
                    'user_id' => $user->id,
                    'votable_type' => $votable->getMorphClass(),
                    'votable_id' => $votable->getKey(),
                    'value' => $value,
                ]);
                $this->adjustCount($votable, $value, 1);
                $current = $value;
            }

            $votable->refresh();

            return [
                'value' => $current,
                'upvotes_count' => $votable->upvotes_count,
                'downvotes_count' => $votable->downvotes_count,
            ];
        });
    }

    private function adjustCount(TierList|Comment $votable, int $value, int $delta): void
    {
        $column = $value === 1 ? 'upvotes_count' : 'downvotes_count';
        $votable->increment($column, $delta);
    }
}
