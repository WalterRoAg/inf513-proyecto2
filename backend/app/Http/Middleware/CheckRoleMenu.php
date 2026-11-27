<?php

namespace App\Http\Middleware;

use App\Support\Auditoria;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class CheckRoleMenu
{
    public function handle(Request $request, Closure $next, string $menu, string $operacion): Response
    {
        $columna = match ($operacion) {
            'read' => 'puede_leer',
            'write' => 'puede_escribir',
            default => throw new \InvalidArgumentException('Operación de menú inválida.'),
        };

        $usuario = $request->user();
        $permitido = DB::table('rol_menu')->where('cod_rol', $usuario->cod_rol)
            ->where('cod_menu', $menu)->where($columna, true)->exists();

        if (!$permitido) {
            Auditoria::registrar($request, 'ACCESO_DENEGADO', $usuario->ci);

            return response()->json([
                'ok' => false, 'mensaje' => 'No tiene permisos para acceder a este recurso.',
            ], 403);
        }

        return $next($request);
    }
}
