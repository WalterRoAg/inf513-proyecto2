<?php

namespace App\Http\Controllers;

use App\Support\Auditoria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

abstract class ApiController
{
    protected function ok(mixed $data = null, string $mensaje = 'Operación realizada correctamente.', int $status = 200): JsonResponse
    {
        return response()->json(['ok' => true, 'mensaje' => $mensaje, 'data' => $data], $status);
    }

    protected function mutar(Request $request, ?string $accion, callable $operacion, int $intentos = 3): mixed
    {
        return DB::transaction(function () use ($request, $accion, $operacion) {
            DB::statement("SET LOCAL lock_timeout = '3s'");
            $respuesta = $operacion();
            if ($accion !== null) {
                Auditoria::registrar($request, $accion, $request->user()->ci);
            }

            return $respuesta;
        }, $intentos);
    }
}
