<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MatchParticipant;
use App\Models\PlayerProgression;
use App\Services\EloRatingService;
use App\Services\LeagueService;
use App\Services\MascotWardrobeService;
use App\Services\ProgressionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class MatchHistoryController extends Controller
{
    public function __construct(
        private readonly ProgressionService $progression,
        private readonly EloRatingService $elo,
        private readonly MascotWardrobeService $wardrobe,
    ) {}

    public function history(Request $request): JsonResponse
    {
        $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1'],
            'game_type' => ['nullable', 'string', 'max:50'],
            'mode' => ['nullable', 'in:solo,pvp_1v1,party'],
            'ranked_only' => ['nullable', 'boolean'],
        ]);
        $me = $this->player($request);
        $perPage = min(max($request->integer('per_page', 20), 1), 50);

        $page = MatchParticipant::query()
            ->select('match_participants.*')
            ->join('match_records', 'match_records.id', '=', 'match_participants.match_record_id')
            ->where('match_participants.player_progression_id', $me->id)
            ->when($request->filled('game_type'), fn ($q) => $q->where('match_records.game_type', $request->string('game_type')->toString()))
            ->when($request->filled('mode'), fn ($q) => $q->where('match_records.mode', $request->string('mode')->toString()))
            ->when($request->boolean('ranked_only'), fn ($q) => $q->where('match_records.is_ranked', true))
            ->orderByDesc('match_records.played_at')->orderByDesc('match_participants.id')
            ->with('matchRecord.participants.playerProgression.mascotLoadouts.item')
            ->paginate($perPage, ['match_participants.*'], 'page', $request->integer('page', 1));

        return response()->json([
            'data' => $page->getCollection()->map(fn (MatchParticipant $row) => $this->historyItem($row, $me))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        $me = $this->player($request);
        $rate = fn (int $wins, int $played) => $played > 0 ? round($wins / $played * 100, 1) : 0.0;

        $perGame = MatchParticipant::query()
            ->join('match_records', 'match_records.id', '=', 'match_participants.match_record_id')
            ->where('match_participants.player_progression_id', $me->id)
            ->groupBy('match_records.game_type')
            ->orderBy('match_records.game_type')
            ->selectRaw("match_records.game_type as game_type, COUNT(*) as played, SUM(CASE WHEN match_participants.result = 'win' THEN 1 ELSE 0 END) as wins, MAX(match_participants.score) as best_score, MAX(match_records.played_at) as last_played_at")
            ->get()
            ->map(fn ($r) => [
                'game_type' => $r->game_type,
                'played' => (int) $r->played,
                'wins' => (int) $r->wins,
                'win_rate' => $rate((int) $r->wins, (int) $r->played),
                'best_score' => (int) $r->best_score,
                'last_played_at' => Carbon::parse($r->last_played_at, 'UTC')->format('Y-m-d\TH:i:s\Z'),
            ])->values();

        $totalMatches = (int) $perGame->sum('played');
        $totalWins = (int) $perGame->sum('wins');

        $trend = MatchParticipant::query()
            ->join('match_records', 'match_records.id', '=', 'match_participants.match_record_id')
            ->where('match_participants.player_progression_id', $me->id)
            ->where('match_records.is_ranked', true)
            ->orderByDesc('match_records.played_at')->orderByDesc('match_participants.id')
            ->limit(15)
            ->get(['match_participants.match_record_id', 'match_participants.elo_after', 'match_participants.elo_delta', 'match_records.played_at'])
            ->reverse()->values()
            ->map(fn ($r) => [
                'match_id' => (int) $r->match_record_id,
                'elo_after' => (int) $r->elo_after,
                'elo_delta' => (int) $r->elo_delta,
                'played_at' => Carbon::parse($r->played_at, 'UTC')->format('Y-m-d\TH:i:s\Z'),
            ]);

        return response()->json(['data' => [
            'summary' => [
                'elo_rating' => (int) $me->elo_rating,
                'peak_elo' => (int) $me->peak_elo,
                'elo_bracket' => $this->elo->bracketForElo((int) $me->elo_rating),
                'ranked_matches_played' => (int) $me->ranked_matches_played,
                'ranked_wins' => (int) $me->ranked_wins,
                'ranked_win_rate' => $rate((int) $me->ranked_wins, (int) $me->ranked_matches_played),
                'total_matches' => $totalMatches,
                'total_wins' => $totalWins,
                'overall_win_rate' => $rate($totalWins, $totalMatches),
            ],
            'per_game' => $perGame,
            'elo_trend' => $trend,
        ]]);
    }

    public function eloLeaderboard(Request $request): JsonResponse
    {
        $me = $this->player($request);

        // Only players who have played at least one ranked match are listed.
        $ranked = fn () => PlayerProgression::query()->where('ranked_matches_played', '>', 0);

        $top = $ranked()
            ->orderByDesc('elo_rating')->orderByDesc('ranked_wins')->orderBy('id')
            ->with('mascotLoadouts.item')
            ->limit(50)->get();

        $myRank = null;
        if ($me->ranked_matches_played > 0) {
            $myRank = 1 + $ranked()->where(fn ($q) => $q
                ->where('elo_rating', '>', $me->elo_rating)
                ->orWhere(fn ($q) => $q->where('elo_rating', $me->elo_rating)->where('ranked_wins', '>', $me->ranked_wins))
                ->orWhere(fn ($q) => $q->where('elo_rating', $me->elo_rating)->where('ranked_wins', $me->ranked_wins)->where('id', '<', $me->id))
            )->count();
        }

        return response()->json(['data' => [
            'leaderboard' => $top->values()->map(fn (PlayerProgression $p, int $i) => [
                'rank' => $i + 1,
                'display_name' => LeagueService::displayName($p),
                'rank_tier' => $p->rank_tier,
                'level' => (int) $p->level,
                'elo_rating' => (int) $p->elo_rating,
                'peak_elo' => (int) $p->peak_elo,
                'elo_bracket' => $this->elo->bracketForElo((int) $p->elo_rating),
                'ranked_wins' => (int) $p->ranked_wins,
                'is_me' => $p->id === $me->id,
                'mascot_loadout' => $this->wardrobe->compactLoadout($p),
            ]),
            'my_rank' => [
                'rank' => $myRank,
                'elo_rating' => (int) $me->elo_rating,
                'peak_elo' => (int) $me->peak_elo,
                'elo_bracket' => $this->elo->bracketForElo((int) $me->elo_rating),
                'total_players' => $ranked()->count(),
            ],
        ]]);
    }

    /** @return array<string, mixed> */
    private function historyItem(MatchParticipant $row, PlayerProgression $me): array
    {
        $match = $row->matchRecord;
        $opponent = null;
        if ($match->mode === 'pvp_1v1') {
            $other = $match->participants->firstWhere('player_progression_id', '!=', $me->id)?->playerProgression;
            $opponent = $other ? [
                'display_name' => LeagueService::displayName($other),
                'rank_tier' => $other->rank_tier,
                'level' => (int) $other->level,
                'elo_rating' => (int) $other->elo_rating,
                'mascot_loadout' => $this->wardrobe->compactLoadout($other),
            ] : null;
        }

        return [
            'match_id' => $match->id,
            'game_type' => $match->game_type,
            'mode' => $match->mode,
            'is_ranked' => $match->is_ranked,
            'result' => $row->result,
            'score' => $row->score,
            'elo_before' => $row->elo_before,
            'elo_after' => $row->elo_after,
            'elo_delta' => $row->elo_delta,
            'xp_earned' => $row->xp_earned,
            'coins_earned' => $row->coins_earned,
            'played_at' => $match->played_at->format('Y-m-d\TH:i:s\Z'),
            'opponent' => $opponent,
        ];
    }

    private function player(Request $request): PlayerProgression
    {
        return $this->progression->forGuest($request->attributes->get('guest_uuid'));
    }
}
