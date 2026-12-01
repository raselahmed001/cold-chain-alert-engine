<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListRequest;
use App\Http\Requests\StoreAlertRuleRequest;
use App\Http\Requests\UpdateAlertRuleRequest;
use App\Http\Resources\AlertRuleResource;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Services\Alerts\AlertRuleManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AlertRuleController extends Controller
{
    public function index(ListRequest $request, Sensor $sensor): AnonymousResourceCollection
    {
        $rules = $sensor->alertRules()->with('sensor')->orderBy('id')->paginate($request->perPage());

        return AlertRuleResource::collection($rules);
    }

    public function store(StoreAlertRuleRequest $request, Sensor $sensor): JsonResponse
    {
        $rule = $sensor->alertRules()->create($request->validated());

        return (new AlertRuleResource($rule->setRelation('sensor', $sensor)))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(AlertRule $rule): AlertRuleResource
    {
        return new AlertRuleResource($rule->load('sensor'));
    }

    public function update(UpdateAlertRuleRequest $request, AlertRule $rule, AlertRuleManager $rules): AlertRuleResource
    {
        return new AlertRuleResource($rules->update($rule, $request->validated())->load('sensor'));
    }

    public function destroy(AlertRule $rule, AlertRuleManager $rules): Response
    {
        $rules->delete($rule);

        return response()->noContent();
    }
}
