<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListReadingsRequest;
use App\Http\Resources\ReadingResource;
use App\Models\Sensor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReadingController extends Controller
{
    /**
     * Cursor pagination stays fast however many readings a sensor has.
     */
    public function index(ListReadingsRequest $request, Sensor $sensor): AnonymousResourceCollection
    {
        $utc = fn (string $key) => CarbonImmutable::parse($request->validated($key))->utc();

        $readings = $sensor->readings()
            ->when($request->validated('from'), fn (Builder $query) => $query->where('recorded_at', '>=', $utc('from')))
            ->when($request->validated('to'), fn (Builder $query) => $query->where('recorded_at', '<=', $utc('to')))
            ->orderByDesc('recorded_at')
            ->cursorPaginate($request->perPage())
            ->withQueryString();

        return ReadingResource::collection($readings);
    }
}
