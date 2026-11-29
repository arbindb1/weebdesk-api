<?php

namespace App\Models\Concerns;

use App\Models\User;
use App\Models\Vote;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** @phpstan-require-extends Model */
trait HasVotes
{
    /** @return MorphMany<Vote, $this> */
    public function votes(): MorphMany
    {
        return $this->morphMany(Vote::class, 'votable');
    }

    /** Eager-load constraint limiting `votes` to one user's own vote. */
    public static function onlyVotesBy(User $user): Closure
    {
        return fn ($query) => $query->where('user_id', $user->id);
    }

    /** The user's vote (1 or -1), or null. Reads the loaded `votes` relation only. */
    public function voteBy(?User $user): ?int
    {
        if (! $user || ! $this->relationLoaded('votes')) {
            return null;
        }

        return $this->votes->firstWhere('user_id', $user->id)?->value;
    }
}
