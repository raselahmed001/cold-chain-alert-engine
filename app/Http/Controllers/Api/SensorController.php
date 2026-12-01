<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListRequest;
use App\Http\Requests\StoreSensorRequest;
use App\Http\Requests\UpdateSensorRequest;
use App\Http\Resources\SensorResource;
use App\Models\Sensor;
use App\Services\Sensors\SensorManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SensorController extends Controller
{
    public function index(ListRequest $request): AnonymousResourceCollection
    {
        return SensorResource::collection(Sensor::query()->orderBy('id')->paginate($request->perPage()));
    }

    public function store(StoreSensorRequest $request): JsonResponse
    {
        $sensor = Sensor::create($request->attributesForModel());

        return (new SensorResource($sensor))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Sensor $sensor): SensorResource
    {
        return new SensorResource($sensor);
    }

    public function update(UpdateSensorRequest $request, Sensor $sensor, SensorManager $sensors): SensorResource
    {
        return new SensorResource($sensors->update($sensor, $request->validated()));
    }

    public function destroy(Sensor $sensor, SensorManager $sensors): Response
    {
        $sensors->delete($sensor);

        return response()->noContent();
    }
}
