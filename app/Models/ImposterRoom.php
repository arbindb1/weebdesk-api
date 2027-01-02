<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $host_uuid
 * @property string $status
 * @property int|null $character_id
 * @property string|null $imposter_uuid
 * @property int $clue_cycles
 * @property bool $imposter_hint_enabled
 * @property string|null $imposter_hint
 * @property list<string> $turn_order_json
 * @property int $current_turn_index
 * @property CarbonInterface|null $turn_ends_at
 * @property list<array{cycle: int, player_uuid: string, player_name: string, word: string, normalized_word: string}> $clues_json
 * @property array<string, string> $votes_json
 * @property array{caught: bool, winner_side: string, voted_out_uuid: string|null, imposter_uuid: string, vote_counts: array<string, int>}|null $result_json
 * @property list<int> $used_character_ids_json
 * @property Collection<int, ImposterPlayer> $players
 */
class ImposterRoom extends Model
{
    public const STATUS_LOBBY = 'lobby';

    public const STATUS_CLUES = 'clues';

    public const STATUS_VOTING = 'voting';

    public const STATUS_FINISHED = 'finished';

    public const MIN_PLAYERS = 3;

    public const MAX_PLAYERS = 8;

    public const CLUE_SECONDS = 25;

    public const VOTE_SECONDS = 30;

    protected $fillable = [
        'code', 'host_uuid', 'status', 'character_id', 'imposter_uuid', 'clue_cycles',
        'imposter_hint_enabled', 'imposter_hint', 'turn_order_json', 'current_turn_index',
        'turn_ends_at', 'clues_json', 'votes_json', 'result_json', 'used_character_ids_json',
    ];

    protected function casts(): array
    {
        return [
            'clue_cycles' => 'integer',
            'imposter_hint_enabled' => 'boolean',
            'turn_order_json' => 'array',
            'current_turn_index' => 'integer',
            'turn_ends_at' => 'datetime',
            'clues_json' => 'array',
            'votes_json' => 'array',
            'result_json' => 'array',
            'used_character_ids_json' => 'array',
        ];
    }

    /** @return HasMany<ImposterPlayer, $this> */
    public function players(): HasMany
    {
        return $this->hasMany(ImposterPlayer::class, 'room_id')->orderBy('joined_at')->orderBy('id');
    }

    /** @return BelongsTo<AuctionCharacter, $this> */
    public function character(): BelongsTo
    {
        return $this->belongsTo(AuctionCharacter::class, 'character_id');
    }

    public function hasPlayer(string $uuid): bool
    {
        return $this->players->contains('player_uuid', $uuid);
    }

    /** Room-local id of a player, safe to show to others. Null once they left. */
    public function playerId(?string $uuid): ?int
    {
        return $uuid === null ? null : $this->players->firstWhere('player_uuid', $uuid)?->id;
    }

    public function totalTurns(): int
    {
        return count($this->turn_order_json) * $this->clue_cycles;
    }

    public function activePlayerUuid(): ?string
    {
        if ($this->status !== self::STATUS_CLUES || $this->turn_order_json === []) {
            return null;
        }

        return $this->turn_order_json[$this->current_turn_index % count($this->turn_order_json)];
    }
}
