<?php

namespace App\Models;

use App\Enums\AlertState;
use App\Enums\RuleOperator;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'sensor_id', 'alert_rule_id', 'open_rule_id', 'state', 'operator', 'threshold', 'duration_minutes',
    'started_at', 'triggered_at', 'triggered_value', 'ended_at', 'resolved_value',
])]
class Alert extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'ended_at' => null,
        'resolved_value' => null,
    ];

    /**
     * History must stay readable after a sensor is removed.
     *
     * @return BelongsTo<Sensor, $this>
     */
    public function sensor(): BelongsTo
    {
        return $this->belongsTo(Sensor::class)->withTrashed();
    }

    /**
     * @return BelongsTo<AlertRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class, 'alert_rule_id')->withTrashed();
    }

    protected function casts(): array
    {
        return [
            'state' => AlertState::class,
            'operator' => RuleOperator::class,
            'threshold' => 'float',
            'duration_minutes' => 'integer',
            'triggered_value' => 'float',
            'resolved_value' => 'float',
            'started_at' => 'datetime',
            'triggered_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }
}
