<?php

use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AlertRuleController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DeliveryLogController;
use App\Http\Controllers\Api\ReadingController;
use App\Http\Controllers\Api\ReadingIngestionController;
use App\Http\Controllers\Api\SensorController;
use App\Http\Controllers\Api\SensorStatusController;
use App\Http\Controllers\Api\TenantApiKeyController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WebhookDeliveryController;
use App\Http\Controllers\Api\WebhookEndpointController;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Reading;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookDeliveryAttempt;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Route;

// Numeric ids only, so "1abc" is never coerced to 1 by the database.
foreach (['user', 'sensor', 'rule', 'alert', 'endpoint', 'delivery'] as $parameter) {
    Route::pattern($parameter, '[0-9]+');
}

// Sensor ingestion, authenticated with the tenant's sensor API key.
Route::post('readings', ReadingIngestionController::class)
    ->middleware(['throttle:readings', 'sensor.key']);

Route::middleware('throttle:auth')->prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
});

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);

    // Dashboard API: requires the X-Tenant-ID header. Permissions come from policies.
    Route::middleware('tenant')->group(function () {
        Route::post('tenant/api-key', [TenantApiKeyController::class, 'store'])
            ->can('rotateApiKey', Tenant::class);

        Route::controller(UserController::class)->group(function () {
            Route::get('users', 'index')->can('viewAny', User::class);
            Route::post('users', 'store')->can('create', User::class);
            Route::get('users/{user}', 'show')->can('view', 'user');
            Route::patch('users/{user}', 'update')->can('update', 'user');
            Route::delete('users/{user}', 'destroy')->can('delete', 'user');
        });

        Route::get('sensors/status', SensorStatusController::class)->can('viewAny', Sensor::class);

        Route::controller(SensorController::class)->group(function () {
            Route::get('sensors', 'index')->can('viewAny', Sensor::class);
            Route::post('sensors', 'store')->can('create', Sensor::class);
            Route::get('sensors/{sensor}', 'show')->can('view', 'sensor');
            Route::patch('sensors/{sensor}', 'update')->can('update', 'sensor');
            Route::delete('sensors/{sensor}', 'destroy')->can('delete', 'sensor');
        });

        Route::get('sensors/{sensor}/readings', [ReadingController::class, 'index'])
            ->can('view', 'sensor')
            ->can('viewAny', Reading::class);

        Route::controller(AlertRuleController::class)->group(function () {
            Route::get('sensors/{sensor}/rules', 'index')->can('view', 'sensor')->can('viewAny', AlertRule::class);
            Route::post('sensors/{sensor}/rules', 'store')->can('view', 'sensor')->can('create', AlertRule::class);
            Route::get('rules/{rule}', 'show')->can('view', 'rule');
            Route::patch('rules/{rule}', 'update')->can('update', 'rule');
            Route::delete('rules/{rule}', 'destroy')->can('delete', 'rule');
        });

        Route::get('alerts', [AlertController::class, 'index'])->can('viewAny', Alert::class);
        Route::get('alerts/{alert}', [AlertController::class, 'show'])->can('view', 'alert');

        Route::controller(WebhookEndpointController::class)->group(function () {
            Route::get('webhook-endpoints', 'index')->can('viewAny', WebhookEndpoint::class);
            Route::post('webhook-endpoints', 'store')->can('create', WebhookEndpoint::class);
            Route::get('webhook-endpoints/{endpoint}', 'show')->can('view', 'endpoint');
            Route::patch('webhook-endpoints/{endpoint}', 'update')->can('update', 'endpoint');
            Route::delete('webhook-endpoints/{endpoint}', 'destroy')->can('delete', 'endpoint');
        });

        Route::controller(WebhookDeliveryController::class)->group(function () {
            Route::get('deliveries', 'index')->can('viewAny', WebhookDelivery::class);
            Route::get('deliveries/{delivery}', 'show')->can('view', 'delivery');
            Route::post('deliveries/{delivery}/resend', 'resend')->can('resend', 'delivery');
        });

        Route::get('delivery-logs', DeliveryLogController::class)->can('viewAny', WebhookDeliveryAttempt::class);
    });
});
