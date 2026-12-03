<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ModuleEnabled;
use App\Http\Middleware\RequirePlatformStaff;
use App\Http\Middleware\SetTenant;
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
        $middleware->web(append: [HandleInertiaRequests::class]);
        $middleware->validateCsrfTokens(except: [
            'portal/paynow/webhook',
            'portal/fleet/track/*',
        ]);
        $middleware->alias(['tenant' => SetTenant::class, 'module' => ModuleEnabled::class, 'platform' => RequirePlatformStaff::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
