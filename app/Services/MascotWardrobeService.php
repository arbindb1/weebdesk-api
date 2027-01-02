<?php

namespace App\Services;

use App\Models\MascotItem;
use App\Models\PlayerMascotLoadout;
use App\Models\PlayerProgression;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The layered cosplay mascot: catalog, coin unlocks and equipped layers. */
class MascotWardrobeService
{
    /** In render order, back to front. */
    public const SLOTS = ['background', 'base', 'skin', 'outfit', 'footwear', 'hood', 'gesture', 'expression', 'eyes', 'hair', 'dye', 'face', 'headwear', 'accessory', 'aura', 'idle', 'move', 'frame'];

    private const STARTERS = ['base_classic', 'bg_guild_slate', 'outfit_recruit_tunic', 'frame_guild_basic'];

    /** Equips the starter layers for a player who has no base yet. */
    public function ensureDefaults(PlayerProgression $progression): void
    {
        if ($progression->mascotLoadouts()->where('slot', 'base')->exists()) {
            return;
        }

        $now = Carbon::now();
        $rows = MascotItem::query()
            ->whereIn('slug', self::STARTERS)
            ->where('is_default', true)
            ->where('is_active', true)
            ->get()
            ->map(fn (MascotItem $item) => [
                'player_progression_id' => $progression->id,
                'slot' => $item->slot,
                'mascot_item_id' => $item->id,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

        // Ignores slots already filled, including by a parallel request.
        PlayerMascotLoadout::insertOrIgnore($rows);
        $progression->unsetRelation('mascotLoadouts');
    }

    /** @return array<string, ?array<string, mixed>> */
    public function getResolvedLoadout(PlayerProgression $progression): array
    {
        $equipped = $this->equipped($progression->load('mascotLoadouts.item'));

        return $this->bySlot(fn (string $slot) => $equipped->get($slot)?->toLayer());
    }

    /** @return array<string, ?string> slot => asset_key. Eager load `mascotLoadouts.item` for lists. */
    public function compactLoadout(PlayerProgression $progression): array
    {
        $equipped = $this->equipped($progression->loadMissing('mascotLoadouts.item'));

        return $this->bySlot(fn (string $slot) => $equipped->get($slot)?->asset_key);
    }

    /** @return Collection<int, MascotItem> everything on sale, plus retired items the player owns */
    public function catalog(PlayerProgression $progression): Collection
    {
        $unlocked = $progression->mascotUnlocks()->pluck('mascot_item_id')->flip();
        $equipped = $progression->loadMissing('mascotLoadouts')->mascotLoadouts->pluck('mascot_item_id')->flip();

        return MascotItem::query()
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->toBase()
            ->filter(fn (MascotItem $item) => $item->is_active || $unlocked->has($item->id))
            // Stable sort: sort_order survives within each slot.
            ->sortBy(fn (MascotItem $item) => array_search($item->slot, self::SLOTS, true))
            ->each(function (MascotItem $item) use ($progression, $unlocked, $equipped) {
                $item->setAttribute('is_owned', $item->is_default || $unlocked->has($item->id));
                $item->setAttribute('is_equipped', $equipped->has($item->id));
                $item->setAttribute('can_afford', $progression->coins >= $item->price_coins);
                $item->setAttribute('meets_level', $progression->level >= $item->unlock_level);
            })
            ->values();
    }

    /** @return array{coins:int, item:MascotItem} */
    public function unlockItem(PlayerProgression $progression, string $slug, bool $equip = false): array
    {
        return DB::transaction(function () use ($progression, $slug, $equip) {
            $player = $this->lock($progression);
            $item = MascotItem::query()->where('slug', $slug)->where('is_active', true)->first();

            abort_if($item === null, 404, 'That item is not available.');
            abort_if(
                $item->is_default || $player->mascotUnlocks()->where('mascot_item_id', $item->id)->exists(),
                409,
                'You already own this item.',
            );

            if ($player->level < $item->unlock_level) {
                throw ValidationException::withMessages([
                    'item_slug' => "Reach level {$item->unlock_level} to unlock {$item->name}.",
                ]);
            }

            if ($player->coins < $item->price_coins) {
                throw ValidationException::withMessages([
                    'item_slug' => "Not enough coins: {$item->name} costs {$item->price_coins}, you have {$player->coins}.",
                ]);
            }

            if ($item->price_coins > 0) {
                $player->decrement('coins', $item->price_coins);
            }

            $player->mascotUnlocks()->create(['mascot_item_id' => $item->id, 'unlocked_at' => Carbon::now()]);

            if ($equip) {
                $this->updateLoadout($player, [$item->slot => $item->slug]);
            }

            return ['coins' => (int) $player->coins, 'item' => $item];
        });
    }

    /**
     * @param  array<string, ?string>  $slots  slot => item slug, or null to take the layer off
     * @return array<string, ?array<string, mixed>>
     */
    public function updateLoadout(PlayerProgression $progression, array $slots): array
    {
        return DB::transaction(function () use ($progression, $slots) {
            $player = $this->lock($progression);
            $items = MascotItem::query()->whereIn('slug', array_filter($slots))->get()->keyBy('slug');
            $unlocked = $player->mascotUnlocks()->pluck('mascot_item_id')->flip();
            $now = Carbon::now();
            $equip = $remove = $errors = [];

            foreach ($slots as $slot => $slug) {
                if (! in_array($slot, self::SLOTS, true)) {
                    $errors["loadout.$slot"] = "Unknown slot: $slot.";
                } elseif ($slug === null) {
                    if ($slot === 'base') {
                        $errors['loadout.base'] = 'The base layer cannot be removed.';
                    }
                    $remove[] = $slot;
                } elseif (! $item = $items->get($slug)) {
                    $errors["loadout.$slot"] = "Unknown item: $slug.";
                } elseif ($item->slot !== $slot) {
                    $errors["loadout.$slot"] = "{$item->name} does not fit the $slot slot.";
                } elseif (! $unlocked->has($item->id) && ! ($item->is_default && $item->is_active)) {
                    $errors["loadout.$slot"] = "You do not own {$item->name}.";
                } else {
                    $equip[] = [
                        'player_progression_id' => $player->id,
                        'slot' => $slot,
                        'mascot_item_id' => $item->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            if ($remove !== []) {
                $player->mascotLoadouts()->whereIn('slot', $remove)->delete();
            }

            PlayerMascotLoadout::upsert($equip, ['player_progression_id', 'slot'], ['mascot_item_id', 'updated_at']);

            return $this->getResolvedLoadout($player);
        });
    }

    /** Row lock: one player's coins and layers change one request at a time. */
    private function lock(PlayerProgression $progression): PlayerProgression
    {
        return PlayerProgression::query()->lockForUpdate()->findOrFail($progression->id);
    }

    /** @return Collection<string, MascotItem> slot => equipped item */
    private function equipped(PlayerProgression $progression): Collection
    {
        return $progression->mascotLoadouts->toBase()->mapWithKeys(fn (PlayerMascotLoadout $l) => [$l->slot => $l->item]);
    }

    /** @return array<string, mixed> every slot, in render order */
    private function bySlot(callable $value): array
    {
        return array_combine(self::SLOTS, array_map($value, self::SLOTS));
    }
}
