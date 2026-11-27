<?php

namespace App\Http\Controllers;

use App\Policies\AccesoAcademico;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditoriaController extends ApiController
{
    public function index(Request $request)
    {
        AccesoAcademico::permiso($request, AccesoAcademico::autoridad($request->user()));
        $datos = $request->validate([
            'accion' => 'sometimes|string|max:80', 'usuario_ci' => 'sometimes|string|max:20',
            'ip_origen' => 'sometimes|ip', 'entidad' => 'sometimes|string|max:80',
            'fecha_desde' => 'sometimes|date_format:Y-m-d', 'fecha_hasta' => 'sometimes|date_format:Y-m-d',
            'q' => 'sometimes|string|max:160', 'page' => 'sometimes|integer|min:1', 'per_page' => 'sometimes|integer|min:1|max:100',
        ], [
            'ip' => 'Ingrese una dirección IP válida.', 'date_format' => 'Ingrese la fecha en formato AAAA-MM-DD.',
            'integer' => 'Ingrese un número entero.', 'min' => 'El campo :attribute debe ser al menos :min.',
        ]);
        if (isset($datos['fecha_desde'], $datos['fecha_hasta']) && $datos['fecha_hasta'] < $datos['fecha_desde']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['fecha_hasta' => 'La fecha final debe ser igual o posterior a la inicial.']);
        }
        $consulta = DB::table('bitacora_auditoria')->where(array_intersect_key($datos, array_flip(['accion', 'usuario_ci', 'ip_origen', 'entidad'])));
        if (isset($datos['fecha_desde'])) {
            $consulta->where('fecha', '>=', CarbonImmutable::parse($datos['fecha_desde'], 'America/La_Paz')->startOfDay()->toIso8601String());
        }
        if (isset($datos['fecha_hasta'])) {
            $consulta->where('fecha', '<', CarbonImmutable::parse($datos['fecha_hasta'], 'America/La_Paz')->addDay()->startOfDay()->toIso8601String());
        }
        if (isset($datos['q'])) {
            $patron = '%'.addcslashes($datos['q'], '\\%_').'%';
            $consulta->where(fn ($filtro) => $filtro->where('correo_intento', 'ilike', $patron)->orWhere('recurso', 'ilike', $patron)
                ->orWhere('accion', 'ilike', $patron)->orWhere('entidad_id', 'ilike', $patron));
        }
        $pagina = $consulta->orderByDesc('fecha')->orderByDesc('id')
            ->paginate($datos['per_page'] ?? 20, ['*'], 'page', $datos['page'] ?? 1);
        $pagina->through(function ($fila) {
            $detalle = json_decode($fila->detalle ?? '{}', true);
            $fila->detalle = array_intersect_key(is_array($detalle) ? $detalle : [], ['metodo' => true]);

            return $fila;
        });

        return $this->ok($pagina);
    }

    public function resumen(Request $request)
    {
        AccesoAcademico::permiso($request, AccesoAcademico::autoridad($request->user()));

        return DB::transaction(function () {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $acciones = DB::table('bitacora_auditoria')->selectRaw('accion, count(*) as total')->groupBy('accion')->orderBy('accion')->get();
            $totales = $acciones->pluck('total', 'accion');
            $inicio = now('America/La_Paz')->startOfDay()->subDays(6)->toIso8601String();
            return $this->ok([
                'logins_exitosos' => $totales->get('LOGIN_OK', 0),
                'logins_fallidos' => $totales->get('LOGIN_FAIL', 0),
                'accesos_denegados' => $totales->get('ACCESO_DENEGADO', 0),
                'eventos_por_accion' => $acciones,
                'top_recursos' => DB::table('bitacora_auditoria')->selectRaw('recurso, count(*) as total')
                    ->groupBy('recurso')->orderByDesc('total')->orderBy('recurso')->limit(10)->get(),
                'ips_fallidas_recientes' => DB::table('bitacora_auditoria')->where('accion', 'LOGIN_FAIL')->whereNotNull('ip_origen')
                    ->where('fecha', '>=', $inicio)->selectRaw('ip_origen, count(*) as intentos, max(fecha) as ultimo_intento')
                    ->groupBy('ip_origen')->orderByDesc('ultimo_intento')->orderBy('ip_origen')->limit(10)->get(),
            ], 'Resumen de auditoría.');
        });
    }
}
