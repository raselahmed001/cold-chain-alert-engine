<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Database\Factories\SensorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['external_id', 'name', 'location', 'unit', 'offline_after_minutes'])]
class Sensor extends Model
{
    /** @use HasFactory<SensorFactory> */
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $attributes = [
        'unit' => '°C',
        'last_reading_at' => null,
        'last_value' => null,
        'offline_since' => null,
        'deleted_at' => null,
    ];

    protected static function booted(): void
    {
        static::saving(function (Sensor $sensor): void {
            if (! $sensor->exists || $sensor->isDirty(['offline_after_minutes', 'last_reading_at'])) {
                $sensor->refreshOfflineDeadline();
            }
        });
    }

    /**
     * A sensor that never reported is measured from its registration time.
     */
    public function refreshOfflineDeadline(): void
    {
        $from = $this->last_reading_at ?? $this->created_at ?? now();

        $this->offline_due_at = $from->addMinutes($this->offline_after_minutes);

        if ($this->offline_due_at->isFuture()) {
            $this->offline_since = null;
        }
    }

    public function isOnline(): bool
    {
        return $this->last_reading_at !== null && $this->offline_due_at->isFuture();
    }

    /**
     * Sensors that have gone silent and have not been reported yet.
     */
    public function scopeDueForOffline(Builder $query): void
    {
        $query->whereNull('offline_since')->where('offline_due_at', '<', now());
    }

    /**
     * @return HasMany<Reading, $this>
     */
    public function readings(): HasMany
    {
        return $this->hasMany(Reading::class);
    }

    /**
     * @return HasMany<AlertRule, $this>
     */
    public function alertRules(): HasMany
    {
        return $this->hasMany(AlertRule::class);
    }

    /**
     * @return HasMany<Alert, $this>
     */
    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    protected function casts(): array
    {
        return [
            'offline_after_minutes' => 'integer',
            'last_value' => 'float',
            'last_reading_at' => 'datetime',
            'offline_due_at' => 'datetime',
            'offline_since' => 'datetime',
        ];
    }
}
