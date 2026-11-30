<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\ConnectionsGuessRequest;
use App\Http\Resources\ConnectionsResource;
use App\Services\ConnectionsService;
use Illuminate\Http\Request;

class ConnectionsController extends Controller
{
    public function __construct(private ConnectionsService $connections) {}

    public function show(Request $request): ConnectionsResource
    {
        return new ConnectionsResource($this->connections->show($request->attributes->get('guest_uuid')));
    }

    public function guess(ConnectionsGuessRequest $request): ConnectionsResource
    {
        return new ConnectionsResource($this->connections->guess(
            $request->attributes->get('guest_uuid'),
            $request->validated('items'),
        ));
    }
}
