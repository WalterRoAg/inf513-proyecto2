<?php

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use PDOException;

class EscriturasAcademicas
{
    public function guardarOferta(string $convocatoria, string $cargo, int $plazas): void
    {
        $this->transaccion(function (Connection $db) use ($convocatoria, $cargo, $plazas): void {
            $actual = $this->bloquearConvocatoria($db, $convocatoria);
            $tipoCargo = $db->table('cargo')->where('sigla', $cargo)->lockForUpdate()->firstOrFail()->tipo_cargo;
            if ($tipoCargo !== NormativaAcademica::TIPOS_CARGO[$actual->tipo_auxiliatura]) {
                throw ValidationException::withMessages(['sigla_cargo' => 'El cargo no corresponde al tipo de auxiliatura de la convocatoria.']);
            }
            $clave = $this->oferta($convocatoria, $cargo);
            $db->table('oferta')->where($clave)->lockForUpdate()->first();
            abort_if($db->table('postulacion')->where($clave)->where('plaza_asignada', true)->count() > $plazas, 409,
                'No se puede reducir el cupo por debajo de las plazas adjudicadas.');
            $db->table('oferta')->updateOrInsert($clave, ['plazas' => $plazas]);
        });
    }

    public function actualizarLimites(string $codigo, int $plazas, int $maximo): void
    {
        $this->transaccion(function (Connection $db) use ($codigo, $plazas, $maximo): void {
            $this->bloquearConvocatoria($db, $codigo);
            if ($db->table('oferta')->where('cod_convocatoria', $codigo)->sum('plazas') > $plazas) {
                abort(409, 'El cupo es menor que las plazas ofertadas.');
            }
            $maximo = min(4, $maximo);
            $maximoActual = $db->table('convocatoria')->where('cod_convocatoria', $codigo)->value('max_postulaciones');
            abort_if($maximo < $maximoActual && $db->table('postulacion')->where('cod_convocatoria', $codigo)
                ->groupBy('postulante_ci')->havingRaw('COUNT(*) > ?', [$maximo])->exists(),
                409, 'El máximo es menor que las postulaciones registradas por estudiante.');
            $db->table('convocatoria')->where('cod_convocatoria', $codigo)
                ->update(['plazas_totales' => $plazas, 'max_postulaciones' => $maximo]);
        });
    }

    public function crearPostulacion(string $convocatoria, string $cargo, string $ci, string $modalidad): int
    {
        return $this->transaccion(function (Connection $db) use ($convocatoria, $cargo, $ci, $modalidad): int {
            $actual = $this->bloquearConvocatoria($db, $convocatoria);
            $clave = $this->oferta($convocatoria, $cargo);
            $oferta = $db->table('oferta')->where($clave)->lockForUpdate()->first();
            $vigente = NormativaAcademica::vigentes($db->table('convocatoria')->where('cod_convocatoria', $convocatoria))->exists();
            if (!$vigente || !$oferta || $oferta->plazas < 1) {
                abort(409, 'La oferta no está disponible para postular.');
            }
            if ($db->table('postulacion')->where($clave)->where('postulante_ci', $ci)->exists()) {
                throw ValidationException::withMessages(['sigla_cargo' => 'Ya existe una postulación para esta oferta.']);
            }

            return $db->table('postulacion')->insertGetId($clave + [
                'postulante_ci' => $ci, 'modalidad' => $modalidad,
                'estado' => $actual->costo_inscripcion > 0 ? 'PENDIENTE_PAGO' : 'REGISTRADA',
            ]);
        });
    }

    public function guardarArea(string $convocatoria, string $cargo, string $area, string $peso): void
    {
        $this->transaccion(function (Connection $db) use ($convocatoria, $cargo, $area, $peso): void {
            $clave = $this->oferta($convocatoria, $cargo);
            $db->table('oferta')->where($clave)->lockForUpdate()->firstOrFail();
            if ($db->table('examen')->join('postulacion', 'postulacion.id', '=', 'examen.postulacion_id')
                ->where('postulacion.cod_convocatoria', $convocatoria)->where('postulacion.sigla_cargo', $cargo)->exists()) {
                abort(409, 'La oferta ya tiene exámenes registrados.');
            }
            $db->table('area_examen')->updateOrInsert($clave + ['area' => $area], ['peso' => $peso]);
        });
    }

    // Los flujos de evaluación autorizan al actor dentro de la operación recibida.
    // La operación se limita al mérito o examen de la postulación bloqueada.
    public function recalcular(int $postulacion, callable $operacion): object
    {
        return $this->transaccion(function (Connection $db) use ($postulacion, $operacion): object {
            $datos = $db->table('postulacion')->where('id', $postulacion)->firstOrFail();
            $clave = $this->oferta($datos->cod_convocatoria, $datos->sigla_cargo);
            $db->table('oferta')->where($clave)->lockForUpdate()->firstOrFail();
            $consulta = $db->table('postulacion')->where('id', $postulacion);
            $datos = (clone $consulta)->where($clave)->lockForUpdate()->firstOrFail();
            if ($datos->estado !== 'HABILITADO'
                || $db->table('postulacion')->where($clave)->where('plaza_asignada', true)->exists()) {
                abort(409, 'La postulación no admite cambios de calificación.');
            }
            $operacion($db, $datos);

            return $consulta->firstOrFail();
        });
    }

    private function bloquearConvocatoria(Connection $db, string $codigo): object
    {
        return $db->table('convocatoria')->where('cod_convocatoria', $codigo)->lockForUpdate()->firstOrFail();
    }

    private function oferta(string $convocatoria, string $cargo): array
    {
        return ['cod_convocatoria' => $convocatoria, 'sigla_cargo' => $cargo];
    }

    private function transaccion(callable $operacion): mixed
    {
        $db = DB::connection();
        for ($intento = 1; ; $intento++) {
            try {
                return $db->transaction(function () use ($db, $operacion) {
                    $db->statement("SET LOCAL lock_timeout = '3s'");

                    return $operacion($db);
                });
            } catch (PDOException $error) {
                $estado = (string) $error->getCode();
                if ($intento >= 3 || $db->transactionLevel() > 0
                    || !in_array($estado, ['40P01', '40001'], true)) {
                    if (in_array($estado, ['55P03', '40P01', '40001'], true)) {
                        Log::warning('Conflicto de concurrencia en escritura académica.', [
                            'estado_sql' => $estado, 'intento' => $intento,
                        ]);
                    }
                    throw $error;
                }
            }
        }
    }
}
