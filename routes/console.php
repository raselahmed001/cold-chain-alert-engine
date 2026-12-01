<?php

use App\Console\Commands\CheckOfflineSensors;
use App\Console\Commands\DispatchDueWebhooks;
use Illuminate\Support\Facades\Schedule;

Schedule::command(CheckOfflineSensors::class)->everyMinute()->withoutOverlapping(5)->onOneServer();
Schedule::command(DispatchDueWebhooks::class)->everyMinute()->withoutOverlapping(5)->onOneServer();
Schedule::command('sanctum:prune-expired --hours=24')->daily()->onOneServer();
