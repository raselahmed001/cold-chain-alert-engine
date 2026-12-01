<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Tenancy\SensorApiKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TenantApiKeyController extends Controller
{
    /**
     * Replaces the sensor API key. The previous key stops working immediately.
     */
    public function store(Request $request, SensorApiKey $apiKeys): JsonResponse
    {
        $key = $apiKeys->generate();
        $tenant = $request->user()->tenant()->firstOrFail();

        $apiKeys->assign($tenant, $key);
        $tenant->save();

        return response()->json(['data' => ['sensor_api_key' => $key]], 201);
    }
}
