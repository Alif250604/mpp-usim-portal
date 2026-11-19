<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureUserHasRole;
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
    ->withMiddleware(function (Middleware $middleware) {
        // Global and OUTERMOST (prepend), so every response carries the headers, including error
        // responses produced by other global middleware such as the 413 from ValidatePostSize
        // (found 17 Nov 2026: appended last, it never saw those responses).
        $middleware->prepend(SecurityHeaders::class);

        // Accept only the APP_URL host (and its subdomains) outside local/testing. Without this, a
        // forged Host header was echoed into redirect URLs (Nikto HTTPS scan on staging, 17 Nov 2026).
        $middleware->trustHosts();

        // Same CSRF check, without the script-readable XSRF-TOKEN cookie (Nikto finding).
        $middleware->web(replace: [
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class => \App\Http\Middleware\ValidateCsrfToken::class,
        ]);

        $middleware->alias([
            'active' => EnsureAccountIsActive::class,
            'verified.email' => \App\Http\Middleware\EnsureEmailIsVerified::class,
            'profile.complete' => \App\Http\Middleware\EnsureStudentProfileIsComplete::class,
            'role' => EnsureUserHasRole::class,
        ]);

        // Signed-out (or expired-session) users are sent to sign in with a clear message.
        $middleware->redirectGuestsTo(function (Request $request) {
            if (! $request->expectsJson() && $request->hasSession()) {
                $request->session()->flash('status', 'Please sign in to continue.');
            }

            return route('login');
        });

        // Signed-in users visiting sign-in/registration go to their own dashboard.
        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
