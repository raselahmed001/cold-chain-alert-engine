<?php

return [

    'queues' => [
        'readings' => 'readings',
        'webhooks' => 'webhooks',
        'webhooks_slow' => 'webhooks-slow',
        'maintenance' => 'default',
    ],

    'readings' => [
        'future_tolerance_minutes' => 5,
    ],

    'rate_limits' => [
        'api' => (int) env('RATE_LIMIT_API', 120),
        'auth' => (int) env('RATE_LIMIT_AUTH', 5),
        'readings' => (int) env('RATE_LIMIT_READINGS', 600),
    ],

    // Webhook target created by the demo seeder.
    'demo_webhook_url' => env('DEMO_WEBHOOK_URL', 'http://127.0.0.1:9000/webhooks'),

    'webhooks' => [
        // Hard limit for one HTTP attempt, in seconds.
        'timeout' => 5,

        // One initial attempt plus six retries.
        'max_attempts' => (int) env('WEBHOOK_MAX_ATTEMPTS', 7),

        // Delay before retry N is base * 2^(N-1): 30s, 60s, 120s, 240s, ...
        'retry_base_seconds' => (int) env('WEBHOOK_RETRY_BASE_SECONDS', 30),

        // Simultaneous requests allowed per endpoint, so one slow receiver
        // cannot occupy every worker.
        'endpoint_concurrency' => (int) env('WEBHOOK_ENDPOINT_CONCURRENCY', 2),

        // Wait before trying again when an endpoint is already saturated.
        'saturated_delay_seconds' => 5,

        // After this many consecutive failures an endpoint moves to the slow queue.
        'slow_after_failures' => 3,

        // A claimed delivery older than this was abandoned by a dead worker.
        'claim_seconds' => 60,

        // A due delivery not picked up after this long is dispatched again.
        'redispatch_after_seconds' => 120,

        // Disables SSRF protection. Only honoured when APP_ENV is "local" or "testing".
        'allow_private_targets' => (bool) env('WEBHOOK_ALLOW_PRIVATE_TARGETS', false),
    ],

];
