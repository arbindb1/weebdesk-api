<?php

namespace App\Services;

use App\Models\AuctionCharacter;
use App\Models\ImposterPlayer;
use App\Models\ImposterRoom;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Room-based Anime Imposter: crew sees a secret character, the imposter does not.
 * Pure database logic; expired timers resolve lazily on poll. No external calls.
 */
class ImposterMatchService
{
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const SKIPPED_WORD = '...';

    public function create(string $uuid, string $name, int $clueCycles, bool $hintEnabled): ImposterRoom
    {
        return DB::transaction(function () use ($uuid, $name, $clueCycles, $hintEnabled): ImposterRoom {
            $room = ImposterRoom::create([
                'code' => $this->uniqueCode(),
                'host_uuid' => $uuid,
                'status' => ImposterRoom::STATUS_LOBBY,
                'clue_cycles' => $clueCycles,
                'imposter_hint_enabled' => $hintEnabled,
                'turn_order_json' => [],
                'current_turn_index' => 0,
                'clues_json' => [],
                'votes_json' => [],
                'used_character_ids_json' => [],
            ]);
            $this->addPlayer($room, $uuid, $name);

            return $room->load('players');
        });
    }

    public function join(string $code, string $uuid, string $name): ImposterRoom
    {
        return DB::transaction(function () use ($code, $uuid, $name): ImposterRoom {
            $room = $this->lock($code);

            if ($room->hasPlayer($uuid)) {
                return $room;
            }

            abort_if($room->status !== ImposterRoom::STATUS_LOBBY, 409, 'This room is no longer open.');
            abort_if($room->players->count() >= ImposterRoom::MAX_PLAYERS, 409, 'This room is full.');

            $this->addPlayer($room, $uuid, $name);

            return $room->load('players');
        });
    }

    /** Polling entry point: resolves expired clue turns / the voting timer. */
    public function refresh(string $code): ImposterRoom
    {
        return DB::transaction(function () use ($code): ImposterRoom {
            $room = $this->lock($code);
            $this->resolveExpired($room);

            return $room;
        });
    }

    public function start(string $code, string $uuid): ImposterRoom
    {
        return DB::transaction(function () use ($code, $uuid): ImposterRoom {
            $room = $this->lock($code);

            abort_if($room->host_uuid !== $uuid, 403, 'Only the host can start the match.');
            abort_if($room->status !== ImposterRoom::STATUS_LOBBY, 409, 'The match has already started.');
            $this->assertPlayerCount($room);

            $this->beginRound($room);

            return $room;
        });
    }

    public function nextRound(string $code, string $uuid): ImposterRoom
    {
        return DB::transaction(function () use ($code, $uuid): ImposterRoom {
            $room = $this->lock($code);

            abort_if($room->host_uuid !== $uuid, 403, 'Only the host can start the next round.');
            $this->resolveExpired($room);
            abort_if($room->status !== ImposterRoom::STATUS_FINISHED, 409, 'The current round is not finished.');
            $this->assertPlayerCount($room);

            $this->beginRound($room);

            return $room;
        });
    }

    public function submitClue(string $code, string $uuid, string $word): ImposterRoom
    {
        return DB::transaction(function () use ($code, $uuid, $word): ImposterRoom {
            $room = $this->lock($code);
            abort_if(! $room->hasPlayer($uuid), 403, 'You are not a player in this room.');

            $this->resolveExpired($room);

            abort_if($room->status !== ImposterRoom::STATUS_CLUES, 409, 'Clues are not open in this room.');
            abort_if($room->activePlayerUuid() !== $uuid, 409, 'It is not your turn.');

            $normalized = $this->normalize($word);

            foreach ($room->clues_json as $clue) {
                if ($clue['normalized_word'] !== '' && $clue['normalized_word'] === $normalized) {
                    throw ValidationException::withMessages(['word' => 'Word already used!']);
                }
            }

            if ($this->revealsSecret($room, $word)) {
                throw ValidationException::withMessages(['word' => 'You cannot use the character name or anime title.']);
            }

            $this->recordClue($room, $word, $normalized);
            $room->save();

            return $room;
        });
    }

    public function vote(string $code, string $uuid, string $targetUuid): ImposterRoom
    {
        return DB::transaction(function () use ($code, $uuid, $targetUuid): ImposterRoom {
            $room = $this->lock($code);
            abort_if(! $room->hasPlayer($uuid), 403, 'You are not a player in this room.');

            $this->resolveExpired($room);

            abort_if($room->status !== ImposterRoom::STATUS_VOTING, 409, 'Voting is not open in this room.');

            if ($uuid === $targetUuid) {
                throw ValidationException::withMessages(['target_uuid' => 'You cannot vote for yourself.']);
            }
            if (! $room->hasPlayer($targetUuid)) {
                throw ValidationException::withMessages(['target_uuid' => 'That player is not in this room.']);
            }

            abort_if(isset($room->votes_json[$uuid]), 409, 'Your vote is already locked in.');

            $room->votes_json = [...$room->votes_json, $uuid => $targetUuid];

            if (count($room->votes_json) >= $room->players->count()) {
                $this->tally($room);
            }

            $room->save();

            return $room;
        });
    }

    public function find(string $code): ImposterRoom
    {
        return ImposterRoom::query()->with('players')->where('code', strtoupper($code))->firstOrFail();
    }

    private function resolveExpired(ImposterRoom $room): void
    {
        if ($room->turn_ends_at === null || ! $room->turn_ends_at->isPast()) {
            return;
        }

        if ($room->status === ImposterRoom::STATUS_CLUES) {
            $this->recordClue($room, self::SKIPPED_WORD, '');
            $room->save();
        } elseif ($room->status === ImposterRoom::STATUS_VOTING) {
            $this->tally($room);
            $room->save();
        }
    }

    /** Records the active player's clue and advances; flips to voting after the last cycle. */
    private function recordClue(ImposterRoom $room, string $word, string $normalized): void
    {
        $uuid = (string) $room->activePlayerUuid();
        $count = count($room->turn_order_json);

        $room->clues_json = [...$room->clues_json, [
            'cycle' => intdiv($room->current_turn_index, $count) + 1,
            'player_uuid' => $uuid,
            'player_name' => $room->players->firstWhere('player_uuid', $uuid)->player_name ?? '',
            'word' => $word,
            'normalized_word' => $normalized,
        ]];

        $room->current_turn_index++;

        if ($room->current_turn_index >= $room->totalTurns()) {
            $room->status = ImposterRoom::STATUS_VOTING;
            $room->turn_ends_at = now()->addSeconds(ImposterRoom::VOTE_SECONDS);
        } else {
            $room->turn_ends_at = now()->addSeconds(ImposterRoom::CLUE_SECONDS);
        }
    }

    /** Highest unique vote-getter is accused; a tie (or no votes) means the imposter wins. */
    private function tally(ImposterRoom $room): void
    {
        $counts = array_count_values(array_values($room->votes_json));
        arsort($counts);

        $top = array_key_first($counts);
        $unique = $top !== null && (count($counts) === 1 || array_values($counts)[0] > array_values($counts)[1]);
        $votedOut = $unique ? (string) $top : null;
        $caught = $votedOut !== null && $votedOut === $room->imposter_uuid;

        $room->result_json = [
            'caught' => $caught,
            'winner_side' => $caught ? 'crew' : 'imposter',
            'voted_out_uuid' => $votedOut,
            'imposter_uuid' => (string) $room->imposter_uuid,
            'vote_counts' => $counts,
        ];
        $room->status = ImposterRoom::STATUS_FINISHED;
        $room->turn_ends_at = null;
    }

    private function beginRound(ImposterRoom $room): void
    {
        $used = $room->used_character_ids_json;

        $pick = fn (array $exclude) => AuctionCharacter::query()
            ->whereNotNull('image_url')->where('image_url', '!=', '')
            ->whereNotIn('id', $exclude)
            ->inRandomOrder()->first();

        $character = $pick($used);
        if ($character === null) {
            // Pool exhausted: start a fresh cycle but still avoid the previous character.
            $character = $pick($room->character_id !== null ? [$room->character_id] : []);
            $used = [];
        }

        abort_if($character === null, 503, 'The character pool is not seeded.');

        $uuids = $room->players->pluck('player_uuid')->all();
        $imposter = $uuids[random_int(0, count($uuids) - 1)];

        shuffle($uuids);
        if ($uuids[0] === $imposter) {
            $swap = random_int(1, count($uuids) - 1);
            [$uuids[0], $uuids[$swap]] = [$uuids[$swap], $uuids[0]];
        }

        $room->fill([
            'status' => ImposterRoom::STATUS_CLUES,
            'character_id' => $character->id,
            'imposter_uuid' => $imposter,
            'imposter_hint' => $room->imposter_hint_enabled ? $character->vague_clue : null,
            'turn_order_json' => $uuids,
            'current_turn_index' => 0,
            'turn_ends_at' => now()->addSeconds(ImposterRoom::CLUE_SECONDS),
            'clues_json' => [],
            'votes_json' => [],
            'result_json' => null,
            'used_character_ids_json' => [...$used, $character->id],
        ])->save();
        $room->load('character');
    }

    private function assertPlayerCount(ImposterRoom $room): void
    {
        $count = $room->players->count();
        abort_if(
            $count < ImposterRoom::MIN_PLAYERS || $count > ImposterRoom::MAX_PLAYERS,
            422,
            'A match needs between '.ImposterRoom::MIN_PLAYERS.' and '.ImposterRoom::MAX_PLAYERS.' players.',
        );
    }

    private function normalize(string $word): string
    {
        return (string) preg_replace('/s$/', '', mb_strtolower(trim($word)));
    }

    /** True when the word equals, contains, or is built from the secret name / anime title. */
    private function revealsSecret(ImposterRoom $room, string $word): bool
    {
        $character = $room->character;
        if ($character === null) {
            return false;
        }

        $squash = fn (string $s): string => (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($s));
        $w = $squash($word);
        $wStem = (string) preg_replace('/s$/', '', $w);

        foreach ([$character->name, $character->anime_title] as $secret) {
            $full = $squash($secret);
            if ($full !== '' && str_contains($w, $full)) {
                return true;
            }

            $tokens = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($secret), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($tokens as $token) {
                if (mb_strlen($token) < 3) {
                    continue;
                }
                $stem = (string) preg_replace('/s$/', '', $token);
                if ($w === $token || $wStem === $stem || (mb_strlen($token) >= 4 && str_contains($w, $token))) {
                    return true;
                }
            }
        }

        return false;
    }

    private function addPlayer(ImposterRoom $room, string $uuid, string $name): void
    {
        ImposterPlayer::create([
            'room_id' => $room->id,
            'player_uuid' => $uuid,
            'player_name' => $name,
            'joined_at' => now(),
        ]);
    }

    private function lock(string $code): ImposterRoom
    {
        $room = ImposterRoom::query()->where('code', strtoupper($code))->lockForUpdate()->firstOrFail();
        $room->load('players', 'character');

        return $room;
    }

    private function uniqueCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (ImposterRoom::query()->where('code', $code)->exists());

        return $code;
    }
}
