<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class HistorialPagos
{
    public function vencer(Builder $transacciones): void
    {
        DB::table('cuota_pago')->whereIn('transaccion_id', (clone $transacciones)->select('id'))
            ->where('estado', 'PENDIENTE')->where('fecha_vencimiento', '<', now('America/La_Paz')->toDateString())
            ->update(['estado' => 'VENCIDA']);
    }

    public function listar(Builder $consulta): Collection
    {
        return DB::transaction(function () use ($consulta) {
            $pagos = (clone $consulta)->orderBy('id')->lockForUpdate()->get();
            $ids = $pagos->pluck('id');
            $this->vencer(DB::table('pago_transaccion')->whereIn('id', $ids));

            $cuotas = DB::table('cuota_pago')->whereIn('transaccion_id', $ids)->orderBy('numero_cuota')->get();
            $intentos = DB::table('intento_cobro')->whereIn('transaccion_id', $ids)->where('estado', 'CONFIRMADO')
                ->get(['transaccion_id', 'tipo', 'cuota_id', 'payment_intent_id', 'actor_ci', 'titular_ci', 'datos']);
            $porCuota = $intentos->where('tipo', 'CUOTA')->keyBy('cuota_id');
            $inscripciones = $intentos->where('tipo', 'INSCRIPCION')->keyBy('transaccion_id');
            $cuotas = $cuotas->map(function ($cuota) use ($porCuota, $inscripciones) {
                $cuota->stripe_payment_intent_id = $porCuota->get($cuota->id)?->payment_intent_id
                    ?? ($cuota->numero_cuota === 1 ? $inscripciones->get($cuota->transaccion_id)?->payment_intent_id : null);

                return $cuota;
            })->groupBy('transaccion_id');
            $planes = DB::table('plan_pago')->whereIn('cod_plan', $pagos->pluck('cod_plan'))->get()->keyBy('cod_plan');
            $postulaciones = DB::table('postulacion as p')->whereIn('p.id', $pagos->pluck('postulacion_id')->filter())
                ->join('convocatoria as c', 'c.cod_convocatoria', '=', 'p.cod_convocatoria')
                ->join('cargo as g', 'g.sigla', '=', 'p.sigla_cargo')
                ->get(['p.id', 'p.estado', 'p.cod_convocatoria', 'p.sigla_cargo', 'c.titulo as convocatoria', 'g.nombre as cargo'])->keyBy('id');
            $titulares = DB::table('usuario')->whereIn('ci', $pagos->pluck('usuario_ci'))
                ->get(['ci', 'nombres', 'apellidos'])->keyBy('ci');
            $registradores = DB::table('usuario')->whereIn('ci', $inscripciones
                ->filter(fn ($intento) => $intento->actor_ci !== $intento->titular_ci)->pluck('actor_ci')->unique())
                ->get(['ci', 'nombres', 'apellidos'])->keyBy('ci');
            $metodos = DB::table('metodo_pago')->whereIn('id', $pagos->pluck('metodo_pago_id')->filter())
                ->get(['id', 'usuario_ci', 'tipo', 'marca', 'ultimos_digitos'])->keyBy('id');

            return $pagos->reverse()->values()->map(function ($pago) use ($cuotas, $planes, $postulaciones, $titulares, $metodos, $inscripciones, $registradores) {
                $pago->cuotas = $cuotas->get($pago->id, collect());
                $pago->plan = $planes->get($pago->cod_plan);
                $pago->postulacion = $postulaciones->get($pago->postulacion_id);
                $pago->postulante = $titulares->get($pago->usuario_ci);
                $metodo = $metodos->get($pago->metodo_pago_id);
                $pago->metodoPago = $metodo && $metodo->usuario_ci === $pago->usuario_ci
                    ? array_intersect_key((array) $metodo, array_flip(['id', 'tipo', 'marca', 'ultimos_digitos'])) : null;
                if ($metodo && $metodo->usuario_ci !== $pago->usuario_ci) {
                    $pago->metodo_pago_id = null;
                }
                $inscripcion = $inscripciones->get($pago->id);
                $pago->registrado_por = $inscripcion && $inscripcion->actor_ci !== $pago->usuario_ci
                    ? $registradores->get($inscripcion->actor_ci) : null;
                if ($inscripcion) {
                    $datos = json_decode($inscripcion->datos, true, flags: JSON_THROW_ON_ERROR);
                    $pago->plan = (array) $pago->plan;
                    $pago->plan['nombre'] = $datos['plan_nombre'];
                    if ($inscripcion->actor_ci === $inscripcion->titular_ci && !$pago->metodoPago) {
                        $pago->metodoPago = ['tipo' => $datos['tipo_metodo'], 'marca' => $datos['marca'], 'ultimos_digitos' => $datos['ultimos_digitos']];
                    }
                }
                $pago->monto_cobrado = $pago->cuotas->where('estado', 'PAGADA')->sum('monto');
                $pago->saldo_pendiente = $pago->cuotas->whereIn('estado', ['PENDIENTE', 'VENCIDA'])->sum('monto');

                return $pago;
            });
        }, 3);
    }
}
