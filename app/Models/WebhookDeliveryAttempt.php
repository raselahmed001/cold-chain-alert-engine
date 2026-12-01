<?php

namespace App\Models;

use App\Enums\AttemptStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'webhook_delivery_id', 'webhook_endpoint_id', 'event_id', 'attempt', 'status',
    'response_code', 'error', 'duration_ms', 'next_retry_at',
])]
class WebhookDeliveryAttempt extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<WebhookEndpoint, $this>
     */
    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id')->withTrashed();
    }

    protected function casts(): array
    {
        return [
            'status' => AttemptStatus::class,
            'attempt' => 'integer',
            'response_code' => 'integer',
            'duration_ms' => 'integer',
            'next_retry_at' => 'datetime',
        ];
    }
}
