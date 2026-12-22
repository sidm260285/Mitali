<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureAttendanceApiToken;
use App\Http\Middleware\EnsureBank;
use App\Http\Middleware\EnsureExecutive;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\PreventAuthenticatedPageCaching;
use App\Http\Middleware\PreventDuplicateSubmission;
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
        $middleware->web(append: [
            PreventAuthenticatedPageCaching::class,
        ]);

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'admin' => EnsureAdmin::class,
            'bank' => EnsureBank::class,
            'executive' => EnsureExecutive::class,
            'password.changed' => EnsurePasswordChanged::class,
            'attendance.api' => EnsureAttendanceApiToken::class,
            'form.once' => PreventDuplicateSubmission::class,
        ]);

        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo(fn () => auth()->user()->dashboardRoute());
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
