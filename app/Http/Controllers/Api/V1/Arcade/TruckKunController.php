<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Resources\TruckKunPoolResource;
use App\Services\ArcadePoolService;

class TruckKunController extends Controller
{
    public function pool(ArcadePoolService $pools): TruckKunPoolResource
    {
        return new TruckKunPoolResource($pools->survivalPool());
    }
}
