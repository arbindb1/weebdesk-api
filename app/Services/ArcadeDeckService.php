<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\Character;
use App\Support\ExcludeIds;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Random card sets for the client-scored modes (Blind Rank 5, ChronoDrop). */
class ArcadeDeckService
{
    public const BLIND_RANK_SIZE = 5;

    public const CHRONO_DROP_SIZE = 25;

    /** Blind Rank draws from this many of the most popular entries that have art. */
    public const POPULAR_POOL = 300;

    /**
     * @param  list<int>  $exclude  ids the player has already ranked
     * @return Collection<int, Anime>
     */
    public function blindRankAnime(array $exclude = []): Collection
    {
        return ExcludeIds::pick($this->popularAnime()->select(['id', 'title', 'title_english', 'image_url']), $exclude, self::BLIND_RANK_SIZE);
    }

    /**
     * @param  list<int>  $exclude  ids the player has already ranked
     * @return Collection<int, Character>
     */
    public function blindRankCharacters(array $exclude = []): Collection
    {
        return ExcludeIds::pick($this->popularCharacters()->select(['id', 'name', 'image_url']), $exclude, self::BLIND_RANK_SIZE);
    }

    /**
     * @param  list<int>  $exclude  ids the player has already placed
     * @return Collection<int, Anime>
     */
    public function chronoDrop(array $exclude = []): Collection
    {
        $query = Anime::query()
            ->select(['id', 'title', 'title_english', 'image_url', 'year', 'season'])
            ->whereNotNull('year');

        return ExcludeIds::pick($query, $exclude, self::CHRONO_DROP_SIZE);
    }

    /**
     * The most popular anime with a poster. A database that is not synced far enough
     * to fill a round falls back to every anime, so the mode still works.
     *
     * @return Builder<Anime>
     */
    public function popularAnime(): Builder
    {
        $ids = Anime::query()
            ->whereNotNull('image_url')->where('image_url', '!=', '')
            ->whereNotNull('popularity')->where('popularity', '>', 0)
            ->orderBy('popularity')->orderBy('id')
            ->limit(self::POPULAR_POOL)
            ->pluck('id');

        return $ids->count() >= self::BLIND_RANK_SIZE ? Anime::query()->whereIn('id', $ids) : Anime::query();
    }

    /**
     * The most favourited characters with art, falling back to every character.
     *
     * @return Builder<Character>
     */
    public function popularCharacters(): Builder
    {
        $ids = Character::query()
            ->whereNotNull('image_url')->where('image_url', '!=', '')
            ->orderByDesc('favorites')->orderBy('id')
            ->limit(self::POPULAR_POOL)
            ->pluck('id');

        return $ids->count() >= self::BLIND_RANK_SIZE ? Character::query()->whereIn('id', $ids) : Character::query();
    }
}
