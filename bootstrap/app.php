<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectTo(
            guests: '/admin/login',
            users: '/admin'
        );

        $middleware->alias([
            'restrict.event.admin' => \App\Http\Middleware\RestrictEventAdmin::class,
        ]);
        $middleware->web(append: [\App\Http\Middleware\SetLocale::class]);

        // Allow CB Bank MMQR callbacks during maintenance mode.
        $middleware->preventRequestsDuringMaintenance([
            'api/payment/mmqr/callback',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
