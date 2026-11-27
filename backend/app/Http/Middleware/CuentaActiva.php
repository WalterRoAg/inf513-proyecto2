<?php

namespace App\Http\Middleware;

use App\Support\Auditoria;
use Closure;
use Illuminate\Http\Request;

class CuentaActiva
{
    public function handle(Request $request, Closure $next, string $modo = 'obligatorio')
    {
        if ($modo === 'opcional' && !$request->headers->has('Authorization')) {
            return $next($request);
        }

        $usuario = $request->user('sanctum');
        abort_unless($usuario, 401);
        if (!$usuario->activo) {
            Auditoria::registrar($request, 'ACCESO_DENEGADO', $usuario->ci);
            abort(403);
        }
        $request->setUserResolver(fn () => $usuario);
        if ($modo === 'autoridad') {
            \App\Policies\AccesoAcademico::permiso($request, \App\Policies\AccesoAcademico::autoridad($usuario));
        }

        return $next($request);
    }
}
