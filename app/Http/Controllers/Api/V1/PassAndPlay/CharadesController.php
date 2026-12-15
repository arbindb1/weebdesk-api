<?php

namespace App\Http\Controllers\Api\V1\PassAndPlay;

use App\Http\Controllers\Controller;
use App\Http\Requests\PassAndPlay\CharadesRequest;
use App\Http\Resources\CharadeCardResource;
use App\Models\Anime;
use App\Models\Character;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Anime Forehead Charades: a shuffled deck drawn from the most popular entries. */
class CharadesController extends Controller
{
    /** @var list<int> */
    private array $seenAnime = [];

    /** @var list<int> */
    private array $seenCharacters = [];

    public function cards(CharadesRequest $request): AnonymousResourceCollection
    {
        $deck = $request->validated('deck') ?? 'mixed';
        $difficulty = $request->validated('difficulty') ?? 'easy';
        $count = (int) ($request->validated('count') ?? 40);
        $pool = CharadesRequest::POOL_SIZES[$difficulty];

        $this->seenAnime = $request->excluded('anime');
        $this->seenCharacters = $request->excluded('character');

        $cards = match ($deck) {
            'popular_anime' => $this->anime($this->animeQuery(), $pool, $count),
            'iconic_characters' => $this->characters($pool, $count),
            'shonen_action' => $this->anime($this->animeQuery()->where(fn (Builder $query) => $query
                ->whereJsonContains('genres', 'Action')
                ->orWhereJsonContains('genres', 'Shounen')), $pool, $count),
            'movies' => $this->anime($this->animeQuery()->where('type', 'Movie'), $pool, $count),
            'mixed' => $this->mixed($pool, $count),
        };

        return CharadeCardResource::collection($cards)->additional(['meta' => [
            'total' => $cards->count(),
            'deck' => $deck,
            'difficulty' => $difficulty,
            'available_decks' => collect(CharadesRequest::DECKS)
                ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])
                ->values(),
        ]]);
    }

    /** @return Builder<Anime> */
    private function animeQuery(): Builder
    {
        return Anime::query()->select(['id', 'title', 'title_english', 'image_url', 'type', 'year']);
    }

    /**
     * Ranks by `members` (list count), not `popularity`, which is a rank and
     * is missing for most synced rows. Coalesced so nulls sort last on Postgres.
     *
     * @param  Builder<Anime>  $query
     * @return Collection<int, Anime>
     */
    private function anime(Builder $query, int $pool, int $count): Collection
    {
        $top = $query
            ->orderByRaw('coalesce(members, 0) desc')
            ->orderByRaw('coalesce(favorites, 0) desc')
            ->orderBy('id')
            ->limit($pool)
            ->get();

        return $this->deal($top, $this->seenAnime, $count);
    }

    /**
     * Shuffled cards the players have not seen; any shortfall is filled with the ones
     * seen longest ago. The pool itself stays the same, so difficulty does not drift.
     *
     * @template TModel of Anime|Character
     *
     * @param  Collection<int, TModel>  $pool
     * @param  list<int>  $seen
     * @return Collection<int, TModel>
     */
    private function deal(Collection $pool, array $seen, int $count): Collection
    {
        $age = array_flip($seen);
        $fresh = $pool->reject(fn (Anime|Character $card) => isset($age[$card->id]))->shuffle()->take($count);
        $fill = $pool->filter(fn (Anime|Character $card) => isset($age[$card->id]))
            ->sortBy(fn (Anime|Character $card) => $age[$card->id])
            ->take($count - $fresh->count());

        return $fresh->concat($fill)->values();
    }

    /** @return Collection<int, Character> */
    private function characters(int $pool, int $count): Collection
    {
        $top = Character::query()
            ->select(['id', 'anime_id', 'name', 'image_url'])
            ->orderByDesc('favorites')
            ->orderBy('id')
            ->limit($pool)
            ->get();

        return $this->deal($top, $this->seenCharacters, $count)->load('anime:id,title,title_english');
    }

    /**
     * Half characters, half anime; anime fill any shortfall in characters.
     *
     * @return \Illuminate\Support\Collection<int, Anime|Character>
     */
    private function mixed(int $pool, int $count): \Illuminate\Support\Collection
    {
        $characters = $this->characters($pool, intdiv($count, 2));
        $anime = $this->anime($this->animeQuery(), $pool, $count - $characters->count());

        // toBase(): an Eloquent merge is keyed by id and would drop cards sharing one.
        return $anime->toBase()->merge($characters)->shuffle();
    }
}
