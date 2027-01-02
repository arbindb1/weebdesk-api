<?php

namespace App\Services;

use App\Models\AuctionCharacter;
use App\Models\AuctionMatch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Blind-bid squad auction: 10 lots, 100 coins each, 5-character squads,
 * then a slot-by-slot 5v5 stat battle. Pure database logic, no external calls.
 */
class AuctionMatchService
{
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const BOT_NAME = 'Auction Bot';

    public function __construct(private readonly ProgressionService $progression) {}

    public function create(string $uuid, string $name, bool $vsBot): AuctionMatch
    {
        $lots = AuctionCharacter::query()
            ->inRandomOrder()
            ->limit(AuctionMatch::LOT_COUNT)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        abort_if(count($lots) < AuctionMatch::LOT_COUNT, 503, 'The auction character pool is not seeded.');

        return AuctionMatch::create([
            'code' => $this->uniqueCode(),
            'status' => $vsBot ? AuctionMatch::STATUS_BIDDING : AuctionMatch::STATUS_WAITING,
            'is_bot_match' => $vsBot,
            'p1_uuid' => $uuid,
            'p1_name' => $name,
            'p2_name' => $vsBot ? self::BOT_NAME : null,
            'p1_budget' => AuctionMatch::STARTING_BUDGET,
            'p2_budget' => AuctionMatch::STARTING_BUDGET,
            'current_lot_index' => 0,
            'lots_json' => $lots,
            'current_bids_json' => ['p1' => null, 'p2' => null],
            'p1_squad_json' => [],
            'p2_squad_json' => [],
            'lot_ends_at' => $vsBot ? now()->addSeconds(AuctionMatch::LOT_SECONDS) : null,
        ]);
    }

    public function find(string $code): AuctionMatch
    {
        return AuctionMatch::query()->where('code', strtoupper($code))->firstOrFail();
    }

    public function join(string $code, string $uuid, string $name): AuctionMatch
    {
        return DB::transaction(function () use ($code, $uuid, $name): AuctionMatch {
            $match = $this->lock($code);

            abort_if($match->p1_uuid === $uuid, 422, 'You cannot join your own room.');
            abort_if($match->is_bot_match || $match->status !== AuctionMatch::STATUS_WAITING, 409, 'This room is no longer open.');

            $match->fill([
                'p2_uuid' => $uuid,
                'p2_name' => $name,
                'status' => AuctionMatch::STATUS_BIDDING,
                'current_lot_index' => 0,
                'lot_ends_at' => now()->addSeconds(AuctionMatch::LOT_SECONDS),
            ])->save();

            return $match;
        });
    }

    /** Polling entry point: resolves the active lot if its timer has run out. */
    public function refresh(string $code): AuctionMatch
    {
        $match = $this->find($code);

        if (! $this->isExpired($match)) {
            return $match;
        }

        return DB::transaction(function () use ($code): AuctionMatch {
            $match = $this->lock($code);

            if ($this->isExpired($match)) {
                $this->resolveCurrentLot($match);
                $match->save();
            }

            return $match;
        });
    }

    public function bid(string $code, string $uuid, int $amount): AuctionMatch
    {
        return DB::transaction(function () use ($code, $uuid, $amount): AuctionMatch {
            $match = $this->lock($code);
            $side = $match->sideOf($uuid);

            abort_if($side === null, 403, 'You are not a player in this room.');

            // A timed-out lot resolves first; the bid then applies to the next lot.
            if ($this->isExpired($match)) {
                $this->resolveCurrentLot($match);
            }

            abort_if($match->status !== AuctionMatch::STATUS_BIDDING, 409, 'Bidding is not open in this room.');

            $bids = $match->current_bids_json;
            abort_if($bids[$side] !== null, 409, 'Your bid for this lot is already locked in.');

            $budget = $side === 'p1' ? $match->p1_budget : $match->p2_budget;
            if ($amount > $budget) {
                throw ValidationException::withMessages([
                    'amount' => "Your bid cannot exceed your remaining budget of {$budget}.",
                ]);
            }

            $bids = [
                'p1' => $side === 'p1' ? $amount : $bids['p1'],
                'p2' => $side === 'p2' ? $amount : $bids['p2'],
            ];
            $match->current_bids_json = $bids;

            if ($match->is_bot_match || ($bids['p1'] !== null && $bids['p2'] !== null)) {
                $this->resolveCurrentLot($match);
            }

            $match->save();

            return $match;
        });
    }

    /**
     * Resolves the active lot, auto-awards lots once one squad is full,
     * and runs the battle when drafting ends. Caller saves the model.
     */
    public function resolveCurrentLot(AuctionMatch $match): void
    {
        $characterId = $match->lots_json[$match->current_lot_index];
        $bids = $match->current_bids_json;

        if ($match->is_bot_match && $bids['p2'] === null) {
            $bids['p2'] = $this->botBid($match, $characterId);
        }

        $p1Bid = $bids['p1'] ?? 0;
        $p2Bid = $bids['p2'] ?? 0;

        $winner = match (true) {
            $p1Bid > $p2Bid => 'p1',
            $p2Bid > $p1Bid => 'p2',
            default => $this->tieBreak($match),
        };

        $this->award($match, $winner, $characterId, $winner === 'p1' ? $p1Bid : $p2Bid);
        $this->advance($match);
    }

    private function advance(AuctionMatch $match): void
    {
        $match->current_bids_json = ['p1' => null, 'p2' => null];

        // Once a squad is full, the opponent takes the remaining lots for free.
        while (true) {
            $p1Full = count($match->p1_squad_json) >= AuctionMatch::SQUAD_SIZE;
            $p2Full = count($match->p2_squad_json) >= AuctionMatch::SQUAD_SIZE;
            $nextIndex = $match->current_lot_index + 1;

            if (($p1Full && $p2Full) || $nextIndex >= count($match->lots_json)) {
                $this->finishDraft($match);

                return;
            }

            $match->current_lot_index = $nextIndex;

            if (! $p1Full && ! $p2Full) {
                $match->lot_ends_at = now()->addSeconds(AuctionMatch::LOT_SECONDS);

                return;
            }

            $this->award($match, $p1Full ? 'p2' : 'p1', $match->lots_json[$nextIndex], 0);
        }
    }

    private function award(AuctionMatch $match, string $side, int $characterId, int $paid): void
    {
        $entry = ['character_id' => $characterId, 'paid' => $paid];

        if ($side === 'p1') {
            $match->p1_squad_json = [...$match->p1_squad_json, $entry];
            $match->p1_budget -= $paid;
        } else {
            $match->p2_squad_json = [...$match->p2_squad_json, $entry];
            $match->p2_budget -= $paid;
        }
    }

    private function tieBreak(AuctionMatch $match): string
    {
        $p1Count = count($match->p1_squad_json);
        $p2Count = count($match->p2_squad_json);

        if ($p1Count !== $p2Count) {
            return $p1Count < $p2Count ? 'p1' : 'p2';
        }

        return random_int(0, 1) === 0 ? 'p1' : 'p2';
    }

    private function finishDraft(AuctionMatch $match): void
    {
        $match->battle_result_json = $this->battle($match->p1_squad_json, $match->p2_squad_json);
        $match->status = AuctionMatch::STATUS_BATTLE;
        $match->lot_ends_at = null;
        $this->progression->markPartyPlayed([$match->p1_uuid, $match->p2_uuid], 'squad_auction');
    }

    /**
     * Pairs slot 0v0 .. 4v4. Each round: most of the 5 stats won, then
     * power_level, then total stats; a full tie is a drawn round (winner null).
     *
     * @param  list<array{character_id: int, paid: int}>  $p1Squad
     * @param  list<array{character_id: int, paid: int}>  $p2Squad
     * @return array<string, mixed>
     */
    public function battle(array $p1Squad, array $p2Squad): array
    {
        $ids = array_merge(array_column($p1Squad, 'character_id'), array_column($p2Squad, 'character_id'));
        /** @var Collection<int, AuctionCharacter> $characters */
        $characters = AuctionCharacter::query()->whereIn('id', $ids)->get()->keyBy('id');

        $rounds = [];
        $wins = ['p1' => 0, 'p2' => 0];

        for ($slot = 0; $slot < min(count($p1Squad), count($p2Squad)); $slot++) {
            $a = $characters->get($p1Squad[$slot]['character_id']);
            $b = $characters->get($p2Squad[$slot]['character_id']);

            if ($a === null || $b === null) {
                continue;
            }

            $statWinners = [];
            $statWins = ['p1' => 0, 'p2' => 0];

            foreach (AuctionCharacter::STATS as $stat) {
                $diff = (int) $a->stats[$stat] <=> (int) $b->stats[$stat];
                $statWinners[$stat] = $diff === 0 ? null : ($diff > 0 ? 'p1' : 'p2');

                if ($statWinners[$stat] !== null) {
                    $statWins[$statWinners[$stat]]++;
                }
            }

            $cmp = [$statWins['p1'] <=> $statWins['p2'],
                $a->power_level <=> $b->power_level,
                array_sum($a->stats) <=> array_sum($b->stats),
            ];
            $decider = collect($cmp)->first(fn (int $c): bool => $c !== 0) ?? 0;
            $winner = $decider === 0 ? null : ($decider > 0 ? 'p1' : 'p2');

            if ($winner !== null) {
                $wins[$winner]++;
            }

            $rounds[] = [
                'slot' => $slot,
                'p1_character_id' => $a->id,
                'p2_character_id' => $b->id,
                'stat_winners' => $statWinners,
                'stat_wins' => $statWins,
                'winner' => $winner,
            ];
        }

        return [
            'rounds' => $rounds,
            'p1_wins' => $wins['p1'],
            'p2_wins' => $wins['p2'],
            'match_winner' => match ($wins['p1'] <=> $wins['p2']) {
                1 => 'p1',
                -1 => 'p2',
                default => null,
            },
        ];
    }

    /**
     * Value-based bot: spends its fair share per open slot, scaled by power.
     * Must-win lots (slots left == lots left) get its whole fair share or more.
     */
    private function botBid(AuctionMatch $match, int $characterId): int
    {
        $budget = $match->p2_budget;
        $slotsLeft = AuctionMatch::SQUAD_SIZE - count($match->p2_squad_json);
        $lotsLeft = count($match->lots_json) - $match->current_lot_index;

        if ($slotsLeft <= 0 || $budget <= 0) {
            return 0;
        }

        $power = (int) AuctionCharacter::query()->whereKey($characterId)->value('power_level');
        $fairShare = $budget / $slotsLeft;
        $bid = (int) round($fairShare * $power / 70);

        if ($lotsLeft <= $slotsLeft) {
            $bid = max($bid, (int) floor($fairShare));
        }

        return max(0, min($budget, $bid));
    }

    private function isExpired(AuctionMatch $match): bool
    {
        return $match->status === AuctionMatch::STATUS_BIDDING
            && $match->lot_ends_at !== null
            && $match->lot_ends_at->isPast();
    }

    private function lock(string $code): AuctionMatch
    {
        return AuctionMatch::query()->where('code', strtoupper($code))->lockForUpdate()->firstOrFail();
    }

    private function uniqueCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (AuctionMatch::query()->where('code', $code)->exists());

        return $code;
    }
}
