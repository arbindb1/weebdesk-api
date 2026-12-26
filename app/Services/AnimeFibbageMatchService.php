<?php

namespace App\Services;

use App\Events\Multiplayer\AnimeFibbage\FibbageFinished;
use App\Events\Multiplayer\AnimeFibbage\FibbageLieSubmitted;
use App\Events\Multiplayer\AnimeFibbage\FibbageMatchEvent;
use App\Events\Multiplayer\AnimeFibbage\FibbagePlayerLeft;
use App\Events\Multiplayer\AnimeFibbage\FibbageRoundRevealed;
use App\Events\Multiplayer\AnimeFibbage\FibbageRoundStarted;
use App\Events\Multiplayer\AnimeFibbage\FibbageVoteSubmitted;
use App\Events\Multiplayer\AnimeFibbage\FibbageVotingStarted;
use App\Models\GameRoom;
use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Server-authoritative "Anime Fibbage" 3-8 player party match. The whole match lives in `game_rooms.state`;
 * the truth, every lie, the author of every choice and every vote stay server-side until `round_reveal`.
 * Scores change only on reveal. Clients drive the clock by calling tick(); every phase step re-checks the
 * deadline under a row lock, so concurrent ticks are idempotent.
 */
class AnimeFibbageMatchService
{
    public const GAME_TYPE = 'fibbage';

    public const COUNTDOWN_SECONDS = 3;

    public const LIE_SECONDS = 35;

    public const VOTE_SECONDS = 20;

    public const REVEAL_SECONDS = 8;

    public const TRUTH_POINTS = 1000;

    public const FOOL_POINTS = 500;

    public const MAX_LIE_LENGTH = 60;

    private const TIMED_PHASES = ['countdown', 'submitting_lies', 'voting', 'round_reveal'];

    public function __construct(
        private readonly MultiplayerRoomService $rooms,
        private readonly ProgressionService $progression,
        private readonly LeagueService $leagues,
        private readonly AnimeFibbagePromptGenerator $prompts,
    ) {}

    /** Builds the prompt deck and starts the countdown. Call inside the transaction that moved the room to `countdown`. */
    public function initializeMatch(GameRoom $room): void
    {
        $ids = $this->seatedIds($room);
        $totalRounds = max(AnimeFibbagePromptGenerator::MIN_ROUNDS, min(AnimeFibbagePromptGenerator::MAX_ROUNDS,
            (int) ($room->settings['rounds'] ?? AnimeFibbagePromptGenerator::DEFAULT_ROUNDS)));
        $deck = $this->prompts->generate($totalRounds);
        $totalRounds = count($deck);
        $now = Carbon::now();

        $rounds = [];
        foreach ($deck as $i => $prompt) {
            $rounds[] = [
                'index' => $i,
                'prompt_id' => $prompt['prompt_id'],
                'category' => $prompt['category'],
                'prompt_text' => $prompt['prompt_text'],
                'is_final_round' => $i === $totalRounds - 1,
                'truth' => $prompt['truth'],
                'normalized_truth' => AnimeFibbagePromptGenerator::normalizeAnswer($prompt['truth']),
                'fallback_lies' => $prompt['fallback_lies'],
                'lies' => [],
                'choices' => [],
                'votes' => [],
                'round_deltas' => null,
                'resolved' => false,
            ];
        }

        $room->state = [
            'phase' => 'countdown',
            'total_rounds' => $totalRounds,
            'lie_duration_seconds' => self::LIE_SECONDS,
            'vote_duration_seconds' => self::VOTE_SECONDS,
            'reveal_duration_seconds' => self::REVEAL_SECONDS,
            'current_round' => 0,
            'phase_started_at' => $this->iso($now),
            'phase_ends_at' => $this->iso($now->copy()->addSeconds(self::COUNTDOWN_SECONDS)),
            'active_progression_ids' => $ids,
            'left_progression_ids' => [],
            'scores' => array_fill_keys($ids, 0),
            'stats' => array_fill_keys($ids, ['truths_found' => 0, 'players_fooled' => 0, 'times_fooled' => 0]),
            'rounds' => $rounds,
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

    /** @return array<string, mixed> */
    public function submitLie(GameRoom $room, PlayerProgression $player, int $roundIndex, string $lieText): array
    {
        $this->participantOrFail($room, $player);

        $this->transact($room->id, function (GameRoom $locked, array &$events) use ($player, $roundIndex, $lieText) {
            $state = $this->stateOrFail($locked);
            $this->activeOrFail($state, $player);
            $this->phaseOrFail($state, 'submitting_lies', $roundIndex);

            if ($this->pastDeadline($state)) {
                $this->advanceLocked($locked, $events);

                return;
            }
            $round = $state['rounds'][$roundIndex];
            if (isset($round['lies'][$player->id])) {
                return; // idempotent
            }

            $text = trim(preg_replace('/\s+/u', ' ', $lieText) ?? '');
            $normalized = AnimeFibbagePromptGenerator::normalizeAnswer($text);
            if ($text === '' || $normalized === '' || mb_strlen($text) > self::MAX_LIE_LENGTH) {
                $this->unprocessable('INVALID_LIE', 'Write a lie between 1 and '.self::MAX_LIE_LENGTH.' characters.');
            }
            if ($normalized === $round['normalized_truth']) {
                $this->unprocessable('TOO_CLOSE_TO_TRUTH', "That's actually the TRUTH! Write a convincing lie instead.");
            }
            foreach ($round['lies'] as $other) {
                if ($other['normalized'] === $normalized) {
                    $this->unprocessable('DUPLICATE_LIE', 'Someone already wrote that lie — try a different one!');
                }
            }

            $state['rounds'][$roundIndex]['lies'][$player->id] = [
                'text' => $text, 'normalized' => $normalized, 'is_auto_filled' => false, 'submitted_at' => $this->iso(Carbon::now()),
            ];
            $locked->state = $state;
            $locked->save();

            $events[] = new FibbageLieSubmitted($locked->code, [
                'current_round' => $roundIndex,
                'progression_id' => $player->id,
                'submitted_count' => $this->countActive($state, $state['rounds'][$roundIndex]['lies']),
                'expected_count' => count($state['active_progression_ids']),
            ]);

            if ($this->allActiveIn($state, $state['rounds'][$roundIndex]['lies'])) {
                $events[] = $this->enterVoting($locked, false);
            }
        });

        return $this->view($room, $player);
    }

    /** @return array<string, mixed> */
    public function submitVote(GameRoom $room, PlayerProgression $player, int $roundIndex, string $choiceId): array
    {
        $this->participantOrFail($room, $player);

        $this->transact($room->id, function (GameRoom $locked, array &$events) use ($player, $roundIndex, $choiceId) {
            $state = $this->stateOrFail($locked);
            $this->activeOrFail($state, $player);
            $this->phaseOrFail($state, 'voting', $roundIndex);

            if ($this->pastDeadline($state)) {
                $this->advanceLocked($locked, $events);

                return;
            }
            $round = $state['rounds'][$roundIndex];
            if (isset($round['votes'][$player->id])) {
                return; // idempotent
            }

            $choice = collect($round['choices'])->firstWhere('choice_id', $choiceId);
            if ($choice === null) {
                $this->unprocessable('INVALID_CHOICE', 'That is not one of the choices.');
            }
            if ($choice['author_progression_id'] !== null && (int) $choice['author_progression_id'] === $player->id) {
                $this->unprocessable('CANNOT_VOTE_OWN_LIE', "You can't vote for your own lie!");
            }

            $state['rounds'][$roundIndex]['votes'][$player->id] = ['choice_id' => $choiceId, 'voted_at' => $this->iso(Carbon::now())];
            $locked->state = $state;
            $locked->save();

            $events[] = new FibbageVoteSubmitted($locked->code, [
                'current_round' => $roundIndex,
                'progression_id' => $player->id,
                'voted_count' => $this->countActive($state, $state['rounds'][$roundIndex]['votes']),
                'expected_count' => count($state['active_progression_ids']),
            ]);

            if ($this->allActiveIn($state, $state['rounds'][$roundIndex]['votes'])) {
                $events[] = $this->resolveCurrentRound($locked);
            }
        });

        return $this->view($room, $player);
    }

    /** @return array<string, mixed> */
    public function leaveMatch(GameRoom $room, PlayerProgression $player): array
    {
        $this->participantOrFail($room, $player);

        $this->transact($room->id, function (GameRoom $locked, array &$events) use ($player) {
            $state = $this->stateOrFail($locked);
            if (in_array($locked->status, ['finished', 'cancelled'], true) || ! in_array($player->id, $state['active_progression_ids'], true)) {
                return;
            }
            $state['active_progression_ids'] = array_values(array_diff($state['active_progression_ids'], [$player->id]));
            $state['left_progression_ids'][] = $player->id;
            $locked->state = $state;
            $locked->save();

            $events[] = new FibbagePlayerLeft($locked->code, [
                'progression_id' => $player->id,
                'active_progression_ids' => $state['active_progression_ids'],
                'server_now' => $this->iso(Carbon::now()),
            ]);

            if (count($state['active_progression_ids']) < 2) {
                if ($finished = $this->settleMatch($locked, 'insufficient_players')) {
                    $events[] = $finished;
                }

                return;
            }

            // Don't stall the table waiting on someone who just left.
            $round = $state['rounds'][$state['current_round']];
            if ($state['phase'] === 'submitting_lies' && $this->allActiveIn($state, $round['lies'])) {
                $events[] = $this->enterVoting($locked, false);
            } elseif ($state['phase'] === 'voting' && $this->allActiveIn($state, $round['votes'])) {
                $events[] = $this->resolveCurrentRound($locked);
            }
        });

        return $this->view($room, $player);
    }

    /**
     * Scores the current round (the ONLY place scores change) and moves to `round_reveal`.
     * The caller dispatches the returned event after commit.
     */
    public function resolveCurrentRound(GameRoom $lockedRoom): FibbageRoundRevealed
    {
        $state = $lockedRoom->state;
        $i = (int) $state['current_round'];
        $round = $state['rounds'][$i];
        $multiplier = $round['is_final_round'] ? 2 : 1;
        $choices = collect($round['choices'])->keyBy('choice_id');

        $deltas = [];
        foreach (array_keys($state['scores']) as $pid) {
            $deltas[$pid] = ['truth_points' => 0, 'fool_points' => 0, 'total_delta' => 0, 'fooled_count' => 0];
        }
        foreach ($round['votes'] as $voterId => $vote) {
            $choice = $choices[$vote['choice_id']] ?? null;
            if ($choice === null) {
                continue;
            }
            if ($choice['is_truth']) {
                $deltas[$voterId]['truth_points'] += self::TRUTH_POINTS * $multiplier;
                $state['stats'][$voterId]['truths_found']++;
            } elseif ($choice['author_progression_id'] !== null && ! $choice['is_auto_filled']) {
                $author = (int) $choice['author_progression_id'];
                $deltas[$author]['fool_points'] += self::FOOL_POINTS * $multiplier;
                $deltas[$author]['fooled_count']++;
                $state['stats'][$author]['players_fooled']++;
                $state['stats'][$voterId]['times_fooled']++;
            }
        }
        foreach ($deltas as $pid => &$d) {
            $d['total_delta'] = $d['truth_points'] + $d['fool_points'];
            $state['scores'][$pid] += $d['total_delta'];
        }
        unset($d);

        $now = Carbon::now();
        $state['rounds'][$i]['round_deltas'] = $deltas;
        $state['rounds'][$i]['resolved'] = true;
        $state['phase'] = 'round_reveal';
        $state['phase_started_at'] = $this->iso($now);
        $state['phase_ends_at'] = $this->iso($now->copy()->addSeconds(self::REVEAL_SECONDS));
        $lockedRoom->state = $state;
        $lockedRoom->save();
        $this->syncScores($lockedRoom, $state['scores']);

        return new FibbageRoundRevealed($lockedRoom->code, [
            'phase' => 'round_reveal',
            'current_round' => $i,
            'total_rounds' => $state['total_rounds'],
            'is_final_round' => $round['is_final_round'],
        ] + $this->revealPayload($state['rounds'][$i]) + [
            'scores' => $state['scores'],
            'phase_ends_at' => $state['phase_ends_at'],
            'server_now' => $this->iso($now),
        ]);
    }

    public function settleMatch(GameRoom $lockedRoom, string $reason): ?FibbageFinished
    {
        if ($lockedRoom->status === 'finished') {
            return null;
        }
        $state = $lockedRoom->state;
        $scores = $state['scores'];
        $ids = array_keys($scores); // seat order

        $ordered = $ids;
        usort($ordered, fn ($a, $b) => $scores[$b] <=> $scores[$a]); // stable: ties keep seat order
        $ranks = [];
        foreach ($ordered as $pos => $pid) {
            $ranks[$pid] = ($pos > 0 && $scores[$pid] === $scores[$ordered[$pos - 1]]) ? $ranks[$ordered[$pos - 1]] : $pos + 1;
        }
        $winnerIds = array_values(array_filter($ordered, fn ($pid) => $ranks[$pid] === 1));
        $isDraw = count($winnerIds) > 1;

        $match = $this->recordPartyMatch($lockedRoom, $ordered, $ranks, $winnerIds, $scores, $state['stats'], $reason);
        $rows = $match->participants->keyBy('player_progression_id');

        $standings = [];
        foreach ($ordered as $pid) {
            $standings[] = [
                'rank' => $ranks[$pid],
                'progression_id' => $pid,
                'score' => $scores[$pid],
                'truths_found' => $state['stats'][$pid]['truths_found'],
                'players_fooled' => $state['stats'][$pid]['players_fooled'],
                'times_fooled' => $state['stats'][$pid]['times_fooled'],
                'xp_earned' => (int) $rows[$pid]->xp_earned,
                'coins_earned' => (int) $rows[$pid]->coins_earned,
            ];
        }
        $settlement = [
            'reason' => $reason,
            'winner_progression_ids' => $winnerIds,
            'is_draw' => $isDraw,
            'match_record_id' => $match->id,
            'standings' => $standings,
            'awards' => [
                'master_liar' => $this->award($ids, $state['stats'], 'players_fooled'),
                'truth_seeker' => $this->award($ids, $state['stats'], 'truths_found'),
                'most_gullible' => $this->award($ids, $state['stats'], 'times_fooled'),
            ],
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

        return new FibbageFinished($lockedRoom->code, [
            'phase' => 'finished',
            'settlement' => $settlement,
            'scores' => $scores,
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

    /** One idempotent phase step; re-checks the deadline under the row lock. */
    private function advanceLocked(GameRoom $locked, array &$events): void
    {
        $state = $locked->state;
        if ($state === null || in_array($locked->status, ['finished', 'cancelled'], true) || ! $this->isDue($state)) {
            return;
        }

        switch ($state['phase']) {
            case 'countdown':
                $locked->status = 'in_progress';
                $events[] = $this->startRound($locked, 0);
                break;
            case 'submitting_lies':
                $events[] = $this->enterVoting($locked, true);
                break;
            case 'voting':
                $events[] = $this->resolveCurrentRound($locked);
                break;
            case 'round_reveal':
                if ($state['total_rounds'] > $state['current_round'] + 1) {
                    $events[] = $this->startRound($locked, $state['current_round'] + 1);
                } elseif ($finished = $this->settleMatch($locked, 'completed')) {
                    $events[] = $finished;
                }
                break;
        }
    }

    private function startRound(GameRoom $locked, int $index): FibbageRoundStarted
    {
        $state = $locked->state;
        $now = Carbon::now();
        $state['phase'] = 'submitting_lies';
        $state['current_round'] = $index;
        $state['phase_started_at'] = $this->iso($now);
        $state['phase_ends_at'] = $this->iso($now->copy()->addSeconds(self::LIE_SECONDS));
        $locked->state = $state;
        $locked->save();

        return new FibbageRoundStarted($locked->code, [
            'phase' => 'submitting_lies',
            'current_round' => $index,
            'total_rounds' => $state['total_rounds'],
            'prompt' => $this->publicPrompt($state['rounds'][$index]),
            'phase_started_at' => $state['phase_started_at'],
            'phase_ends_at' => $state['phase_ends_at'],
            'scores' => $state['scores'],
            'active_progression_ids' => $state['active_progression_ids'],
            'server_now' => $this->iso($now),
        ]);
    }

    /** Assembles the shuffled choices and opens voting. $fillMissing auto-fills players who never wrote a lie. */
    private function enterVoting(GameRoom $locked, bool $fillMissing): FibbageVotingStarted
    {
        $state = $locked->state;
        $i = (int) $state['current_round'];
        $round = $state['rounds'][$i];
        $now = Carbon::now();

        $used = [$round['normalized_truth']];
        foreach ($round['lies'] as $lie) {
            $used[] = $lie['normalized'];
        }
        $nextFallback = function () use (&$used, $round): ?string {
            foreach ($round['fallback_lies'] as $text) {
                $n = AnimeFibbagePromptGenerator::normalizeAnswer($text);
                if (! in_array($n, $used, true)) {
                    $used[] = $n;

                    return $text;
                }
            }

            return null;
        };

        if ($fillMissing) {
            foreach ($state['active_progression_ids'] as $pid) {
                if (! isset($round['lies'][$pid]) && ($text = $nextFallback()) !== null) {
                    $round['lies'][$pid] = [
                        'text' => $text, 'normalized' => AnimeFibbagePromptGenerator::normalizeAnswer($text),
                        'is_auto_filled' => true, 'submitted_at' => $this->iso($now),
                    ];
                }
            }
        }

        $choices = [];
        foreach ($round['lies'] as $pid => $lie) {
            $choices[] = [
                'text' => $lie['text'], 'is_truth' => false, 'is_auto_filled' => $lie['is_auto_filled'],
                'author_progression_id' => $lie['is_auto_filled'] ? null : (int) $pid,
            ];
        }
        while (count($choices) < 3 && ($text = $nextFallback()) !== null) {
            $choices[] = ['text' => $text, 'is_truth' => false, 'is_auto_filled' => true, 'author_progression_id' => null];
        }
        $choices[] = ['text' => $round['truth'], 'is_truth' => true, 'is_auto_filled' => false, 'author_progression_id' => null];
        shuffle($choices);
        foreach ($choices as $k => &$choice) {
            $choice = ['choice_id' => 'c'.($k + 1)] + $choice;
        }
        unset($choice);

        $round['choices'] = $choices;
        $state['rounds'][$i] = $round;
        $state['phase'] = 'voting';
        $state['phase_started_at'] = $this->iso($now);
        $state['phase_ends_at'] = $this->iso($now->copy()->addSeconds(self::VOTE_SECONDS));
        $locked->state = $state;
        $locked->save();

        return new FibbageVotingStarted($locked->code, [
            'phase' => 'voting',
            'current_round' => $i,
            'total_rounds' => $state['total_rounds'],
            'prompt' => $this->publicPrompt($round),
            'choices' => $this->publicChoices($round),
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
        $phase = $state['phase'];
        $round = $state['rounds'][$state['current_round']] ?? null;
        $inRound = in_array($phase, ['submitting_lies', 'voting', 'round_reveal'], true);

        $view = [
            'room' => $this->rooms->serializeRoom($room, $viewer),
            'phase' => $phase,
            'total_rounds' => $state['total_rounds'],
            'current_round' => $state['current_round'],
            'lie_duration_seconds' => $state['lie_duration_seconds'],
            'vote_duration_seconds' => $state['vote_duration_seconds'],
            'reveal_duration_seconds' => $state['reveal_duration_seconds'],
            'prompt' => $inRound ? $this->publicPrompt($round) : null,
            'active_progression_ids' => $state['active_progression_ids'],
            'left_progression_ids' => $state['left_progression_ids'],
            'scores' => $state['scores'],
            'phase_started_at' => $state['phase_started_at'],
            'phase_ends_at' => $state['phase_ends_at'],
            'server_now' => $this->iso(Carbon::now()),
            'submitted_progression_ids' => null,
            'my_lie' => null,
            'choices' => null,
            'my_lie_choice_id' => null,
            'my_vote_choice_id' => null,
            'voted_progression_ids' => null,
            'last_reveal' => null,
            'settlement' => $phase === 'finished' ? $state['settlement'] : null,
        ];

        if ($phase === 'submitting_lies') {
            $view['submitted_progression_ids'] = array_values(array_map('intval', array_keys($round['lies'])));
            $view['my_lie'] = $round['lies'][$viewer->id]['text'] ?? null;
        } elseif ($phase === 'voting') {
            $view['choices'] = $this->publicChoices($round);
            $view['my_lie_choice_id'] = collect($round['choices'])->first(
                fn ($c) => $c['author_progression_id'] !== null && (int) $c['author_progression_id'] === $viewer->id,
            )['choice_id'] ?? null;
            $view['my_vote_choice_id'] = $round['votes'][$viewer->id]['choice_id'] ?? null;
            $view['voted_progression_ids'] = array_values(array_map('intval', array_keys($round['votes'])));
        } elseif ($phase === 'round_reveal') {
            $view['last_reveal'] = ['current_round' => $state['current_round'], 'is_final_round' => $round['is_final_round']] + $this->revealPayload($round);
        }

        return $view;
    }

    /** @return array{index: int, category: string, prompt_text: string, is_final_round: bool} */
    private function publicPrompt(array $round): array
    {
        return [
            'index' => $round['index'], 'category' => $round['category'],
            'prompt_text' => $round['prompt_text'], 'is_final_round' => $round['is_final_round'],
        ];
    }

    /** @return list<array{choice_id: string, text: string}> */
    private function publicChoices(array $round): array
    {
        return array_map(fn ($c) => ['choice_id' => $c['choice_id'], 'text' => $c['text']], $round['choices']);
    }

    /** @return array<string, mixed> */
    private function revealPayload(array $round): array
    {
        $truth = collect($round['choices'])->firstWhere('is_truth', true);
        $voters = [];
        foreach ($round['votes'] as $voterId => $vote) {
            $voters[$vote['choice_id']][] = (int) $voterId;
        }

        return [
            'truth_choice_id' => $truth['choice_id'],
            'truth_text' => $truth['text'],
            'choices' => array_map(fn ($c) => $c + ['voter_progression_ids' => $voters[$c['choice_id']] ?? []], $round['choices']),
            'round_deltas' => $round['round_deltas'],
        ];
    }

    // ---------------------------------------------------------------- settlement

    /**
     * Party matches earn casual XP/coins and a match record, never Elo.
     *
     * @param  list<int>  $ordered
     * @param  array<int, int>  $ranks
     * @param  list<int>  $winnerIds
     * @param  array<int, int>  $scores
     * @param  array<int, array<string, int>>  $stats
     */
    private function recordPartyMatch(GameRoom $room, array $ordered, array $ranks, array $winnerIds, array $scores, array $stats, string $reason): MatchRecord
    {
        $key = "room:{$room->id}:{$room->game_type}";
        if ($existing = MatchRecord::where('idempotency_key', $key)->first()) {
            return $existing->load('participants');
        }
        $isDraw = count($winnerIds) > 1;
        foreach (PlayerProgression::query()->whereIn('id', $ordered)->get() as $p) {
            $this->leagues->settlePendingFor($p);
        }

        return DB::transaction(function () use ($room, $ordered, $ranks, $winnerIds, $scores, $stats, $reason, $key, $isDraw) {
            $locked = PlayerProgression::query()->whereIn('id', $ordered)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $match = MatchRecord::create([
                'idempotency_key' => $key,
                'game_type' => self::GAME_TYPE,
                'mode' => 'party',
                'is_ranked' => false,
                'status' => $isDraw ? 'draw' : 'completed',
                'winner_progression_id' => $isDraw ? null : $winnerIds[0],
                'metadata' => ['room_code' => $room->code, 'reason' => $reason, 'scores' => $scores, 'stats' => $stats],
                'played_at' => Carbon::now('UTC'),
            ]);
            foreach ($ordered as $pid) {
                $p = $locked[$pid];
                $isWinner = in_array($pid, $winnerIds, true);
                $awarded = $this->progression->awardLocked($p, [
                    'source' => self::GAME_TYPE,
                    'won' => $isWinner,
                    'score' => $scores[$pid],
                    'rounds_played' => 1,
                    'metadata' => ['match_record_id' => $match->id, 'mode' => 'party'],
                ], hash('sha256', $p->id.':'.$key));
                $match->participants()->create([
                    'player_progression_id' => $p->id,
                    'result' => $isWinner ? ($isDraw ? 'draw' : 'win') : 'loss',
                    'score' => $scores[$pid],
                    'placement' => $ranks[$pid],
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

    /** @return ?array{progression_id: int, count: int} first seat wins a tie; null when nobody scored the stat */
    private function award(array $ids, array $stats, string $stat): ?array
    {
        $best = null;
        foreach ($ids as $pid) {
            $count = (int) $stats[$pid][$stat];
            if ($count > 0 && ($best === null || $count > $best['count'])) {
                $best = ['progression_id' => (int) $pid, 'count' => $count];
            }
        }

        return $best;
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
        /** @var FibbageMatchEvent $event */
        foreach ($events as $event) {
            event($event);
        }
    }

    private function isDue(array $state): bool
    {
        return in_array($state['phase'], self::TIMED_PHASES, true) && $this->pastDeadline($state);
    }

    private function pastDeadline(array $state): bool
    {
        return Carbon::now()->greaterThanOrEqualTo(Carbon::parse($state['phase_ends_at']));
    }

    /** @return array<string, mixed> */
    private function stateOrFail(GameRoom $room): array
    {
        if ($room->game_type !== self::GAME_TYPE) {
            abort(404, 'This room is not an Anime Fibbage match.');
        }

        return $room->state ?? abort(409, 'The match has not started yet.');
    }

    private function activeOrFail(array $state, PlayerProgression $player): void
    {
        if (! in_array($player->id, $state['active_progression_ids'], true)) {
            abort(403, 'You are not an active player in this match.');
        }
    }

    private function phaseOrFail(array $state, string $phase, int $roundIndex): void
    {
        if ($state['phase'] !== $phase) {
            abort(409, 'That action is not available in this phase.');
        }
        if ($roundIndex !== (int) $state['current_round']) {
            abort(409, 'That round is no longer active.');
        }
    }

    /** @param  array<int|string, mixed>  $submissions keyed by progression id */
    private function allActiveIn(array $state, array $submissions): bool
    {
        return $this->countActive($state, $submissions) === count($state['active_progression_ids']);
    }

    /** @param  array<int|string, mixed>  $submissions keyed by progression id */
    private function countActive(array $state, array $submissions): int
    {
        return count(array_intersect($state['active_progression_ids'], array_map('intval', array_keys($submissions))));
    }

    private function unprocessable(string $code, string $message): never
    {
        throw new HttpResponseException(response()->json(['error_code' => $code, 'message' => $message], 422));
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
        if (count($ids) < 3 || count($ids) > 8) {
            abort(409, 'Anime Fibbage needs 3 to 8 players.');
        }

        return $ids;
    }

    /** @param  array<int|string, int>  $scores */
    private function syncScores(GameRoom $room, array $scores): void
    {
        foreach ($scores as $pid => $score) {
            $room->players()->where('player_progression_id', $pid)->update(['score' => (int) $score]);
        }
    }

    private function iso(Carbon $at): string
    {
        return $at->copy()->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
