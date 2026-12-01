<?php

namespace App\Services\Alerts;

use App\Enums\AlertState;
use App\Enums\WebhookEventType;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Reading;
use App\Services\Webhooks\WebhookPublisher;

/**
 * State changes of an alert. Each one writes its webhook event in the caller's
 * transaction, so a state change and its notification succeed or fail together.
 */
class AlertLifecycle
{
    public function __construct(private readonly WebhookPublisher $publisher) {}

    public function trigger(AlertRule $rule, Reading $start, Reading $trigger): Alert
    {
        $alert = Alert::create([
            'sensor_id' => $rule->sensor_id,
            'alert_rule_id' => $rule->id,
            'open_rule_id' => $rule->id,
            'state' => AlertState::Alerting,
            'operator' => $rule->operator,
            'threshold' => $rule->threshold,
            'duration_minutes' => $rule->duration_minutes,
            'started_at' => $start->recorded_at,
            'triggered_at' => $trigger->recorded_at,
            'triggered_value' => $trigger->value,
        ]);

        $rule->forceFill(['state' => AlertState::Alerting])->save();

        $this->publish(WebhookEventType::AlertTriggered, $rule, $alert, $trigger);

        return $alert;
    }

    public function resolve(AlertRule $rule, Alert $alert, Reading $recovery): void
    {
        $alert->update([
            'state' => AlertState::Resolved,
            'open_rule_id' => null,
            'ended_at' => $recovery->recorded_at,
            'resolved_value' => $recovery->value,
        ]);

        $rule->forceFill([
            'state' => AlertState::Resolved,
            'last_resolved_at' => $recovery->recorded_at,
        ])->save();

        $this->publish(WebhookEventType::AlertResolved, $rule, $alert, $recovery);
    }

    /**
     * Closes an open alert because its rule or sensor is being removed.
     * No webhook is sent: the measured value did not return to normal.
     */
    public function discard(AlertRule $rule): void
    {
        $rule->openAlert()->first()?->update([
            'state' => AlertState::Resolved,
            'open_rule_id' => null,
            'ended_at' => now(),
        ]);
    }

    private function publish(WebhookEventType $type, AlertRule $rule, Alert $alert, Reading $reading): void
    {
        $this->publisher->publish($type, "alert:{$alert->id}:{$type->value}", [
            'sensor_id' => $rule->sensor->external_id,
            'rule_id' => $rule->id,
            'alert_id' => $alert->id,
            'value' => $reading->value,
            'threshold' => $alert->threshold,
            'reading_at' => $reading->recorded_at->toIso8601ZuluString(),
        ]);
    }
}
