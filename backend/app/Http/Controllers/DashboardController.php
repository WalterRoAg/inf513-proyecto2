<?php

namespace App\Http\Controllers;

use App\Policies\AccesoAcademico;
use App\Services\MetricasPagos;
use App\Services\RankingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends ApiController
{
    public function index(Request $request, MetricasPagos $metricas)
    {
        $usuario = $request->user();

        return DB::transaction(function () use ($usuario, $metricas) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $ambito = AccesoAcademico::postulaciones($usuario);
            $total = (clone $ambito)->count();
            $habilitados = (clone $ambito)->where('estado', 'HABILITADO')->count();
            $abiertas = DB::table('convocatoria')->where('estado', 'ABIERTA')->count();
            $series = [
                'postulaciones_por_estado' => (clone $ambito)->selectRaw('estado, count(*) as total')->groupBy('estado')->orderBy('estado')->get(),
                'postulaciones_por_convocatoria_y_cargo' => (clone $ambito)->selectRaw('cod_convocatoria, sigla_cargo, estado, count(*) as total')
                    ->groupBy('cod_convocatoria', 'sigla_cargo', 'estado')->orderBy('cod_convocatoria')->orderBy('sigla_cargo')->orderBy('estado')->get(),
                'habilitacion' => ['habilitados' => $habilitados, 'inhabilitados' => (clone $ambito)->where('estado', 'INHABILITADO')->count()],
                'resumen_evaluaciones' => $this->resumen($ambito),
            ];
            if (AccesoAcademico::autoridad($usuario)) {
                $series['kpis'] = [
                    'convocatorias_abiertas' => $abiertas, 'total_postulaciones' => $total,
                    'postulantes_habilitados' => $habilitados, 'plazas_asignadas' => (clone $ambito)->where('plaza_asignada', true)->count(),
                ];
                $series['convocatorias_por_estado'] = DB::table('convocatoria')->selectRaw('estado, count(*) as total')->groupBy('estado')->orderBy('estado')->get();
                $series['plazas_por_convocatoria'] = DB::select("
                    SELECT c.cod_convocatoria, c.plazas_totales, COALESCE(o.ofertadas,0) AS ofertadas,
                           COALESCE(p.cubiertas,0) AS cubiertas, COALESCE(o.ofertadas,0)-COALESCE(p.cubiertas,0) AS vacantes
                    FROM convocatoria c
                    LEFT JOIN (SELECT cod_convocatoria, sum(plazas) ofertadas FROM oferta GROUP BY cod_convocatoria) o USING (cod_convocatoria)
                    LEFT JOIN (SELECT cod_convocatoria, count(*) cubiertas FROM postulacion WHERE plaza_asignada GROUP BY cod_convocatoria) p USING (cod_convocatoria)
                    ORDER BY c.cod_convocatoria
                ");
            } elseif ($usuario->cod_rol === 'EVALUADOR') {
                $evaluadas = $this->evaluadas($ambito, $usuario->ci);
                $series['kpis'] = ['asignadas_total' => $total, 'pendientes_evaluar' => $total - $evaluadas, 'evaluadas' => $evaluadas];
            } else {
                $hoy = now('America/La_Paz')->toDateString();
                $series['kpis'] = [
                    'mis_postulaciones' => $total, 'mis_habilitadas' => $habilitados,
                    'convocatorias_abiertas' => DB::table('convocatoria')->where('estado', 'ABIERTA')
                        ->where('fecha_inicio', '<=', $hoy)->where('fecha_fin', '>=', $hoy)->count(),
                ];
            }

            return $this->ok($metricas->agregar($series, $usuario), 'Estadísticas generadas correctamente.');
        });
    }

    private function resumen($ambito): array
    {
        $resumen = [];
        foreach (['evaluacion_requisito' => 'requisitos', 'merito' => 'meritos', 'examen' => 'examen'] as $tabla => $alias) {
            $conDatos = (clone $ambito)->whereExists(fn ($consulta) => $consulta->selectRaw('1')->from($tabla)
                ->whereColumn($tabla.'.postulacion_id', 'postulacion.id'));
            $resumen['con_'.$alias] = (clone $conDatos)->count();
            if ($tabla !== 'evaluacion_requisito') {
                $resumen['promedio_'.$alias] = $conDatos->selectRaw('round(avg(puntaje_'.$alias.'), 2) AS media')->first()->media;
            }
        }
        $resumen['promedio_final'] = RankingService::completa(clone $ambito)
            ->whereIn('estado', ['HABILITADO', 'GANADOR'])->selectRaw('round(avg(puntaje_final), 2) AS media')->first()->media;

        return $resumen;
    }

    private function evaluadas($ambito, string $ci): int
    {
        $examen = DB::query()->selectRaw("
            CASE WHEN EXISTS (SELECT 1 FROM area_examen ar WHERE ar.cod_convocatoria=postulacion.cod_convocatoria AND ar.sigla_cargo=postulacion.sigla_cargo)
            THEN NOT EXISTS (
                SELECT 1 FROM area_examen ar WHERE ar.cod_convocatoria=postulacion.cod_convocatoria AND ar.sigla_cargo=postulacion.sigla_cargo
                AND NOT EXISTS (SELECT 1 FROM examen e WHERE e.postulacion_id=postulacion.id AND e.evaluador_ci=? AND lower(e.area)=ar.area)
            ) ELSE EXISTS (SELECT 1 FROM examen e WHERE e.postulacion_id=postulacion.id AND e.evaluador_ci=? AND lower(e.area)='general')
            END AS completo
        ", [$ci, $ci]);

        return (clone $ambito)->joinLateral($examen, 'examen_asignado')->whereRaw("
            NOT EXISTS (
                SELECT 1 FROM asignacion_evaluador a
                WHERE a.postulacion_id = postulacion.id AND a.evaluador_ci = ?
                AND NOT (
                    CASE a.tipo
                    WHEN 'REQUISITOS' THEN EXISTS (SELECT 1 FROM evaluacion_requisito r WHERE r.postulacion_id = a.postulacion_id AND r.evaluador_ci = a.evaluador_ci)
                    WHEN 'MERITOS' THEN EXISTS (SELECT 1 FROM merito m WHERE m.postulacion_id = a.postulacion_id AND m.evaluador_ci = a.evaluador_ci)
                    WHEN 'EXAMEN' THEN examen_asignado.completo
                    WHEN 'MERITOS_Y_EXAMEN' THEN examen_asignado.completo
                        AND EXISTS (SELECT 1 FROM merito m WHERE m.postulacion_id = a.postulacion_id AND m.evaluador_ci = a.evaluador_ci)
                    ELSE EXISTS (SELECT 1 FROM examen e WHERE e.postulacion_id = a.postulacion_id AND e.evaluador_ci = a.evaluador_ci AND lower(e.area) = a.tipo)
                    END
                )
            )
        ", [$ci])->count();
    }
}
