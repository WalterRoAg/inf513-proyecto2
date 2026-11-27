<?php

namespace App\Services;

use App\Models\Usuario;
use App\Policies\AccesoAcademico;
use Illuminate\Support\Facades\DB;

class MetricasPagos
{
    public function agregar(array $series, Usuario $usuario): array
    {
        $series['kpis']['total_visitas_sitio'] = (int) DB::table('visita_pagina')->sum('contador');
        $autoridad = AccesoAcademico::autoridad($usuario);
        if (!$autoridad && $usuario->cod_rol !== 'POSTULANTE') {
            return $series;
        }

        $cuotas = DB::table('cuota_pago')->selectRaw("
            transaccion_id,
            sum(monto) FILTER (WHERE estado = 'PAGADA') AS cobrado,
            sum(monto) FILTER (WHERE estado IN ('PENDIENTE', 'VENCIDA')) AS saldo
        ")->groupBy('transaccion_id');
        $pagos = DB::table('pago_transaccion as p')->leftJoinSub($cuotas, 'c', 'c.transaccion_id', '=', 'p.id');
        $recaudado = "CASE WHEN p.moneda = 'BOB' AND p.estado = 'PAGADO' THEN p.monto_total
            WHEN p.moneda = 'BOB' AND p.estado = 'PENDIENTE' THEN COALESCE(c.cobrado, 0) ELSE 0 END";
        $saldo = "CASE WHEN p.moneda = 'BOB' AND p.estado = 'PENDIENTE' THEN COALESCE(c.saldo, 0) ELSE 0 END";

        if (!$autoridad) {
            $pagos->where('p.usuario_ci', $usuario->ci);
            $fila = $pagos->selectRaw("count(*) FILTER (WHERE p.estado = 'PENDIENTE' AND c.saldo > 0) AS cantidad,
                COALESCE(sum($saldo), 0) AS saldo")->first();
            $series['kpis']['mis_pagos_pendientes'] = (int) $fila->cantidad;
            $series['kpis']['mi_saldo_pendiente_bob'] = (float) $fila->saldo;

            return $series;
        }

        $totales = (clone $pagos)->selectRaw("COALESCE(sum($recaudado), 0) AS recaudado, COALESCE(sum($saldo), 0) AS saldo")->first();
        $series['kpis']['recaudacion_total_bob'] = (float) $totales->recaudado;
        $series['kpis']['pendiente_por_cobrar_bob'] = (float) $totales->saldo;
        $series['pagos_por_estado'] = (clone $pagos)->selectRaw("
            p.estado, count(*) AS cantidad,
            COALESCE(sum(p.monto_total) FILTER (WHERE p.moneda = 'BOB'), 0) AS monto,
            sum($recaudado) AS monto_recaudado, sum($saldo) AS saldo_pendiente
        ")->groupBy('p.estado')->orderBy('p.estado')->get()->map(function ($fila) {
            foreach (['monto', 'monto_recaudado', 'saldo_pendiente'] as $campo) {
                $fila->{$campo} = (float) $fila->{$campo};
            }
            return $fila;
        });
        $series['pagos_por_estado_y_plan'] = (clone $pagos)->selectRaw('p.estado, p.cod_plan, count(*) AS cantidad')
            ->groupBy('p.estado', 'p.cod_plan')->orderBy('p.estado')->orderBy('p.cod_plan')->get();
        $series['paginas_mas_visitadas'] = DB::table('visita_pagina')->orderByDesc('contador')->orderBy('ruta')->limit(10)->get(['ruta', 'titulo', 'contador']);

        $hoy = now('America/La_Paz')->startOfDay();
        $inicio = $hoy->copy()->subDays(6);
        $accesos = DB::table('bitacora_auditoria')->whereIn('accion', ['LOGIN_OK', 'LOGIN_FAIL'])
            ->where('fecha', '>=', $inicio->toIso8601String())->where('fecha', '<', $hoy->copy()->addDay()->toIso8601String())
            ->selectRaw("(fecha AT TIME ZONE 'America/La_Paz')::date AS dia,
                count(*) FILTER (WHERE accion = 'LOGIN_OK') AS exitosos, count(*) FILTER (WHERE accion = 'LOGIN_FAIL') AS fallidos")
            ->groupBy('dia')->get()->keyBy('dia');
        $series['actividad_accesos_7_dias'] = [];
        for ($i = 0; $i < 7; $i++) {
            $dia = $inicio->copy()->addDays($i)->toDateString();
            $fila = $accesos->get($dia);
            $series['actividad_accesos_7_dias'][] = ['fecha' => $dia, 'exitosos' => $fila->exitosos ?? 0, 'fallidos' => $fila->fallidos ?? 0];
        }

        return $series;
    }
}
