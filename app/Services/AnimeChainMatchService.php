<?php

namespace App\Services;

use App\Events\Multiplayer\AnimeChain\ChainFinished;
use App\Events\Multiplayer\AnimeChain\ChainLinkAccepted;
use App\Events\Multiplayer\AnimeChain\ChainMatchEvent;
use App\Events\Multiplayer\AnimeChain\ChainTurnStarted;
use App\Events\Multiplayer\AnimeChain\ChainTurnTimedOut;
use App\Models\Anime;
use App\Models\GameRoom;
use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Server-authoritative Anime Chain 1v1: players alternate naming an anime whose title starts with
 * the last letter of the previous one. The whole match lives in `game_rooms.state`; clients drive
 * the clock by calling tick(). A timeout costs a life; invalid submissions are soft 422s.
 */
class AnimeChainMatchService
{
    public const GAME_TYPE = 'anime_chain';

    public const COUNTDOWN_SECONDS = 3;

    public const STARTING_LIVES = 3;

    public const MAX_TURNS = 30;

    private const VIEW_CHAIN_LIMIT = 20;

    public function __construct(
        private readonly MultiplayerRoomService $rooms,
        private readonly EloRatingService $elo,
        private readonly ProgressionService $progression,
        private readonly LeagueService $leagues,
        private readonly AnimeChainHelper $helper,
    ) {}

    /** Picks the opening seed and starts the countdown. Call inside the transaction that moved the room to `countdown`. */
    public function initializeMatch(GameRoom $room): void
    {
        $ids = $this->seatedIds($room);
        $seed = $this->helper->pickSeed([]);
        $link = $this->seedLink($seed, 0);
        $now = Carbon::now();

        $room->state = [
            'phase' => 'countdown',
            'starting_lives' => self::STARTING_LIVES,
            'max_turns' => self::MAX_TURNS,
            'turn_number' => 0,
            'active_progression_id' => $ids[0],
            'required_letter' => $link['end_letter'],
            'turn_duration_seconds' => $this->turnDuration(1),
            'phase_started_at' => $this->iso($now),
            'phase_ends_at' => $this->iso($now->copy()->addSeconds(self::COUNTDOWN_SECONDS)),
            'lives' => array_fill_keys($ids, self::STARTING_LIVES),
            'scores' => array_fill_keys($ids, 0),
            'longest_streaks' => array_fill_keys($ids, 0),
            'current_streaks' => array_fill_keys($ids, 0),
            'used_anime_ids' => [$seed->id],
            'chain' => [$link],
            'last_event' => null,
            'settlement' => null,
        ];
        $room->save();
    }

    /** @return array<string, mixed> */
    public function getSanitizedState(GameRoom $room, PlayerProgression $viewer): array
    {
        $this->advanceIfDue($room);

        return $this->view($room, $viewer);
    }

    /** @return array<string, mixed> */
    public function tick(GameRoom $room, PlayerProgression $caller): array
    {
        $this->participantOrFail($room, $caller);
        $this->advanceIfDue($room);

        return $this->view($room, $caller);
    }

    /** @return list<array{anime_id: int, title: string, poster_url: ?string}> */
    public function suggestTitles(GameRoom $room, PlayerProgression $player, string $query): array
    {
        $this->participantOrFail($room, $player);
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return [];
        }

        return $this->helper->search($query, 6)->map(fn (Anime $a) => [
            'anime_id' => $a->id,
            'title' => $this->helper->displayTitle($a) ?? $a->title,
            'poster_url' => $a->image_url,
        ])->all();
    }

    /**
     * Invalid links are soft 422s: no life lost and the turn keeps running. A link that arrives after
     * the deadline is not accepted; the turn is resolved as a timeout instead.
     *
     * @return array<string, mixed>
     */
    public function submitLink(GameRoom $room, PlayerProgression $player, ?int $animeId, ?string $rawTitle): array
    {
        $this->participantOrFail($room, $player);

        $this->transact($room->id, function (GameRoom $locked, array &$events) use ($player, $animeId, $rawTitle) {
            $state = $this->stateOrFail($locked);
            if ($state['phase'] !== 'turn_active') {
                abort(409, 'No turn is accepting links right now.');
            }
            if ($player->id !== (int) $state['active_progression_id']) {
                abort(409, 'Not your turn');
            }
            if ($this->isDue($state)) {
                $this->advanceLocked($locked, $events);

                return;
            }

            $anime = $animeId !== null ? Anime::find($animeId) : null;
            if ($anime === null && $rawTitle !== null && trim($rawTitle) !== '') {
                $anime = $this->helper->findByTitle($rawTitle);
            }
            if ($anime === null) {
                $this->softError('NOT_FOUND', 'Anime not found in catalog.');
            }
            $letter = $state['required_letter'];
            $matched = $this->helper->titleStartingWith($anime, $letter);
            if ($matched === null) {
                $this->softError('WRONG_LETTER', "Must start with '{$letter}'.");
            }
            if (in_array($anime->id, $state['used_anime_ids'], true)) {
                $this->softError('ALREADY_USED', 'Already used in this match!');
            }
            $end = $this->helper->lastAlphaLetter($matched);

            $durationMs = $state['turn_duration_seconds'] * 1000;
            $responseMs = max(0, min($durationMs, (int) Carbon::parse($state['phase_started_at'])->diffInMilliseconds(Carbon::now(), false)));
            $speed = (int) round(100 * (1 - ($responseMs / $durationMs)));
            $points = 100 + $speed + min(150, count($state['chain']) * 10);

            $link = [
                'index' => count($state['chain']),
                'anime_id' => $anime->id,
                'title' => $matched,
                'poster_url' => $anime->image_url,
                'start_letter' => $letter,
                'end_letter' => $end,
                'submitted_by_progression_id' => $player->id,
                'points_earned' => $points,
                'response_ms' => $responseMs,
                'is_seed' => false,
            ];
            $state['chain'][] = $link;
            $state['used_anime_ids'][] = $anime->id;
            $state['scores'][$player->id] = (int) ($state['scores'][$player->id] ?? 0) + $points;
            $streak = (int) ($state['current_streaks'][$player->id] ?? 0) + 1;
            $state['current_streaks'][$player->id] = $streak;
            $state['longest_streaks'][$player->id] = max((int) ($state['longest_streaks'][$player->id] ?? 0), $streak);
            $state['last_event'] = ['type' => 'link_accepted', 'progression_id' => $player->id, 'link' => $link];

            if ($state['turn_number'] >= $state['max_turns']) {
                $locked->state = $state;
                $locked->save();
                $this->syncScores($locked, $state['scores']);
                if ($finished = $this->settleMatch($locked, 'max_turns')) {
                    $events[] = $finished;
                }

                return;
            }

            $state['turn_number']++;
            $state['active_progression_id'] = $this->opponentOf($locked, $player->id);
            $state['required_letter'] = $end;
            $this->startClock($state, Carbon::now());
            $locked->state = $state;
            $locked->save();
            $this->syncScores($locked, $state['scores']);

            $events[] = new ChainLinkAccepted($locked->code, [
                'link' => $link,
                'turn_number' => $state['turn_number'],
                'active_progression_id' => $state['active_progression_id'],
                'required_letter' => $state['required_letter'],
                'turn_duration_seconds' => $state['turn_duration_seconds'],
                'phase_started_at' => $state['phase_started_at'],
                'phase_ends_at' => $state['phase_ends_at'],
                'lives' => $state['lives'],
                'scores' => $state['scores'],
                'chain_length' => count($state['chain']),
                'server_now' => $this->iso(Carbon::now()),
            ]);
        });

        return $this->view($room, $player);
    }

    /** @return array<string, mixed> */
    public function forfeit(GameRoom $room, PlayerProgression $player): array
    {
        $this->participantOrFail($room, $player);

        $this->transact($room->id, function (GameRoom $locked, array &$events) use ($player) {
            if (in_array($locked->status, ['finished', 'cancelled'], true)) {
                return;
            }
            $this->stateOrFail($locked);
            if ($finished = $this->settleMatch($locked, 'forfeit', $this->opponentOf($locked, $player->id))) {
                $events[] = $finished;
            }
        });

        return $this->view($room, $player);
    }

    /** @param  ?int  $winnerId  fixed winner for forfeit; lives_depleted / max_turns decide from lives then score */
    public function settleMatch(GameRoom $lockedRoom, string $reason, ?int $winnerId = null): ?ChainFinished
    {
        if ($lockedRoom->status === 'finished') {
            return null;
        }
        $state = $lockedRoom->state;
        $ids = $this->seatedIds($lockedRoom);
        [$idA, $idB] = $ids;
        $lives = $state['lives'];
        $scores = $state['scores'];
        $scoreA = (int) ($scores[$idA] ?? 0);
        $scoreB = (int) ($scores[$idB] ?? 0);
        $livesA = (int) ($lives[$idA] ?? 0);
        $livesB = (int) ($lives[$idB] ?? 0);

        if ($reason === 'lives_depleted') {
            $winnerId = $livesA > 0 ? $idA : $idB;
        } elseif ($reason === 'max_turns') {
            $winnerId = $livesA !== $livesB ? ($livesA > $livesB ? $idA : $idB)
                : ($scoreA === $scoreB ? null : ($scoreA > $scoreB ? $idA : $idB));
        }

        $key = "room:{$lockedRoom->id}:".self::GAME_TYPE;
        $a = PlayerProgression::findOrFail($idA);
        $b = PlayerProgression::findOrFail($idB);
        $metadata = [
            'room_code' => $lockedRoom->code, 'reason' => $reason, 'turns' => $state['turn_number'],
            'chain_length' => count($state['chain']), 'scores' => [$idA => $scoreA, $idB => $scoreB],
            'lives' => [$idA => $livesA, $idB => $livesB],
        ];

        $match = $lockedRoom->is_ranked
            ? $this->elo->settlePvpMatch($a, $b, $winnerId, self::GAME_TYPE, $key, $scoreA, $scoreB, $metadata)['match']
            : $this->recordCasualMatch($a, $b, $winnerId, $key, $scoreA, $scoreB, $metadata);

        $rows = $match->participants->keyBy('player_progression_id');
        $settlement = [
            'winner_progression_id' => $winnerId,
            'is_draw' => $winnerId === null,
            'reason' => $reason,
            'match_record_id' => $match->id,
            'players' => collect($ids)->mapWithKeys(fn ($id) => [$id => [
                'score' => (int) ($scores[$id] ?? 0),
                'lives_remaining' => (int) ($lives[$id] ?? 0),
                'result' => $rows[$id]->result,
                'elo_before' => (int) $rows[$id]->elo_before,
                'elo_after' => (int) $rows[$id]->elo_after,
                'elo_delta' => (int) $rows[$id]->elo_delta,
                'xp_earned' => (int) $rows[$id]->xp_earned,
                'coins_earned' => (int) $rows[$id]->coins_earned,
            ]])->all(),
        ];

        $now = Carbon::now();
        $state['phase'] = 'finished';
        $state['phase_started_at'] = $this->iso($now);
        $state['phase_ends_at'] = $state['phase_started_at'];
        $state['settlement'] = $settlement;
        $lockedRoom->state = $state;
        $lockedRoom->status = 'finished';
        $lockedRoom->ended_at = $now;
        $lockedRoom->save();
        $this->syncScores($lockedRoom, $scores);

        return new ChainFinished($lockedRoom->code, [
            'phase' => 'finished',
            'settlement' => $settlement,
            'scores' => $scores,
            'lives' => $lives,
            'chain_length' => count($state['chain']),
            'server_now' => $this->iso($now),
        ]);
    }

    // ---------------------------------------------------------------- clock

    private function advanceIfDue(GameRoom $room): void
    {
        $state = $room->state;
        if ($state === null || $room->game_type !== self::GAME_TYPE || in_array($room->status, ['finished', 'cancelled'], true) || ! $this->isDue($state)) {
            return;
        }
        $this->transact($room->id, fn (GameRoom $locked, array &$events) => $this->advanceLocked($locked, $events));
    }

    /** One idempotent clock step; re-checks the deadline under the row lock. */
    private function advanceLocked(GameRoom $locked, array &$events): void
    {
        $state = $locked->state;
        if ($state === null || in_array($locked->status, ['finished', 'cancelled'], true) || ! $this->isDue($state)) {
            return;
        }

        if ($state['phase'] === 'countdown') {
            $now = Carbon::now();
            $locked->status = 'in_progress';
            $state['phase'] = 'turn_active';
            $state['turn_number'] = 1;
            $this->startClock($state, $now);
            $locked->state = $state;
            $locked->save();

            $events[] = new ChainTurnStarted($locked->code, [
                'phase' => 'turn_active',
                'turn_number' => 1,
                'active_progression_id' => $state['active_progression_id'],
                'required_letter' => $state['required_letter'],
                'turn_duration_seconds' => $state['turn_duration_seconds'],
                'phase_started_at' => $state['phase_started_at'],
                'phase_ends_at' => $state['phase_ends_at'],
                'lives' => $state['lives'],
                'scores' => $state['scores'],
                'chain' => $state['chain'],
                'server_now' => $this->iso($now),
            ]);

            return;
        }

        if ($state['phase'] !== 'turn_active') {
            return;
        }

        $loser = (int) $state['active_progression_id'];
        $winner = $this->opponentOf($locked, $loser);
        $state['lives'][$loser] = max(0, (int) $state['lives'][$loser] - 1);
        $state['current_streaks'][$loser] = 0;
        $state['last_event'] = ['type' => 'timed_out', 'progression_id' => $loser];
        $locked->state = $state;

        if ($state['lives'][$loser] <= 0) {
            $locked->save();
            if ($finished = $this->settleMatch($locked, 'lives_depleted', $winner)) {
                $events[] = $finished;
            }

            return;
        }
        if ($state['turn_number'] >= $state['max_turns']) {
            $locked->save();
            if ($finished = $this->settleMatch($locked, 'max_turns')) {
                $events[] = $finished;
            }

            return;
        }

        // Don't leave the next player stuck on a dead letter.
        $newSeed = null;
        if ($this->helper->unusedStartingWith($state['required_letter'], $state['used_anime_ids']) < 2) {
            $seed = $this->helper->pickSeed($state['used_anime_ids']);
            $newSeed = $this->seedLink($seed, count($state['chain']));
            $state['chain'][] = $newSeed;
            $state['used_anime_ids'][] = $seed->id;
            $state['required_letter'] = $newSeed['end_letter'];
        }

        $now = Carbon::now();
        $state['turn_number']++;
        $state['active_progression_id'] = $winner;
        $this->startClock($state, $now);
        $state['last_event'] = ['type' => 'timed_out', 'progression_id' => $loser, 'new_seed_link' => $newSeed];
        $locked->state = $state;
        $locked->save();

        $events[] = new ChainTurnTimedOut($locked->code, [
            'timed_out_progression_id' => $loser,
            'lives' => $state['lives'],
            'new_seed_link' => $newSeed,
            'turn_number' => $state['turn_number'],
            'active_progression_id' => $winner,
            'required_letter' => $state['required_letter'],
            'turn_duration_seconds' => $state['turn_duration_seconds'],
            'phase_started_at' => $state['phase_started_at'],
            'phase_ends_at' => $state['phase_ends_at'],
            'scores' => $state['scores'],
            'server_now' => $this->iso($now),
        ]);
    }

    /** Sets duration + window for state['turn_number'] (mutates $state). */
    private function startClock(array &$state, Carbon $now): void
    {
        $state['turn_duration_seconds'] = $this->turnDuration((int) $state['turn_number']);
        $state['phase_started_at'] = $this->iso($now);
        $state['phase_ends_at'] = $this->iso($now->copy()->addSeconds($state['turn_duration_seconds']));
    }

    private function turnDuration(int $turn): int
    {
        return $turn <= 6 ? 15 : ($turn <= 12 ? 12 : 10);
    }

    // ---------------------------------------------------------------- views

    /** @return array<string, mixed> */
    private function view(GameRoom $room, PlayerProgression $viewer): array
    {
        $room->refresh();
        $state = $this->stateOrFail($room);

        return [
            'room' => $this->rooms->serializeRoom($room, $viewer),
            'phase' => $state['phase'],
            'turn_number' => $state['turn_number'],
            'max_turns' => $state['max_turns'],
            'active_progression_id' => $state['active_progression_id'],
            'required_letter' => $state['required_letter'],
            'turn_duration_seconds' => $state['turn_duration_seconds'],
            'phase_started_at' => $state['phase_started_at'],
            'phase_ends_at' => $state['phase_ends_at'],
            'server_now' => $this->iso(Carbon::now()),
            'lives' => $state['lives'],
            'scores' => $state['scores'],
            'longest_streaks' => $state['longest_streaks'],
            'chain' => array_slice($state['chain'], -self::VIEW_CHAIN_LIMIT),
            'chain_length' => count($state['chain']),
            'last_event' => $state['last_event'],
            'settlement' => $state['phase'] === 'finished' ? $state['settlement'] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function seedLink(Anime $seed, int $index): array
    {
        $title = $this->helper->displayTitle($seed);

        return [
            'index' => $index,
            'anime_id' => $seed->id,
            'title' => $title,
            'poster_url' => $seed->image_url,
            'start_letter' => $this->helper->firstAlphaLetter($title),
            'end_letter' => $this->helper->lastAlphaLetter($title),
            'submitted_by_progression_id' => null,
            'points_earned' => 0,
            'response_ms' => 0,
            'is_seed' => true,
        ];
    }

    // ---------------------------------------------------------------- helpers

    /** Runs under a row lock; events queued by $fn are dispatched only after the commit. */
    private function transact(int $roomId, callable $fn): void
    {
        $events = [];
        DB::transaction(function () use ($roomId, $fn, &$events) {
            $locked = GameRoom::whereKey($roomId)->lockForUpdate()->firstOrFail();
            $fn($locked, $events);
        });
        /** @var ChainMatchEvent $event */
        foreach ($events as $event) {
            event($event);
        }
    }

    private function softError(string $code, string $message): never
    {
        throw new HttpResponseException(response()->json(['error_code' => $code, 'message' => $message], 422));
    }

    private function isDue(array $state): bool
    {
        return $state['phase'] !== 'finished' && Carbon::now()->greaterThanOrEqualTo(Carbon::parse($state['phase_ends_at']));
    }

    /** @return array<string, mixed> */
    private function stateOrFail(GameRoom $room): array
    {
        if ($room->game_type !== self::GAME_TYPE) {
            abort(404, 'This room is not an Anime Chain match.');
        }

        return $room->state ?? abort(409, 'The match has not started yet.');
    }

    private function participantOrFail(GameRoom $room, PlayerProgression $player): void
    {
        if (! $room->players()->where('player_progression_id', $player->id)->exists()) {
            abort(403, 'You are not in this room.');
        }
    }

    /** @return list<int> progression ids ordered by seat */
    private function seatedIds(GameRoom $room): array
    {
        $ids = $room->players()->orderBy('seat_number')->pluck('player_progression_id')->map(fn ($id) => (int) $id)->all();
        if (count($ids) !== 2) {
            abort(409, 'A 1v1 match needs exactly two players.');
        }

        return $ids;
    }

    private function opponentOf(GameRoom $room, int $progressionId): int
    {
        [$a, $b] = $this->seatedIds($room);

        return $progressionId === $a ? $b : $a;
    }

    /** @param  array<int|string, int>  $scores */
    private function syncScores(GameRoom $room, array $scores): void
    {
        foreach ($scores as $pid => $score) {
            $room->players()->where('player_progression_id', $pid)->update(['score' => (int) $score]);
        }
    }

    /**
     * Friend lobbies earn casual XP/coins and a match record, never Elo.
     *
     * @param  array<string, mixed>  $metadata
     */
    private function recordCasualMatch(PlayerProgression $a, PlayerProgression $b, ?int $winnerId, string $key, int $scoreA, int $scoreB, array $metadata): MatchRecord
    {
        if ($existing = MatchRecord::where('idempotency_key', $key)->first()) {
            return $existing->load('participants');
        }
        $this->leagues->settlePendingFor($a);
        $this->leagues->settlePendingFor($b);

        return DB::transaction(function () use ($a, $b, $winnerId, $key, $scoreA, $scoreB, $metadata) {
            $locked = PlayerProgression::query()->whereIn('id', [$a->id, $b->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $match = MatchRecord::create([
                'idempotency_key' => $key,
                'game_type' => self::GAME_TYPE,
                'mode' => 'pvp_1v1',
                'is_ranked' => false,
                'status' => $winnerId === null ? 'draw' : 'completed',
                'winner_progression_id' => $winnerId,
                'metadata' => $metadata,
                'played_at' => Carbon::now('UTC'),
            ]);
            foreach ([[$a->id, $scoreA], [$b->id, $scoreB]] as [$id, $score]) {
                $p = $locked[$id];
                $result = $winnerId === null ? 'draw' : ($winnerId === $id ? 'win' : 'loss');
                $awarded = $this->progression->awardLocked($p, [
                    'source' => self::GAME_TYPE,
                    'won' => $result === 'win',
                    'score' => $score,
                    'rounds_played' => 1,
                    'metadata' => ['match_record_id' => $match->id, 'mode' => 'pvp_1v1'],
                ], hash('sha256', $p->id.':'.$key));
                $match->participants()->create([
                    'player_progression_id' => $p->id,
                    'result' => $result,
                    'score' => $score,
                    'elo_before' => $p->elo_rating,
                    'elo_after' => $p->elo_rating,
                    'elo_delta' => 0,
                    'xp_earned' => $awarded['xp'],
                    'coins_earned' => $awarded['coins'],
                ]);
            }

            return $match->load('participants');
        });
    }

    private function iso(Carbon $at): string
    {
        return $at->copy()->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
