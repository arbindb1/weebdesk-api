<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\KeepBenchCutIndexRequest;
use App\Http\Requests\Arcade\KeepBenchCutVoteRequest;
use App\Http\Resources\KbcResultResource;
use App\Http\Resources\KbcTrioResource;
use App\Models\Character;
use App\Models\KbcTrio;
use App\Services\ProgressionService;
use App\Support\ExcludeIds;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class KeepBenchCutController extends Controller
{
    private const BATCH = 10;

    public function __construct(private readonly ProgressionService $progression) {}

    public function index(KeepBenchCutIndexRequest $request): AnonymousResourceCollection
    {
        $trios = ExcludeIds::pick(
            KbcTrio::query()->select(['id', 'title', 'character_ids']),
            $request->excludeIds(),
            self::BATCH,
        );

        $characters = Character::query()
            ->whereKey($trios->pluck('character_ids')->flatten()->all())
            ->with('anime:id,title')
            ->get(['id', 'anime_id', 'name', 'image_url'])
            ->keyBy('id');

        $hydrated = [];
        foreach ($trios as $trio) {
            $members = array_values(array_filter(array_map(
                fn (int $id): ?Character => $characters->get($id),
                $trio->character_ids,
            )));

            // A trio that lost a character can't be played.
            if (count($members) === 3) {
                $hydrated[] = ['id' => $trio->id, 'title' => $trio->title, 'characters' => $members];
            }
        }

        return KbcTrioResource::collection($hydrated);
    }

    public function vote(KeepBenchCutVoteRequest $request): KbcResultResource
    {
        $trio = KbcTrio::query()->findOrFail($request->integer('trio_id'));

        $result = $trio->recordVote([
            'keep' => $request->integer('keep_id'),
            'bench' => $request->integer('bench_id'),
            'cut' => $request->integer('cut_id'),
        ]);
        $this->progression->markPlayed($request->attributes->get('guest_uuid'), 'keep_bench_cut');

        return new KbcResultResource($result);
    }
}
