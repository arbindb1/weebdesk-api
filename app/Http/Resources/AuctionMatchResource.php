<?php

namespace App\Http\Resources;

use App\Models\AuctionCharacter;
use App\Models\AuctionMatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Sanitized room state for one viewer. The active lot only exposes its clue,
 * and the opponent's sealed bid is reduced to a has_bid flag.
 *
 * @mixin AuctionMatch
 */
class AuctionMatchResource extends JsonResource
{
    /** @var Collection<int, AuctionCharacter> */
    private Collection $characters;

    private ?string $viewer;

    public function __construct(AuctionMatch $match, string $viewerUuid)
    {
        parent::__construct($match);

        $this->viewer = $match->sideOf($viewerUuid);

        // Only characters from resolved lots may be revealed.
        $revealed = array_slice($match->lots_json, 0, $match->resolvedLotCount());
        $this->characters = AuctionCharacter::query()->whereIn('id', $revealed)->get()->keyBy('id');
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var AuctionMatch $match */
        $match = $this->resource;
        $bidding = $match->status === AuctionMatch::STATUS_BIDDING;
        $bids = $match->current_bids_json;

        return [
            'code' => $match->code,
            'status' => $match->status,
            'is_bot_match' => $match->is_bot_match,
            'you' => $this->viewer,
            'players' => [
                'p1' => $this->player($match, 'p1', $bidding && $bids['p1'] !== null),
                'p2' => $this->player($match, 'p2', $bidding && $bids['p2'] !== null),
            ],
            'lot_count' => count($match->lots_json),
            'current_lot' => $bidding ? [
                'index' => $match->current_lot_index,
                'vague_clue' => AuctionCharacter::query()
                    ->whereKey($match->lots_json[$match->current_lot_index])
                    ->value('vague_clue'),
                'lot_ends_at' => $match->lot_ends_at?->toIso8601String(),
                'your_bid' => $this->viewer === null ? null : $bids[$this->viewer],
            ] : null,
            'resolved_lots' => $this->resolvedLots($match),
            'battle_result' => $match->battle_result_json,
        ];
    }

    /** @return array<string, mixed> */
    private function player(AuctionMatch $match, string $side, bool $hasBid): array
    {
        $squad = $side === 'p1' ? $match->p1_squad_json : $match->p2_squad_json;

        return [
            'name' => $side === 'p1' ? $match->p1_name : $match->p2_name,
            'budget' => $side === 'p1' ? $match->p1_budget : $match->p2_budget,
            'has_bid' => $hasBid,
            'squad' => array_map(fn (array $entry): array => [
                'paid' => $entry['paid'],
                'character' => $this->card($entry['character_id']),
            ], $squad),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function resolvedLots(AuctionMatch $match): array
    {
        $owners = [];
        foreach (['p1' => $match->p1_squad_json, 'p2' => $match->p2_squad_json] as $side => $squad) {
            foreach ($squad as $entry) {
                $owners[$entry['character_id']] = ['winner' => $side, 'paid' => $entry['paid']];
            }
        }

        $lots = [];
        foreach (array_slice($match->lots_json, 0, $match->resolvedLotCount()) as $index => $characterId) {
            $lots[] = [
                'index' => $index,
                'character_id' => $characterId,
                'winner' => $owners[$characterId]['winner'] ?? null,
                'paid' => $owners[$characterId]['paid'] ?? null,
            ];
        }

        return $lots;
    }

    /** @return array<string, mixed>|null */
    private function card(int $characterId): ?array
    {
        $character = $this->characters->get($characterId);

        return $character === null ? null : (new AuctionCharacterResource($character))->resolve();
    }
}
