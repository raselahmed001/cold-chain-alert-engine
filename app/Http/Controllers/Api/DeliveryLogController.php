<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListDeliveryLogsRequest;
use App\Http\Resources\WebhookDeliveryAttemptResource;
use App\Models\WebhookDeliveryAttempt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DeliveryLogController extends Controller
{
    /**
     * One row per delivery attempt, newest first.
     */
    public function __invoke(ListDeliveryLogsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $attempts = WebhookDeliveryAttempt::query()
            ->with('endpoint')
            ->when($filters['endpoint_id'] ?? null, fn (Builder $query, $id) => $query->where('webhook_endpoint_id', $id))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->orderByDesc('id')
            ->cursorPaginate($request->perPage())
            ->withQueryString();

        return WebhookDeliveryAttemptResource::collection($attempts);
    }
}
