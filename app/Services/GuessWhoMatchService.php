<?php

namespace App\Services;

use App\Models\GuessWhoCharacter;
use App\Models\GuessWhoMatch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 1v1 Guess Who: each player secretly picks a board character, then they
 * alternate asking preset yes/no trait questions or risking a final guess
 * (a wrong guess loses at once). Pure database logic, no external calls.
 */
class GuessWhoMatchService
{
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const BOT_NAME = 'Guess Who Bot';

    public function __construct(private readonly ProgressionService $progression) {}

    public function create(string $uuid, string $name, bool $vsBot): GuessWhoMatch
    {
        $board = GuessWhoCharacter::query()
            ->inRandomOrder()
            ->limit(GuessWhoMatch::BOARD_SIZE)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        abort_if(count($board) < GuessWhoMatch::BOARD_SIZE, 503, 'The Guess Who character pool is not seeded.');

        return GuessWhoMatch::create([
            'code' => $this->uniqueCode(),
            'status' => $vsBot ? GuessWhoMatch::STATUS_PICKING : GuessWhoMatch::STATUS_WAITING,
            'is_bot_match' => $vsBot,
            'p1_uuid' => $uuid,
            'p1_name' => $name,
            'p2_name' => $vsBot ? self::BOT_NAME : null,
            'board_ids_json' => $board,
            'p2_secret_id' => $vsBot ? $board[random_int(0, count($board) - 1)] : null,
            'history_json' => [],
        ]);
    }

    public function find(string $code): GuessWhoMatch
    {
        return GuessWhoMatch::query()->where('code', strtoupper($code))->firstOrFail();
    }

    public function join(string $code, string $uuid, string $name): GuessWhoMatch
    {
        return DB::transaction(function () use ($code, $uuid, $name): GuessWhoMatch {
            $match = $this->lock($code);

            abort_if($match->p1_uuid === $uuid, 422, 'You cannot join your own room.');
            abort_if($match->is_bot_match || $match->status !== GuessWhoMatch::STATUS_WAITING, 409, 'This room is no longer open.');

            $match->fill([
                'p2_uuid' => $uuid,
                'p2_name' => $name,
                'status' => GuessWhoMatch::STATUS_PICKING,
            ])->save();

            return $match;
        });
    }

    /** Polling entry point: passes the turn if the active player ran out of time. */
    public function refresh(string $code): GuessWhoMatch
    {
        $match = $this->find($code);

        if (! $this->isExpired($match)) {
            return $match;
        }

        return DB::transaction(function () use ($code): GuessWhoMatch {
            $match = $this->lock($code);

            if ($this->isExpired($match)) {
                $this->expireTurn($match);
                $match->save();
            }

            return $match;
        });
    }

    public function pick(string $code, string $uuid, int $characterId): GuessWhoMatch
    {
        return DB::transaction(function () use ($code, $uuid, $characterId): GuessWhoMatch {
            $match = $this->lock($code);
            $side = $match->sideOf($uuid);

            abort_if($side === null, 403, 'You are not a player in this room.');
            abort_if($match->status !== GuessWhoMatch::STATUS_PICKING, 409, 'Secret characters cannot be picked right now.');
            abort_if($match->secretOf($side) !== null, 409, 'You already picked your secret character.');

            $this->assertOnBoard($match, $characterId);

            $match->{$side.'_secret_id'} = $characterId;

            if ($match->p1_secret_id !== null && $match->p2_secret_id !== null) {
                $match->status = GuessWhoMatch::STATUS_PLAYING;
                $match->current_turn_uuid = $match->p1_uuid;
                $match->turn_ends_at = now()->addSeconds(GuessWhoMatch::TURN_SECONDS);
            }

            $match->save();

            return $match;
        });
    }

    public function ask(string $code, string $uuid, string $traitKey): GuessWhoMatch
    {
        return DB::transaction(function () use ($code, $uuid, $traitKey): GuessWhoMatch {
            $match = $this->lock($code);
            $side = $this->activeSide($match, $uuid);

            foreach ($match->history_json as $entry) {
                if ($entry['actor'] === $side && $entry['type'] === 'ask' && $entry['trait_key'] === $traitKey) {
                    throw ValidationException::withMessages(['trait_key' => 'You already asked about that trait.']);
                }
            }

            $this->recordAsk($match, $side, $traitKey);
            $this->passTurn($match);
            $match->save();

            return $match;
        });
    }

    public function guess(string $code, string $uuid, int $characterId): GuessWhoMatch
    {
        return DB::transaction(function () use ($code, $uuid, $characterId): GuessWhoMatch {
            $match = $this->lock($code);
            $side = $this->activeSide($match, $uuid);

            $this->assertOnBoard($match, $characterId);
            $this->resolveGuess($match, $side, $characterId);
            $match->save();

            return $match;
        });
    }

    /** Validates seat, state and turn for a move; applies a pending timeout first. */
    private function activeSide(GuessWhoMatch $match, string $uuid): string
    {
        $side = $match->sideOf($uuid);

        abort_if($side === null, 403, 'You are not a player in this room.');

        if ($this->isExpired($match)) {
            $this->expireTurn($match);
            $match->save();
        }

        abort_if($match->status !== GuessWhoMatch::STATUS_PLAYING, 409, 'This match is not in play.');
        abort_if($match->turnSide() !== $side, 409, 'It is not your turn.');

        return $side;
    }

    private function assertOnBoard(GuessWhoMatch $match, int $characterId): void
    {
        if (! in_array($characterId, $match->board_ids_json, true)) {
            throw ValidationException::withMessages(['character_id' => 'That character is not on this board.']);
        }
    }

    /** Answers truthfully against the opponent's secret and logs it. */
    private function recordAsk(GuessWhoMatch $match, string $side, string $traitKey): void
    {
        $secretId = $match->secretOf(GuessWhoMatch::opponent($side));
        $secret = GuessWhoCharacter::query()->findOrFail($secretId);

        $match->history_json = [...$match->history_json, [
            'actor' => $side,
            'type' => 'ask',
            'trait_key' => $traitKey,
            'answer' => $secret->hasTrait($traitKey),
        ]];
    }

    /** Right guess wins for the guesser; a wrong one hands the win to the opponent. */
    private function resolveGuess(GuessWhoMatch $match, string $side, int $characterId): void
    {
        $opponent = GuessWhoMatch::opponent($side);
        $correct = $match->secretOf($opponent) === $characterId;
        $winner = $correct ? $side : $opponent;

        $match->history_json = [...$match->history_json, [
            'actor' => $side,
            'type' => 'guess',
            'character_id' => $characterId,
            'correct' => $correct,
        ]];

        $match->status = GuessWhoMatch::STATUS_FINISHED;
        $match->winner_uuid = $winner === 'p1' ? $match->p1_uuid : $match->p2_uuid;
        $match->current_turn_uuid = null;
        $match->turn_ends_at = null;
        $this->progression->markPartyPlayed([$match->p1_uuid, $match->p2_uuid], 'anime_guess_who');
    }

    private function passTurn(GuessWhoMatch $match): void
    {
        $next = GuessWhoMatch::opponent((string) $match->turnSide());

        $match->current_turn_uuid = $next === 'p1' ? $match->p1_uuid : $match->p2_uuid;
        $match->turn_ends_at = now()->addSeconds(GuessWhoMatch::TURN_SECONDS);

        if ($match->is_bot_match && $next === 'p2') {
            $this->botTurn($match);
        }
    }

    private function expireTurn(GuessWhoMatch $match): void
    {
        $match->history_json = [...$match->history_json, [
            'actor' => $match->turnSide(),
            'type' => 'timeout',
        ]];

        $this->passTurn($match);
    }

    /**
     * Bot plays from its own Q&A only (never peeks at the player's secret except
     * through truthful answers): guess when <= 1 candidate remains, otherwise ask
     * the unused trait that splits the candidates closest to 50/50.
     */
    private function botTurn(GuessWhoMatch $match): void
    {
        $candidates = $this->botCandidates($match);

        if (count($candidates) <= 1) {
            $this->resolveGuess($match, 'p2', $this->botGuessId($match, $candidates));

            return;
        }

        $trait = $this->bestTrait($match, $candidates);

        if ($trait === null) {
            // Remaining candidates are indistinguishable by any trait left to ask.
            $this->resolveGuess($match, 'p2', $this->botGuessId($match, $candidates));

            return;
        }

        $this->recordAsk($match, 'p2', $trait);
        $this->passTurn($match);
    }

    /**
     * Board characters still consistent with every answer the bot has received.
     *
     * @return Collection<int, GuessWhoCharacter>
     */
    public function botCandidates(GuessWhoMatch $match): Collection
    {
        $candidates = GuessWhoCharacter::query()->whereIn('id', $match->board_ids_json)->get()->keyBy('id');

        foreach ($match->history_json as $entry) {
            if ($entry['actor'] !== 'p2' || $entry['type'] !== 'ask') {
                continue;
            }

            $candidates = $candidates->filter(
                fn (GuessWhoCharacter $c): bool => $c->hasTrait($entry['trait_key']) === $entry['answer'],
            );
        }

        return $candidates;
    }

    /** @param  Collection<int, GuessWhoCharacter>  $candidates */
    private function bestTrait(GuessWhoMatch $match, Collection $candidates): ?string
    {
        $asked = [];
        foreach ($match->history_json as $entry) {
            if ($entry['actor'] === 'p2' && $entry['type'] === 'ask') {
                $asked[] = $entry['trait_key'];
            }
        }

        $total = $candidates->count();
        $best = null;
        $bestGap = null;

        foreach (array_diff(GuessWhoCharacter::TRAITS, $asked) as $trait) {
            $yes = $candidates->filter(fn (GuessWhoCharacter $c): bool => $c->hasTrait($trait))->count();

            if ($yes === 0 || $yes === $total) {
                continue; // teaches the bot nothing
            }

            $gap = abs($yes * 2 - $total);
            if ($bestGap === null || $gap < $bestGap) {
                $best = $trait;
                $bestGap = $gap;
            }
        }

        return $best;
    }

    /** @param  Collection<int, GuessWhoCharacter>  $candidates */
    private function botGuessId(GuessWhoMatch $match, Collection $candidates): int
    {
        $pool = $candidates->keys()->all();

        if ($pool === []) {
            $pool = $match->board_ids_json;
        }

        return (int) $pool[random_int(0, count($pool) - 1)];
    }

    private function isExpired(GuessWhoMatch $match): bool
    {
        return $match->status === GuessWhoMatch::STATUS_PLAYING
            && $match->turn_ends_at !== null
            && $match->turn_ends_at->isPast();
    }

    private function lock(string $code): GuessWhoMatch
    {
        return GuessWhoMatch::query()->where('code', strtoupper($code))->lockForUpdate()->firstOrFail();
    }

    private function uniqueCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (GuessWhoMatch::query()->where('code', $code)->exists());

        return $code;
    }
}
