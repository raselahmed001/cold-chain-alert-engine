<?php

namespace App\Models;

use App\Enums\AlertState;
use App\Enums\RuleOperator;
use App\Tenancy\BelongsToTenant;
use Database\Factories\AlertRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['operator', 'threshold', 'duration_minutes'])]
class AlertRule extends Model
{
    /** @use HasFactory<AlertRuleFactory> */
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $attributes = [
        'state' => 'ok',
        'last_resolved_at' => null,
        'deleted_at' => null,
    ];

    /**
     * @return BelongsTo<Sensor, $this>
     */
    public function sensor(): BelongsTo
    {
        return $this->belongsTo(Sensor::class);
    }

    /**
     * @return HasOne<Alert, $this>
     */
    public function openAlert(): HasOne
    {
        return $this->hasOne(Alert::class)->whereNotNull('open_rule_id');
    }

    protected function casts(): array
    {
        return [
            'operator' => RuleOperator::class,
            'state' => AlertState::class,
            'threshold' => 'float',
            'duration_minutes' => 'integer',
            'last_resolved_at' => 'datetime',
        ];
    }
}
