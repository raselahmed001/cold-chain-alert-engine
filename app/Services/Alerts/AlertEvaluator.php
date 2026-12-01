<?php

namespace App\Services\Alerts;

use App\Enums\AlertState;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Reading;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Moves a rule between OK, ALERTING and RESOLVED after one new reading.
 *
 * Decisions are based on reading timestamps, never on arrival order. A "run" is
 * a series of consecutive breaching readings; it triggers an alert once one of
 * its readings is at least "duration_minutes" after the first one.
 *
 * Every query below fetches a single row through the (sensor_id, recorded_at)
 * index. The caller must hold a lock on the sensor row.
 *
 * History that already produced a notification is final: a late reading never
 * retracts an alert and never changes anything before the last resolution.
 */
class AlertEvaluator
{
    public function __construct(private readonly AlertLifecycle $lifecycle) {}

    public function evaluate(AlertRule $rule, Reading $reading): void
    {
        $breaks = $rule->operator->isBrokenBy($reading->value, $rule->threshold);

        if ($rule->state === AlertState::Alerting) {
            if (! $breaks) {
                $this->evaluateRecovery($rule, $reading);
            }

            return;
        }

        if ($breaks) {
            $this->evaluateBreach($rule, $reading);
        }
    }

    private function evaluateRecovery(AlertRule $rule, Reading $reading): void
    {
        $alert = $rule->openAlert()->first();

        // A normal reading older than the trigger arrived late; the alert stands.
        if ($alert === null || $reading->recorded_at->lessThanOrEqualTo($alert->triggered_at)) {
            return;
        }

        $recovery = $this->firstNormalAfter($rule, $alert->triggered_at);

        $this->lifecycle->resolve($rule, $alert, $recovery);

        // Readings newer than the recovery may already be stored.
        $this->replayAfter($rule, $recovery->recorded_at);
    }

    /**
     * Only the run containing the new reading can newly satisfy the rule.
     */
    private function evaluateBreach(AlertRule $rule, Reading $reading): void
    {
        $floor = $rule->last_resolved_at;

        if ($floor !== null && $reading->recorded_at->lessThanOrEqualTo($floor)) {
            return;
        }

        $previousNormal = $this->normal($rule)
            ->where('recorded_at', '<', $reading->recorded_at)
            ->orderByDesc('recorded_at')
            ->first();

        $boundary = collect([$floor, $previousNormal?->recorded_at])->filter()->max();

        $start = $this->breaching($rule)
            ->when($boundary, fn (Builder $query) => $query->where('recorded_at', '>', $boundary))
            ->orderBy('recorded_at')
            ->first();

        $end = $this->firstNormalAfter($rule, $reading->recorded_at);

        $alert = $this->triggerIfSustained($rule, $start, $end);

        // The run had already ended, so the alert is resolved straight away.
        if ($alert !== null && $end !== null) {
            $this->lifecycle->resolve($rule, $alert, $end);
        }
    }

    private function replayAfter(AlertRule $rule, CarbonInterface $from): void
    {
        while ($start = $this->firstBreachingAfter($rule, $from)) {
            $end = $this->firstNormalAfter($rule, $start->recorded_at);
            $alert = $this->triggerIfSustained($rule, $start, $end);

            if ($end === null) {
                return;
            }

            if ($alert !== null) {
                $this->lifecycle->resolve($rule, $alert, $end);
            }

            $from = $end->recorded_at;
        }
    }

    private function triggerIfSustained(AlertRule $rule, Reading $start, ?Reading $end): ?Alert
    {
        $trigger = $this->breaching($rule)
            ->where('recorded_at', '>=', $start->recorded_at->addMinutes($rule->duration_minutes))
            ->when($end, fn (Builder $query) => $query->where('recorded_at', '<', $end->recorded_at))
            ->orderBy('recorded_at')
            ->first();

        return $trigger === null ? null : $this->lifecycle->trigger($rule, $start, $trigger);
    }

    private function firstBreachingAfter(AlertRule $rule, CarbonInterface $after): ?Reading
    {
        return $this->breaching($rule)->where('recorded_at', '>', $after)->orderBy('recorded_at')->first();
    }

    private function firstNormalAfter(AlertRule $rule, CarbonInterface $after): ?Reading
    {
        return $this->normal($rule)->where('recorded_at', '>', $after)->orderBy('recorded_at')->first();
    }

    /**
     * @return Builder<Reading>
     */
    private function breaching(AlertRule $rule): Builder
    {
        return Reading::query()
            ->where('sensor_id', $rule->sensor_id)
            ->where('value', $rule->operator->value, $rule->threshold);
    }

    /**
     * @return Builder<Reading>
     */
    private function normal(AlertRule $rule): Builder
    {
        return Reading::query()
            ->where('sensor_id', $rule->sensor_id)
            ->where('value', $rule->operator->inverse(), $rule->threshold);
    }
}
