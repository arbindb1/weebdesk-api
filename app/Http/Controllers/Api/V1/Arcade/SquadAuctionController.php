<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\AuctionBidRequest;
use App\Http\Requests\Arcade\CreateAuctionRoomRequest;
use App\Http\Requests\Arcade\JoinAuctionRoomRequest;
use App\Http\Resources\AuctionMatchResource;
use App\Services\AuctionMatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SquadAuctionController extends Controller
{
    public function __construct(private readonly AuctionMatchService $auctions) {}

    public function store(CreateAuctionRoomRequest $request): JsonResponse
    {
        $uuid = $this->guest($request);
        $match = $this->auctions->create(
            $uuid,
            $request->string('player_name')->trim()->value(),
            $request->boolean('vs_bot'),
        );

        return (new AuctionMatchResource($match, $uuid))->response()->setStatusCode(201);
    }

    public function join(JoinAuctionRoomRequest $request, string $code): AuctionMatchResource
    {
        $uuid = $this->guest($request);
        $match = $this->auctions->join($code, $uuid, $request->string('player_name')->trim()->value());

        return new AuctionMatchResource($match, $uuid);
    }

    public function show(Request $request, string $code): AuctionMatchResource
    {
        return new AuctionMatchResource($this->auctions->refresh($code), $this->guest($request));
    }

    public function bid(AuctionBidRequest $request, string $code): AuctionMatchResource
    {
        $uuid = $this->guest($request);
        $match = $this->auctions->bid($code, $uuid, $request->integer('amount'));

        return new AuctionMatchResource($match, $uuid);
    }

    private function guest(Request $request): string
    {
        $uuid = $request->attributes->get('guest_uuid');

        return is_string($uuid) ? $uuid : '';
    }
}
