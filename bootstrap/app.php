<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\PreventFraming;
use App\Services\ApiResponse;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Validation\ValidationException;
use Illuminate\View\Middleware\ShareErrorsFromSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Guests hitting protected pages go to the sign-in page
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/dashboard');

        // An oversized upload loses its body, CSRF token included. Check the size after the session
        // starts (so "back with an error" can flash the message) and before the CSRF check (which
        // would otherwise answer with a confusing "page expired").
        $middleware->remove(ValidatePostSize::class);
        $middleware->group('web', [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            ValidatePostSize::class,
            PreventRequestForgery::class,
            SubstituteBindings::class,
        ]);
        $middleware->prependToGroup('api', ValidatePostSize::class);

        // Deactivated users are signed out on their next request
        $middleware->appendToGroup('web', EnsureUserIsActive::class);
        $middleware->appendToGroup('web', PreventFraming::class);

        // Trusted proxies are in config/trustedproxy.php: any in development (sharing tunnels), only listed ones in production.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            $message = 'The files in this save are too large together. One file may be up to '.config('extrack.files.max_mb').' MB. Save with fewer files, then add the rest by editing the record.';

            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error($message, ['upload' => [$message]], 413);
            }

            return back()->withErrors(['upload' => $message]);
        });

        $exceptions->render(function (InvalidSignatureException $e, Request $request) {
            if ($request->routeIs('invites.*')) {
                return response()->view('auth.link-problem', ['message' => 'This link has expired or was not copied completely. Ask the University President for a new link.'], 403);
            }
        });

        // JSON validation errors use the shared shape.
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error($e->getMessage(), $e->errors(), $e->status);
            }
        });
    })->create();
