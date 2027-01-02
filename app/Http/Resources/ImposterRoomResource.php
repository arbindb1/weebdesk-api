<?php

namespace App\Http\Resources;

use App\Models\AuctionCharacter;
use App\Models\ImposterPlayer;
use App\Models\ImposterRoom;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Sanitized room state for one viewer. The secret character is only shown to crew,
 * and character / imposter identity stay hidden from the imposter until the round is over.
 *
 * Players are addressed by their room-local id. A guest UUID is that player's login
 * credential, so it must never appear in here.
 *
 * @mixin ImposterRoom
 */
class ImposterRoomResource extends JsonResource
{
    public function __construct(ImposterRoom $room, private readonly string $viewer)
    {
        parent::__construct($room);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ImposterRoom $room */
        $room = $this->resource;
        $finished = $room->status === ImposterRoom::STATUS_FINISHED;
        $inRound = $room->status === ImposterRoom::STATUS_CLUES || $room->status === ImposterRoom::STATUS_VOTING;
        $isImposter = $room->imposter_uuid !== null && $room->imposter_uuid === $this->viewer;

        return [
            'code' => $room->code,
            'status' => $finished ? 'result' : $room->status,
            'host_id' => $room->playerId($room->host_uuid),
            'me_id' => $room->playerId($this->viewer),
            'clue_rounds' => $room->clue_cycles,
            'imposter_hint' => $room->imposter_hint_enabled,
            'round' => count($room->used_character_ids_json),
            'turn_player_id' => $room->playerId($room->activePlayerUuid()),
            'turn_ends_at' => $room->turn_ends_at?->toIso8601String(),
            'server_now' => now()->toIso8601String(),
            'players' => $this->speakingOrder($room),
            'clues' => array_map(fn (array $c): array => [
                'player_id' => $c['player_id'] ?? $room->playerId($c['player_uuid']),
                'player_name' => $c['player_name'],
                'cycle' => $c['cycle'],
                'word' => $c['word'],
            ], $room->clues_json),
            'me' => $inRound || $finished ? [
                'role' => $isImposter ? 'imposter' : 'crew',
                'character' => $finished || ! $isImposter ? $this->characterPayload($room->character) : null,
                'hint' => $isImposter && $inRound ? $room->imposter_hint : null,
            ] : null,
            'result' => $finished && $room->result_json !== null ? $this->resultPayload($room) : null,
        ];
    }

    /** @return list<array{id: int, name: string, has_voted: bool}> */
    private function speakingOrder(ImposterRoom $room): array
    {
        $order = array_flip($room->turn_order_json);

        return $room->players
            ->sortBy(fn (ImposterPlayer $p, int $joined): int => $order[$p->player_uuid] ?? 100 + $joined)
            ->map(fn (ImposterPlayer $p): array => [
                'id' => $p->id,
                'name' => $p->player_name,
                'has_voted' => isset($room->votes_json[$p->player_uuid]),
            ])->values()->all();
    }

    /** @return array<string, mixed> */
    private function resultPayload(ImposterRoom $room): array
    {
        $result = $room->result_json;
        $votes = [];
        foreach ($result['vote_counts'] as $uuid => $count) {
            if (($id = $room->playerId($uuid)) !== null) {
                $votes[$id] = $count;
            }
        }

        return [
            'imposter_id' => $result['imposter_id'] ?? $room->playerId($result['imposter_uuid']),
            'imposter_name' => $result['imposter_name'] ?? null,
            'voted_out_id' => $room->playerId($result['voted_out_uuid']),
            'caught' => $result['caught'],
            'winner' => $result['winner_side'],
            'character' => $this->characterPayload($room->character),
            'votes' => (object) $votes,
        ];
    }

    /** @return array{name: string, series: string, image_url: string|null}|null */
    private function characterPayload(?AuctionCharacter $c): ?array
    {
        return $c === null ? null : [
            'name' => $c->name,
            'series' => $c->anime_title,
            'image_url' => $c->image_url,
        ];
    }
}
