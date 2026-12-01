<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\AuthenticateSensorKey;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: ForceJsonResponse::class);

        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'sensor.key' => AuthenticateSensorKey::class,
        ]);

        // The tenant must be known before any route model is looked up.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveTenant::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: AuthenticateSensorKey::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn () => true);
        $exceptions->dontFlash(['password', 'password_confirmation', 'secret']);
        $exceptions->render(fn (Throwable $exception) => app(ApiExceptionRenderer::class)($exception));
    })->create();
