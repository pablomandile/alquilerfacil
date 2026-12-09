<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Una cuenta recién registrada no ve nada hasta que el admin la aprueba: se la
 * manda a la pantalla de espera. Va en todos los grupos con `auth`.
 */
class SoloAprobados
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->estaAprobado()) {
            return $request->expectsJson()
                ? abort(403, 'Tu cuenta todavía no fue aprobada.')
                : redirect()->route('pendiente');
        }

        return $next($request);
    }
}
