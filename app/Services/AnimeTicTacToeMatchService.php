<?php

namespace App\Services;

use App\Events\Multiplayer\TicTacToe\TicTacToeCellClaimed;
use App\Events\Multiplayer\TicTacToe\TicTacToeFinished;
use App\Events\Multiplayer\TicTacToe\TicTacToeMatchEvent;
use App\Events\Multiplayer\TicTacToe\TicTacToeTurnMissed;
use App\Events\Multiplayer\TicTacToe\TicTacToeTurnStarted;
use App\Models\Anime;
use App\Models\GameRoom;
use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Server-authoritative Anime Tic-Tac-Toe 1v1 on a guaranteed-solvable 3x3 grid. The whole match lives in
 * `game_rooms.state`; clients drive the clock by calling tick(). A wrong-criteria guess burns the turn;
 * unknown / occupied / reused picks are soft 422s.
 */
class AnimeTicTacToeMatchService
{
    public const GAME_TYPE = 'tic_tac_toe';

    public const COUNTDOWN_SECONDS = 3;

    public const TURN_SECONDS = 25;

    public const MAX_CONSECUTIVE_TIMEOUTS = 3;

    public const WIN_BONUS = 500;

    private const LINES = [[0, 1, 2], [3, 4, 5], [6, 7, 8], [0, 3, 6], [1, 4, 7], [2, 5, 8], [0, 4, 8], [2, 4, 6]];

    public function __construct(
        private readonly MultiplayerRoomService $rooms,
        private readonly EloRatingService $elo,
        private readonly ProgressionService $progression,
        private readonly LeagueService $leagues,
        private readonly AnimeChainHelper $helper,
        private readonly AnimeTicTacToeBoardGenerator $generator,
    ) {}

    /** Builds the grid and starts the countdown. Call inside the transaction that moved the room to `countdown`. */
    public function initializeMatch(GameRoom $room): void
    {
        $ids = $this->seatedIds($room);
        $grid = $this->generator->generate();
        $now = Carbon::now();

        $room->state = [
            'phase' => 'countdown',
            'turn_duration_seconds' => self::TURN_SECONDS,
            'turn_number' => 0,
            'active_progression_id' => $ids[0],
            'marks' => [$ids[0] => 'X', $ids[1] => 'O'],
            'rows' => $grid['rows'],
            'cols' => $grid['cols'],
            'board' => array_fill(0, 9, null),
            'used_anime_ids' => [],
            'winning_line' => null,
            'scores' => array_fill_keys($ids, 0),
            'consecutive_timeouts' => array_fill_keys($ids, 0),
            'phase_started_at' => $this->iso($now),
            'phase_ends_at' => $this->iso($now->copy()->addSeconds(self::COUNTDOWN_SECONDS)),
            'last_action' => null,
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

    /** @return array{accepted: bool, state: array<string, mixed>} */
    public function submitMove(GameRoom $room, PlayerProgression $player, int $cellIndex, ?int $animeId, ?string $rawTitle): array
    {
        $this->participantOrFail($room, $player);
        if ($cellIndex < 0 || $cellIndex > 8) {
            abort(422, 'cell_index must be between 0 and 8.');
        }
        $accepted = false;

        $this->transact($room->id, function (GameRoom $locked, array &$events) use ($player, $cellIndex, $animeId, $rawTitle, &$accepted) {
            $state = $this->stateOrFail($locked);
            if ($state['phase'] !== 'turn_active') {
                abort(409, 'No turn is accepting moves right now.');
            }
            if ($player->id !== (int) $state['active_progression_id']) {
                abort(409, 'Not your turn');
            }
            if ($this->isDue($state)) {
                $this->advanceLocked($locked, $events);

                return;
            }

            if ($state['board'][$cellIndex] !== null) {
                $this->softError('CELL_OCCUPIED', 'That square is already taken.');
            }
            $anime = $animeId !== null ? Anime::find($animeId) : null;
            if ($anime === null && $rawTitle !== null && trim($rawTitle) !== '') {
                $anime = $this->helper->findByTitle($rawTitle);
            }
            if ($anime === null) {
                $this->softError('NOT_FOUND', 'Anime not found in catalog.');
            }
            if (in_array($anime->id, $state['used_anime_ids'], true)) {
                $this->softError('ALREADY_USED', 'Already used in this match!');
            }

            $title = $this->helper->displayTitle($anime) ?? $anime->title;
            $now = Carbon::now();
            $state['consecutive_timeouts'][$player->id] = 0;
            $opponent = $this->opponentOf($locked, $player->id);
            $row = intdiv($cellIndex, 3);
            $col = $cellIndex % 3;

            $fits = $this->generator->matchesCriterion($anime, $state['rows'][$row])
                && $this->generator->matchesCriterion($anime, $state['cols'][$col]);

            if (! $fits) {
                $state['last_action'] = [
                    'type' => 'wrong_guess', 'progression_id' => $player->id, 'cell_index' => $cellIndex,
                    'anime_title' => $title, 'message' => "{$title} doesn't fit that square.",
                ];
                $this->passTurn($state, $opponent, $now);
                $locked->state = $state;
                $locked->save();
                $events[] = $this->missedEvent($locked, $state, 'wrong_guess', $player->id, $cellIndex, $title, $now);

                return;
            }

            $accepted = true;
            $durationMs = $state['turn_duration_seconds'] * 1000;
            $responseMs = max(0, min($durationMs, (int) Carbon::parse($state['phase_started_at'])->diffInMilliseconds($now, false)));
            $points = 100 + (int) round(100 * (1 - ($responseMs / $durationMs)));

            $cell = [
                'owner_progression_id' => $player->id,
                'mark' => $state['marks'][$player->id],
                'anime_id' => $anime->id,
                'title' => $title,
                'poster_url' => $anime->image_url,
                'claimed_at_turn' => $state['turn_number'],
            ];
            $state['board'][$cellIndex] = $cell;
            $state['used_anime_ids'][] = $anime->id;
            $state['scores'][$player->id] = (int) ($state['scores'][$player->id] ?? 0) + $points;
            $state['last_action'] = [
                'type' => 'claimed', 'progression_id' => $player->id, 'cell_index' => $cellIndex,
                'anime_title' => $title, 'message' => "{$title} claimed the square.",
            ];

            $line = $this->winningLine($state['board']);
            if ($line !== null) {
                $state['scores'][$player->id] += self::WIN_BONUS;
                $state['winning_line'] = $line;
                $locked->state = $state;
                $locked->save();
                if ($finished = $this->settleMatch($locked, 'three_in_a_row', $player->id)) {
                    $events[] = $finished;
                }

                return;
            }
            if (! in_array(null, $state['board'], true)) {
                $locked->state = $state;
                $locked->save();
                if ($finished = $this->settleMatch($locked, 'board_full')) {
                    $events[] = $finished;
                }

                return;
            }

            $this->passTurn($state, $opponent, $now);
            $locked->state = $state;
            $locked->save();
            $this->syncScores($locked, $state['scores']);

            $events[] = new TicTacToeCellClaimed($locked->code, [
                'cell_index' => $cellIndex,
                'cell' => $cell,
                'turn_number' => $state['turn_number'],
                'active_progression_id' => $state['active_progression_id'],
                'board' => $state['board'],
                'scores' => $state['scores'],
                'last_action' => $state['last_action'],
                'phase_started_at' => $state['phase_started_at'],
                'phase_ends_at' => $state['phase_ends_at'],
                'server_now' => $this->iso($now),
            ]);
        });

        return ['accepted' => $accepted, 'state' => $this->view($room, $player)];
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

    /**
     * @param  ?int  $winnerId  explicit for three_in_a_row / afk_timeout / forfeit; board_full is decided here
     */
    public function settleMatch(GameRoom $lockedRoom, string $reason, ?int $winnerId = null): ?TicTacToeFinished
    {
        if ($lockedRoom->status === 'finished') {
            return null;
        }
        $state = $lockedRoom->state;
        $ids = $this->seatedIds($lockedRoom);
        [$idA, $idB] = $ids;
        $scores = $state['scores'];
        $cells = array_fill_keys($ids, 0);
        foreach ($state['board'] as $cell) {
            if ($cell !== null) {
                $cells[(int) $cell['owner_progression_id']]++;
            }
        }

        if ($reason === 'board_full') {
            // X moves first, so a clean stalemate is 5 vs 4; only a lead of 2+ (opponent misses) wins.
            $winnerId = abs($cells[$idA] - $cells[$idB]) <= 1 ? null : ($cells[$idA] > $cells[$idB] ? $idA : $idB);
        }
        $scoreA = (int) ($scores[$idA] ?? 0);
        $scoreB = (int) ($scores[$idB] ?? 0);

        $key = "room:{$lockedRoom->id}:{$lockedRoom->game_type}";
        $a = PlayerProgression::findOrFail($idA);
        $b = PlayerProgression::findOrFail($idB);
        $metadata = [
            'room_code' => $lockedRoom->code, 'reason' => $reason, 'turns' => $state['turn_number'],
            'scores' => [$idA => $scoreA, $idB => $scoreB], 'cells' => $cells, 'winning_line' => $state['winning_line'],
        ];

        $match = $lockedRoom->is_ranked
            ? $this->elo->settlePvpMatch($a, $b, $winnerId, self::GAME_TYPE, $key, $scoreA, $scoreB, $metadata)['match']
            : $this->recordCasualMatch($a, $b, $winnerId, $key, $scoreA, $scoreB, $metadata);

        $rows = $match->participants->keyBy('player_progression_id');
        $settlement = [
            'winner_progression_id' => $winnerId,
            'is_draw' => $winnerId === null,
            'reason' => $reason,
            'winning_line' => $state['winning_line'],
            'match_record_id' => $match->id,
            'players' => collect($ids)->mapWithKeys(fn ($id) => [$id => [
                'mark' => $state['marks'][$id],
                'cells_claimed' => $cells[$id],
                'score' => (int) ($scores[$id] ?? 0),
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

        return new TicTacToeFinished($lockedRoom->code, [
            'phase' => 'finished',
            'board' => $state['board'],
            'winning_line' => $state['winning_line'],
            'settlement' => $settlement,
            'scores' => $scores,
            'last_action' => $state['last_action'],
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
        $now = Carbon::now();

        if ($state['phase'] === 'countdown') {
            $locked->status = 'in_progress';
            $state['phase'] = 'turn_active';
            $state['turn_number'] = 1;
            $this->startClock($state, $now);
            $locked->state = $state;
            $locked->save();

            $events[] = new TicTacToeTurnStarted($locked->code, [
                'phase' => 'turn_active',
                'turn_number' => 1,
                'active_progression_id' => $state['active_progression_id'],
                'marks' => $state['marks'],
                'rows' => $state['rows'],
                'cols' => $state['cols'],
                'board' => $state['board'],
                'phase_started_at' => $state['phase_started_at'],
                'phase_ends_at' => $state['phase_ends_at'],
                'scores' => $state['scores'],
                'server_now' => $this->iso($now),
            ]);

            return;
        }
        if ($state['phase'] !== 'turn_active') {
            return;
        }

        $active = (int) $state['active_progression_id'];
        $opponent = $this->opponentOf($locked, $active);
        $state['consecutive_timeouts'][$active] = (int) ($state['consecutive_timeouts'][$active] ?? 0) + 1;
        $state['last_action'] = [
            'type' => 'timeout', 'progression_id' => $active, 'cell_index' => null,
            'anime_title' => null, 'message' => 'Time ran out.',
        ];

        if ($state['consecutive_timeouts'][$active] >= self::MAX_CONSECUTIVE_TIMEOUTS) {
            $locked->state = $state;
            $locked->save();
            if ($finished = $this->settleMatch($locked, 'afk_timeout', $opponent)) {
                $events[] = $finished;
            }

            return;
        }

        $this->passTurn($state, $opponent, $now);
        $locked->state = $state;
        $locked->save();
        $events[] = $this->missedEvent($locked, $state, 'timeout', $active, null, null, $now);
    }

    /** Next turn for $next with a fresh deadline (mutates $state). */
    private function passTurn(array &$state, int $next, Carbon $now): void
    {
        $state['turn_number']++;
        $state['active_progression_id'] = $next;
        $this->startClock($state, $now);
    }

    private function startClock(array &$state, Carbon $now): void
    {
        $state['turn_duration_seconds'] = self::TURN_SECONDS;
        $state['phase_started_at'] = $this->iso($now);
        $state['phase_ends_at'] = $this->iso($now->copy()->addSeconds(self::TURN_SECONDS));
    }

    /** @param  array<string, mixed>  $state */
    private function missedEvent(GameRoom $room, array $state, string $reason, int $missedId, ?int $cellIndex, ?string $title, Carbon $now): TicTacToeTurnMissed
    {
        return new TicTacToeTurnMissed($room->code, [
            'reason' => $reason,
            'missed_progression_id' => $missedId,
            'cell_index' => $cellIndex,
            'attempted_title' => $title,
            'turn_number' => $state['turn_number'],
            'active_progression_id' => $state['active_progression_id'],
            'consecutive_timeouts' => $state['consecutive_timeouts'],
            'last_action' => $state['last_action'],
            'phase_started_at' => $state['phase_started_at'],
            'phase_ends_at' => $state['phase_ends_at'],
            'server_now' => $this->iso($now),
        ]);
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
            'turn_duration_seconds' => $state['turn_duration_seconds'],
            'active_progression_id' => $state['active_progression_id'],
            'marks' => $state['marks'],
            'rows' => $state['rows'],
            'cols' => $state['cols'],
            'board' => $state['board'],
            'used_anime_ids' => $state['used_anime_ids'],
            'winning_line' => $state['winning_line'],
            'scores' => $state['scores'],
            'consecutive_timeouts' => $state['consecutive_timeouts'],
            'last_action' => $state['last_action'],
            'phase_started_at' => $state['phase_started_at'],
            'phase_ends_at' => $state['phase_ends_at'],
            'server_now' => $this->iso(Carbon::now()),
            'settlement' => $state['phase'] === 'finished' ? $state['settlement'] : null,
        ];
    }

    // ---------------------------------------------------------------- helpers

    /**
     * @param  list<array<string, mixed>|null>  $board
     * @return list<int>|null
     */
    private function winningLine(array $board): ?array
    {
        foreach (self::LINES as $line) {
            [$a, $b, $c] = $line;
            if ($board[$a] !== null && $board[$b] !== null && $board[$c] !== null
                && $board[$a]['owner_progression_id'] === $board[$b]['owner_progression_id']
                && $board[$b]['owner_progression_id'] === $board[$c]['owner_progression_id']) {
                return $line;
            }
        }

        return null;
    }

    /** Runs under a row lock; events queued by $fn are dispatched only after the commit. */
    private function transact(int $roomId, callable $fn): void
    {
        $events = [];
        DB::transaction(function () use ($roomId, $fn, &$events) {
            $locked = GameRoom::whereKey($roomId)->lockForUpdate()->firstOrFail();
            $fn($locked, $events);
        });
        /** @var TicTacToeMatchEvent $event */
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
            abort(404, 'This room is not a Tic-Tac-Toe match.');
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
