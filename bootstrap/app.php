<?php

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
        $middleware->appendToGroup('web', \App\Http\Middleware\RequirePasswordChange::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\EnsureAccountMatchesMode::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\RequireManagementTwoFactor::class);
        $middleware->alias(['poli' => \App\Http\Middleware\EnsurePoliAccess::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Spec Role Manajemen 11 & 16: akses ditolak dicatat di audit log dan memakai pesan baku.
        $exceptions->render(function (\Throwable $e, \Illuminate\Http\Request $request) {
            $is403 = $e instanceof \Illuminate\Auth\Access\AuthorizationException
                || ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface && $e->getStatusCode() === 403);
            if (! $is403 || ! $request->user()) {
                return null;
            }
            try {
                \Illuminate\Support\Facades\DB::table('audit_logs')->insert(['sync_uuid' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $request->user()->id, 'outlet_id' => $request->user()->outlet_id,
                    'entity' => 'access', 'entity_id' => substr($request->path(), 0, 190), 'action' => 'forbidden', 'category' => 'security',
                    'changes' => json_encode(['method' => $request->method(), 'role' => $request->user()->role]), 'created_at' => now()]);
            } catch (\Throwable) {
            }
            $msg = $e->getMessage();
            if ($msg === '' || $msg === 'This action is unauthorized.') {
                $msg = 'Anda tidak memiliki akses ke halaman ini.';
                if ($request->expectsJson()) {
                    return response()->json(['message' => $msg], 403);
                }

                return response()->view('errors.403', ['message' => $msg], 403);
            }

            return null;
        });
    })->create();
