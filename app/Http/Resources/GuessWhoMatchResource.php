<?php

namespace App\Http\Resources;

use App\Models\GuessWhoCharacter;
use App\Models\GuessWhoMatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Room state for one viewer. Secrets are never exposed until the match is
 * finished, except that a player always sees their own secret character.
 * Trait data is never sent: answers only travel through history_json.
 *
 * @mixin GuessWhoMatch
 */
class GuessWhoMatchResource extends JsonResource
{
    /** @var Collection<int, GuessWhoCharacter> */
    private Collection $characters;

    private ?string $viewer;

    public function __construct(GuessWhoMatch $match, string $viewerUuid)
    {
        parent::__construct($match);

        $this->viewer = $match->sideOf($viewerUuid);
        $this->characters = GuessWhoCharacter::query()
            ->whereIn('id', $match->board_ids_json)
            ->get()
            ->keyBy('id');
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var GuessWhoMatch $match */
        $match = $this->resource;
        $finished = $match->status === GuessWhoMatch::STATUS_FINISHED;
        $turn = $match->turnSide();

        return [
            'code' => $match->code,
            'status' => $match->status,
            'is_bot_match' => $match->is_bot_match,
            'you' => $this->viewer,
            'players' => [
                'p1' => $this->player($match, 'p1'),
                'p2' => $this->player($match, 'p2'),
            ],
            'board' => $this->characters->sortBy(fn (GuessWhoCharacter $c): int => array_search($c->id, $match->board_ids_json, true) ?: 0)
                ->map(fn (GuessWhoCharacter $c): array => (new GuessWhoCharacterResource($c))->resolve())
                ->values()
                ->all(),
            'trait_keys' => GuessWhoCharacter::TRAITS,
            'your_secret_id' => $this->viewer === null ? null : $match->secretOf($this->viewer),
            'current_turn' => $turn,
            'is_your_turn' => $turn !== null && $turn === $this->viewer,
            'turn_ends_at' => $match->turn_ends_at?->toIso8601String(),
            'history' => array_map(fn (array $e): array => [
                'actor' => $e['actor'],
                'type' => $e['type'],
                'trait_key' => $e['trait_key'] ?? null,
                'answer' => $e['answer'] ?? null,
                'character_id' => $e['character_id'] ?? null,
                'correct' => $e['correct'] ?? null,
            ], $match->history_json),
            'winner' => $match->winnerSide(),
            'secrets' => [
                'p1' => $finished ? $match->p1_secret_id : null,
                'p2' => $finished ? $match->p2_secret_id : null,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function player(GuessWhoMatch $match, string $side): array
    {
        return [
            'name' => $side === 'p1' ? $match->p1_name : $match->p2_name,
            'has_picked' => $match->secretOf($side) !== null,
        ];
    }
}
