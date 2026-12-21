<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\TabSessionMiddleware;
use App\Models\ActivityLog;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prependToGroup('web', TabSessionMiddleware::class);
        $middleware->preventRequestForgery(except: [
            'schedule/google/webhook',
        ]);
        $middleware->alias([
            'active' => EnsureActiveUser::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['tab_id']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $response->headers->set('Referrer-Policy', 'same-origin');

            if ($response->getStatusCode() === 403 && $request->user()) {
                ActivityLog::query()->create([
                    'user_id' => $request->user()->id,
                    'branch_id' => $request->user()->branch_id,
                    'actor_role' => $request->user()->role,
                    'object_type' => 'security',
                    'action' => 'security.access_denied',
                    'description' => 'percobaan akses ditolak',
                    'result' => 'denied',
                    'metadata' => [
                        'method' => $request->method(),
                        'path' => '/'.ltrim($request->path(), '/'),
                        'status' => 403,
                    ],
                ]);
            }

            return $response;
        });
    })->create();
