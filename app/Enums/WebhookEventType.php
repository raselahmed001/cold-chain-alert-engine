<?php

namespace App\Enums;

enum WebhookEventType: string
{
    case AlertTriggered = 'alert.triggered';
    case AlertResolved = 'alert.resolved';
    case SensorOffline = 'sensor.offline';
}
