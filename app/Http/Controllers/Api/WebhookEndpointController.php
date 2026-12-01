<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListRequest;
use App\Http\Requests\StoreWebhookEndpointRequest;
use App\Http\Requests\UpdateWebhookEndpointRequest;
use App\Http\Resources\WebhookEndpointResource;
use App\Models\WebhookEndpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class WebhookEndpointController extends Controller
{
    public function index(ListRequest $request): AnonymousResourceCollection
    {
        return WebhookEndpointResource::collection(
            WebhookEndpoint::query()->orderBy('id')->paginate($request->perPage())
        );
    }

    /**
     * The only response that ever contains the signing secret.
     */
    public function store(StoreWebhookEndpointRequest $request): JsonResponse
    {
        $secret = $request->validated('secret') ?? 'whsec_'.Str::random(40);

        $endpoint = WebhookEndpoint::create([...$request->validated(), 'secret' => $secret]);

        return (new WebhookEndpointResource($endpoint))
            ->additional(['meta' => ['secret' => $secret]])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(WebhookEndpoint $endpoint): WebhookEndpointResource
    {
        return new WebhookEndpointResource($endpoint);
    }

    public function update(UpdateWebhookEndpointRequest $request, WebhookEndpoint $endpoint): WebhookEndpointResource
    {
        $endpoint->fill($request->validated());

        // A new target starts with a clean health record.
        if ($endpoint->isDirty('url')) {
            $endpoint->consecutive_failures = 0;
        }

        $endpoint->save();

        return new WebhookEndpointResource($endpoint);
    }

    public function destroy(WebhookEndpoint $endpoint): Response
    {
        $endpoint->delete();

        return response()->noContent();
    }
}
