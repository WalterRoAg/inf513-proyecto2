<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Auditoria
{
    public static function registrar(Request $request, string $accion, ?string $ci = null, ?string $correo = null,
        ?string $entidad = null, ?string $entidadId = null): void
    {
        DB::table('bitacora_auditoria')->insert([
            'accion' => $accion,
            'usuario_ci' => $ci,
            'correo_intento' => $correo,
            'ip_origen' => $request->ip(),
            'recurso' => mb_substr($request->getPathInfo(), 0, 150),
            'entidad' => $entidad,
            'entidad_id' => $entidadId,
            'detalle' => json_encode(['metodo' => $request->method()], JSON_THROW_ON_ERROR),
        ]);
    }
}
