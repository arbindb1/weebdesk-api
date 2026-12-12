<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $status
 * @property bool $is_bot_match
 * @property string $p1_uuid
 * @property string|null $p2_uuid
 * @property string $p1_name
 * @property string|null $p2_name
 * @property list<int> $board_ids_json
 * @property int|null $p1_secret_id
 * @property int|null $p2_secret_id
 * @property string|null $current_turn_uuid
 * @property CarbonInterface|null $turn_ends_at
 * @property list<array<string, mixed>> $history_json
 * @property string|null $winner_uuid
 */
class GuessWhoMatch extends Model
{
    public const STATUS_WAITING = 'waiting';

    public const STATUS_PICKING = 'picking';

    public const STATUS_PLAYING = 'playing';

    public const STATUS_FINISHED = 'finished';

    public const BOARD_SIZE = 16;

    public const TURN_SECONDS = 25;

    protected $fillable = [
        'code', 'status', 'is_bot_match', 'p1_uuid', 'p2_uuid', 'p1_name', 'p2_name',
        'board_ids_json', 'p1_secret_id', 'p2_secret_id', 'current_turn_uuid',
        'turn_ends_at', 'history_json', 'winner_uuid',
    ];

    protected function casts(): array
    {
        return [
            'is_bot_match' => 'boolean',
            'board_ids_json' => 'array',
            'p1_secret_id' => 'integer',
            'p2_secret_id' => 'integer',
            'turn_ends_at' => 'datetime',
            'history_json' => 'array',
        ];
    }

    /** Which seat a guest occupies, or null for spectators. */
    public function sideOf(string $uuid): ?string
    {
        return match ($uuid) {
            $this->p1_uuid => 'p1',
            $this->p2_uuid => 'p2',
            default => null,
        };
    }

    /** The side whose turn it is. A bot's turn is stored with a null turn uuid. */
    public function turnSide(): ?string
    {
        if ($this->status !== self::STATUS_PLAYING) {
            return null;
        }

        if ($this->current_turn_uuid === null) {
            return $this->is_bot_match ? 'p2' : null;
        }

        return $this->current_turn_uuid === $this->p1_uuid ? 'p1' : 'p2';
    }

    public function secretOf(string $side): ?int
    {
        return $side === 'p1' ? $this->p1_secret_id : $this->p2_secret_id;
    }

    public function winnerSide(): ?string
    {
        if ($this->status !== self::STATUS_FINISHED) {
            return null;
        }

        return $this->winner_uuid === $this->p1_uuid ? 'p1' : 'p2';
    }

    public static function opponent(string $side): string
    {
        return $side === 'p1' ? 'p2' : 'p1';
    }
}
