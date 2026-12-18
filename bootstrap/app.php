<?php

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\LandOnSnookerCount;
use App\Http\Middleware\MustChangePassword;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
        // Provider callbacks cannot carry a CSRF token; the webhook authenticates with a secret URL token instead.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);

        $middleware->alias([
            'permission' => CheckPermission::class,
            'must.change.password' => MustChangePassword::class,
            'land.snooker' => LandOnSnookerCount::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
