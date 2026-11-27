<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

class RankingService
{
    public static function completa(Builder $consulta): Builder
    {
        return $consulta->whereExists(function (Builder $merito) {
            $merito->selectRaw('1')->from('merito')->whereColumn('merito.postulacion_id', 'postulacion.id');
        })->whereRaw("NOT EXISTS (
            SELECT 1 FROM convocatoria c CROSS JOIN LATERAL jsonb_object_keys(c.baremo_meritos) b(rubro)
            WHERE c.cod_convocatoria = postulacion.cod_convocatoria
              AND NOT EXISTS (SELECT 1 FROM merito m WHERE m.postulacion_id = postulacion.id AND m.criterio = b.rubro)
        )")->whereRaw("
            CASE WHEN EXISTS (
                SELECT 1 FROM area_examen a WHERE a.cod_convocatoria = postulacion.cod_convocatoria AND a.sigla_cargo = postulacion.sigla_cargo
            ) THEN NOT EXISTS (
                SELECT 1 FROM area_examen a WHERE a.cod_convocatoria = postulacion.cod_convocatoria AND a.sigla_cargo = postulacion.sigla_cargo
                AND NOT EXISTS (SELECT 1 FROM examen e WHERE e.postulacion_id = postulacion.id AND lower(e.area) = a.area)
            ) ELSE EXISTS (SELECT 1 FROM examen e WHERE e.postulacion_id = postulacion.id AND lower(e.area) = 'general') END
        ");
    }

    public function oferta(string $codigo, string $sigla, bool $bloquear = false): object
    {
        $consulta = DB::table('oferta')->where(['cod_convocatoria' => $codigo, 'sigla_cargo' => $sigla]);
        return ($bloquear ? $consulta->lockForUpdate() : $consulta)->firstOrFail();
    }

    public function grupos(object $oferta): Collection
    {
        $candidatos = self::completa(DB::table('postulacion'))
            ->where(['postulacion.cod_convocatoria' => $oferta->cod_convocatoria, 'postulacion.sigla_cargo' => $oferta->sigla_cargo])
            ->whereIn('postulacion.estado', ['HABILITADO', 'GANADOR'])
            ->leftJoin('desempate as d', function ($join) {
                $join->on('d.postulacion_id', '=', 'postulacion.id')
                    ->on('d.evaluacion_version', '=', 'postulacion.evaluacion_version')
                    ->on('d.puntaje', '=', 'postulacion.puntaje_final');
            })
            ->join('usuario as u', 'u.ci', '=', 'postulacion.postulante_ci')
            ->orderByDesc('puntaje_final')->orderByDesc('puntaje_examen')
            ->orderByRaw('d.prioridad ASC NULLS LAST')->orderBy('postulacion.id')
            ->get(['postulacion.*', 'd.prioridad', 'd.nota_examen as nota_desempate', 'u.nombres', 'u.apellidos']);
        $grupos = $candidatos->groupBy(fn ($fila) => implode('|', [$fila->puntaje_final, $fila->puntaje_examen]));
        $antes = 0;

        return $grupos->values()->map(function (Collection $filas) use (&$antes, $oferta) {
            $dentro = max(0, min($filas->count(), $oferta->plazas - $antes));
            $cruza = $dentro > 0 && $dentro < $filas->count();
            $prioridades = $filas->pluck('prioridad');
            $notas = $filas->pluck('nota_desempate')->values();
            $resuelto = $cruza && !$notas->containsStrict(null) && $notas[$dentro - 1] > $notas[$dentro] && !$prioridades->containsStrict(null)
                && $prioridades->map(fn ($valor) => (int) $valor)->all() === range(1, $filas->count());
            foreach ($filas as $fila) {
                $fila->posicion = ++$antes;
            }

            return (object) compact('filas', 'dentro', 'cruza', 'resuelto');
        });
    }

    public function pendiente(Collection $grupos): bool
    {
        return $grupos->contains(fn ($grupo) => $grupo->cruza && !$grupo->resuelto);
    }

    public function siguiente(Collection $grupos): ?object
    {
        foreach ($grupos as $grupo) {
            if ($grupo->cruza && !$grupo->resuelto) {
                return null;
            }
            $candidato = $grupo->filas->take($grupo->dentro)->first(fn ($fila) => !$fila->plaza_asignada);
            if ($candidato) {
                return $candidato;
            }
        }

        return null;
    }
}
