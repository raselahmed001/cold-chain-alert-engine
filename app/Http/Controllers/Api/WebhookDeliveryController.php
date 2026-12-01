<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListDeliveriesRequest;
use App\Http\Resources\WebhookDeliveryResource;
use App\Models\WebhookDelivery;
use App\Services\Webhooks\DeliveryResender;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class WebhookDeliveryController extends Controller
{
    public function index(ListDeliveriesRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $deliveries = WebhookDelivery::query()
            ->with(['event', 'endpoint'])
            ->when($filters['endpoint_id'] ?? null, fn (Builder $query, $id) => $query->where('webhook_endpoint_id', $id))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate($request->perPage())
            ->withQueryString();

        return WebhookDeliveryResource::collection($deliveries);
    }

    public function show(WebhookDelivery $delivery): WebhookDeliveryResource
    {
        return new WebhookDeliveryResource($delivery->load([
            'event',
            'endpoint',
            'attemptLogs' => fn ($query) => $query->orderByDesc('attempt')->limit(50),
        ]));
    }

    public function resend(WebhookDelivery $delivery, DeliveryResender $resender): JsonResponse
    {
        return (new WebhookDeliveryResource($resender->resend($delivery)))
            ->response()
            ->setStatusCode(Response::HTTP_ACCEPTED);
    }
}
