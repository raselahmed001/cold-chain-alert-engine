<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'webhook_event_id', 'webhook_endpoint_id', 'status', 'attempts', 'cycle_attempts',
    'next_attempt_at', 'locked_until', 'delivered_at',
])]
class WebhookDelivery extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'attempts' => 0,
        'cycle_attempts' => 0,
        'next_attempt_at' => null,
        'locked_until' => null,
        'delivered_at' => null,
    ];

    /**
     * @return BelongsTo<WebhookEvent, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(WebhookEvent::class, 'webhook_event_id');
    }

    /**
     * @return BelongsTo<WebhookEndpoint, $this>
     */
    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id')->withTrashed();
    }

    /**
     * @return HasMany<WebhookDeliveryAttempt, $this>
     */
    public function attemptLogs(): HasMany
    {
        return $this->hasMany(WebhookDeliveryAttempt::class);
    }

    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'attempts' => 'integer',
            'cycle_attempts' => 'integer',
            'next_attempt_at' => 'datetime',
            'locked_until' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }
}
