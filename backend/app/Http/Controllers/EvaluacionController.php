<?php

namespace App\Http\Controllers;

use App\Http\Requests\OperacionAcademicaRequest;
use App\Policies\AccesoAcademico;
use App\Services\EscriturasAcademicas;
use App\Services\NormativaAcademica;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EvaluacionController extends ApiController
{
    public function asignaciones(Request $request, int $id)
    {
        DB::table('postulacion')->where('id', $id)->firstOrFail();
        $this->autorizar($request, $id);

        return $this->ok(DB::table('asignacion_evaluador')->where('postulacion_id', $id)->orderBy('id')->get());
    }

    public function asignar(OperacionAcademicaRequest $request)
    {
        AccesoAcademico::permiso($request, AccesoAcademico::autoridad($request->user()));
        $datos = $request->validated();

        return $this->mutar($request, 'EVALUADOR_ASIGNADO', function () use ($datos) {
            $fila = $this->bloquearPostulacion($datos['postulacion_id']);
            $evaluador = DB::table('usuario')->where('ci', $datos['evaluador_ci'])
                ->where('activo', true)->where('cod_rol', 'EVALUADOR')->exists();
            if (!$evaluador) {
                throw ValidationException::withMessages(['evaluador_ci' => 'Seleccione un evaluador activo.']);
            }
            $tipos = ['REQUISITOS', 'MERITOS', 'EXAMEN', 'MERITOS_Y_EXAMEN'];
            if (!in_array($datos['tipo'], $tipos, true) && !$this->areas($fila)->where('area', $datos['tipo'])->exists()) {
                throw ValidationException::withMessages(['tipo' => 'Seleccione un tipo o área de evaluación válido.']);
            }
            $id = DB::table('asignacion_evaluador')->insertGetId($datos);

            return $this->ok(DB::table('asignacion_evaluador')->where('id', $id)->first(), status: 201);
        });
    }

    public function requisito(OperacionAcademicaRequest $request)
    {
        $datos = $request->validated();

        return $this->mutar($request, 'REQUISITO_EVALUADO', function () use ($request, $datos) {
            $fila = $this->bloquearPostulacion($datos['postulacion_id']);
            $this->autorizar($request, $fila->id, ['REQUISITOS']);
            $this->verificarPago($fila);
            $this->verificarDecisionEditable($fila);
            if ($datos['cumple'] && in_array($datos['requisito'], ['PPA', 'ANTIGUEDAD'], true)) {
                $valor = $datos['valor_verificado'] ?? null;
                $campo = $datos['requisito'] === 'PPA' ? 'ppa_minimo' : 'semestre_minimo';
                $minimo = DB::table('convocatoria')->where('cod_convocatoria', $fila->cod_convocatoria)->value($campo);
                abort_if($minimo === null, 409, 'Configure el mínimo académico de la convocatoria.');
                if ($valor === null || $valor < $minimo || ($campo === 'semestre_minimo' && floor((float) $valor) !== (float) $valor)) {
                    throw ValidationException::withMessages(['valor_verificado' => 'Indique un valor verificado que cumpla el mínimo académico.']);
                }
            }
            $id = DB::table('evaluacion_requisito')->insertGetId($datos + ['evaluador_ci' => $request->user()->ci]);
            if ($fila->decision_evaluacion === 'APROBADO' && !$datos['cumple']) {
                DB::table('postulacion')->where('id', $fila->id)->update([
                    'estado' => 'INHABILITADO', 'decision_evaluacion' => null, 'decision_evaluador_ci' => null,
                    'evaluacion_version' => DB::raw('evaluacion_version + 1'),
                ]);
            }

            return $this->ok(DB::table('evaluacion_requisito')->where('id', $id)->first(), status: 201);
        });
    }

    public function habilitar(OperacionAcademicaRequest $request, int $id)
    {
        AccesoAcademico::permiso($request, $request->user()->cod_rol === 'EVALUADOR');
        $datos = $request->validated();

        return $this->mutar($request, $datos['estado'] === 'APROBADO' ? 'POSTULACION_APROBADA' : 'POSTULACION_RECHAZADA', function () use ($request, $datos, $id) {
            $fila = $this->bloquearPostulacion($id);
            $this->autorizar($request, $id, ['REQUISITOS']);
            $this->verificarPago($fila);
            $this->verificarDecisionEditable($fila);
            $aprobar = $datos['estado'] === 'APROBADO';
            if ($aprobar) {
                abort_if(collect(NormativaAcademica::checklist($id))->contains(fn ($r) => $r['cumple'] !== true
                    || trim((string) $r['observacion']) === ''), 409, 'La postulación tiene requisitos pendientes o incumplidos.');
            }
            DB::table('postulacion')->where('id', $id)->update([
                'estado' => $aprobar ? 'HABILITADO' : 'INHABILITADO',
                'decision_evaluacion' => $datos['estado'], 'decision_evaluador_ci' => $request->user()->ci,
                'observacion' => $datos['observacion'] ?? null, 'evaluacion_version' => DB::raw('evaluacion_version + 1'),
            ]);

            return $this->ok(DB::table('postulacion')->where('id', $id)->first());
        });
    }

    public function nota(OperacionAcademicaRequest $request, EscriturasAcademicas $escrituras)
    {
        $datos = $request->validated();
        $examen = $request->routeIs('fase2.evaluacion.examen');
        $tipos = $examen ? ['EXAMEN', 'MERITOS_Y_EXAMEN', $datos['area']] : ['MERITOS', 'MERITOS_Y_EXAMEN'];
        $this->autorizar($request, $datos['postulacion_id'], $tipos);

        return $this->mutar($request, null, function () use ($request, $escrituras, $datos, $examen, $tipos) {
            $fila = $escrituras->recalcular($datos['postulacion_id'], function ($db, $fila) use ($request, $datos, $examen, $tipos) {
                $this->autorizar($request, $fila->id, $tipos);
                $areas = $this->areas($fila)->pluck('peso', 'area');
                abort_if($areas->isNotEmpty() && !$this->areas($fila)->havingRaw('SUM(peso) = 100.00')->selectRaw('1')->exists(),
                    409, 'La configuración de áreas no suma 100.');
                if ($examen && ($areas->isEmpty() ? $datos['area'] !== 'general' : !$areas->has($datos['area']))) {
                    throw ValidationException::withMessages(['area' => 'El área de examen no está habilitada para esta oferta.']);
                }
                $entidad = $examen ? 'examen' : 'merito';
                if (!$examen) {
                    $baremo = json_decode($db->table('convocatoria')->where('cod_convocatoria', $fila->cod_convocatoria)->value('baremo_meritos'), true);
                    abort_if(!$baremo && $fila->decision_evaluacion === 'APROBADO', 409, 'Configure el baremo de méritos de la convocatoria.');
                    if ($baremo && !isset($baremo[$datos['criterio']])) {
                        throw ValidationException::withMessages(['criterio' => 'Seleccione un rubro del baremo vigente.']);
                    }
                }
                $notaId = $db->table($entidad)->insertGetId($datos + ['evaluador_ci' => $request->user()->ci]);
                \App\Support\Auditoria::registrar($request, $examen ? 'EXAMEN_CALIFICADO' : 'MERITO_CALIFICADO',
                    $request->user()->ci, entidad: $entidad, entidadId: (string) $notaId);
            });

            return $this->ok($fila, status: 201);
        });
    }

    private function bloquearPostulacion(int $id): object
    {
        $fila = DB::table('postulacion')->where('id', $id)->firstOrFail();
        DB::table('oferta')->where(['cod_convocatoria' => $fila->cod_convocatoria, 'sigla_cargo' => $fila->sigla_cargo])
            ->lockForUpdate()->firstOrFail();

        return DB::table('postulacion')->where('id', $id)->lockForUpdate()->firstOrFail();
    }

    private function areas(object $fila)
    {
        return DB::table('area_examen')->where(['cod_convocatoria' => $fila->cod_convocatoria, 'sigla_cargo' => $fila->sigla_cargo]);
    }

    private function verificarPago(object $fila): void
    {
        abort_if($fila->estado === 'PENDIENTE_PAGO', 409, 'El postulante aún no ha completado el pago de inscripción.');
    }

    private function verificarDecisionEditable(object $fila): void
    {
        abort_if(DB::table('postulacion')->where('cod_convocatoria', $fila->cod_convocatoria)
            ->where('sigla_cargo', $fila->sigla_cargo)->where('plaza_asignada', true)->exists(),
            409, 'La oferta ya tiene plazas adjudicadas.');
    }

    private function autorizar(Request $request, int $id, ?array $tipos = null): void
    {
        $usuario = $request->user();
        if (AccesoAcademico::autoridad($usuario)) {
            return;
        }
        $consulta = DB::table('asignacion_evaluador')->where(['postulacion_id' => $id, 'evaluador_ci' => $usuario->ci]);
        if ($tipos !== null) {
            $consulta->whereIn('tipo', $tipos);
        }
        AccesoAcademico::permiso($request, $usuario->cod_rol === 'EVALUADOR' && $consulta->exists());
    }
}
