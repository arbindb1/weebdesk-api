<?php

namespace App\Http\Resources;

use App\Models\AuctionCharacter;
use App\Models\ImposterRoom;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Sanitized room state for one viewer. The secret character is only shown to crew,
 * and character / imposter identity stay hidden from the imposter until the round is finished.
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
        $character = $room->character;

        $role = null;
        if ($inRound || $finished) {
            $role = $isImposter ? 'imposter' : 'crew';
        }

        $secret = null;
        if ($character !== null && ($finished || ($inRound && ! $isImposter))) {
            $secret = $this->characterPayload($character);
        }

        $active = $room->activePlayerUuid();
        $activeName = $active === null ? null : $room->players->firstWhere('player_uuid', $active)?->player_name;

        return [
            'code' => $room->code,
            'status' => $room->status,
            'clue_cycles' => $room->clue_cycles,
            'imposter_hint_enabled' => $room->imposter_hint_enabled,
            'my_uuid' => $this->viewer,
            'is_host' => $room->host_uuid === $this->viewer,
            'my_role' => $role,
            'secret_character' => $secret,
            'imposter_hint' => $isImposter && $inRound ? $room->imposter_hint : null,
            'players' => $room->players->map(fn ($p): array => [
                'uuid' => $p->player_uuid,
                'name' => $p->player_name,
                'is_host' => $p->player_uuid === $room->host_uuid,
            ])->values()->all(),
            'turn' => $room->status === ImposterRoom::STATUS_CLUES ? [
                'player_uuid' => $active,
                'player_name' => $activeName,
                'cycle' => intdiv($room->current_turn_index, max(1, count($room->turn_order_json))) + 1,
                'turn_number' => $room->current_turn_index + 1,
                'total_turns' => $room->totalTurns(),
            ] : null,
            'turn_order' => $room->turn_order_json,
            'ends_at' => $room->turn_ends_at?->toIso8601String(),
            'clues' => array_map(fn (array $c): array => [
                'cycle' => $c['cycle'],
                'player_uuid' => $c['player_uuid'],
                'player_name' => $c['player_name'],
                'word' => $c['word'],
            ], $room->clues_json),
            'voted_uuids' => array_keys($room->votes_json),
            'my_vote' => $room->votes_json[$this->viewer] ?? null,
            'result' => $finished ? $room->result_json : null,
            'revealed_character' => $finished && $character !== null ? $this->characterPayload($character) : null,
        ];
    }

    /** @return array{id: int, name: string, anime_title: string, image_url: string|null} */
    private function characterPayload(AuctionCharacter $c): array
    {
        return [
            'id' => $c->id,
            'name' => $c->name,
            'anime_title' => $c->anime_title,
            'image_url' => $c->image_url,
        ];
    }
}
