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
 * @property int $p1_budget
 * @property int $p2_budget
 * @property int $current_lot_index
 * @property list<int> $lots_json
 * @property array{p1: int|null, p2: int|null} $current_bids_json
 * @property list<array{character_id: int, paid: int}> $p1_squad_json
 * @property list<array{character_id: int, paid: int}> $p2_squad_json
 * @property array<string, mixed>|null $battle_result_json
 * @property CarbonInterface|null $lot_ends_at
 */
class AuctionMatch extends Model
{
    public const STATUS_WAITING = 'waiting';

    public const STATUS_BIDDING = 'bidding';

    public const STATUS_BATTLE = 'battle';

    public const STATUS_FINISHED = 'finished';

    public const LOT_COUNT = 10;

    public const SQUAD_SIZE = 5;

    public const STARTING_BUDGET = 100;

    public const LOT_SECONDS = 15;

    protected $fillable = [
        'code', 'status', 'is_bot_match', 'p1_uuid', 'p2_uuid', 'p1_name', 'p2_name',
        'p1_budget', 'p2_budget', 'current_lot_index', 'lots_json', 'current_bids_json',
        'p1_squad_json', 'p2_squad_json', 'battle_result_json', 'lot_ends_at',
    ];

    protected function casts(): array
    {
        return [
            'is_bot_match' => 'boolean',
            'p1_budget' => 'integer',
            'p2_budget' => 'integer',
            'current_lot_index' => 'integer',
            'lots_json' => 'array',
            'current_bids_json' => 'array',
            'p1_squad_json' => 'array',
            'p2_squad_json' => 'array',
            'battle_result_json' => 'array',
            'lot_ends_at' => 'datetime',
        ];
    }

    /** Which seat a guest occupies in this match, or null for spectators. */
    public function sideOf(string $uuid): ?string
    {
        return match ($uuid) {
            $this->p1_uuid => 'p1',
            $this->p2_uuid => 'p2',
            default => null,
        };
    }

    /** Number of lots already resolved. */
    public function resolvedLotCount(): int
    {
        return in_array($this->status, [self::STATUS_BATTLE, self::STATUS_FINISHED], true)
            ? count($this->lots_json)
            : $this->current_lot_index;
    }
}
