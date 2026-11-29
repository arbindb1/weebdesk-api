<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\Character;
use Illuminate\Database\Eloquent\Collection;

/** Random card sets for the client-scored modes (Blind Rank 5, ChronoDrop). */
class ArcadeDeckService
{
    public const BLIND_RANK_SIZE = 5;

    public const CHRONO_DROP_SIZE = 25;

    /** @return Collection<int, Anime> */
    public function blindRankAnime(): Collection
    {
        return Anime::query()->inRandomOrder()->limit(self::BLIND_RANK_SIZE)->get(['id', 'title', 'image_url']);
    }

    /** @return Collection<int, Character> */
    public function blindRankCharacters(): Collection
    {
        return Character::query()->inRandomOrder()->limit(self::BLIND_RANK_SIZE)->get(['id', 'name', 'image_url']);
    }

    /** @return Collection<int, Anime> */
    public function chronoDrop(): Collection
    {
        return Anime::query()
            ->whereNotNull('year')
            ->inRandomOrder()
            ->limit(self::CHRONO_DROP_SIZE)
            ->get(['id', 'title', 'image_url', 'year', 'season']);
    }
}
