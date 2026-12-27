<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\Character;
use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use App\Support\PassAndPlay\BombPromptBank;
use App\Support\PassAndPlay\CharadesBank;
use App\Support\PassAndPlay\FeudBoardBank;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local party decks (curated banks blended with catalog rows) and casual completion rewards. */
class PassAndPlayService
{
    private const DB_POOL = 120;

    public function __construct(
        private readonly ProgressionService $progression,
        private readonly LeagueService $leagues,
    ) {}

    /** @return array<string, mixed> */
    public function catalog(): array
    {
        $animeCount = min(Anime::query()->count(), self::DB_POOL);
        $shonenCount = min($this->shonenQuery()->count(), self::DB_POOL);
        $characterCount = min(Character::query()->count(), self::DB_POOL);
        $static = collect(CharadesBank::cards())->countBy('category_tag');
        $labels = [
            'popular_anime' => ['Popular Anime', 'Titles everyone has heard of.'],
            'shonen_hits' => ['Shonen Hits', 'Big battles and iconic attacks.'],
            'anime_characters' => ['Anime Characters', 'Heroes, rivals and fan favorites.'],
            'studios_and_tropes' => ['Studios & Tropes', 'Tropes, moments and studios to act out.'],
            'mixed_all' => ['Mixed Bag', 'A bit of everything.'],
        ];
        $dbExtra = [
            'popular_anime' => $animeCount,
            'shonen_hits' => $shonenCount,
            'anime_characters' => $characterCount,
            'studios_and_tropes' => 0,
            'mixed_all' => $animeCount + $characterCount,
        ];

        $decks = [];
        foreach (CharadesBank::DECK_TAGS as $slug => $tags) {
            $decks[] = [
                'slug' => $slug,
                'name' => $labels[$slug][0],
                'description' => $labels[$slug][1],
                'card_count' => collect($tags)->sum(fn (string $t) => $static[$t] ?? 0) + $dbExtra[$slug],
            ];
        }

        $packs = [];
        foreach (BombPromptBank::PACKS as $slug => $pack) {
            $packs[] = [
                'slug' => $slug,
                'name' => $pack['label'],
                'description' => $pack['description'],
                'min_fuse_seconds' => $pack['min'],
                'max_fuse_seconds' => $pack['max'],
                'prompt_count' => count($this->bombPool($slug, dynamic: false)),
            ];
        }

        return [
            'forehead_charades' => ['decks' => $decks],
            'pass_the_bomb' => ['packs' => $packs],
            'family_feud' => [
                'board_count' => count(FeudBoardBank::boards()),
                'fast_money_count' => count(FeudBoardBank::fastMoney()),
                'categories' => FeudBoardBank::categoryTags(),
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function charadesDeck(string $category, int $count): array
    {
        $tags = CharadesBank::DECK_TAGS[$category];
        $static = collect(CharadesBank::cards())->filter(fn (array $c) => in_array($c['category_tag'], $tags, true))->shuffle();
        $db = $this->charadesDbCards($category)->shuffle();

        // Half curated, half catalog; leftovers on either side top up any shortfall.
        $half = (int) ceil($count / 2);
        $picked = $static->take($half)->concat($db->take($count - $half))
            ->concat($static->slice($half))->concat($db->slice($count - $half));

        return $picked
            ->unique(fn (array $c) => Str::lower($c['label']))
            ->unique('id')
            ->take($count)
            ->shuffle()
            ->values()
            ->all();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function charadesDbCards(string $category): Collection
    {
        $cards = collect();
        if (in_array($category, ['popular_anime', 'mixed_all'], true)) {
            $cards = $cards->concat($this->animeCards(Anime::query()));
        }
        if (in_array($category, ['shonen_hits', 'mixed_all'], true)) {
            $cards = $cards->concat($this->animeCards($this->shonenQuery(), 'shonen'));
        }
        if (in_array($category, ['anime_characters', 'mixed_all'], true)) {
            $cards = $cards->concat($this->characterCards());
        }
        if (in_array($category, ['studios_and_tropes', 'mixed_all'], true)) {
            $cards = $cards->concat($this->studioCards());
        }

        return $cards;
    }

    /** @return Builder<Anime> */
    private function shonenQuery(): Builder
    {
        return Anime::query()->where(fn (Builder $q) => $q
            ->whereJsonContains('genres', 'Action')
            ->orWhereJsonContains('genres', 'Shounen'));
    }

    /**
     * @param  Builder<Anime>  $query
     * @return Collection<int, array<string, mixed>>
     */
    private function animeCards(Builder $query, string $tag = 'anime'): Collection
    {
        return $query->select(['id', 'title', 'title_english', 'image_url', 'year', 'genres', 'studios'])
            ->orderByRaw('coalesce(members, 0) desc')->orderBy('id')->limit(self::DB_POOL)->get()
            ->map(fn (Anime $a) => [
                'id' => 'a-'.$a->id,
                'label' => $a->title_english ?: $a->title,
                'subtitle' => collect([$a->year, $a->studios[0] ?? null])->filter()->implode(' · ') ?: 'Anime',
                'hint' => implode(', ', array_slice($a->genres ?? [], 0, 3)) ?: 'Anime',
                'category_tag' => $tag,
                'image_url' => $a->image_url,
            ]);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function characterCards(): Collection
    {
        return Character::query()->with('anime:id,title,title_english')
            ->select(['id', 'anime_id', 'name', 'image_url'])
            ->orderByDesc('favorites')->orderBy('id')->limit(self::DB_POOL)->get()
            ->map(function (Character $c) {
                $from = $c->anime?->title_english ?: $c->anime?->title;

                return [
                    'id' => 'c-'.$c->id,
                    'label' => $c->name,
                    'subtitle' => $from ?? 'Anime character',
                    'hint' => $from ? 'From '.$from : 'Anime character',
                    'category_tag' => 'character',
                    'image_url' => $c->image_url,
                ];
            });
    }

    /** @return Collection<int, array<string, mixed>> */
    private function studioCards(): Collection
    {
        return $this->studioTitles()->map(fn (Collection $titles, string $studio) => [
            'id' => 'st-'.Str::slug($studio),
            'label' => $studio,
            'subtitle' => 'Animation studio',
            'hint' => 'e.g. '.$titles->take(2)->implode(', '),
            'category_tag' => 'studio',
            'image_url' => null,
        ])->values();
    }

    /** @return Collection<string, Collection<int, string>> Studios with at least 2 popular titles. */
    private function studioTitles(): Collection
    {
        $groups = [];
        foreach ($this->topAnime() as $a) {
            foreach ($a->studios ?? [] as $studio) {
                $groups[$studio][] = $a->title_english ?: $a->title;
            }
        }

        return collect($groups)->map(fn (array $t) => collect($t))->filter(fn (Collection $t) => $t->count() >= 2);
    }

    /** @return Collection<int, Anime> */
    private function topAnime(): Collection
    {
        return Anime::query()->select(['id', 'title', 'title_english', 'genres', 'studios'])
            ->orderByRaw('coalesce(members, 0) desc')->orderBy('id')->limit(150)->get();
    }

    /** @return array{pack:string, total:int, prompts:list<array<string, mixed>>} */
    public function bombPrompts(string $pack, int $count): array
    {
        $bounds = BombPromptBank::PACKS[$pack];
        $prompts = collect($this->bombPool($pack, dynamic: true))->shuffle()->take($count)->values()
            ->map(fn (array $p) => $p + ['min_fuse_seconds' => $bounds['min'], 'max_fuse_seconds' => $bounds['max']]);

        return ['pack' => $pack, 'total' => $prompts->count(), 'prompts' => $prompts->all()];
    }

    /** @return list<array<string, mixed>> */
    private function bombPool(string $pack, bool $dynamic): array
    {
        $all = collect(BombPromptBank::prompts());
        $pool = match ($pack) {
            'classic' => $all->whereIn('difficulty', ['easy', 'medium']),
            'hardcore' => $all->whereIn('difficulty', ['hard', 'medium'])->reject(fn (array $p) => $p['category_tag'] === 'genre' && $p['difficulty'] === 'medium'),
            default => $all->filter(fn (array $p) => in_array($p['category_tag'], ['genre', 'studios'], true) || $p['difficulty'] === 'hard'),
        };

        if ($dynamic && $pack === 'genre_chaos') {
            $pool = $pool->concat($this->dynamicBombPrompts());
        }

        return $pool->unique('id')->values()->all();
    }

    /** @return list<array<string, mixed>> Genre and studio prompts built from catalog rows. */
    private function dynamicBombPrompts(): array
    {
        $byGenre = [];
        foreach ($this->topAnime() as $a) {
            foreach ($a->genres ?? [] as $genre) {
                $byGenre[$genre][] = $a->title_english ?: $a->title;
            }
        }
        $prompts = [];
        foreach ($byGenre as $genre => $titles) {
            if (count($titles) >= 3) {
                $prompts[] = $this->dynamicPrompt('genre', $genre, "Name an anime in the {$genre} genre", $titles);
            }
        }
        foreach ($this->studioTitles() as $studio => $titles) {
            if ($titles->count() >= 3) {
                $prompts[] = $this->dynamicPrompt('studio', $studio, "Name an anime animated by {$studio}", $titles->all());
            }
        }

        return $prompts;
    }

    /**
     * @param  list<string>  $titles
     * @return array<string, mixed>
     */
    private function dynamicPrompt(string $kind, string $name, string $prompt, array $titles): array
    {
        return [
            'id' => 'd-'.$kind.'-'.Str::slug($name),
            'prompt' => $prompt,
            'example_answers' => array_slice($titles, 0, 3),
            'difficulty' => 'medium',
            'category_tag' => $kind === 'genre' ? 'genre' : 'studios',
        ];
    }

    /** @return array<string, mixed> */
    public function feudBoards(int $rounds, bool $fastMoney): array
    {
        $multipliers = [1, 1, 2, 3, 3];
        $boards = collect(FeudBoardBank::boards())->shuffle()->take($rounds)->values()
            ->map(fn (array $b, int $i) => [
                'board_id' => $b['board_id'],
                'question' => $b['question'],
                'category_tag' => $b['category_tag'],
                'multiplier' => $multipliers[$i],
                'answers' => $b['answers'],
            ]);

        $out = ['total' => $boards->count(), 'boards' => $boards->all()];
        if ($fastMoney) {
            $out['fast_money'] = collect(FeudBoardBank::fastMoney())->shuffle()->take(5)->values()
                ->map(fn (array $q) => [
                    'board_id' => $q['board_id'],
                    'question' => $q['question'],
                    'category_tag' => $q['category_tag'],
                    'answers' => $q['answers'],
                ])->all();
        }

        return $out;
    }

    /**
     * Unranked casual reward + history row. Replays of the same key return the original reward.
     *
     * @param  array{game_type:string, idempotency_key:string, players_count:int, rounds_played:int, duration_seconds:?int, summary:?array}  $data
     * @return array{match_record_id:int, xp_earned:int, coins_earned:int, already_recorded:bool}
     */
    public function complete(string $guestUuid, array $data): array
    {
        $base = $this->progression->forGuest($guestUuid);
        $key = 'pp:'.hash('sha256', $base->id.':'.$data['idempotency_key']);

        $this->leagues->settlePendingFor($base);

        return DB::transaction(function () use ($base, $data, $key) {
            $p = PlayerProgression::query()->lockForUpdate()->findOrFail($base->id);

            $existing = MatchRecord::query()->where('idempotency_key', $key)->first();
            if ($existing) {
                $row = $existing->participants()->where('player_progression_id', $p->id)->first();

                return [
                    'match_record_id' => $existing->id,
                    'xp_earned' => (int) ($row?->xp_earned ?? 0),
                    'coins_earned' => (int) ($row?->coins_earned ?? 0),
                    'already_recorded' => true,
                ];
            }

            $meta = [
                'players_count' => $data['players_count'],
                'rounds_played' => $data['rounds_played'],
                'duration_seconds' => $data['duration_seconds'] ?? null,
                'summary' => $data['summary'] ?? null,
            ];
            // Always one reward round: unranked party play must not be farmable.
            $awarded = $this->progression->awardLocked($p, [
                'source' => $data['game_type'],
                'won' => false,
                'score' => 0,
                'rounds_played' => 1,
                'metadata' => ['mode' => 'pass_and_play'] + $meta,
            ], $key);

            $record = MatchRecord::create([
                'idempotency_key' => $key,
                'game_type' => $data['game_type'],
                'mode' => 'pass_and_play',
                'is_ranked' => false,
                'status' => 'completed',
                'metadata' => $meta,
                'played_at' => Carbon::now('UTC'),
            ]);
            $record->participants()->create([
                'player_progression_id' => $p->id,
                'result' => 'played',
                'score' => 0,
                'elo_before' => $p->elo_rating,
                'elo_after' => $p->elo_rating,
                'elo_delta' => 0,
                'xp_earned' => $awarded['xp'],
                'coins_earned' => $awarded['coins'],
            ]);

            return [
                'match_record_id' => $record->id,
                'xp_earned' => $awarded['xp'],
                'coins_earned' => $awarded['coins'],
                'already_recorded' => false,
            ];
        });
    }
}
