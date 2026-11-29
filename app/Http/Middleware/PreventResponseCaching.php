<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Impide que el navegador conserve las pantallas de un usuario con sesión iniciada.
 */
class PreventResponseCaching
{
    /**
     * Agrega los encabezados que evitan que la respuesta quede guardada en el historial.
     *
     * @param  Request  $request  Solicitud HTTP actual.
     * @param  Closure  $next  Siguiente middleware de la solicitud.
     * @return Response Respuesta HTTP de la solicitud.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        return $response;
    }
}
