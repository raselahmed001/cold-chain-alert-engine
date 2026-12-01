<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListAlertsRequest;
use App\Http\Resources\AlertResource;
use App\Models\Alert;
use App\Models\Sensor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AlertController extends Controller
{
    /**
     * The date range filters on the alert start time.
     */
    public function index(ListAlertsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $utc = fn (string $value) => CarbonImmutable::parse($value)->utc();

        $alerts = Alert::query()
            ->with('sensor')
            ->when($filters['state'] ?? null, fn (Builder $query, string $state) => $query->where('state', $state))
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where('started_at', '>=', $utc($from)))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where('started_at', '<=', $utc($to)))
            ->when($filters['sensor_id'] ?? null, fn (Builder $query, string $sensorId) => $query->whereIn(
                'sensor_id',
                Sensor::withTrashed()->where('external_id', $sensorId)->select('id'),
            ))
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate($request->perPage())
            ->withQueryString();

        return AlertResource::collection($alerts);
    }

    public function show(Alert $alert): AlertResource
    {
        return new AlertResource($alert->load('sensor'));
    }
}
