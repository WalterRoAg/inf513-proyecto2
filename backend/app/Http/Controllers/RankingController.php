<?php

namespace App\Http\Controllers;

use App\Http\Requests\OperacionAcademicaRequest;
use App\Policies\AccesoAcademico;
use App\Services\RankingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RankingController extends ApiController
{
    public function show(Request $request, RankingService $ranking, string $codigo)
    {
        $filtros = $request->validate(['sigla_cargo' => 'sometimes|string|max:25']);
        return DB::transaction(function () use ($request, $ranking, $codigo, $filtros) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            DB::table('convocatoria')->where('cod_convocatoria', $codigo)->firstOrFail();
            $ofertas = DB::table('oferta')->where('cod_convocatoria', $codigo)->where($filtros)->orderBy('sigla_cargo')->get();
            $visibles = AccesoAcademico::postulaciones($request->user())->where('cod_convocatoria', $codigo)->pluck('id')->flip();
            $resultado = $ofertas->map(function ($oferta) use ($ranking, $visibles) {
                $grupos = $ranking->grupos($oferta);
                $pendiente = $ranking->pendiente($grupos);
                $filas = $grupos->flatMap(fn ($grupo) => $grupo->filas->map(function ($fila) use ($visibles) {
                    $publica = array_intersect_key((array) $fila, array_flip(['posicion', 'puntaje_final', 'puntaje_examen', 'puntaje_meritos']));
                    if ($visibles->has($fila->id)) {
                        return array_intersect_key((array) $fila, array_flip([
                            'id', 'posicion', 'postulante_ci', 'nombres', 'apellidos', 'puntaje_final', 'puntaje_examen', 'puntaje_meritos',
                            'prioridad', 'evaluacion_version', 'estado', 'plaza_asignada',
                        ]));
                    }

                    return $publica;
                }));

                return [
                    'sigla_cargo' => $oferta->sigla_cargo, 'plazas' => $oferta->plazas, 'candidatos' => $filas->values(),
                    'empate_estado' => $pendiente ? 'EMPATE_PENDIENTE' : ($grupos->contains('cruza', true) ? 'RESUELTO' : null),
                    'bloquea_adjudicacion' => $pendiente,
                ];
            });

            return $this->ok($resultado);
        });
    }

    public function desempate(OperacionAcademicaRequest $request, RankingService $ranking)
    {
        AccesoAcademico::permiso($request, AccesoAcademico::autoridad($request->user()));
        $datos = $request->validated();
        $ids = array_map('intval', $datos['postulaciones_ordenadas']);

        return $this->mutar($request, 'DESEMPATE_REGISTRADO', function () use ($request, $ranking, $datos, $ids) {
            $oferta = $ranking->oferta($datos['cod_convocatoria'], $datos['sigla_cargo'], true);
            $grupo = $ranking->grupos($oferta)->first(fn ($grupo) => $grupo->filas->contains('id', $ids[0]));
            abort_if(!$grupo || $grupo->filas->count() !== count($ids) || $grupo->filas->pluck('id')->diff($ids)->isNotEmpty(),
                409, 'El orden debe incluir todo el grupo con los mismos puntajes.');
            DB::table('postulacion')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $filas = $grupo->filas->keyBy('id');

            foreach ($ids as $indice => $id) {
                DB::table('desempate')->updateOrInsert(['postulacion_id' => $id], [
                    'prioridad' => $indice + 1, 'puntaje' => $filas[$id]->puntaje_final,
                    'evaluacion_version' => $filas[$id]->evaluacion_version,
                    'justificacion' => $datos['justificacion'], 'resuelto_por_ci' => $request->user()->ci, 'fecha' => now(),
                ]);
            }

            return $this->ok(DB::table('desempate')->whereIn('postulacion_id', $ids)->orderBy('prioridad')->get());
        });
    }

    public function adjudicar(OperacionAcademicaRequest $request, RankingService $ranking)
    {
        AccesoAcademico::permiso($request, AccesoAcademico::autoridad($request->user()));
        $datos = $request->validated();

        return $this->mutar($request, $datos['asignar'] ? 'PLAZA_ADJUDICADA' : 'PLAZA_REVOCADA', function () use ($ranking, $datos) {
            $consulta = DB::table('postulacion')->where('id', $datos['postulacion_id']);
            $ubicacion = (clone $consulta)->firstOrFail();
            $oferta = $ranking->oferta($ubicacion->cod_convocatoria, $ubicacion->sigla_cargo, true);
            $fila = (clone $consulta)->lockForUpdate()->firstOrFail();
            if ($datos['asignar']) {
                abort_if($fila->plaza_asignada, 409, 'La postulación ya tiene una plaza.');
                $grupos = $ranking->grupos($oferta);
                $grupo = $grupos->first(fn ($grupo) => $grupo->filas->contains('id', $fila->id));
                abort_unless($grupo, 409, 'La postulación no tiene una evaluación completa y vigente.');
                abort_if($ranking->pendiente($grupos), 409, 'Debe resolver el empate en el corte antes de adjudicar.');
                abort_if($grupo->cruza && $grupo->filas->firstWhere('id', $fila->id)->prioridad > $grupo->dentro, 409,
                    'La prioridad de desempate no alcanza una plaza en el corte.');
                abort_if(DB::table('postulacion')->where([
                    'cod_convocatoria' => $oferta->cod_convocatoria, 'sigla_cargo' => $oferta->sigla_cargo, 'plaza_asignada' => true,
                ])->count() >= $oferta->plazas, 409, 'La oferta no tiene plazas disponibles.');
            } else {
                abort_unless($fila->plaza_asignada, 409, 'La postulación no tiene una plaza que revocar.');
            }
            $consulta->update(['estado' => $datos['asignar'] ? 'GANADOR' : 'HABILITADO', 'plaza_asignada' => $datos['asignar']]);

            return $this->ok($consulta->first());
        });
    }
}
