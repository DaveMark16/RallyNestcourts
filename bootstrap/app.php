<?php

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Render (and most hosts) put a TLS proxy in front of the app; trust it so
        // HTTPS detection and per-visitor rate limits see the real client.
        // X-Forwarded-Host is left out: trusting it let anyone point password
        // reset links at their own site (reset link poisoning).
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO);

        $middleware->web(append: [SecurityHeaders::class]);

        $middleware->alias([
            'role' => EnsureRole::class,
        ]);

        // Xendit cannot send a CSRF token; the webhook checks its callback token instead.
        $middleware->validateCsrfTokens(except: ['webhooks/xendit']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
