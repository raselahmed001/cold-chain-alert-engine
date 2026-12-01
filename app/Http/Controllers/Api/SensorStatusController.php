<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListSensorStatusRequest;
use App\Http\Resources\SensorStatusResource;
use App\Models\Sensor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SensorStatusController extends Controller
{
    /**
     * One query for the page of sensors, with the open alert count as a sub-select.
     */
    public function __invoke(ListSensorStatusRequest $request): AnonymousResourceCollection
    {
        $online = fn (Builder $query) => $query
            ->whereNotNull('last_reading_at')
            ->where('offline_due_at', '>', now());

        $sensors = Sensor::query()
            ->withCount(['alerts as open_alerts_count' => fn (Builder $query) => $query->whereNotNull('open_rule_id')])
            ->when($request->validated('status') === 'online', $online)
            ->when($request->validated('status') === 'offline', fn (Builder $query) => $query->whereNot($online))
            ->orderBy('id')
            ->paginate($request->perPage())
            ->withQueryString();

        return SensorStatusResource::collection($sensors);
    }
}
