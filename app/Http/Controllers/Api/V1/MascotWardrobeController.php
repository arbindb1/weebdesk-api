<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnlockMascotItemRequest;
use App\Http\Requests\UpdateMascotLoadoutRequest;
use App\Http\Resources\MascotItemResource;
use App\Models\PlayerProgression;
use App\Services\MascotWardrobeService;
use App\Services\ProgressionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MascotWardrobeController extends Controller
{
    public function __construct(
        private readonly MascotWardrobeService $wardrobe,
        private readonly ProgressionService $progression,
    ) {}

    public function wardrobe(Request $request): JsonResponse
    {
        $player = $this->player($request);

        return response()->json(['data' => [
            'coins' => (int) $player->coins,
            'level' => (int) $player->level,
            'slots' => MascotWardrobeService::SLOTS,
            'loadout' => $this->wardrobe->getResolvedLoadout($player),
            'catalog' => MascotItemResource::collection($this->wardrobe->catalog($player)),
        ]]);
    }

    public function unlock(UnlockMascotItemRequest $request): JsonResponse
    {
        $player = $this->player($request);
        $result = $this->wardrobe->unlockItem($player, $request->string('item_slug')->toString(), $request->boolean('equip'));

        return response()->json(['data' => [
            'coins' => $result['coins'],
            'unlocked_item' => new MascotItemResource($result['item']),
            'loadout' => $this->wardrobe->getResolvedLoadout($player),
        ]]);
    }

    public function updateLoadout(UpdateMascotLoadoutRequest $request): JsonResponse
    {
        $loadout = $this->wardrobe->updateLoadout($this->player($request), $request->validated('loadout'));

        return response()->json(['data' => ['loadout' => $loadout]]);
    }

    /** The guest's progression, with starter layers in place. */
    private function player(Request $request): PlayerProgression
    {
        $player = $this->progression->forGuest($request->attributes->get('guest_uuid'));
        $this->wardrobe->ensureDefaults($player);

        return $player;
    }
}
