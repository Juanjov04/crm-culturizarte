<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * RNF-04 (Seguridad): en producción todo el tráfico debe ir por HTTPS.
 *
 * Las páginas del portal pedidas por HTTP se redirigen a HTTPS; la API rechaza
 * la petición (403) para que el token nunca viaje sin cifrar. Se activa con
 * APP_FORCE_HTTPS (por defecto, solo en producción).
 */
class ExigirHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.force_https') || $request->secure()) {
            return $next($request);
        }

        if ($request->is('api/*')) {
            return response()->json([
                'success' => false,
                'message' => 'La API solo acepta conexiones HTTPS.',
            ], 403);
        }

        return redirect()->secure($request->getRequestUri(), 301);
    }
}
