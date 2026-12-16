<?php

use App\Http\Middleware\ExigirHttps;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Middleware de roles y permisos de Spatie (Sprint 2).
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        // RNF-04: HTTPS obligatorio en producción (también detrás de un proxy o balanceador).
        // Solo se confía en los proxies indicados en TRUSTED_PROXIES (IPs o rangos separados
        // por comas, o "*" si el hosting no publica sus IPs). Sin valor no se confía en
        // ninguno: así nadie puede falsificar su IP ni la dirección del sitio con cabeceras.
        $proxies = array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))));
        if ($proxies !== []) {
            $middleware->trustProxies(at: $proxies === ['*'] ? '*' : $proxies);
        }
        $middleware->prepend(ExigirHttps::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // La API siempre responde en JSON, aunque el cliente no envíe "Accept: application/json".
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );
    })->create();
