<?php

namespace App\Services;

use App\Models\GatekeeperId;
use App\Models\SurvivalBoss;
use App\Models\SurvivalCard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Static content pools for Gatekeeper and Truck-kun. The full pools are cached; seeders flush them. */
class ArcadePoolService
{
    public const TTL = 3600;

    public const DEFAULT_DECK = 20;

    private const GATEKEEPER_KEY = 'arcade:gatekeeper:ids';

    private const SURVIVAL_KEY = 'arcade:truck-kun:pool';

    /**
     * A shuffled hand of ID cards, skipping ids the player has already seen.
     *
     * @param  list<int>  $exclude
     * @return Collection<int, GatekeeperId>
     */
    public function gatekeeperDeck(int $limit, array $exclude = []): Collection
    {
        $all = Cache::remember(self::GATEKEEPER_KEY, self::TTL, fn () => GatekeeperId::query()->orderBy('id')->get());

        $fresh = $all->reject(fn (GatekeeperId $id) => in_array($id->id, $exclude, true));

        // Everything seen: start over rather than return an empty deck.
        return ($fresh->isEmpty() ? $all : $fresh)->shuffle()->take($limit)->values();
    }

    /** @return array{bosses: Collection<int, SurvivalBoss>, cards: Collection<int, SurvivalCard>} */
    public function survivalPool(): array
    {
        return Cache::remember(self::SURVIVAL_KEY, self::TTL, fn () => [
            'bosses' => SurvivalBoss::query()->orderBy('tier')->orderBy('id')->get(),
            'cards' => SurvivalCard::query()->orderBy('id')->get(),
        ]);
    }

    public static function flush(): void
    {
        Cache::forget(self::GATEKEEPER_KEY);
        Cache::forget(self::SURVIVAL_KEY);
    }
}
