<?php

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
    // Echo's channel auth is a plain route (POST /broadcasting/auth), not a Stream:
    // Pusher-protocol clients send socket_id + channel_name to a fixed URL. It sits
    // outside /api, which is reserved for Streamline. Bearer tokens, no session/CSRF.
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['auth:sanctum']])
    ->withMiddleware(function (Middleware $middleware): void {
        // Bearer-token authentication does not require Sanctum's SPA middleware.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'broadcasting/*', 'passkeys/*', 'user/passkeys*'),
        );
    })->create();
