<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReadingRequest;
use App\Jobs\ProcessReading;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class ReadingIngestionController extends Controller
{
    /**
     * Validates, queues and returns. All processing happens in the queue.
     */
    public function __invoke(StoreReadingRequest $request, TenantContext $tenant): JsonResponse
    {
        ProcessReading::dispatch(
            $tenant->id(),
            $request->sensorKey(),
            (float) $request->validated('value'),
            $request->recordedAt()->toIso8601ZuluString(),
        );

        return response()->json(['data' => ['status' => 'accepted']], Response::HTTP_ACCEPTED);
    }
}
